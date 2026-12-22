<?php
namespace Kueste\Consent;
defined('WP_CLI') && WP_CLI || exit;
$check = static function ($ok, $case) { if (!$ok) throw new \RuntimeException($case); };
$backup = [];
foreach (['inventory','blocks','server','curl','host_activity'] as $name) $backup[$name] = get_option('kvc_'.$name);
try {
    update_option('kvc_inventory',['format'=>3,'evidence'=>[
        JETPACK_STATS=>array_fill_keys(['server','browser','frontend','curl'],time()),
        'iawp'=>['frontend'=>time()]]]);
    $check(inventory()['services'] === ['iawp'=>true], 'Legacy evidence');
    foreach (['pixel.wp.com/t.gif','pixel.wp.com/g.gif?v=wpcom&x_test=1','stats.wp.com/w.js','stats.wp.com/e-202605.js'] as $hostPath) {
        $url = 'https://'.$hostPath;
        $check(server_request(false,[],$url)->get_error_code()==='kvc_no_consent','HTTP guard');
        record_curl_url($url);
        $check(!isset(inventory()['services'][JETPACK_STATS]),'Server activation');
    }
    foreach (['browser','curl','frontend','public','header'] as $source)
        $check(!isset(record_findings([JETPACK_STATS=>true],[],[],[],$source)[JETPACK_STATS]),'Unverified '.$source);
    foreach (['<img src="https://pixel.wp.com/t.gif">','<img src="https://pixel.wp.com/g.gif?blog=32">',
        '<script src="https://stats.wp.com/w.js"></script>','<link rel="preconnect" href="https://stats.wp.com">',
        '<script>const config="https://stats.wp.com/e-202605.js"</script>'] as $html)
        $check(!isset(filter_html($html)[5][JETPACK_STATS]),'False positive '.$html);
    foreach (['<script src="//stats.wp.com/e-202605.js?ver=1"></script>',
        '<script>fetch("https://stats.wp.com/e.js")</script>',
        '<amp-pixel src="https://pixel.wp.com/g.gif?blog=12&amp;post=0&amp;v=ext"></amp-pixel>'] as $html) {
        [$output,,,,,$confirmed] = filter_html($html);
        $check(!str_contains($output,'src=') && (str_contains($output,'application/x-kuesten-consent') || str_contains($output,'data-kvc-blocked')), 'Guard');
        $check(($confirmed[JETPACK_STATS] ?? null) === STATS_PROOF,'Stats not detected');
        $check(isset(record_findings($confirmed,[])[JETPACK_STATS]),'Missing entry');
    }
    $check(isset(inventory()['evidence'][JETPACK_STATS]['stats-frontend']), 'Missing proof');
    echo "Jetpack Stats, WooCommerce, migration, HTTP and markup OK\n";
} finally {
    foreach ($backup as $key=>$value) {
        if ($value === false) delete_option('kvc_'.$key);
        else update_option('kvc_'.$key,$value);
    }
}
