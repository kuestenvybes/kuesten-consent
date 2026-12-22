<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function probe_candidates(): array {
    $available = $declared = [];
    foreach (get_option('kvc_sources', []) as $component) {
        foreach (['declared', 'probes'] as $type) {
            foreach ($component[$type] ?? [] as $namespace => $functions) {
                if (!is_string($namespace) || strlen($namespace) > 180 ||
                    !preg_match('/^[A-Za-z_][A-Za-z_0-9]*(?:\\\\[A-Za-z_][A-Za-z_0-9]*)*$/D', $namespace)) {
                    continue;
                }
                foreach (['curl_exec', 'curl_multi_info_read', 'curl_multi_add_handle'] as $function) {
                    if (empty($functions[$function])) {
                        continue;
                    }
                    $key = strtolower($namespace . '\\' . $function);
                    if ($type === 'declared') {
                        $declared[$key] = true;
                    } else {
                        $available[$key] = [$namespace, $function];
                    }
                }
            }
        }
    }
    return array_diff_key($available, $declared);
}

function probe_capture(\CurlHandle $handle, string $channel = 'probe'): void {
    static $busy = false;
    if ($busy) {
        return;
    }
    $busy = true;
    try {
        record_curl_url((string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL), $channel);
    } catch (\Throwable $error) {
        // A failed observation must preserve the transfer result.
    } finally {
        $busy = false;
    }
}

// Only a validated PHP namespace identifier is variable. Function bodies are constant.
function install_probe(string $space, string $function): bool {
    if (strlen($space) > 180 || !preg_match('/^[A-Za-z_][A-Za-z_0-9]*(?:\\\\[A-Za-z_][A-Za-z_0-9]*)*$/D', $space)
        || !in_array($function, ['curl_exec', 'curl_multi_info_read', 'curl_multi_add_handle'], true)
        || !function_exists($function) || function_exists($space . '\\' . $function)) {
        return false;
    }
    if ($function === 'curl_multi_add_handle') {
        $body = <<<'ADD'
function curl_multi_add_handle(\CurlMultiHandle $multi_handle, \CurlHandle $handle): int {
    if (\Kueste\Consent\background_mode() === 'guard') {
        return \Kueste\Consent\monitored_curl_multi_add_handle($multi_handle, $handle);
    }
    $ids = \Kueste\Consent\automatic_names()[strtolower(__NAMESPACE__)] ?? [];
    if ($ids && \Kueste\Consent\refused_handle($handle, $ids)) return CURLM_BAD_EASY_HANDLE;
    return \curl_multi_add_handle($multi_handle, $handle);
}
ADD;
    } else {
        $body = $function === 'curl_exec' ? <<<'SINGLE'
function curl_exec(\CurlHandle $handle): string|bool {
    try {
        if (\Kueste\Consent\background_mode() === 'guard') {
            return \Kueste\Consent\monitored_curl_exec($handle);
        }
        $ids = \Kueste\Consent\automatic_names()[strtolower(__NAMESPACE__)] ?? [];
        if ($ids) return \Kueste\Consent\selective_transfer($handle, $ids);
        return \curl_exec($handle);
    } finally {
        \Kueste\Consent\probe_capture($handle);
    }
}
SINGLE
    : <<<'MULTI'
function curl_multi_info_read(\CurlMultiHandle $multi_handle, ?int &$queued_messages = null): array|false {
    $result = \curl_multi_info_read($multi_handle, $queued_messages);
    if (isset($result['handle'])) {
        \Kueste\Consent\probe_capture($result['handle']);
    }
    return $result;
}
MULTI;
    }
    try {
        eval('namespace ' . $space . '; ' . $body);
        return true;
    } catch (\Throwable $error) {
        return false;
    }
}

function active_probe(): array {
    $session = get_option('kvc_probe_session', []);
    if ($session && $session['until'] <= time()) {
        delete_option('kvc_probe_session');
        return [];
    }
    if (!$session || $session['user'] !== get_current_user_id()
        || !current_user_can('manage_options') || !hash_equals($session['session'], wp_hash(wp_get_session_token()))) {
        return [];
    }
    return $session;
}

// Install selective wrappers before plugins run their plugins_loaded callbacks.
add_action('plugins_loaded', static function (): void {
    $names = automatic_names();
    if (!$names || !function_exists('curl_getinfo')) return;
    $eligible = array_filter(probe_candidates(),static fn($c)=>$c[1] !== 'curl_multi_info_read' && isset($names[strtolower($c[0])]));
    foreach (array_slice($eligible,0,40) as $candidate) {
        if (install_probe(...$candidate)) $GLOBALS['kvc_installed_names'][strtolower($candidate[0])] = true;
    }
}, PHP_INT_MIN);

add_action('init', static function (): void {
    $session = active_probe();
    $mode = background_mode();
    if ((!$session && $mode === 'off') || !function_exists('curl_getinfo')) {
        return;
    }
    $key = $session['key'] ?? 'handles';
    if (defined('KVC_DISABLE_PROBES') && KVC_DISABLE_PROBES) {
        $key = 'handles';
        $mode = 'handles';
    }
    $names = automatic_names();
    $general = $mode === 'guard' || ($mode === 'all' && !curl_observer());
    $auto = $general || $names;
    if ($auto || $key !== 'handles') {
        $candidates = probe_candidates();
        if ($key !== 'handles') {
            if (!isset($candidates[$key]) || !install_probe(...$candidates[$key])) {
                add_action('kvc_probe_status', static function (): void {
                    echo '<p>Die gewählte Funktion ist nicht verfügbar oder bereits belegt.</p>';
                });
            }
            unset($candidates[$key]);
        }
        if ($auto) {
            $installed = count($GLOBALS['kvc_installed_names'] ?? []);
            $candidates = array_filter($candidates, static fn($c) => $c[1] !== 'curl_multi_add_handle' || $mode === 'guard' || isset($names[strtolower($c[0])]));
            if (!$general) {
                $candidates = array_filter($candidates, static fn($c) => $c[1] !== 'curl_multi_info_read' && isset($names[strtolower($c[0])]));
            }
            if ($mode === 'guard') {
                $candidates = array_filter($candidates, static fn($c) => $c[1] !== 'curl_multi_info_read'
                    && strcasecmp($c[0], __NAMESPACE__) !== 0);
            }
            foreach (array_slice($candidates, 0, 40) as $candidate) {
                if (install_probe(...$candidate)) {
                    ++$installed;
                    if ($candidate[1] !== 'curl_multi_info_read') $GLOBALS['kvc_installed_names'][strtolower($candidate[0])] = true;
                }
            }
            add_filter('kvc_installed_probes', static fn() => $installed);
        }
    }
    // A surviving global handle can expose an HTTP response even for fully qualified calls.
    add_action('shutdown', static function (): void {
        foreach ($GLOBALS as $handle) {
            if ($handle instanceof \CurlHandle && curl_getinfo($handle, CURLINFO_RESPONSE_CODE) > 0) {
                probe_capture($handle, 'retained');
            }
        }
    }, 1);
}, -999);

add_action('admin_post_kvc_probe', static function (): void {
    check_admin_referer('kvc_probe');
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Zugriff verweigert.', '', ['response' => 403]);
    }
    $key = wp_unslash($_POST['key'] ?? '');
    if ($key === 'stop') {
        delete_option('kvc_probe_session');
    } elseif (is_string($key) && ($key === 'handles' || isset(probe_candidates()[$key]))) {
        update_option('kvc_probe_session', [
            'key' => $key, 'until' => time() + 600, 'user' => get_current_user_id(),
            'session' => wp_hash(wp_get_session_token()),
        ], false);
    }
    wp_safe_redirect(admin_url('options-general.php?page=kuesten-consent#kvc-probe'));
    exit;
});

function render_curl_test(): void {
    $session = active_probe();
    ?>
    <form id="kvc-probe" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
        <?php wp_nonce_field('kvc_probe'); ?>
        <input type="hidden" name="action" value="kvc_probe">
        <h3>Direkte Aufrufe testen</h3>
        <p>Der Test prüft zehn Minuten lang in deiner Admin-Sitzung ab WordPress init noch vorhandene globale cURL-Handles mit HTTP-Antwort. Wähle zusätzlich eine erkannte Funktion, um passende direkte Aufrufe zur Laufzeit zu messen. Löse danach die Plugin-Funktion aus und öffne den Healthcheck erneut.</p>
        <p>Nur Aufrufe ohne führenden Backslash und ohne Funktionsimport lassen sich im Namespace umleiten. Spät geladene gleichnamige Funktionen können Konflikte verursachen. Zuerst auf einer Testseite verwenden.</p>
        <?php if ($session) : ?>
            <p>Aktiv bis <?php echo esc_html(wp_date('H:i:s', $session['until'])); ?> ·
            <?php echo esc_html($session['key'] === 'handles' ? 'Globale Handles' : $session['key']); ?></p>
            <?php do_action('kvc_probe_status'); ?>
            <button class="button" name="key" value="stop">Test beenden</button>
        <?php else : ?>
            <select name="key" aria-label="cURL-Test">
                <option value="handles">Nur globale Handles</option>
                <?php foreach (probe_candidates() as $key => [$space, $function]) : ?>
                    <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($space . '\\' . $function); ?></option>
                <?php endforeach; ?>
            </select>
            <button class="button">10-Minuten-Test starten</button>
        <?php endif; ?>
        <p>Bisher erfasste Ziele aus Automatik und Einzeltests</p>
        <?php foreach (['probe' => 'Namespace-Aufrufe', 'retained' => 'Globale Handles mit Antwort'] as $channel => $label) : ?>
            <p><?php echo esc_html($label . ' · ' . (implode(', ', array_keys(get_option('kvc_' . $channel, []))) ?: 'Noch keine Ziele erfasst')); ?></p>
        <?php endforeach; ?>
    </form>
    <?php
}

function render_replay(): void {
    $documents = get_option('kvc_frame_html', [])['documents'] ?? [];
    $report = get_option('kvc_replay_report', []);
    ?>
    <h3>Isolierter Browser-Test</h3>
    <p>Der Test führt eine öffentliche Frame-Kopie acht Sekunden in einer Sandbox aus. Dabei können externe Anbieter deine IP-Adresse erhalten und Ressourcen laden. Nur für vertrauenswürdige Einbettungen starten. Benötigt einen Browser mit Unterstützung für credentialless-Frames.</p>
    <p>Die Testkopie hat keine angemeldete Sitzung. Ursprung, fehlende Parameter, gesperrte Ressourcen und ausbleibende Interaktionen können das Ergebnis verändern. Erfasst werden Ressourcenanfragen, auch fehlgeschlagene.</p>
    <?php if ($documents) : ?>
        <div id="kvc-replay" data-nonce="<?php echo esc_attr(wp_create_nonce('kvc_replay')); ?>">
            <select aria-label="Frame auswählen">
                <?php foreach ($documents as $key => [$post, $index, $source]) : ?>
                    <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($source . ' · Beitrag ' . $post . ' · Einbettung ' . ($index + 1)); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="button">Browser-Test starten</button>
            <output role="status"></output>
        </div>
    <?php else : ?>
        <p>Bitte zuerst die Inhaltsanalyse mit einer unterstützten öffentlichen Einbettung ausführen.</p>
    <?php endif;
    if ($report) {
        echo '<p>' . esc_html(wp_date('d.m.Y H:i', $report['time']) . ' · ' . $report['source'] . ' → ' .
            (implode(', ', $report['hosts']) ?: 'Keine Ressourcen gemeldet') . ($report['limited'] ? ' · Limit erreicht' : '')) . '</p>';
    }
}

add_action('wp_ajax_kvc_replay', static function (): void {
    check_ajax_referer('kvc_replay');
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_send_json_error(null, 403);
    }
    $key = $_POST['key'] ?? '';
    $documents = get_option('kvc_frame_html', [])['documents'] ?? [];
    $token = $_POST['token'] ?? '';
    if (!is_string($token)) {
        wp_send_json_error(null, 400);
    }
    if (isset($_POST['next'])) {
        if (!replay_allowed() || isset($_POST['hosts']) || isset($_POST['failed'])) {
            wp_send_json_error(null, 403);
        }
        $lease = claim_replay($documents);
        if (!$lease) {
            wp_send_json_success(null);
        }
        $key = $lease['key'];
        $token = $lease['token'];
    }
    if (!is_string($key) || !isset($documents[$key])) {
        wp_send_json_error(null, 400);
    }
    [$post, $index, $source] = $documents[$key];
    if (!current_user_can('read_post', $post) || !in_array($source, frame_domains(), true)) {
        wp_send_json_error(null, 403);
    }
    if ($token !== '') {
        $lease = get_option('kvc_replay_lease', []);
        if (!replay_allowed() || !$lease || $lease['until'] <= time() ||
            $lease['key'] !== $key || !hash_equals($lease['token'], $token)) {
            wp_send_json_error(null, 409);
        }
    }
    if (isset($_POST['failed'])) {
        complete_replay($key, $token, false);
        wp_send_json_success();
    }
    if (!isset($_POST['hosts'])) {
        $document = read_embed($key, $post, $index);
        if (!$document || strlen($document[1]) >= 524288 || !preg_match('//u', $document[1])) {
            complete_replay($key, $token, false);
            wp_send_json_error(null, 422);
        }
        wp_send_json_success(['key' => $key, 'token' => $token, 'url' => $document[0], 'html' => $document[1]]);
    }
    $raw = wp_unslash($_POST['hosts']);
    $hosts = is_string($raw) && strlen($raw) <= 27000 ? json_decode($raw, true) : null;
    if (!is_array($hosts) || !array_is_list($hosts) || count($hosts) > 100) {
        wp_send_json_error(null, 400);
    }
    $targets = [];
    foreach ($hosts as $host) {
        if (!is_string($host) || !preg_match('/^[a-z0-9][a-z0-9.-]{0,252}$/D', $host)) {
            wp_send_json_error(null, 400);
        }
        $unknown = [];
        $targets[$host] = array_key_first(match_url('https://' . $host . '/', $unknown)) ?? '';
    }
    update_option('kvc_replay_report', [
        'source' => $source, 'time' => time(), 'hosts' => array_keys($targets), 'limited' => count($hosts) >= 100,
    ], false);
    record_channel('replay', $targets);
    complete_replay($key, $token, true);
    wp_send_json_success();
});
