<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function schedule_analysis(): void {
    if (!wp_next_scheduled('kvc_daily')) {
        wp_schedule_event(time() + 60, 'daily', 'kvc_daily');
    }
}

function stop_analysis(): void {
    wp_clear_scheduled_hook('kvc_cloud_tick');
    wp_clear_scheduled_hook('kvc_public_check');
    wp_clear_scheduled_hook('kvc_daily');
    wp_clear_scheduled_hook('kvc_continue');
    delete_option('kvc_job');
    delete_option('kvc_lock');
    delete_option('kvc_probe_session');
    delete_option('kvc_replay_lease');
}

add_action('init', __NAMESPACE__ . '\\schedule_analysis');
add_action('kvc_daily', __NAMESPACE__ . '\\scan_batch');
add_action('kvc_continue', __NAMESPACE__ . '\\scan_batch');

// Private avatars may still need a choice on the current page. They do
// not establish that anonymous visitors encounter the same integration.
function gravatar_source(string $origin): ?string {
    if ($origin === 'public') return 'public';
    if (!in_array($origin, ['frontend','browser'], true) || is_user_logged_in()) return null;
    if ($origin === 'browser') return 'browser';
    if (is_preview() || is_customize_preview()) return null;
    return is_author() ? 'avatar-author' : 'frontend';
}

// Record service identifiers and the kind of observation, never URLs or cookie values.
function record_findings(array $seen, array $hosts, array $cookies = [], array $storage = [], string $origin = 'frontend'): array {
    $old = inventory();
    $evidence = $old['evidence'] ?? [];
    $now = time();
    foreach (array_intersect_key($seen, services()) as $id => $proof) {
        $source = $origin;
        if ($id === 'gravatar-images') {
            $source = gravatar_source($origin);
            if ($source === null) continue;
        }
        if ($id === JETPACK_STATS) {
            if ($proof !== STATS_PROOF || !in_array($origin,['frontend','public','browser'],true)) continue;
            $source = 'stats-' . $origin;
        }
        if (($evidence[$id][$source] ?? 0) <= $now - HOUR_IN_SECONDS) {
            $evidence[$id][$source] = $now;
        }
    }
    $updated = ['format' => 3, 'evidence' => $evidence, 'services' => array_fill_keys(array_keys($evidence), true)];
    foreach (['hosts' => $hosts, 'cookies' => $cookies, 'storage' => $storage] as $key => $values) {
        $updated[$key] = array_slice(($old[$key] ?? []) + $values, 0, 100, true);
    }
    if ($updated !== $old) {
        update_option('kvc_inventory', $updated, false);
    }
    return $updated['services'];
}

// Store only names of literal writes. Never retain cookie values, script bodies or request URLs.
function inspect_script(string $text, array &$cookies, array &$storage): array {
    $matched = [];
    preg_match_all('~\bdocument\s*\.\s*cookie\s*=\s*["\x27]\s*([a-z0-9_.-]{1,80})=~i', $text, $writes);
    foreach ($writes[1] as $name) {
        if (protected_cookie($name)) {
            continue;
        }
        $id = cookie_service($name, services());
        $cookies[$name] = $id ?? '';
        if ($id !== null) {
            $matched[$id] = true;
        }
    }
    foreach (['localStorage', 'sessionStorage', 'indexedDB', 'document.cookie'] as $api) {
        if (str_contains($text, $api)) {
            $storage[$api] = true;
        }
    }
    return $matched;
}

function scan_batch(): array {
    global $wpdb;
    $lock = get_option('kvc_lock');
    if ($lock && (int) $lock < time() - 300) {
        delete_option('kvc_lock');
    }
    if (!add_option('kvc_lock', time(), '', false)) {
        return ['busy' => true];
    }
    try {
        $job = get_option('kvc_job', ['cursor' => 0, 'count' => 0, 'services' => [], 'started' => time()]);
        $types = array_values(get_post_types(['public' => true]));
        $types = array_diff($types, ['attachment']);
        $slots = implode(',', array_fill(0, count($types), '%s'));
        $posts = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status='publish'
             AND post_password='' AND post_type IN ($slots) AND ID > %d ORDER BY ID LIMIT 11",
            ...array_merge($types, [$job['cursor']])
        ));
        if ($wpdb->last_error || !is_array($posts)) {
            update_option('kvc_error', time(), false);
            return ['error' => true];
        }
        $more = count($posts) > 10;
        foreach (array_slice($posts, 0, 10) as $post) {
            $content = $post->post_content;
            collect_measurements($content, (int) $post->ID, $job);
            collect_frames($content, (int) $post->ID, $job);
            [, $seen, $hosts, $cookies, $storage] = filter_html($content);
            // Gutenberg's embed blocks can contain a plain URL rather than an iframe.
            preg_match_all('~^\s*(https?://[^\s<>]+)\s*$~mi', $content, $embeds);
            foreach ($embeds[1] as $url) {
                $seen += match_url($url, $hosts);
            }
            // Stored blocks and links do not prove that the public page emits these resources.
            record_findings([], $hosts, $cookies, $storage);
            $job['services'] += $seen;
            $job['cursor'] = (int) $post->ID;
            ++$job['count'];
        }
        delete_option('kvc_error');
        if (!$more && empty($job['curl_done'])) {
            $more = scan_curl_batch($job);
            $job['curl_done'] = !$more;
        }
        if (!$more) {
            $more = probe_batch($job) || scan_frame_batch($job);
        }
        if ($more) {
            update_option('kvc_job', $job, false);
            if (!wp_next_scheduled('kvc_continue')) {
                wp_schedule_single_event(time() + 15, 'kvc_continue');
            }
        } else {
            $job['finished'] = time();
            $history = get_option('kvc_history', []);
            array_unshift($history, $job);
            update_option('kvc_history', array_slice($history, 0, 30), false);
            delete_option('kvc_job');
            wp_clear_scheduled_hook('kvc_continue');
        }
        return ['more' => $more, 'count' => $job['count']];
    } finally {
        delete_option('kvc_lock');
    }
}

add_action('wp_ajax_kvc_scan', static function (): void {
    check_ajax_referer('kvc_scan');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(null, 403);
    }
    wp_send_json_success(scan_batch());
});

add_action('admin_post_kvc_export', static function (): void {
    check_admin_referer('kvc_export');
    if (!current_user_can('manage_options')) {
        wp_die('Zugriff verweigert.', '', ['response' => 403]);
    }
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="kuesten-consent-' . gmdate('Y-m-d') . '.json"');
    echo wp_json_encode([
        'version' => VERSION, 'generated' => gmdate('c'), 'policy' => policy_version(),
        'cloud_pairs' => get_option('kvc_cloud_pairs', []),
        'cloud_state' => get_option('kvc_cloud_state', []),
        'replay_runs' => get_option('kvc_replay_runs', []),
        'replay' => get_option('kvc_replay_report', []),
        'frame_browser' => frame_browser_rows(),
        'blocks' => recent_blocks(),
        'player_reference' => player_reference(),
        'frame_html' => get_option('kvc_frame_html', []),
        'local_frames' => get_option('kvc_local_frames', []),
        'frame_scan' => get_option('kvc_frame_scan', []),
        'sources' => get_option('kvc_sources', []),
        'channels' => array_map(static fn($channel) => get_option('kvc_' . $channel, []), array_combine(array_keys(channels()), array_keys(channels()))),
        'browser' => get_option('kvc_browser', []), 'server' => get_option('kvc_server', []),
        'public_check' => get_option('kvc_public_check', []),
        'host_activity' => recent_host_activity(), 'lifetimes' => recent_lifetimes(), 'provider_ttls' => provider_results(),
        'inventory' => inventory(), 'history' => get_option('kvc_history', []),
        'active' => active_services(inventory()['services'] ?? []),
        'checks' => checks(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
});

// Check the actual anonymous output of the homepage and two rotating public pages.
// Never forward credentials, submit forms, execute JS or follow redirects.
function check_public_pages(): void {
    global $wpdb;
    $last = get_option('kvc_public_check', []);
    $cursor = (int) ($last['cursor'] ?? 0);
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_status='publish' AND post_password=''
         AND post_type IN ('page','post','product') AND ID > %d ORDER BY ID LIMIT 3", $cursor
    ));
    $urls = [home_url('/')];
    $state = ['time' => time(), 'ok' => 0, 'failed' => 0, 'cursor' => count($ids) > 2 ? (int) $ids[1] : 0];
    foreach (array_slice($ids, 0, 2) as $id) {
        if (is_post_publicly_viewable((int) $id)) {
            $urls[] = get_permalink($id);
        }
    }
    $home = wp_parse_url(home_url('/'));
    foreach (array_unique(array_filter($urls)) as $url) {
        $parts = wp_parse_url($url);
        if (!$parts || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) ||
            ($parts['scheme'] ?? '') !== $home['scheme'] || ($parts['host'] ?? '') !== $home['host'] ||
            ($parts['port'] ?? null) !== ($home['port'] ?? null)) continue;
        $response = wp_safe_remote_get($url, [
            'timeout' => 4, 'redirection' => 0, 'cookies' => [], 'limit_response_size' => 1048576,
            'user-agent' => 'KuesteConsent/' . VERSION,
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200 ||
            stripos(wp_remote_retrieve_header($response, 'content-type'), 'text/html') !== 0) {
            ++$state['failed'];
            continue;
        }
        [, , $hosts, $cookies, $storage, $confirmed] = filter_html(wp_remote_retrieve_body($response));
        record_findings($confirmed, $hosts, $cookies, $storage, 'public');
        ++$state['ok'];
    }
    update_option('kvc_public_check', $state, false);
}

add_action('kvc_daily', static function (): void {
    if (!wp_next_scheduled('kvc_public_check')) {
        wp_schedule_single_event(time() + 120, 'kvc_public_check');
    }
});
add_action('kvc_public_check', __NAMESPACE__ . '\\check_public_pages');
