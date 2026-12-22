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
    }
});
