<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function frame_scanner_enabled(): bool {
    return defined('KVC_FRAME_TOKEN') && is_string(KVC_FRAME_TOKEN) && strlen(KVC_FRAME_TOKEN) >= 32;
}

function frame_scan_request(): void {
    $provided = $_SERVER['HTTP_X_KVC_SCANNER'] ?? '';
    $desktop = is_user_logged_in() && current_user_can('manage_options') &&
        check_ajax_referer('kvc_desktop', '_ajax_nonce', false);
    $worker = frame_scanner_enabled() && hash_equals(KVC_FRAME_TOKEN, $provided);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || (!$desktop && !$worker)) {
        wp_send_json_error(null, 403);
    }
    if (isset($_POST['targets'])) {
        $post_ids = get_posts([
            'post_type' => array_diff(get_post_types(['public' => true]), ['attachment']),
            'post_status' => 'publish', 'has_password' => false,
            'numberposts' => 99, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'DESC',
        ]);
        $urls = [home_url('/')];
        foreach ($post_ids as $id) {
            $url = get_permalink($id);
            if ($url) {
                $urls[] = $url;
            }
        }
        wp_send_json_success(array_values(array_unique($urls)));
    }
    $raw = wp_unslash($_POST['report'] ?? '');
    if (!is_string($raw) || strlen($raw) > 65536) {
        wp_send_json_error(null, 400);
    }
    $report = json_decode($raw, true);
    if (!is_array($report) || !is_array($report['pairs'] ?? null) || count($report['pairs']) > 100 ||
        !is_int($report['pages'] ?? null) || !is_int($report['failed'] ?? null) ||
        min($report['pages'], $report['failed']) < 0 || $report['pages'] + $report['failed'] > 100) {
        wp_send_json_error(null, 400);
    }
    $targets = [];
    foreach ($report['pairs'] as $pair) {
        if (!is_array($pair) || count($pair) !== 2 || !array_is_list($pair)) {
            wp_send_json_error(null, 400);
        }
        foreach ($pair as $host) {
            if (!is_string($host) || strlen($host) > 253 || !preg_match('/^[a-z0-9][a-z0-9.-]*$/D', $host)) {
                wp_send_json_error(null, 400);
            }
        }
        $unknown = [];
        $matches = match_url('https://' . $pair[1] . '/', $unknown);
        $targets[$pair[1]] = array_key_first($matches) ?? '';
    }
    if ($worker && is_array($report['lifetimes'] ?? null)) save_lifetimes($report['lifetimes'], 'scanner');
    update_option('kvc_frame_scan', [
        'source' => $desktop ? 'Browser-Erweiterung' : 'Chromium-Worker',
        'time' => time(), 'pages' => $report['pages'], 'failed' => $report['failed'],
        'pairs' => $report['pairs'], 'limited' => !empty($report['limited']),
    ], false);
    if ($targets) {
        record_channel('nested', $targets);
    }
    wp_send_json_success();
}

add_action('wp_ajax_nopriv_kvc_frame_scan', __NAMESPACE__ . '\\frame_scan_request');
add_action('wp_ajax_kvc_frame_scan', __NAMESPACE__ . '\\frame_scan_request');

function frame_scan_status(): array {
    $scan = get_option('kvc_frame_scan', []);
    $html = get_option('kvc_frame_html', []);
    if (!$scan && !$html) {
        return [false, 'Analyse starten, um öffentliche Frame-Dokumente zu prüfen.'];
    }
    if ($html && (!$scan || $html['time'] >= $scan['time'])) {
        $ok = empty($html['skipped']) && !$html['failed'] && !$html['limited'] && time() - $html['time'] < 36 * HOUR_IN_SECONDS;
        return [$ok, sprintf('Frame-HTML · %s · %d Dokumente geprüft · %d fehlgeschlagen · %d übersprungen · %d Ressourcenpaare',
            wp_date('d.m.Y H:i', $html['time']), $html['checked'], $html['failed'], $html['skipped'] ?? 0, count($html['pairs'])) .
            ($html['limited'] ? ' · Scanlimit erreicht' : '')];
    }
    $ok = $scan['pages'] && !$scan['failed'] && !$scan['limited'] && time() - $scan['time'] < 36 * HOUR_IN_SECONDS;
    $label = sprintf('%s · %d Seiten geladen · %d fehlgeschlagen · %d Verbindungen',
        wp_date('d.m.Y H:i', $scan['time']), $scan['pages'], $scan['failed'], count($scan['pairs']));
    return [(bool) $ok, ($scan['source'] ?? 'Chromium-Worker') . ' · ' . $label . ($scan['limited'] ? ' · Scanlimit erreicht' : '')];
}

function render_frame_scan(): void {
    [, $message] = frame_scan_status();
    echo '<p>' . esc_html($message) . '</p>';
    echo '<p>Beim Besuch als Administrator erfasst das Plugin automatisch externe Zielhosts in zugänglichen Frames der eigenen Website.</p>';
    echo '<div id="kvc-desktop" data-nonce="' . esc_attr(wp_create_nonce('kvc_desktop')) . '" data-endpoint="' . esc_url(admin_url('admin-ajax.php')) . '">';
    echo '<p>Der Inhalts-Scan liest öffentliche HTTPS-Einbettungen und deren statische Ressourcen. Zusätzliche Hosts kannst du unter Dienste & Einstellungen freigeben. Dynamische Anfragen benötigen einen Browserlauf.</p>';
    foreach (get_option('kvc_frame_html', [])['pairs'] ?? [] as [$source, $target]) {
        echo '<div class="kvc-check"><strong>' . esc_html($source) . '</strong> → <span>' . esc_html($target) . '</span></div>';
    }
    echo '<output role="status"></output></div>';
    $local = get_option('kvc_local_frames', []);
    if ($local) {
        echo '<h3>Direkt im Browser erkannte Frame-Verbindungen</h3>';
        foreach ($local as [$source, $target]) {
            echo '<div class="kvc-check"><strong>' . esc_html($source) . '</strong> → <span>' . esc_html($target) . '</span></div>';
        }
    }
    if (get_option('kvc_frame_scan')) {
        echo '<h3>Letzter Browserlauf für isolierte Frames</h3>';
    }
    foreach (get_option('kvc_frame_scan', [])['pairs'] ?? [] as [$source, $target]) {
        echo '<div class="kvc-check"><strong>' . esc_html($source) . '</strong> → <span>' . esc_html($target) . '</span></div>';
    }
}

add_action('wp_ajax_kvc_local_frames', static function (): void {
    check_ajax_referer('kvc_local_frames');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(null, 403);
    }
    $raw = wp_unslash($_POST['pairs'] ?? '');
    $hosts = is_string($raw) && strlen($raw) <= 12000 ? json_decode($raw, true) : null;
    if (!is_array($hosts) || count($hosts) > 40) {
        wp_send_json_error(null, 400);
    }
    $source = wp_parse_url(home_url(), PHP_URL_HOST);
    $pairs = [];
    $targets = [];
    foreach ($hosts as $host) {
        if (!is_string($host) || strlen($host) > 253 || !preg_match('/^[a-z0-9][a-z0-9.-]*$/D', $host) || $host === $source) {
            continue;
        }
        $pairs[$host] = [$source, $host];
        $unknown = [];
        $targets[$host] = array_key_first(match_url('https://' . $host . '/', $unknown)) ?? '';
    }
    if ($pairs) {
        update_option('kvc_local_frames', array_slice($pairs + get_option('kvc_local_frames', []), 0, 100, true), false);
        record_channel('nested', $targets);
    }
    wp_send_json_success();
});
