<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
require_once __DIR__ . '/gate.php';
\Kueste\Consent\gate_remove();
require_once __DIR__.'/start-rules.php';
\Kueste\Consent\launch_remove();
foreach (['kvc_launch_extra','kvc_launch_known','kvc_launch_off'] as $name) delete_option($name);

$cleanup = static function (): void {
    wp_clear_scheduled_hook('kvc_cloud_tick');
    wp_clear_scheduled_hook('kvc_public_check');
    wp_clear_scheduled_hook('kvc_daily');
    wp_clear_scheduled_hook('kvc_continue');
    delete_option('kvc_cloud');
    delete_option('kvc_release_status');
    if (!get_option('kvc_erase')) {
        return;
    }
    global $wpdb;
    $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'kvc_receipts');
    foreach (['service_states','click_check','local_hints','local_check','guard_plan', 'guard_preferences', 'plugin_gate', 'blocks', 'player_reference', 'frame_browser', 'recipients', 'provider_ttls', 'site_durations', 'lifetimes', 'public_check', 'host_activity', 'script_hints', 'cloud_state', 'cloud_usage', 'cloud_hosts', 'cloud_pairs', 'curl_mode', 'replay_users', 'replay_runs', 'replay_lease', 'probe', 'retained', 'replay', 'probe_session', 'replay_report', 'icon', 'frame_html', 'frame_domains', 'frame_resources', 'wp_curl_attempt', 'wp_curl', 'local_frames', 'nested', 'frame_scan', 'retention', 'frames', 'candidates', 'network', 'curl', 'sources', 'browser', 'server', 'schema', 'settings', 'inventory', 'history', 'job', 'lock', 'error', 'erase'] as $key) {
        delete_option('kvc_' . $key);
    }
};

if (is_multisite()) {
    $offset = 0;
    do {
        $sites = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $offset]);
        foreach ($sites as $site) {
            switch_to_blog($site);
            $cleanup();
            restore_current_blog();
        }
        $offset += count($sites);
    } while (count($sites) === 100);
} else {
    $cleanup();
}
