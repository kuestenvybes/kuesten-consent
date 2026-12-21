<?php
// wp eval-file tests/provider-lifetimes.php on a disposable WordPress site. All HTTP responses are simulated.
defined('WP_CLI') && WP_CLI || exit;
$check = static function ($condition, string $message) {
    if (!$condition) throw new RuntimeException($message);
};
$fixtures = [
    'bat.bing.com/bat.js' => '_uetvid',
    's.pinimg.com/ct/core.js' => '_pin_unauth',
    'static.ads-twitter.com/uwt.js' => '_twclid',
    'static.criteo.net/js/ld/ld.js' => 'cto_bundle',
    'www.dwin1.com/1001.js' => '_aw_m_1001',
    'js.adsrvr.org/up_loader.1.1.0.js' => 'TDID',
    'chimpstatic.com/mcjs-connected/js/users/abcdef1234/abcdef1234.js' => 'MCPopupClosed',
    'cdn.brevo.com/js/sdk-loader.js' => 'sib_cuid',
    'w.soundcloud.com/player/?url=https%3A%2F%2Fapi.soundcloud.com%2Ftracks%2F293' => 'sc_anonymous_id',
    'platform.twitter.com/widgets.js' => 'personalization_id',
    'bandcamp.com/EmbeddedPlayer/album=123/size=large/' => 'client_id',
    'www.provenexpert.com/widget/test.js' => 'PE_SESSION',
    'userlike-cdn-widgets.s3-eu-west-1.amazonaws.com/1234567890abcdef.js' => 'uslk_umm_abcdef',
    'calendly.com/demo/meeting' => '_calendly_session',
];
$seen = [];
foreach ($fixtures as $path => $cookie) {
    $target = \Kueste\Consent\probe_target('https://' . $path . (str_contains($path, '?') ? '&' : '?') . 'secret=omit#omit');
    $check($target && $target[1] === 'https://' . $path, 'Unexpected target ' . $path);
    $id = $target[0];
    $seen[$id] = true;
    $headers = new \WpOrg\Requests\Response\Headers();
    $headers['date'] = 'Wed, 01 Jan 2025 00:00:00 GMT';
    $headers['set-cookie'] = 'unrelated=secret; Max-Age=5';
    $headers['set-cookie'] = $cookie . '=secret; Expires=Wed, 01 Jan 2025 01:00:00 GMT; HttpOnly';
    $response = ['response'=>['code'=>200], 'headers'=>$headers];
    $values = \Kueste\Consent\provider_seconds($id, $response);
    $check(array_values($values) === [3600], 'Cookie mapping ' . $path);
    $check(!preg_match('/secret|abcdef|1001/', wp_json_encode($values)), 'Identifier leaked');
    $headers['set-cookie'] = $cookie . '=; Max-Age=0';
    $check(!\Kueste\Consent\provider_seconds($id, $response), 'Cookie deleted');
}
$check(count($seen) === 14 && !array_diff_key(\Kueste\Consent\measurement_profiles(), $seen), 'Missing fixture');
foreach (['http://bat.bing.com/bat.js', 'https://bat.bing.com.evil.test/bat.js', 'https://bat.bing.com/action/0',
    'https://x@bat.bing.com/bat.js', 'https://bat.bing.com:8080/bat.js', 'https://calendly.com/cancellations/demo',
    'https://calendly.com/demo/../test', 'https://w.soundcloud.com/player/?url=https://api.soundcloud.com/tracks/1%3Fsecret_token%3Dprivate',
    'https://w.soundcloud.com/player/?url=https://other.example/track/1', 'https://127.0.0.1/bat.js'] as $url) {
    $check(!\Kueste\Consent\probe_target($url), 'Unsafe target');
}
$check(!\Kueste\Consent\measurement_owner('client_id'), 'Generic first-party name');
$check(\Kueste\Consent\lifetime_name('aw123456') === 'aw#', 'Unmasked affiliate ID');
$check(\Kueste\Consent\lifetime_name('uslk_umm_abcdef') === 'uslk_umm_*', 'Unmasked chat ID');
$old = get_option('kvc_provider_ttls');
$post = 0;
$calls = 0;
$mock = static function ($pre, $args, $url) use (&$calls, $check) {
    ++$calls;
    $check($url === 'https://w.soundcloud.com/player/?url=https%3A%2F%2Fapi.soundcloud.com%2Ftracks%2F293' && $args['sslverify'] && !$args['cookies'] && !$args['redirection'], 'Request isolation');
    return ['response'=>['code'=>200], 'headers'=>['set-cookie'=>['sc_anonymous_id=secret; Max-Age=7200']]];
};
try {
    delete_option('kvc_provider_ttls');
    $html = '<iframe src="https://w.soundcloud.com/player/?url=https%3A%2F%2Fapi.soundcloud.com%2Ftracks%2F293&amp;secret=omit"></iframe>';
    $post = wp_insert_post(['post_type'=>'page', 'post_status'=>'publish', 'post_title'=>'KVC fixture', 'post_content'=>$html]);
    $job = [];
    \Kueste\Consent\collect_measurements($html, $post, $job);
    $check(!str_contains(wp_json_encode($job), 'secret'), 'URL in queue');
    add_filter('pre_http_request', $mock, -100, 3);
    $check(\Kueste\Consent\probe_batch($job) && !\Kueste\Consent\probe_batch($job), 'Queue');
    \Kueste\Consent\collect_measurements($html, $post, $job);
    $check(!\Kueste\Consent\probe_batch($job) && $calls === 1, 'Cooldown');
    $report = \Kueste\Consent\provider_results();
    $check(!str_contains(wp_json_encode($report), 'secret'), 'Cookie value retained');
    $profiles = \Kueste\Consent\extra_profiles();
    $applied = \Kueste\Consent\apply_provider_durations($profiles, $report, []);
    $check(str_contains($applied['kvc-soundcloud']['duration'], '2 Std.') && !str_contains($applied['kvc-soundcloud']['duration'], '10 Jahre'), 'Provider replacement');
    $check(\Kueste\Consent\apply_provider_durations($profiles, $report, ['kvc-soundcloud'=>['duration'=>'manual']]) === $profiles, 'Manual override');
} finally {
    remove_filter('pre_http_request', $mock, -100);
    if ($post) wp_delete_post($post, true);
    if ($old === false) delete_option('kvc_provider_ttls');
    else update_option('kvc_provider_ttls', $old, false);
}
echo "14 provider fixtures, response metadata, isolation, queue and expiry OK\n";
