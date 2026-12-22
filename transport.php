<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// Only unambiguous endpoints qualify for service-level blocking.
function measurement_service(string $host, string $path, string $query = ''): ?string {
    if ($host === wp_parse_url(home_url(), PHP_URL_HOST) && ($local = local_match($path,$query))) return $local;
    if (preg_match('~^/(?:debug/)?(?:mp/|g/|j/)?(?:collect|batch)/?$~', $path) &&
        (host_matches($host, 'google-analytics.com') ||
        preg_match('~(?:^|&)(?:tid|measurement_id)=G-[a-z0-9]+(?:&|$)~i', $query))) {
        return 'google-analytics';
    }
    if ($host === 'graph.facebook.com' && preg_match('~^/(?:v[\d.]+/)?\d+/events/?$~', $path)) {
        return 'meta-pixel';
    }
    if ($host === 'business-api.tiktok.com' && preg_match('~/event/track/?$~', $path)) {
        return 'tiktok-pixel';
    }
    if (preg_match('~/(?:matomo|piwik)\.php$~i', $path)) {
        return 'matomo';
    }
    return null;
}

function measurement_candidate(string $path): bool {
    return (bool) preg_match('~/(?:collect|pixel|beacon|analytics|telemetry|track|tracking|capture|events?|stats)(?:[./]|$)~i', $path);
}

function observe_curl($handle): void {
    if (!$handle instanceof \CurlHandle) {
        return;
    }
    record_curl_url((string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL));
}

function record_curl_url(string $url, string $channel = 'curl'): void {
    $parts = wp_parse_url($url);
    if (!isset($parts['host']) || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)) {
        return;
    }
    $host = strtolower($parts['host']);
    if (!preg_match('/^[a-z0-9.-]{1,253}$/D', $host)) {
        return;
    }
    $path = $parts['path'] ?? '/';
    $id = measurement_service($host, $path, $parts['query'] ?? '');
    if (!$id && $host === wp_parse_url(home_url(), PHP_URL_HOST)) {
        return;
    }
    $unknown = [];
    $matches = match_url('https://' . $host . $path, $unknown);
    $id ??= array_key_first($matches);
    record_channel($channel, [$host => $id ?: '']);
    if ($id && measurement_service($host, $path, $parts['query'] ?? '')) {
        record_findings([$id => true], [], [], [], 'server');
    } elseif (measurement_candidate($path)) {
        record_channel('candidates', [$host => '']);
    }
}

// WordPress passes the selected transport handle before sending and the actual URL on completion.
add_action('http_api_curl', static function ($handle, $args, $url): void {
    if ($handle instanceof \CurlHandle && is_string($url)) {
        record_curl_url($url, 'wp_curl_attempt');
    }
}, 10, 3);

add_action('requests-curl.after_request', static function ($headers, $info = null): void {
    if (is_array($info) && is_string($info['url'] ?? null)) {
        record_curl_url($info['url'], 'wp_curl');
    }
}, 10, 2);

// Drop-in integration for plugins using PHP cURL directly on shared hosting.
function monitored_curl_exec(\CurlHandle $handle): string|bool {
    $url = curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
    if (!is_string($url) || !$url) return false;
    if ($id = denied_server_service($url)) {
        record_blocks(['curl|' . $id]);
        return false;
    }
    if (!curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false)) return false;
    try {
        return \curl_exec($handle);
    } finally {
        capture_native_curl($handle);
    }
}

// Explicit adapter for globally qualified calls. Check before the handle is queued.
function monitored_curl_multi_add_handle(\CurlMultiHandle $multi, \CurlHandle $handle): int {
    $url = curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
    if (!is_string($url) || !$url) return CURLM_BAD_EASY_HANDLE;
    if ($id = denied_server_service($url)) {
        record_blocks(['curl|' . $id]);
        return CURLM_BAD_EASY_HANDLE;
    }
    if (!curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false)) return CURLM_BAD_EASY_HANDLE;
    return \curl_multi_add_handle($multi, $handle);
}

function monitored_curl_multi_info_read(\CurlMultiHandle $multi, ?int &$queued = null): array|false {
    $result = curl_multi_info_read($multi, $queued);
    if (isset($result['handle']) && $result['handle'] instanceof \CurlHandle) {
        capture_native_curl($result['handle']);
    }
    return $result;
}

// Called by the optional Zend observer after a transfer. Never change the caller's result.
function capture_native_curl(\CurlHandle $handle): void {
    try {
        observe_curl($handle);
    } catch (\Throwable $error) {
        // Instrumentation must not break the original request.
    }
}

function curl_observer(): bool {
    static $registered = null;
    if ($registered !== null) {
        return $registered;
    }
    $registered = false;
    if (extension_loaded('kvc_curl') && function_exists('kvc_curl_enable') && function_exists('curl_exec')) {
        return $registered = kvc_curl_enable();
    }
    if (PHP_VERSION_ID >= 80200 && function_exists('OpenTelemetry\Instrumentation\hook') && function_exists('curl_exec')) {
        $registered = \OpenTelemetry\Instrumentation\hook(null, 'curl_exec',
            post: static function ($object, array $params): void {
                observe_curl($params[0] ?? null);
            }
        );
    }
    return $registered;
}
add_action('plugins_loaded', __NAMESPACE__ . '\\curl_observer', 1);

function curl_sources(): array {
    $plugins = array_merge((array) get_option('active_plugins'), array_keys((array) get_site_option('active_sitewide_plugins', [])));
    $sources = [];
    foreach ($plugins as $plugin) {
        if (validate_file($plugin) || $plugin === plugin_basename(__DIR__ . '/kuesten-consent.php')) {
            continue;
        }
        $file = WP_PLUGIN_DIR . '/' . $plugin;
        $sources['Plugin · ' . $plugin] = str_contains($plugin, '/') ? dirname($file) : $file;
    }
    foreach (wp_get_mu_plugins() as $file) {
        $sources['MU · ' . basename($file)] = $file;
    }
    foreach ([get_template_directory(), get_stylesheet_directory()] as $folder) {
        $sources['Theme · ' . basename($folder)] = $folder;
    }
    return $sources;
}

// Keep absolute paths and source excerpts out of persistent storage.
function scan_curl_component(string $source, bool $retry = false): array {
    $result = ['files' => 0, 'hits' => 0, 'calls' => 0, 'locations' => [], 'skipped' => 0, 'hosts' => []];
    if (!is_readable($source)) {
        $result['skipped']++;
        return $result;
    }
    $digests = [];
    $bytes = 0;
    $entries = 0;
    try {
        $files = is_dir($source) ? new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD
        ) : [new \SplFileInfo($source)];
        foreach ($files as $file) {
            if (++$entries > ($retry ? 50000 : 10000) || $result['files'] >= ($retry ? 12000 : 2500) || $bytes >= ($retry ? 96000000 : 24000000)) {
                ++$result['skipped'];
                break;
            }
            if ($file->isLink()) {
                ++$result['skipped'];
                continue;
            }
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                continue;
            }
            if (!$file->isReadable() || $file->getSize() > ($retry ? 8388608 : 1048576)) {
                ++$result['skipped'];
                continue;
            }
            $code = @file_get_contents($file->getPathname(), false, null, 0, $retry ? 8388608 : 1048576);
            if ($code === false || strlen($code) !== $file->getSize() ||
                (strlen($code) > 1048576 && stripos($code,'curl_') !== false)) {
                ++$result['skipped'];
                continue;
            }
            ++$result['files'];
            $bytes += strlen($code);
            $relative = is_dir($source) ? substr($file->getPathname(), strlen($source) + 1) : basename($source);
            $digests[$relative] = hash('sha256', $code);
            $signals = guard_signals($code);
            $result['signals'] = ($result['signals'] ?? []) + $signals;
            $result['file_names'] = [];
            $before = $result['calls'];
            find_curl_calls($code, $relative, $result);
            if ($result['calls'] > $before && stripos($code,'curl_init') !== false && count($result['sender_files'] ?? []) < 120) {
                $result['sender_files'][$relative] = $digests[$relative];
            }
            if (count($result['global_classes'] ?? [])<120 && ($plan=global_transport_plan($code))) {
                $result['global_classes'][$plan[0]]=[$relative,$digests[$relative]];
            }
            if ($signals) $result['guard_names'] = ($result['guard_names'] ?? []) + $result['file_names'];
            unset($result['file_names']);
        }
    } catch (\RuntimeException $error) {
        ++$result['skipped'];
    }
    ksort($digests, SORT_STRING);
    $ctx = hash_init('sha256');
    foreach ($digests as $file=>$digest) hash_update($ctx, $file . ':' . $digest . "\n");
    $result['php_digest'] = hash_final($ctx);
    return $result;
}

function scan_curl_batch(array &$job): bool {
    $sources = curl_sources();
    $job['components'] ??= [];
    $remaining = array_diff_key($sources, $job['components']);
    $start = microtime(true);
    foreach ($remaining as $name => $source) {
        $job['components'][$name] = scan_curl_component($source);
        if (microtime(true) - $start > 0.4) {
            break;
        }
    }
    if (array_diff_key($sources, $job['components'])) {
        return true;
    }
    // Retry one partial source per scheduled turn. Keep any remaining gaps visible.
    foreach ($sources as $name=>$source) {
        $prior = $job['components'][$name];
        if (empty($prior['skipped']) || isset($prior['retry_at'])) continue;
        $retry = scan_curl_component($source, true);
        $retry['retry_at'] = time();
        $job['components'][$name] = $retry;
        return true;
    }
    update_option('kvc_sources', array_intersect_key($job['components'], $sources), false);
    sync_guard_plan();
    unset($job['components']);
    return false;
}

function source_hosts(): array {
    $hosts = [];
    foreach (get_option('kvc_sources', []) as $component) {
        $hosts += $component['hosts'];
    }
    return $hosts;
}

function channels(): array {
    return ['script_hints' => 'Frame-JavaScript · Hinweis', 'cloud_hosts' => 'Frame · Cloudflare', 'probe' => 'cURL · Namespace-Test', 'retained' => 'cURL · erhaltenes Handle', 'replay' => 'Frame · Testlauf', 'browser' => 'Browser', 'server' => 'WordPress HTTP', 'curl' => 'cURL-Laufzeit',
        'wp_curl_attempt' => 'WordPress cURL · gestartet', 'wp_curl' => 'WordPress cURL · Antwort',
        'frame_resources' => 'Frame-HTML', 'frames' => 'Frame', 'nested' => 'Frame-intern', 'candidates' => 'Möglicher Messpfad', 'network' => 'Netzwerkprotokoll'];
}

function render_transport(): void {
    $sources = get_option('kvc_sources', []);
    ?>
    <section class="kvc-panel">
        <h2>cURL im Webhosting</h2>
        <?php render_gate(); render_curl_test(); ?>
        <p><?php echo function_exists('curl_exec') ? 'WordPress-cURL-Beobachtung aktiv. Transportstarts und Antworten erscheinen getrennt unter „Externe Verbindungen“.' : 'Die PHP-cURL-Funktion ist nicht verfügbar.'; ?></p>
        <p><?php echo curl_observer() ? (extension_loaded('kvc_curl') ? 'Nativer KVC-Beobachter aktiv · curl_exec und abgeschlossene Multi-Handles über curl_multi_info_read.' : 'OpenTelemetry für curl_exec aktiv.') :
            'Für weitere Integrationen steht der cURL-Adapter bereit. Die Quellcode-Analyse zeigt auch potenzielle Aufrufe ohne Laufzeitnachweis.'; ?></p>
        <p>Die Analyse berücksichtigt aktive Plugins und Themes. Fundstellen zeigen mögliche Aufrufe, auch in Bibliotheken. Der Scanner prüft Aufrufe im PHP-Code, ohne fremde Plugins zu ändern.</p>
        <?php if (!$sources) : ?><p>Für die erste Auswertung die Analyse starten.</p><?php else : ?>
            <p><?php echo count($sources); ?> Komponenten · <?php echo array_sum(array_column($sources, 'files')); ?> PHP-Dateien ·
                <?php echo array_sum(array_column($sources, 'hits')); ?> Dateien mit Hinweisen</p>
            <?php foreach ($sources as $name => $component) :
                if (!$component['hits'] && !$component['skipped']) { continue; } ?>
                <div class="kvc-check"><div><strong><?php echo esc_html($name); ?></strong>
                    <p><?php echo (int) $component['hits']; ?> Dateien mit cURL-Hinweisen
                    <?php if ($component['skipped']) : ?> · Teilprüfung, Dateien übersprungen oder Scanlimit erreicht<?php endif; ?></p>
                    <?php if (!empty($component['locations'])) : ?>
                        <details><summary><?php echo (int) $component['calls']; ?> direkte Aufrufstellen · bis zu 40 anzeigen</summary>
                            <?php foreach ($component['locations'] as $location) : ?><p><code><?php echo esc_html($location); ?></code></p><?php endforeach; ?>
                        </details>
                    <?php endif; ?>
                    <p><?php echo esc_html(implode(' · ', array_keys($component['hosts']))); ?></p>
                </div></div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
    <section class="kvc-panel" id="kvc-network">
        <h2>Isolierte Frames und Netzwerkverkehr</h2>
        <?php render_frame_scan(); render_replay(); ?>
        <details><summary>Zusätzliches Netzwerkprotokoll auswerten</summary>
        <p>Die Datei wird nur lokal ausgewertet. Nach deiner Bestätigung werden bis zu 100 externe Hostnamen an diese WordPress-Installation übermittelt. Das Protokoll kann auch Verbindungen der Hauptseite enthalten.</p>
        <input type="file" accept=".har,.json" aria-label="HAR-Datei auswählen">
        <p role="status"></p>
        <button type="button" class="button" data-nonce="<?php echo esc_attr(wp_create_nonce('kvc_network')); ?>" hidden>Hosts übernehmen</button>
        </details>
    </section>
    <?php
}

add_action('wp_ajax_kvc_network', static function (): void {
    check_ajax_referer('kvc_network');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(null, 403);
    }
    $hosts = $_POST['hosts'] ?? [];
    if (!is_array($hosts) || !$hosts || count($hosts) > 100) {
        wp_send_json_error(null, 400);
    }
    $signals = [];
    foreach ($hosts as $host) {
        if (!is_string($host) || !preg_match('/^(?=.{1,253}$)(?:[a-z0-9-]+\.)+[a-z]{2,63}$/D', $host)) {
            wp_send_json_error(null, 400);
        }
        $unknown = [];
        $matches = match_url('https://' . $host . '/', $unknown);
        $signals[$host] = array_key_first($matches) ?? '';
    }
    record_channel('network', $signals);
    wp_send_json_success();
});
