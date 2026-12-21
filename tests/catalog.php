<?php
// wp eval-file tests/catalog.php on a disposable WordPress site.
defined('WP_CLI') && WP_CLI || exit;
$check = static function ($condition, string $message) {
    if (!$condition) throw new RuntimeException($message);
};
$profiles = \Kueste\Consent\catalog();
$check(count($profiles) >= 76, 'Missing profiles');
foreach (\Kueste\Consent\extra_profiles() as $id => $service) {
    $check(!$service['essential'] && $service['provider'] && $service['purpose'] &&
        filter_var($service['privacy'], FILTER_VALIDATE_URL) && strlen($id) <= 40, $id);
    foreach ($service['hosts'] as $rule) {
        $unknown = [];
        $matches = \Kueste\Consent\match_url("https://$rule", $unknown);
        $check(isset($matches[$id]), "Missing $rule");
        $check(!\Kueste\Consent\match_url('https://' . explode('/', $rule)[0] . '.example.org/', $unknown), 'Boundary');
    }
    foreach ($service['cookies'] as $pattern) {
        $check(\Kueste\Consent\cookie_service(str_replace('*', 'demo', $pattern), $profiles) === $id, $pattern);
    }
}
$check(count(\Kueste\Consent\cookie_directory()['rows']) >= 2300, 'Directory missing');
$check(\Kueste\Consent\assess_host('metrics.example.org', ['browser' => time()], false, false)['draft']['category'] === 'Statistik', 'Metrics');
$check(!isset(\Kueste\Consent\assess_host('notracking.example.org', [], false, false)['draft']['category']), 'False match');
$check(str_contains(\Kueste\Consent\assess_host('ads.example.org', [], true, false)['summary'], 'Beobachten'), 'Source only');
$check(str_contains(\Kueste\Consent\assess_host('33across.com', ['server' => time()], false, false)['summary'], '33Across'), 'Directory hint');
$now = 1700000000;
foreach (['' => -1, '; Path=/; HttpOnly' => -1, '; Max-Age=0' => 0, '; Max-Age=-1' => 0,
    '; expires=Thu, 01 Jan 1970 00:00:00 GMT; MAX-AGE=3600' => 3600,
    '; Expires=' . gmdate('D, d M Y H:i:s', $now + 7200) . ' GMT' => 7200, '; Expires=invalid' => null] as $input => $ttl) {
    $check(\Kueste\Consent\header_seconds('Set-Cookie: demo=secret' . $input, $now) === $ttl, $input);
}
$orig = get_option('kvc_lifetimes');
try {
    delete_option('kvc_lifetimes');
    $sample = ['name' => '_ga_123456789', 'seconds' => 90, 'value' => 'secret', 'host' => 'secret'];
    \Kueste\Consent\save_lifetimes([
        ['source' => 'js'] + $sample, ['source' => 'header'] + $sample,
        ['name' => 'woocommerce_cart_hash', 'source' => 'js'] + $sample,
        ['source' => 'store', 'seconds' => 0] + $sample,
    ], 'browser');
    $rows = \Kueste\Consent\recent_lifetimes();
    $check(count($rows) === 1 && !preg_match('/secret|123456789/', wp_json_encode($rows)), 'Metadata isolation');
    \Kueste\Consent\save_lifetimes([['host' => 'frame.example.org', 'source' => 'scanner'] + $sample], 'scanner');
    $check(count(\Kueste\Consent\recent_lifetimes()) === 2, 'Scanner evidence');
} finally {
    if ($orig === false) delete_option('kvc_lifetimes');
    else update_option('kvc_lifetimes', $orig, false);
}
echo "Catalog, host assessment and lifetime tests OK\n";
