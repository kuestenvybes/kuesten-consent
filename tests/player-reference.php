<?php
defined('WP_CLI') && WP_CLI || exit;
use function Kueste\Consent\{player_reference,player_reference_decode,refresh_player_reference,render_player_reference};
$key = 'kvc_player_reference';
$backup = get_option($key);
$check = static function ($ok) { if (!$ok) throw new RuntimeException('Reference assertion failed: ' . debug_backtrace()[0]['line']); };
$calls = 0;
$mock = static function ($pre, $args, $url) use (&$calls, &$payload, $check) {
    ++$calls;
    $check($args['redirection'] === 0 && $args['cookies'] === [] && $args['user-agent'] === 'KuestenConsent-Reference');
    return ['response'=>['code'=>200], 'body'=>wp_json_encode($payload)];
};
add_filter('pre_http_request', $mock, -100, 3);
try {
    delete_option($key);
    refresh_player_reference();
    $payload = player_reference();
    $check(!$calls && count($payload['players']) === 3);
    $payload['time'] = time()+1;
    $payload['players']['player.vimeo.com']['cookies'][0]['value'] = 'secret';
    update_option($key, ['enabled'=>true], false);
    $check(has_action('kvc_daily', 'Kueste\\Consent\\refresh_player_reference') !== false);
    refresh_player_reference();
    $check($calls === 1 && player_reference()['time'] === $payload['time'] && !str_contains(wp_json_encode(get_option($key)), 'secret'));
    $payload['players']['player.vimeo.com']['cookies'][0]['name'] = '<script>';
    refresh_player_reference();
    $check(get_option($key)['failed'] && player_reference()['time'] === $payload['time']);
    $check(!player_reference_decode('{}') && !player_reference_decode('bad'));
    ob_start();
    render_player_reference(['documents'=>[[1,2,'player.vimeo.com']]]);
    $panel = ob_get_clean();
    foreach (['Im Website-Scan gefunden','Abgleich fehlgeschlagen','HttpOnly','Partitioniert','Sitzung','vuid'] as $label) $check(str_contains($panel,$label));
    echo "Player reference, opt-in, metadata filtering, fallback and display OK\n";
} finally {
    remove_filter('pre_http_request', $mock, -100);
    if ($backup === false) delete_option($key); else update_option($key, $backup, false);
}
