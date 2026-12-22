<?php
// wp eval-file tests/frame-lifetimes.php on a disposable WordPress site. No external traffic.
defined('WP_CLI') && WP_CLI || exit;
$check = static function ($condition, string $message) {
    if (!$condition) throw new RuntimeException($message);
};
$player = 'https://open.spotify.com/embed/track/4cOdK2wGLETKBW3PvgPWqT';
$video = 'https://player.vimeo.com/video/123';
$child = 'https://www.youtube.com/embed/abcd1234';
foreach ([$player . '/more', str_replace('https:', 'http:', $player), str_replace('open.', 'a@open.', $player),
    str_replace('spotify.com', 'spotify.com.example.org', $player)] as $invalid) {
    $check(\Kueste\Consent\public_player_url($invalid) === null, 'Invalid public player accepted');
}
$requests = [];
$mock = static function ($pre, $args, $url) use (&$requests, $check, $video, $child, $player) {
    $check(!$args['cookies'] && !$args['redirection'] && !str_contains($url, 'secret'), 'Request privacy');
    $requests[] = $url;
    $type = 'text/html';
    if ($url === $video) {
        $body = <<<'HTML'
<iframe sandbox src="https://www.youtube.com/embed/abcd1234?private=secret"></iframe>
<iframe sandbox src="https://evil.example/"></iframe>
<script>
const age = 7200;
function later(seconds) {document.cookie = 'delayed=secret; Max-Age=' + seconds;}
setTimeout(later, 500, age);
document.cookie = 'gone=secret;Max-Age=0';
document.cookie = 'uncertain=secret;Max-Age=' + unknownDuration;
document.cookie = 'session=secret; Secure';
cookieStore.set({name:'store', value:'secret', expires:Date.now()+60000});
Cookies.set('days','secret',{expires:7});
</script><script src="/test.js?private=secret"></script>
HTML;
        $lines = ['vuid=secret; HttpOnly; Expires=Wed, 01 Jan 2025 01:00:00 GMT',
            'removed=secret; Max-Age=7200', 'removed=; Max-Age=0',
            'wp_woocommerce_session_private=secret', 'id123456789012345678=secret'];
    } elseif ($url === $child) {
        $body = '<iframe src="https://player.vimeo.com/video/789"></iframe>';
        $lines = ['YSC=secret; Secure; HttpOnly; Partitioned'];
    } elseif ($url === 'https://player.vimeo.com/test.js') {
        $type = 'application/javascript';
        $body = 'document.cookie="asset=secret; Max-Age=30";';
        $lines = ['scriptcookie=secret; Max-Age=90'];
    } elseif ($url === $player) {
        $body = '<html></html>';
        $lines = ['sp_t=secret; Max-Age=31536000; Expires=Wed, 01 Jan 2025 00:00:01 GMT'];
    } else throw new RuntimeException('Unexpected target');
    return ['response'=>['code'=>200], 'body'=>$body,
        'headers'=>['date'=>'Wed, 01 Jan 2025 00:00:00 GMT', 'content-type'=>$type, 'set-cookie'=>$lines]];
};
$backup = [];
foreach (['frame_html','frame_resources','script_hints','server','host_activity','wp_curl','wp_curl_attempt'] as $name) {
    $backup[$name] = get_option('kvc_' . $name);
}
$post = 0;
try {
    $html = '<iframe sandbox src="' . $video . '?token=secret"></iframe><iframe sandbox src="' . $player . '?token=secret"></iframe>';
    $post = wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Isolated test','post_content'=>$html]);
    $job = [];
    \Kueste\Consent\collect_frames($html, $post, $job);
    \Kueste\Consent\collect_measurements($html, $post, $job);
    add_filter('pre_http_request', $mock, -100, 3);
    for ($i = 0; $i < 5; $i++) {
        if (!\Kueste\Consent\probe_batch($job) && !\Kueste\Consent\scan_frame_batch($job)) break;
    }
    $scan = get_option('kvc_frame_html');
    $check($i < 5 && count($requests) === 4 && count($scan['children']) === 1, 'Scan bounds');
    $check(!preg_match('/secret|private|uncertain|gone|removed|1234567890/', wp_json_encode($scan)), 'Unexpected metadata');
    $values = array_column($scan['lifetimes'], 'seconds', 'name');
    foreach (['sp_t'=>31536000,'vuid'=>3600,'scriptcookie'=>90,'delayed'=>7200,'store'=>60,'days'=>604800,
        'session'=>-1,'YSC'=>-1,'asset'=>30] as $name=>$seconds) {
        $check(($values[$name] ?? null) === $seconds, 'Missing ' . $name);
    }
    $rules = \Kueste\Consent\catalog();
    $derived = \Kueste\Consent\apply_frame_durations($rules, $scan, []);
    $check(str_contains($derived['kvc-spotify']['duration'], '365 Tage'), 'Missing player disclosure');
    $check(str_contains($derived['vimeo']['duration'], '1 Std.'), 'Missing frame disclosure');
    $check($derived['youtube'] === $rules['youtube'], 'Child changed primary profile');
    $check(!str_contains($derived['vimeo']['duration'], 'delayed'), 'Untrusted code published');
    $check(\Kueste\Consent\apply_frame_durations($rules, $scan, ['vimeo'=>['duration'=>'Manual']])['vimeo'] === $rules['vimeo'], 'Manual override');
    $check(\Kueste\Consent\apply_frame_durations($rules, ['time'=>1] + $scan, []) === $rules, 'Old observations');
    ob_start();
    \Kueste\Consent\render_frame_lifetimes();
    $panel = ob_get_clean();
    $check(str_contains($panel, 'Quelltexthinweis') && str_contains($panel, 'Unterframe'), 'Admin summary');
    echo "Isolated frame HTTP, inline and external JS, masking, nesting, disclosure and admin UI OK\n";
} finally {
    remove_filter('pre_http_request', $mock, -100);
    if ($post) wp_delete_post($post, true);
    foreach ($backup as $key=>$value) {
        if ($value === false) delete_option('kvc_' . $key);
        else update_option('kvc_' . $key, $value, false);
    }
}
