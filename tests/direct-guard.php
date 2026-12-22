<?php
namespace Kueste\Consent;
defined('WP_CLI') && WP_CLI || exit;
$verify=static function ($ok) { if (!$ok) throw new \RuntimeException('Guard regression'); };
$sample = 'function sample(){ $h=\curl_init("https://metrics.test/matomo.php"); \curl_exec($h); }';
$verify(direct_sender($sample)==='matomo');
foreach ([
    str_replace('matomo.php','checkout',$sample),
    str_replace('curl_exec','curl_reset',$sample),
    str_replace('curl_exec($h);','curl_exec($h); save_order();',$sample),
    str_replace('curl_exec($h);','curl_exec($h); curl_init("https://domain.test/checkout");',$sample),
    'function sample(){ $h=curl_init($url); curl_exec($h); }',
] as $negative) $verify(direct_sender($negative)===null);
$verify(guard_measurement('https://api.mixpanel.com/track')==='kvc-mixpanel');
$verify(guard_measurement('https://api.mixpanel.com/billing')===null);
$file='demo/plugin.php';
$source=['php_digest'=>'demo','probes'=>['Demo\Transport'=>['curl_exec'=>true]]];
$plan=guard_plan([$file],['Plugin · '.$file=>$source],[]);
$verify($plan[$file]['mode']==='selective');
$plan=guard_plan([$file],['Plugin · '.$file=>$source,'Theme · another'=>$source],[]);
$verify($plan[$file]['mode']!=='selective');
$verify(str_contains(click_script('const url = "https://demo.test/wp-content/plugins/independent-analytics/iawp-click-endpoint.php";'),'kvc_iawp_click'));
$verify(!str_contains(click_script('const url = "https://demo.test/wp-content/plugins/independent-analytics/iawp-click-endpoint.php";'),'endpoint.php'));
echo "Click rewrite, isolated callbacks, namespaces, functional paths OK\n";
