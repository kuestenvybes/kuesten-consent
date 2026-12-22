<?php
namespace Kueste\Consent;
defined('WP_CLI') && WP_CLI && home_url()==='http://127.0.0.1:8899' || exit;
$verify = static function ($value,$why) { if (!$value) throw new \RuntimeException($why); };
$old = [];
foreach (['inventory','blocks'] as $name) $old[$name] = get_option('kvc_'.$name);
try {
    $check=local_check();
    $verify($check['ok']===$check['total'],'Simulation');
    foreach (local_paths() as $path=>$id) {
        $verify(local_match('/subfolder'.$path) === $id && local_match($path.'-copy') === null,$path);
    }
    foreach (local_actions() as $action=>$id) {
        $verify(local_match('/wp-admin/admin-ajax.php','action='.$action)===$id,$action);
        foreach (['wp_ajax_', 'wp_ajax_nopriv_'] as $prefix) {
            $verify(has_action($prefix.$action) && local_refused($id),'Missing guard');
        }
    }
    $verify(local_match('/index.php','rest_route=%2Fiawp%2Fsearch')==='iawp','Plain permalinks');
    $verify(local_match('/wp-admin/admin-ajax.php','action=wpforms_submit')===null,'Form submission');
    $verify(!denied_server_service('https://api.mollie.com/v2/payments'),'Mollie');
    $verify(denied_server_service('https://graph.instagram.com/me/media')==='instagram-api','Instagram server');
    foreach (['/iawp/search','/quadlayers/instagram/frontend/user-profile','/quadlayers/instagram/frontend/user-media'] as $route) {
        $res=rest_do_request(new \WP_REST_Request('POST',$route));
        $verify($res->get_status()===403 && $res->get_data()['code']==='kvc_no_consent',$route);
    }
    $html='<script id="independent-analytics-script">window.tracked=true</script>
        <script src="/wp-content/plugins/wpforms-lite/assets/js/frontend/analytics.min.js"></script>
        <script id="cartflows-cart-abandonment-tracking-js" src="/cart-abandonment-tracking.js"></script>
        <script src="/wp-content/plugins/mailpoet/public.js"></script><form id="wpforms-form-1"></form>';
    [$out,,,,,$seen]=filter_html($html);
    $verify(count($seen)===3 && substr_count($out,'application/x-kuesten-consent')===3 && str_contains($out,'mailpoet/public.js') && str_contains($out,'wpforms-form-1'),'HTML');
    $verify(cookie_service('mailpoet_page_view',services())==='mailpoet-tracking','MailPoet');
    $verify(!cookie_service('woocommerce_items_in_cart',services()),'Shop cookie');
    $file=wp_tempnam('kvc-scan');
    try {
        $php=$file.'.php';
        file_put_contents($php,"<?php\n//".str_repeat('a',1048600));
        $verify(scan_curl_component($php)['skipped']===1 && !scan_curl_component($php,true)['skipped'],'Larger retry');
    } finally { wp_delete_file($file);wp_delete_file($php); }
    echo "First-party, REST, AJAX, cookies and retry OK\n";
} finally {
    foreach ($old as $name=>$value) $value===false ? delete_option('kvc_'.$name) : update_option('kvc_'.$name,$value,false);
}
