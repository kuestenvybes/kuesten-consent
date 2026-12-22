<?php
/**
 * Plugin Name: KVC local test sender
 * Description: Synthetic loopback transfers for the disposable test site only.
 */
namespace KvcDemo;
defined('ABSPATH') || exit;
if (($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:8899' || !isset($_GET['gate_test'])) return;
function demo_handle(string $type) {
    $handle = curl_init('http://127.0.0.1:8917/' . $type);
    curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 2]);
    return $handle;
}
\curl_exec(demo_handle('global'));
curl_exec(demo_handle('namespace'));
$multi = curl_multi_init();
$handle = demo_handle('multi');
curl_multi_add_handle($multi, $handle);
do {
    $code = curl_multi_exec($multi, $active);
    if ($active) curl_multi_select($multi, 0.1);
} while ($active && $code === CURLM_OK);
curl_multi_remove_handle($multi, $handle);
curl_multi_close($multi);
