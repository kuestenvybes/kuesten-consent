<?php
/**
 * Plugin Name: Küsten Consent – Startschutz
 * Description: Filtert ausschließlich den Start ausdrücklich zugeordneter optionaler Plugins. Verwaltung über Küsten Consent.
 */
defined('ABSPATH') || exit;

// This file is copied verbatim to mu-plugins only on explicit administrator opt-in.
// Never filter settings screens, updates, or any persistent active_plugins writes.
if (is_multisite() || defined('KVC_DISABLE_GATE') && KVC_DISABLE_GATE) return;
add_filter('option_active_plugins', static function ($active) {
    if (!is_array($active) || did_action('plugins_loaded') || !did_action('muplugins_loaded')) return $active;
    $owner = 'kuesten-consent/kuesten-consent.php';
    if (!in_array($owner, $active, true) || !is_readable(WP_PLUGIN_DIR . '/' . $owner)) return $active;
    $loading = false;
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8) as $frame) {
        if ($frame['function'] === 'wp_get_active_and_valid_plugins') {
            $loading = true;
            break;
        }
    }
    if (!$loading || wp_installing() || wp_is_recovery_mode()) return $active;
    static $busy = false;
    if ($busy) return $active;
    $busy = true;
    try {
        $map = get_option('kvc_plugin_gate', []);
        if (!$map || !is_array($map)) return $active;
        // Only the active, fixed plugin entry point. WordPress uses include_once afterwards.
        wp_register_plugin_realpath(WP_PLUGIN_DIR . '/' . $owner);
        require_once WP_PLUGIN_DIR . '/kuesten-consent/kuesten-consent.php';
        if (!function_exists('Kueste\Consent\gate_plugins')) return $active;
        return \Kueste\Consent\gate_plugins($active, $map);
    } finally {
        $busy = false;
    }
}, PHP_INT_MAX);
