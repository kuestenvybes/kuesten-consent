<?php
/** Plugin Name: KVC local mixed sender */
namespace KvcMixedDemo;
defined('ABSPATH') || exit;
add_action('init', static function () {
    if (($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:8899' || !isset($_GET['mixed_test'])) return;
    foreach (['matomo.php','essential'] as $path) {
        $handle = curl_init('http://127.0.0.1:8917/' . $path);
        curl_setopt_array($handle,[CURLOPT_TIMEOUT=>2, CURLOPT_RETURNTRANSFER=>true,CURLOPT_PROXY=>'']);
        curl_exec($handle);
        $multi = curl_multi_init();
        $result = curl_multi_add_handle($multi, $handle);
        if ($result === CURLM_OK) {
            do {
                $code = curl_multi_exec($multi, $running);
                if ($running) curl_multi_select($multi, 0.1);
            } while ($running && $code === CURLM_OK);
            curl_multi_remove_handle($multi, $handle);
        }
        curl_multi_close($multi);
    }
});
