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

function record_findings(array $seen, array $hosts, array $cookies = [], array $storage = []): array {
    $old = inventory();
    $updated = ['format' => 2];
    foreach (['services' => array_intersect_key($seen, services()), 'hosts' => $hosts, 'cookies' => $cookies, 'storage' => $storage] as $key => $values) {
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
            collect_frames($content, (int) $post->ID, $job);
            [, $seen, $hosts, $cookies, $storage] = filter_html($content);
            // Gutenberg's embed blocks can contain a plain URL rather than an iframe.
            preg_match_all('~^\s*(https?://[^\s<>]+)\s*$~mi', $content, $embeds);
            foreach ($embeds[1] as $url) {
                $seen += match_url($url, $hosts);
            }
            record_findings($seen, $hosts, $cookies, $storage);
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
            $more = scan_frame_batch($job);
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
        'frame_html' => get_option('kvc_frame_html', []),
        'local_frames' => get_option('kvc_local_frames', []),
        'frame_scan' => get_option('kvc_frame_scan', []),
        'sources' => get_option('kvc_sources', []),
        'channels' => array_map(static fn($channel) => get_option('kvc_' . $channel, []), array_combine(array_keys(channels()), array_keys(channels()))),
        'browser' => get_option('kvc_browser', []), 'server' => get_option('kvc_server', []),
        'inventory' => inventory(), 'history' => get_option('kvc_history', []),
        'active' => active_services(inventory()['services'] ?? []),
        'checks' => checks(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
});
