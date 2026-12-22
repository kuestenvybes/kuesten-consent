<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

function click_script(string $text): string {
    if (!str_contains($text, '/independent-analytics/iawp-click-endpoint.php')) return $text;
    $endpoint = wp_json_encode(admin_url('admin-ajax.php?action=kvc_iawp_click'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES);
    if (!$endpoint) return '';
    return preg_replace_callback('~"[^"\r\n]*/independent-analytics/iawp-click-endpoint\.php"~',
        static fn()=>$endpoint, $text) ?? '';
}

function click_dispatch(): void {
    // The local action guard checks the receipt before this callback runs.
    if (!allowed('iawp')) wp_send_json_error('kvc_no_consent',403);
    $site = wp_parse_url(home_url('/'));
    $expected = $site['scheme'].'://'.$site['host'].(isset($site['port']) ? ':'.$site['port'] : '');
    if (get_http_origin() !== $expected) wp_send_json_error('kvc_origin',403);
    $raw = file_get_contents('php://input',false,null,0,16385);
    if (!wp_is_json_request() || !is_string($raw) || strlen($raw)>16384 ||
        ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_send_json_error('kvc_click_input',400);
    $body = json_decode($raw,true,32);
    if (!is_array($body) || !is_array($body['payload'] ?? null) || !is_string($body['signature'] ?? null)) {
        wp_send_json_error('kvc_click_input',422);
    }
    if (!function_exists('iawp_is_pro') || !iawp_is_pro()) wp_send_json_success(['stored'=>false]);
    $file = WP_PLUGIN_DIR.'/independent-analytics/iawp-click-endpoint.php';
    // Only the reviewed standalone contract. Never resolve a file from client input.
    if (!is_readable($file) || is_link($file) ||
        hash_file('sha256',$file)!=='19eb5a60ed6d777dfcccf384e60a228299a975fbb0b8d52ccb46497ebab85f88' ||
        !is_callable(['IAWP\Click_Tracking\Site','id']) || class_exists('Cache',false) ||
        array_filter(['get_cache','get_ip_address','get_visitor_token','trailing_slash','multisite_suffix','get_click_data_file','get_body'],'function_exists')) {
        wp_send_json_error('kvc_click_version',503);
    }
    if (($body['siteId'] ?? '') !== (string)\IAWP\Click_Tracking\Site::id()) wp_send_json_error('kvc_click_site',403);
    nocache_headers();
    require $file;
    exit;
}
add_action('wp_ajax_kvc_iawp_click',__NAMESPACE__.'\\click_dispatch');
add_action('wp_ajax_nopriv_kvc_iawp_click',__NAMESPACE__.'\\click_dispatch');

// Anonymous, empty control. This records no event and never follows a redirect.
function check_click_boundary(): void {
    if (!function_exists('iawp_is_pro')) return;
    $url = set_url_scheme(plugins_url('independent-analytics/iawp-click-endpoint.php'),wp_parse_url(home_url(),PHP_URL_SCHEME));
    if (wp_parse_url($url,PHP_URL_HOST) !== wp_parse_url(home_url(),PHP_URL_HOST)) return;
    $GLOBALS['kvc_auditing_embed'] = $url;
    try {
        $response = wp_safe_remote_post($url,['timeout'=>5,'redirection'=>0,'cookies'=>[],'body'=>'','limit_response_size'=>512]);
        $code = is_wp_error($response) ? 0 : (int)wp_remote_retrieve_response_code($response);
        update_option('kvc_click_check',['time'=>time(),'status'=>$code],false);
    } finally { unset($GLOBALS['kvc_auditing_embed']); }
}
add_action('kvc_public_check',__NAMESPACE__.'\\check_click_boundary');
