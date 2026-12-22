<?php
// wp eval-file tests/guard-plan.php on the development installation.
defined('WP_CLI') && WP_CLI || exit;
use function Kueste\Consent\{guard_plan,scan_curl_component,dedicated_packages};
$assert = static function ($value,$why) { if (!$value) throw new RuntimeException($why); };
$ga = 'ga-google-analytics/ga-google-analytics.php';
$mixed = 'kvc-mixed-demo.php';
$shop = 'facebook-for-woocommerce/facebook-for-woocommerce.php';
$source = ['php_digest'=>array_key_first(dedicated_packages()[$ga]), 'signals'=>['google-analytics'=>true]];
$files = [$ga, $mixed, $shop];
$sources = ['Plugin · '.$ga=>$source, 'Plugin · '.$mixed=>scan_curl_component(WP_PLUGIN_DIR.'/kuesten-consent/tests'.'/fixtures/kvc-mixed-demo.php'),
    'Plugin · '.$shop=>['php_digest'=>'sample','calls'=>2]];
$plan = guard_plan($files,$sources,[]);
$assert($plan[$ga]['mode']==='gate','Dedicated package');
$assert($plan[$mixed]['mode']==='selective' && $plan[$mixed]['ids']===['matomo'],'Mixed purpose');
$assert($plan[$shop]['mode']==='review','Shop startup');
$assert(guard_plan($files,$sources,['ga-google-analytics'=>true])[$ga]['mode']==='review','Dependency');
foreach ([['skipped'=>1], ['php_digest'=>'changed'], ['signals'=>['matomo'=>true]]] as $change) {
    $modified = ['Plugin · '.$ga=>$change+$source];
    $assert(guard_plan([$ga],$modified,[])[$ga]['mode']==='review','Ambiguity');
}
$sources['Theme · demo'] = ['declared'=>['KvcMixedDemo'=>['curl_exec'=>true]]];
$assert(guard_plan($files,$sources,[])[$mixed]['mode']==='review','Namespace conflict');
$base = getenv('KVC_REFERENCE_DIR');
if ($base) {
    foreach ([$ga=>'gate','hotjar/hotjar.php'=>'gate','microsoft-clarity/clarity.php'=>'review'] as $entry=>$expected) {
        $scan = scan_curl_component($base.'/'.dirname($entry));
        $row = guard_plan([$entry],['Plugin · '.$entry=>$scan],[])[$entry];
        echo $entry.' '.json_encode($row)."\n";
        $assert($row['mode']===$expected,$entry);
    }
}
foreach (['https://api.mollie.com/v2/payments','https://shop.example/checkout','https://graph.facebook.com/v19.0/123/orders',
    'https://stats.matomo.cloud/index.php?module=API','https://example.test/collect'] as $url) {
    $assert(\Kueste\Consent\guard_measurement($url)===null,'Functional endpoint');
}
$assert(\Kueste\Consent\guard_measurement('https://example.test/matomo.php')==='matomo','Matomo endpoint');
$assert(\Kueste\Consent\guard_measurement('https://graph.facebook.com/v19.0/123/events')==='meta-pixel','Meta endpoint');
echo "Guard selection, dependencies, mixed functions, collisions and unknown revisions OK\n";
foreach (['woocommerce/woocommerce.php','woocommerce-germanized/woocommerce-germanized.php',
    'mollie-payments-for-woocommerce/mollie-payments-for-woocommerce.php'] as $entry) {
    $assert(guard_plan([$entry],['Plugin · '.$entry=>$sources['Plugin · '.$mixed]],[])[$entry]['mode']==='normal','Core shop must remain available');
}
foreach (['https://plausible.io/api/event'=>'kvc-plausible','https://eu.i.posthog.com/i/v0/e/'=>'kvc-posthog',
    'https://px.ads.linkedin.com/collect/'=>'kvc-linkedin-insight-tag','https://ct.pinterest.com/v3/'=>'kvc-pinterest-tag'] as $url=>$id) {
    $assert(\Kueste\Consent\guard_measurement($url)===$id && isset(\Kueste\Consent\services()[$id]),$url);
}
echo "Shop exclusions and additional measurement paths OK\n";
if (function_exists('curl_multi_init')) {
    $multi=curl_multi_init();
    $handle=curl_init('https://metrics.invalid/matomo.php');
    $assert(\Kueste\Consent\monitored_curl_multi_add_handle($multi,$handle)===CURLM_BAD_EASY_HANDLE,'Multi measurement');
    $handle=curl_init('https://checkout.invalid/payment');
    $assert(\Kueste\Consent\monitored_curl_multi_add_handle($multi,$handle)===CURLM_OK,'Multi payment control');
    curl_multi_remove_handle($multi,$handle);
    curl_multi_close($multi);
}
