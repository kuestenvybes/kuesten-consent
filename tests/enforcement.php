<?php
// Disposable WP-CLI installation. All outgoing HTTP requests are short-circuited.
defined('WP_CLI') && WP_CLI || exit;
use function Kueste\Consent\{filter_html,consent_policy,monitored_curl_exec,recent_blocks};
$test = static function ($ok, $message) { if (!$ok) throw new RuntimeException($message); };
$mock = static fn($result) => $result === false ? new WP_Error('test_stop') : $result;
$keys = ['kvc_blocks','kvc_inventory','kvc_host_activity','kvc_server','kvc_frames'];
foreach ($keys as $key) $before[$key] = get_option($key);
add_filter('pre_http_request', $mock, 999);
try {
    delete_option('kvc_blocks');
    foreach (['www.google-analytics.com/g/collect?tid=G-TEST','graph.facebook.com/v19.0/123/events',
        'player.vimeo.com/video/123','www.youtube.com/embed/demo','example.test/matomo.php',
        'business-api.tiktok.com/open_api/v1.3/event/track/'] as $url) {
        $error = wp_remote_get('https://' . $url);
        $test(is_wp_error($error) && $error->get_error_code()==='kvc_no_consent', $url);
    }
    foreach (['api.mollie.com/v2/payments','api.wordpress.org/plugins/info/1.2/'] as $url) {
        $test(wp_remote_get('https://' . $url)->get_error_code()==='test_stop', 'Required API');
    }
    try {
        do_action('requests-requests.before_redirect','https://player.vimeo.com/video/123');
        throw new RuntimeException('Unexpected redirect');
    } catch (\WpOrg\Requests\Exception $e) { $test($e->getType()==='kvc_no_consent','Redirect status'); }
    if (function_exists('curl_init')) {
        $handle = curl_init('https://metrics.invalid/matomo.php');
        curl_setopt($handle,CURLOPT_CONNECTTIMEOUT,1);
        $test(monitored_curl_exec($handle)===false && isset(recent_blocks()['curl|matomo']) && curl_errno($handle)===0,'cURL adapter');
    }
    [$html] = filter_html('<iframe src="https://unknown.example.test/video"></iframe><a href="https://other.invalid/">OK</a>');
    $test(!str_contains($html,'unknown.example.test') && str_contains($html,'other.invalid'), 'Unknown frame or ordinary link');
    $test(!str_contains(consent_policy(),'vimeo.com') && str_contains(consent_policy(),"'self'"),'CSP');
    $test(isset(recent_blocks()['http|vimeo'],recent_blocks()['html|unknown']), 'Block log');
    echo "HTTP, redirects, cURL adapter, required API, policy and block log OK\n";
} finally {
    remove_filter('pre_http_request',$mock,999);
    foreach ($before as $key=>$value) {
        if ($value===false) delete_option($key); else update_option($key,$value,false);
    }
}
