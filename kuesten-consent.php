<?php
/**
 * Plugin Name: Küsten Consent
 * Description: Lokale Diensterkennung, Vorabblockierung und Einwilligungen für WordPress.
 * Version: 1.20.0
 * Requires at least: 6.7
 * Requires PHP: 8.1
 * Update URI: https://github.com/kuestenvybes/kuesten-consent
 * Author: Küstenvybes
 * License: GPL-2.0-or-later
 */

namespace Kueste\Consent;

defined('ABSPATH') || exit;

require_once __DIR__ . '/measurement-rules.php';
require_once __DIR__ . '/provider-lifetimes.php';
require_once __DIR__ . '/retention.php';
require_once __DIR__ . '/profiles.php';
require_once __DIR__ . '/click-guard.php';
require_once __DIR__ . '/direct-guard.php';
require_once __DIR__ . '/first-party.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/lifetimes.php';
require_once __DIR__ . '/directory.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/gate.php';
require_once __DIR__ . '/compatibility.php';
require_once __DIR__ . '/auto-guard.php';
require_once __DIR__ . '/enforcement.php';
require_once __DIR__ . '/html.php';
require_once __DIR__ . '/interface.php';

require_once __DIR__ . '/analysis.php';
require_once __DIR__ . '/dashboard.php';
require_once __DIR__ . '/system-info.php';
require_once __DIR__ . '/plugin-update.php';
require_once __DIR__ . '/register.php';
require_once __DIR__ . '/curl-scan.php';
require_once __DIR__ . '/frame-client.php';
require_once __DIR__ . '/frame-browser.php';
require_once __DIR__ . '/player-reference.php';
require_once __DIR__ . '/frame-lifetimes.php';
require_once __DIR__ . '/embedded.php';
require_once __DIR__ . '/local-frames.php';
require_once __DIR__ . '/host-review.php';
require_once __DIR__ . '/appearance.php';
require_once __DIR__ . '/transport.php';
require_once __DIR__ . '/frame-scan.php';
require_once __DIR__ . '/detection.php';
require_once __DIR__ . '/runtime-tests.php';
require_once __DIR__ . '/background.php';
require_once __DIR__ . '/cloud.php';
register_deactivation_hook(__FILE__, __NAMESPACE__ . '\\stop_analysis');
register_deactivation_hook(__FILE__, __NAMESPACE__ . '\\gate_remove');
register_activation_hook(__FILE__, static function (): void {
    if (gate_map() && !gate_install()) wp_die('Startschutz konnte nicht wiederhergestellt werden. Dateirechte prüfen.');
});

const VERSION = '1.20.0';
const MAX_AGE = 180 * DAY_IN_SECONDS;
const CONTROL = '<div id="kvc-control-slot"></div>';

require_once __DIR__ . '/global-guard.php';
require_once __DIR__ . '/dynamic-guard.php';
require_once __DIR__ . '/entry-guard.php';
register_transports();
register_entry_guard();
require_once __DIR__.'/start-rules.php';
launch_register();

function cookie_name(): string {
    return 'kvc_choice_' . get_current_blog_id();
}

// Use site-wide inputs that are identical during early loading, AJAX and page rendering.
// Service-specific changes are checked separately against the saved grants.
function policy_version(): string {
    return substr(hash('sha256', wp_json_encode([
        'choice-v2', settings()['revision'], settings()['legal'], register_days(),
        get_option('wp_page_for_privacy_policy'), get_option('home'), get_option('permalink_structure'),
    ])), 0, 16);
}

function legacy_policy_version(): string {
    static $durations;
    $durations ??= wp_json_encode(array_column(services(), 'duration'));
    // The start gate runs before WP_Rewrite exists. Use the same policy inputs in both phases.
    $map = gate_map();
    $privacy = $map ? wp_json_encode([$map, get_option('wp_page_for_privacy_policy'), get_option('home'),
        get_option('permalink_structure')]) : get_privacy_policy_url();
    return substr(hash('sha256', '1.11.0' . $durations . register_days() . wp_json_encode(settings()) . $privacy), 0, 16);
}

/**
 * For integrations that set cookies or enqueue assets outside the HTML blocker.
 */
function allowed(string $id): bool {
    return permitted_for($id, choices());
}

function permitted_for(string $id, array $selection): bool {
    $service = services()[$id] ?? null;
    return $service !== null && ($service['essential'] ||
        (!service_disabled($id) && $service['duration'] !== '' && ($selection[$id] ?? false) === true));
}

function start_page(): void {
    if (is_feed() || is_trackback() || is_robots() || is_favicon() || wp_is_json_request() ||
        is_embed() || !in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD', 'POST'], true)) {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    do_action('litespeed_control_set_nocache', 'Küsten Consent');
    nocache_headers();
    header('Cache-Control: private, no-store, max-age=0', true);
    ob_start(__NAMESPACE__ . '\\filter_page', 0, PHP_OUTPUT_HANDLER_CLEANABLE | PHP_OUTPUT_HANDLER_REMOVABLE);
}

function filter_page(string $html, int $phase): string {
    if ($phase & PHP_OUTPUT_HANDLER_CLEAN) {
        return $html;
    }
    foreach (headers_list() as $header) {
        if (stripos($header, 'Content-Type:') === 0 && stripos($header, 'text/html') === false) {
            return $html;
        }
    }
    if ($html === '' || !preg_match('/<(?:!doctype\s+html|html|head|body)\b/i', $html)) {
        return $html;
    }
    [$filtered, $seen, $unknown, $cookies, $storage, $confirmed] = filter_html($html);
    if (!headers_sent()) {
        header_remove('Content-Length');
        header('Content-Security-Policy: ' . consent_policy(), false);
        header('X-DNS-Prefetch-Control: off');
        $confirmed += filter_cookies($cookies);
        $confirmed += filter_link_headers($unknown);
    }
    // An admin toolbar avatar is not evidence of a public embedding.
    $observed = record_findings(current_user_can('manage_options') ? [] : $confirmed, $unknown, $cookies, $storage);
    if (($confirmed[JETPACK_STATS] ?? null) !== STATS_PROOF) unset($confirmed[JETPACK_STATS]);
    $active = active_services($observed + $confirmed);
    return str_replace(CONTROL, controls($active), $filtered);
}

/** HTTP resource hints can be consumed before the browser parses the HTML. */
function filter_link_headers(array &$unknown): array {
    $values = [];
    $seen = [];
    $changed = false;
    foreach (headers_list() as $header) {
        if (stripos($header, 'Link:') !== 0) {
            continue;
        }
        foreach (preg_split('/,(?=\\s*<)/', substr($header, 5)) as $link) {
            if (preg_match('/^\\s*<([^>]+)>.*;\\s*rel\\s*=\\s*"?([^";,]+)/i', $link, $parts)) {
                $rel = strtolower(trim($parts[2]));
                if (preg_match('/\\b(?:dns-prefetch|preconnect|prefetch|prerender|preload|modulepreload)\\b/', $rel)) {
                    $hint = in_array($rel, ['preconnect', 'dns-prefetch'], true);
                    $matched = resource_rules($parts[1], $unknown, $hint);
                    if (!$hint) {
                        $seen += array_intersect_key($matched, services());
                    }
                    if (blocked($matched)) {
                        $changed = true;
                        continue;
                    }
                }
            }
            $values[] = trim($link);
        }
    }
    if ($changed) {
        header_remove('Link');
        foreach ($values as $value) {
            header('Link: ' . $value, false);
        }
    }
    return $seen;
}

/** Preserve every Set-Cookie line except explicitly catalogued optional cookies. */
function filter_cookies(array &$cookies, bool $expire = true): array {
    $headers = [];
    $seen = [];
    $timings = [];
    $modified = false;
    foreach (headers_list() as $header) {
        if (!preg_match('/^Set-Cookie:\s*([^=;\s]+)=/i', $header, $match)) {
            continue;
        }
        $seconds = header_seconds($header, time());
        if ($seconds === 0) {
            $headers[] = $header;
            continue;
        }
        $id = cookie_service($match[1], services());
        $timings[] = ['name' => $match[1], 'seconds' => $seconds, 'source' => $id && !allowed($id) ? 'blocked' : 'header'];
        if (!protected_cookie($match[1]) && preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D', $match[1])) {
            $cookies[$match[1]] = $id ?? '';
        }
        if ($id !== null) {
            $seen[$id] = true;
            if (!allowed($id)) {
                record_blocks(['header|' . $id]);
                $modified = true;
                continue;
            }
        }
        $headers[] = $header;
    }
    save_lifetimes($timings, 'server');
    if ($modified) {
        header_remove('Set-Cookie');
        foreach ($headers as $header) {
            header($header, false);
        }
    }
    if (!$expire) {
        return $seen;
    }
    $site_path = trailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
    foreach (array_keys($_COOKIE) as $name) {
        $id = cookie_service($name, services());
        if ($id === null || allowed($id) || !preg_match('/^[a-zA-Z0-9_.-]+$/D', $name)) {
            continue;
        }
        foreach (array_unique(['/', $site_path]) as $path) {
            setcookie($name, '', ['expires' => time() - DAY_IN_SECONDS, 'path' => $path, 'secure' => is_ssl(), 'samesite' => 'Lax']);
        }
    }
    return $seen;
}

// Also cover redirects, feeds and favicon responses that skip the HTML buffer.
add_action('send_headers', static function (): void {
    if (headers_sent() || is_admin()) {
        return;
    }
    $cookies = [];
    $hosts = [];
    $seen = filter_cookies($cookies, false);
    $seen += filter_link_headers($hosts);
    if ($seen || $cookies || $hosts) {
        record_findings($seen, $hosts, $cookies, [], 'header');
    }
}, PHP_INT_MAX);

add_action('template_redirect', __NAMESPACE__ . '\\start_page', PHP_INT_MIN);
add_action('wp_enqueue_scripts', static function (): void {
    wp_enqueue_style('kvc-consent', plugins_url('assets/consent.css', __FILE__), [], VERSION);
    wp_enqueue_script('kvc-consent', plugins_url('assets/consent.js', __FILE__), [], VERSION, ['in_footer' => true, 'strategy' => 'defer']);
});
add_action('wp_footer', static function (): void {
    echo CONTROL;
}, 5);
add_shortcode('kuesten_consent', static function (): string {
    return '<button type="button" class="kvc-open" data-kvc-open hidden>Datenschutzeinstellungen</button>';
});
