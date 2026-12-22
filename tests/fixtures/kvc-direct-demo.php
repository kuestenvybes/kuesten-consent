<?php
/** Plugin Name: KVC loopback direct sender */
namespace KvcDirectDemo;
defined('ABSPATH') || exit;
if (($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:8899' || !isset($_GET['direct_test'])) return;
function send_metrics() {
    $h=\curl_init('http://127.0.0.1:8917/matomo.php');
    \curl_setopt_array($h,[CURLOPT_TIMEOUT=>2,CURLOPT_RETURNTRANSFER=>true,CURLOPT_PROXY=>'']);
    \curl_exec($h);
}
function send_control() {
    $h=\curl_init('http://127.0.0.1:8917/essential');
    \curl_setopt_array($h,[CURLOPT_TIMEOUT=>2,CURLOPT_RETURNTRANSFER=>true,CURLOPT_PROXY=>'']);
    \curl_exec($h);
}
add_action('wp_footer',__NAMESPACE__.'\\send_metrics');
add_action('wp_footer',__NAMESPACE__.'\\send_control');
add_action('wp_footer',static function () {
    echo '<script id="independent-analytics-script">window.iawpRoute="http://127.0.0.1:8899/wp-content/plugins/independent-analytics/iawp-click-endpoint.php"</script>';
});
