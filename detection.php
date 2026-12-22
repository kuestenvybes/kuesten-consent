<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function recent_host_activity(): array {
    $entries = [];
    foreach (get_option('kvc_host_activity', []) as $host => $sources) {
        $recent = array_filter($sources, static fn($time) => $time > time() - 30 * DAY_IN_SECONDS);
        if ($recent) $entries[$host] = $recent;
    }
    return $entries;
}

function record_host_activity(string $type, array $hosts): void {
    if (!$hosts || !empty($GLOBALS['kvc_auditing_embed'])) return;
    $entries = recent_host_activity();
    $updates = [];
    foreach ($hosts as $host) {
        if (($entries[$host][$type] ?? 0) <= time() - HOUR_IN_SECONDS) {
            $updates[$host] = [$type => time()] + ($entries[$host] ?? []);
        }
    }
    if ($updates) update_option('kvc_host_activity', array_slice($updates + $entries, 0, 200, true), false);
}

function record_channel(string $channel, array $signals): void {
    if ($channel === 'browser' && !current_user_can('manage_options')) {
        record_host_activity('browser', array_keys($signals));
    } elseif (in_array($channel, ['server', 'curl', 'probe', 'wp_curl', 'wp_curl_attempt', 'retained'], true)) {
        record_host_activity('server', array_keys($signals));
    }
    $key = 'kvc_' . $channel;
    $old = get_option($key, []);
    $new = array_slice($signals + $old, 0, 100, true);
    if ($new != $old) {
        update_option($key, $new, false);
    }
}

// Block unambiguous endpoints and optional trackers, keeping transactional APIs available.
function denied_server_service(string $url): ?string {
    $host = strtolower(rtrim((string) wp_parse_url($url, PHP_URL_HOST), '.'));
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    if ($host === 'graph.instagram.com' && preg_match('~^/(?:v[\d.]+/)?(?:me|\d+)(?:/|$)~',$path) && !wp_doing_cron() && !(is_admin() && !wp_doing_ajax()) && !allowed('instagram-api')) return 'instagram-api';
    $id = measurement_service($host, $path, (string) wp_parse_url($url, PHP_URL_QUERY));
    if ($id && !allowed($id)) return $id;
    $unknown = [];
    foreach (match_url($url, $unknown) as $candidate => $_) {
        $service = services()[$candidate];
        if (allowed($candidate)) continue;
        if (isset(local_profiles()[$candidate]) || !isset(catalog()[$candidate]) || $service['category'] === 'Statistik' ||
            in_array($candidate, ['google-tag-manager','google-ads','meta-pixel','tiktok-pixel','youtube','vimeo','google-fonts'], true)) return $candidate;
    }
    return null;
}

function server_request($response, $arguments, $url) {
    if ($response !== false || ($GLOBALS['kvc_auditing_embed'] ?? null) === $url || ($GLOBALS['kvc_auditing_provider'] ?? null) === $url) {
        return $response;
    }
    if (!did_action('plugins_loaded')) return $response;
    $host = strtolower(rtrim((string) wp_parse_url($url, PHP_URL_HOST), '.'));
    if (!preg_match('/^[a-z0-9.-]{1,253}$/D', $host) && !local_receiver($url)) return $response;
    $refused = denied_server_service($url);
    if ($refused) record_blocks(['http|' . $refused]);
    if (did_action('init') && !local_receiver($url)) {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $id = $refused ?? measurement_service($host, $path, (string) wp_parse_url($url, PHP_URL_QUERY));
        if (!$id) {
            $unknown = [];
            foreach (match_url($url, $unknown) as $candidate => $_) {
                if (!isset(catalog()[$candidate]) && !services()[$candidate]['essential']) {
                    $id = $candidate;
                    break;
                }
            }
        }
        if ($id || $host !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            if (!$id && measurement_candidate($path)) record_channel('candidates', [$host => '']);
            record_channel('server', [$host => $id ?: '']);
            if ($id) record_findings([$id => true], [], [], [], 'server');
        }
    }
    return $refused ? new \WP_Error('kvc_no_consent', 'Für diesen Dienst fehlt die Einwilligung.') : $response;
}
// The Requests transport follows redirects internally, without another pre_http_request.
add_action('requests-requests.before_redirect', static function ($location): void {
    if (!did_action('plugins_loaded') || !is_string($location)) return;
    if ($id = denied_server_service($location)) {
        record_blocks(['http|' . $id]);
        throw new \WpOrg\Requests\Exception('Weiterleitung ohne Einwilligung gesperrt.', 'kvc_no_consent');
    }
}, PHP_INT_MAX);
add_filter('pre_http_request', __NAMESPACE__ . '\\server_request', 1, 3);

function runtime_script(): void {
    $rules = [];
    $prefixes = [];
    $measure = [];
    foreach (measurement_profiles() as $id => $patterns) {
        foreach ($patterns as $pattern) {
            if (str_ends_with($pattern, '*')) $prefixes[] = substr($pattern, 0, -1);
            if (allowed($id) && measurement_owner($pattern) === $id) $measure[] = $pattern;
        }
    }
    foreach (services() as $id => $service) {
        foreach ($service['cookies'] as $pattern) {
            if (str_ends_with($pattern, '*')) $prefixes[] = substr($pattern, 0, -1);
        }
        $rules[$id] = [
            'hosts' => $service['hosts'], 'essential' => $service['essential'],
            'allowed' => allowed($id), 'cookies' => $service['cookies'],
        ];
        if (!$service['essential'] && $rules[$id]['allowed'] && $service['hosts']) {
            $rules[$id]['frameNames'] = frame_report_names($id, $service);
        }
    }
    echo wp_get_script_tag([
        'id' => 'kvc-runtime', 'data-no-optimize' => '1', 'data-cfasync' => 'false',
        'src' => plugins_url('assets/runtime.js', __FILE__) . '?ver=' . VERSION,
        'data-config' => wp_json_encode([
            'protected' => array_values(array_map('constant', array_filter(['AUTH_COOKIE','SECURE_AUTH_COOKIE','LOGGED_IN_COOKIE','TEST_COOKIE','PASS_COOKIE'], 'defined'))),
            'actions'=>local_actions(), 'paths'=>local_paths(),
            'measure' => $measure, 'cookiePrefixes' => array_values(array_unique($prefixes)), 'rules' => $rules, 'endpoint' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('kvc_runtime'),
            'frameAudit' => current_user_can('manage_options') ? wp_create_nonce('kvc_local_frames') : null,
        ]),
    ]);
}
add_action('wp_head', __NAMESPACE__ . '\\runtime_script', PHP_INT_MIN);

function runtime_report(): void {
    ajax_guard('kvc_runtime');
    $raw = wp_unslash($_POST['report'] ?? '');
    if (!is_string($raw) || strlen($raw) > 16000) {
        wp_send_json_error(null, 400);
    }
    $report = json_decode($raw, true);
    if (!is_array($report) || count($report) > 40) {
        wp_send_json_error(null, 400);
    }
    $frameTimes = wp_unslash($_POST['frameTimes'] ?? '');
    if (is_string($frameTimes) && $frameTimes !== '' && strlen($frameTimes) <= 10000) {
        $items = json_decode($frameTimes, true, 4);
        if (is_array($items) && array_is_list($items)) store_frame_browser($items);
    }
    $metadata = wp_unslash($_POST['lifetimes'] ?? '');
    if (is_string($metadata) && strlen($metadata) <= 8000) {
        $batch = json_decode($metadata, true, 4);
        if (is_array($batch)) save_lifetimes($batch, 'browser');
    }
    $blocks = wp_unslash($_POST['blocks'] ?? '');
    if (is_string($blocks) && strlen($blocks) <= 4000) {
        $items = json_decode($blocks, true, 3);
        if (is_array($items)) record_blocks(array_filter(array_slice($items, 0, 40), static fn($key) =>
            is_string($key) && preg_match('/^(cookie|request|policy|worker)\|/', $key)));
    }
    $frames = [];
    $candidates = [];
    $signals = [];
    $seen = [];
    foreach ($report as $item) {
        if (!is_array($item) || !is_string($item['host'] ?? null) || !is_string($item['id'] ?? null)) {
            continue;
        }
        $host = $item['host'];
        $id = $item['id'];
        if (!preg_match('/^(?=.{1,253}$)(?:[a-z0-9-]+\.)+[a-z]{2,63}$/D', $host)) {
            continue;
        }
        if (($item['kind'] ?? '') === 'frame') {
            $frames[$host] = '';
        }
        if (($item['kind'] ?? '') === 'candidate') {
            $candidates[$host] = '';
        }
        if (in_array($item['kind'] ?? '', ['local-path','local-ajax'],true) && $host === wp_parse_url(home_url(), PHP_URL_HOST)) {
            $hints = get_option('kvc_local_hints',[]);
            if (($hints[$item['kind']] ?? 0) < time()-HOUR_IN_SECONDS) {
                $hints[$item['kind']] = time();
                update_option('kvc_local_hints',$hints,false);
            }
            continue;
        }
        if (($item['kind'] ?? '') === 'local' && $host === wp_parse_url(home_url(), PHP_URL_HOST) && isset(local_profiles()[$id])) {
            $seen[$id] = true;
            continue;
        }
        if (($item['kind'] ?? '') === 'measurement' && in_array($id, ['google-analytics', 'matomo', 'meta-pixel', 'tiktok-pixel'], true)) {
            $seen[$id] = true;
            $signals[$host] = $id;
        } elseif ($id !== '') {
            foreach (services()[$id]['hosts'] ?? [] as $rule) {
                if (str_contains($rule, '/') && ($item['rule'] ?? null) !== $rule) continue;
                if (host_matches($host, explode('/', $rule)[0])) {
                    if ($id === JETPACK_STATS) {
                        $kind = $item['kind'] ?? '';
                        if (!(($host === 'stats.wp.com' && $kind === 'stats-script') ||
                            ($host === 'pixel.wp.com' && $kind === 'stats-view'))) continue;
                        $seen[$id] = STATS_PROOF;
                    } else {
                        $seen[$id] = true;
                    }
                    $signals[$host] = $id;
                    break;
                }
            }
        } elseif (!isset($signals[$host])) {
            $signals[$host] = '';
        }
    }
    if ($frames) {
        record_channel('frames', array_replace($frames, array_intersect_key($signals, $frames)));
    }
    if ($candidates) {
        record_channel('candidates', $candidates);
    }
    if ($signals) {
        record_channel('browser', $signals);
    }
    if (isset($seen['gravatar-images']) && gravatar_source('browser') === null) unset($seen['gravatar-images']);
    if ($seen) {
        record_findings(current_user_can('manage_options') ? [] : $seen, [], [], [], 'browser');
    }
    wp_send_json_success(array_keys($seen));
}
add_action('wp_ajax_kvc_runtime', __NAMESPACE__ . '\\runtime_report');
add_action('wp_ajax_nopriv_kvc_runtime', __NAMESPACE__ . '\\runtime_report');
