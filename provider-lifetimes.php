<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// Observation only. Never turn a provider cookie into a site-wide blocking rule.
// A generic client_id is meaningful only on the provider's own response.
function measurement_profiles(): array {
    return [
        'kvc-microsoft-uet' => ['_uetvid', '_uetsid'],
        'kvc-pinterest-tag' => ['_pin_unauth', '_pinterest_ct_ua'],
        'kvc-x-ads' => ['_twclid'],
        'kvc-criteo' => ['cto_bundle', 'cto_bidid'],
        'kvc-awin' => ['_aw_m_*', '_aw_sn_*', 'aw#'],
        'kvc-the-trade-desk' => ['TDID'],
        'kvc-mailchimp-popup' => ['MCPopupClosed', 'MCPopupSubscribed'],
        'kvc-brevo-tracker' => ['sib_cuid'],
        'kvc-soundcloud' => ['sc_anonymous_id'],
        'kvc-x-posts' => ['personalization_id'],
        'kvc-bandcamp' => ['client_id'],
        'kvc-provenexpert' => ['PE_SESSION'],
        'kvc-userlike' => ['uslk_umm_*', 'uslk_s'],
        'kvc-calendly' => ['_calendly_session'],
    ];
}

function observed_pattern(string $name, array $patterns): ?string {
    foreach ($patterns as $pattern) {
        if ($name === $pattern) return $pattern;
        if ($pattern === 'aw#' && preg_match('/^aw[0-9]{1,14}$/D', $name)) return $pattern;
        if (str_ends_with($pattern, '*') && str_starts_with($name, substr($pattern, 0, -1))) return $pattern;
    }
    return null;
}

function measurement_owner(string $name): ?string {
    if ($name === 'client_id' || protected_cookie($name)) return null;
    foreach (measurement_profiles() as $id => $patterns) {
        if (observed_pattern($name, $patterns) === null) continue;
        foreach (services() as $other => $rule) {
            if ($other !== $id && observed_pattern($name, $rule['cookies']) !== null) return null;
        }
        return $id;
    }
    return null;
}

// Only specific static resources and public embeds may generate an extra request.
// Never replay a pixel, click, conversion, form action, arbitrary path or raw query.
function probe_target(string $raw): ?array {
    if (str_starts_with($raw, '//')) $raw = 'https:' . $raw;
    $parts = wp_parse_url($raw);
    if (($parts['scheme'] ?? '') !== 'https' || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) return null;
    $host = strtolower($parts['host'] ?? '');
    $path = $parts['path'] ?? '/';
    $paths = [
        'bat.bing.com' => '~^/bat\.js$~D',
        's.pinimg.com' => '~^/ct/core\.js$~D',
        'static.ads-twitter.com' => '~^/uwt\.js$~D',
        'static.criteo.net' => '~^/js/ld/ld\.js$~D',
        'www.dwin1.com' => '~^/[0-9]{1,12}\.js$~D',
        'js.adsrvr.org' => '~^/up_loader\.1\.1\.0\.js$~D',
        'chimpstatic.com' => '~^/mcjs-connected/js/users/[a-f0-9]{8,40}/[a-f0-9]{8,40}\.js$~D',
        'cdn.brevo.com' => '~^/js/sdk-loader\.js$~D',
        'w.soundcloud.com' => '~^/player/?$~D',
        'platform.twitter.com' => '~^/widgets\.js$~D',
        'bandcamp.com' => '~^/EmbeddedPlayer/(?:album|track)=[0-9]{1,15}/(?:[a-z]+=[a-zA-Z0-9_-]{1,24}/){0,12}$~D',
        'www.provenexpert.com' => '~^/(?:widget|pe-seal)/[a-zA-Z0-9_-]{1,90}\.js$~D',
        'userlike-cdn-widgets.s3-eu-west-1.amazonaws.com' => '~^/[a-f0-9]{16,80}\.js$~D',
        'calendly.com' => '~^/[a-z0-9_-]{1,64}/[a-z0-9_-]{1,64}/?$~D',
    ];
    if (!isset($paths[$host]) || !preg_match($paths[$host], $path)) return null;
    if ($host === 'calendly.com' && preg_match('~^/(?:api|app|cancel|cancellations|reschedulings|scheduled_events|invitees|oauth|payments|login|logout|auth)/~i', $path)) return null;
    $url = 'https://' . $host . $path;
    if ($host === 'w.soundcloud.com') {
        // A bare player returns 404. Rebuild only a public numeric track/playlist reference.
        if (!preg_match('/(?:^|&)url=([^&]{1,250})(?:&|$)/D', $parts['query'] ?? '', $param)) return null;
        $resource = rawurldecode($param[1]);
        if (!preg_match('~^https://api\.soundcloud\.com/(?:tracks|playlists)/[0-9]{1,16}$~D', $resource)) return null;
        $url = 'https://w.soundcloud.com/player/?url=' . rawurlencode($resource);
    }
    $unknown = [];
    $ids = match_url($url, $unknown);
    if (count($ids) !== 1 || !isset(measurement_profiles()[array_key_first($ids)])) return null;
    return [array_key_first($ids), $url];
}

function measurement_targets(string $html): \Generator {
    $tags = new \WP_HTML_Tag_Processor($html);
    while ($tags->next_tag()) {
        if (!in_array($tags->get_tag(), ['IFRAME', 'SCRIPT'], true)) continue;
        $raw = $tags->get_attribute('src') ?: $tags->get_attribute('data-src');
        if (!is_string($raw)) continue;
        $iframe = $tags->get_tag() === 'IFRAME';
        if ($iframe && ($player = public_player_url($raw)) && frame_url($raw) === null) {
            yield ['player-' . wp_parse_url($player, PHP_URL_HOST), $player, true];
            continue;
        }
        $target = probe_target(trim($raw));
        if ($target) yield [$target[0], $target[1], $iframe];
    }
}

function collect_measurements(string $html, int $post_id, array &$job): void {
    foreach (measurement_targets($html) as [$id, $url]) {
        if (!isset($job['probe_done'][$id])) $job['probes'][$id] ??= [$post_id, hash('sha256', $url)];
    }
}

function provider_seconds(string $id, $response): array {
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return [];
    $headers = wp_remote_retrieve_headers($response);
    // Requests stores repeated header fields separately. Joining them would split Expires dates.
    $lines = is_object($headers) && method_exists($headers, 'getValues')
        ? $headers->getValues('set-cookie') : wp_remote_retrieve_header($response, 'set-cookie');
    $date = wp_remote_retrieve_header($response, 'date');
    $now = is_string($date) && preg_match('/^\w{3}, \d\d \w{3} \d{4} \d\d:\d\d:\d\d GMT$/D', $date)
        ? (strtotime($date) ?: time()) : time();
    $values = [];
    foreach (array_slice((array) $lines, 0, 40) as $line) {
        if (!is_string($line) || strlen($line) > 8192 || !preg_match('/^([a-zA-Z0-9_.-]{1,100})=/', $line, $match)) continue;
        $pattern = observed_pattern($match[1], measurement_profiles()[$id] ?? []);
        if (!$pattern) continue;
        $seconds = header_seconds($line, $now);
        if ($seconds === 0) unset($values[$pattern]);
        elseif ($seconds !== null && $seconds <= 3155760000) $values[$pattern] = $seconds;
    }
    ksort($values);
    return $values;
}

function provider_results(): array {
    return array_filter(get_option('kvc_provider_ttls', []), static fn($row) => $row['time'] > time() - 30 * DAY_IN_SECONDS);
}

function store_provider_result(string $id, $response): void {
    $rows = provider_results();
    $values = provider_seconds($id, $response);
    $status = is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200 ? 'failed' : ($values ? 'found' : 'empty');
    $rows[$id] = ['time' => time(), 'values' => $values, 'status' => $status];
    update_option('kvc_provider_ttls', $rows, false);
}

// At most one network operation per batch. Resolve the URL again from the published post.
function probe_batch(array &$job): bool {
    while (!empty($job['probes'])) {
        $id = array_key_first($job['probes']);
        [$post_id, $hash] = $job['probes'][$id];
        unset($job['probes'][$id]);
        $job['probe_done'][$id] = true;
        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish' || $post->post_password || !is_post_publicly_viewable($post)) continue;
        foreach (measurement_targets($post->post_content) as [$current, $url, $iframe]) {
            if ($id !== $current || !hash_equals($hash, hash('sha256', $url))) continue;
            $host = wp_parse_url($url, PHP_URL_HOST);
            $job['player_results'] ??= [];
            $players = &$job['player_results'];
            if (str_starts_with($id, 'player-')) {
                $document = fetch_frame_document($url, 4);
                if ($document) {
                    $players['players'] = ($players['players'] ?? 0) + 1;
                    frame_cookie_rows($players, $host, 'player', $document[2]);
                    collect_client_result($players, $host, 'player', $document[2], $document[3]);
                    inspect_frame_scripts($url, $document[1], $players, false);
                } else {
                    $players['players_failed'] = ($players['players_failed'] ?? 0) + 1;
                }
                return true;
            }
            $result = provider_results()[$id] ?? [];
            if (($result['time'] ?? 0) > time() - 20 * HOUR_IN_SECONDS) break;
            $GLOBALS['kvc_auditing_provider'] = $url;
            try {
                $args = [
                    'timeout' => 4, 'redirection' => 0, 'cookies' => [], 'limit_response_size' => 8192,
                    'sslverify' => true, 'user-agent' => 'KuesteConsent/' . VERSION,
                ];
                $response = $iframe ? audit_get($url, $args, $client) : audit_get($url, $args);
            } finally {
                unset($GLOBALS['kvc_auditing_provider']);
            }
            if ($iframe && !is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
                $players['players'] = ($players['players'] ?? 0) + 1;
                $headers = frame_cookie_headers($response);
                frame_cookie_rows($players, $host, 'player', $headers);
                collect_client_result($players, $host, 'player', $headers, $client);
                if (stripos((string) wp_remote_retrieve_header($response, 'content-type'), 'text/html') === 0) {
                    inspect_frame_scripts($url, wp_remote_retrieve_body($response), $players, false);
                }
            }
            store_provider_result($id, $response);
            return true;
        }
    }
    unset($job['probes'], $job['probe_done']);
    return false;
}

function apply_provider_durations(array $rules, array $rows, array $custom): array {
    foreach ($rows as $id => $row) {
        $profile = extra_profiles()[$id] ?? null;
        if (!$profile || empty($row['values']) || !isset($rules[$id]) ||
            ($custom[$id]['duration'] ?? $profile['duration']) !== $profile['duration']) continue;
        $parts = [];
        foreach ($row['values'] as $name => $seconds) {
            if (in_array($name, measurement_profiles()[$id] ?? [], true)) {
                $parts[] = $name . ' ' . duration_label($seconds);
            }
        }
        if (!$parts) continue;
        $base = $rules[$id]['duration'];
        if ($base === $profile['duration'] && isset($row['values'][measurement_profiles()[$id][0]])) $base = '';
        $rules[$id]['duration'] = trim('HTTP-Vorgabe beim anonymen Anbieterabruf · ' . implode(', ', $parts) .
            '. Browser können abweichen. ' . $base);
    }
    return $rules;
}

function measurement_summary(array $timings): void {
    $rows = provider_results();
    $browser = [];
    foreach ($timings as $item) {
        if (!in_array($item['source'], ['verified', 'store', 'js'], true)) continue;
        $id = measurement_owner($item['name']);
        if (!$id) continue;
        $source = ['verified' => 'Nach Schreiben gelesen', 'store' => 'Restlaufzeit', 'js' => 'Setzversuch'][$item['source']];
        $browser[$id][] = $item['name'] . ' · ' . $source . ' · ' . duration_label($item['seconds']);
    }
    $active = inventory()['services'] ?? [];
    ?>
    <section class="kvc-panel">
        <h2>Messstatus der 14 Vergleichsprofile</h2>
        <p>Der Browser kann nach Einwilligung sichtbare Cookies direkt nach dem Schreiben prüfen. Browserberichte bleiben unbestätigt. Der anonyme Serverabruf erfasst nur HTTP-Vorgaben für passende öffentliche Einbindungen. Fehlende Messwerte lassen keinen Schluss auf Cookie-Freiheit zu.</p>
        <div class="kvc-review"><table class="widefat striped">
            <thead><tr><th>Dienst</th><th>Anbieterabruf</th><th>Besucherbrowser</th></tr></thead><tbody>
            <?php foreach (measurement_profiles() as $id => $patterns) :
                $result = $rows[$id] ?? null;
                $status = isset($active[$id]) ? 'Kein passender Abruf' : 'Keine aktuelle Einbindung';
                if ($result) {
                    $status = ['empty' => 'Kein passender Set-Cookie-Header', 'failed' => 'Abruf fehlgeschlagen', 'found' => 'HTTP-Vorgabe'][$result['status']];
                    foreach ($result['values'] as $name => $seconds) $status .= ' · ' . $name . ' ' . duration_label($seconds);
                    $status .= ' · ' . wp_date('d.m.Y H:i', $result['time']);
                } ?>
                <tr><td><?php echo esc_html(extra_profiles()[$id]['name']); ?></td>
                <td><?php echo esc_html($status); ?></td>
                <td><?php echo esc_html(implode(' / ', $browser[$id] ?? ['Keine Messung'])); ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
    </section>
    <?php
}

add_action('kvc_daily', static function (): void {
    if (get_option('kvc_provider_ttls')) update_option('kvc_provider_ttls', provider_results(), false);
});
