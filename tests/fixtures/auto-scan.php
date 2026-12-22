<?php
// Add a test-only identity in this WP-CLI process. No test identities ship in the ZIP.
defined('WP_CLI') && WP_CLI || exit;
$file = 'ga-google-analytics/fixture.php';
$fixture = WP_PLUGIN_DIR.'/kuesten-consent/tests/fixtures/kvc-curl-demo.php';
if (home_url()!=='http://127.0.0.1:8899' || !is_file(WP_PLUGIN_DIR.'/'.$file) ||
    hash_file('sha256',$fixture)!==hash_file('sha256',WP_PLUGIN_DIR.'/'.$file)) throw new RuntimeException('Unexpected fixture');
add_filter('kvc_dedicated_packages',static function ($rows) use ($file,$fixture) {
    $rows[$file][hash('sha256','fixture.php:'.hash_file('sha256',$fixture)."\n")]='google-analytics';
    return $rows;
});
$job = [];
while (Kueste\Consent\scan_curl_batch($job)) {}
$plan = get_option('kvc_guard_plan');
if (Kueste\Consent\gate_map()!==[$file=>'google-analytics'] || !Kueste\Consent\gate_owned() ||
    Kueste\Consent\automatic_names()!==['kvcmixeddemo'=>['matomo']]) throw new RuntimeException('Automatic assignment failed');
echo wp_json_encode($plan)."\n";
$saved = get_option('kvc_sources');
try {
    $changed = $saved;
    $changed['Plugin · '.$file]['php_digest'] = 'updated';
    update_option('kvc_sources',$changed,false);
    Kueste\Consent\sync_guard_plan();
    if (Kueste\Consent\gate_map()!==[$file=>'google-analytics'] ||
        get_option('kvc_guard_plan')['rows'][$file]['mode']!=='review') throw new RuntimeException('Gate lost during update');
    echo "Changed PHP retained gate and raised review\n";
} finally {
    update_option('kvc_sources',$saved,false);
    Kueste\Consent\sync_guard_plan();
}
