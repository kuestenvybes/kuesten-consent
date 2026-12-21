<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function frame_scanner_enabled(): bool {
    return defined('KVC_FRAME_TOKEN') && is_string(KVC_FRAME_TOKEN) && strlen(KVC_FRAME_TOKEN) >= 32;
}

function frame_scan_request(): void {
    $provided = $_SERVER['HTTP_X_KVC_SCANNER'] ?? '';
    if (!frame_scanner_enabled() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
        !hash_equals(KVC_FRAME_TOKEN, $provided)) {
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
    update_option('kvc_frame_scan', [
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
    if (!frame_scanner_enabled()) {
        return [false, 'Scanner noch nicht verbunden. KVC_FRAME_TOKEN konfigurieren und Chromium-Worker starten.'];
    }
    if (!$scan) {
        return [false, 'Erster Browserbericht steht aus.'];
    }
    $ok = $scan['pages'] && !$scan['failed'] && !$scan['limited'] && time() - $scan['time'] < 36 * HOUR_IN_SECONDS;
    $label = sprintf('%s · %d Seiten geladen · %d fehlgeschlagen · %d Verbindungen',
        wp_date('d.m.Y H:i', $scan['time']), $scan['pages'], $scan['failed'], count($scan['pairs']));
    return [(bool) $ok, $label . ($scan['limited'] ? ' · Scanlimit erreicht' : '')];
}

function render_frame_scan(): void {
    [, $message] = frame_scan_status();
    echo '<p>' . esc_html($message) . '</p>';
    echo '<p>Der Scanner beobachtet geladene Frames in einem frischen Browser ohne Einwilligung. Gesperrte oder erst nach Interaktion geladene Frames können fehlen.</p>';
    foreach (get_option('kvc_frame_scan', [])['pairs'] ?? [] as [$source, $target]) {
        echo '<div class="kvc-check"><strong>' . esc_html($source) . '</strong> → <span>' . esc_html($target) . '</span></div>';
    }
}
