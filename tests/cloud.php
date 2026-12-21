<?php
// wp eval-file tests/cloud.php on a disposable test site. All HTTP calls are intercepted.
defined('WP_CLI') && WP_CLI || exit;
$check = static function ($condition, string $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$token = bin2hex(random_bytes(24));
$config = ['enabled' => true, 'opt_in' => true, 'account' => str_repeat('a', 32), 'limit' => 2,
    'secret' => \Kueste\Consent\cloud_secret($token)];
$check(!str_contains($config['secret'], $token), 'Token stored in clear');
$check(\Kueste\Consent\cloud_token($config['secret']) === $token, 'Secret did not round-trip');
$check(\Kueste\Consent\cloud_token('bad') === '', 'Invalid secret accepted');
$requests = $closed = 0;
$status = 200;
$mock = static function ($pre, $args, $url) use ($check, $token, &$requests, &$closed, &$status) {
    $base = 'https://api.cloudflare.com/client/v4/accounts/' . str_repeat('a', 32) . '/browser-run/';
    if (!str_starts_with($url, $base)) {
        return new WP_Error('disabled');
    }
    $check($args['headers']['Authorization'] === 'Bearer ' . $token && !$args['redirection'], 'Invalid credentials or redirect policy');
    if ($args['method'] === 'DELETE') {
        $check($url === $base . 'devtools/browser/testsession', 'Unexpected session');
        ++$closed;
        return ['response' => ['code' => 200]];
    }
    ++$requests;
    $body = json_decode($args['body'], true);
    $check($url === $base . 'script?keep_alive=10000' && $body['library'] === 'playwright', 'Unexpected API');
    $check(!str_contains($body['code'], $token) && !str_contains($body['code'], 'private=') &&
        !str_contains($body['code'], '__KVC_FRAME__'), 'Unsafe browser payload');
    return [
        'response' => ['code' => $status], 'headers' => ['cf-browser-session-id' => 'testsession'],
        'body' => wp_json_encode(['success' => true, 'result' => ['loaded' => true,
            'hosts' => ['dynamic.example.test'], 'limited' => false]]),
    ];
};
add_filter('pre_http_request', $mock, -100, 3);
$names = ['cloud_usage', 'cloud_state', 'cloud_pairs', 'cloud_hosts', 'replay_runs', 'replay_lease'];
$old = [];
foreach ($names as $name) {
    $old[$name] = get_option('kvc_' . $name);
    delete_option('kvc_' . $name);
}
$prior_user = get_current_user_id();
$id = 0;
try {
    wp_set_current_user(1);
    $url = 'https://player.vimeo.com/video/123';
    $id = wp_insert_post(['post_title' => 'KVC test', 'post_status' => 'publish',
        'post_content' => '<iframe src="' . $url . '?private=123"></iframe>']);
    wp_set_current_user(0);
    $key = hash('sha256', $url);
    add_filter('pre_option_kvc_cloud', static fn() => $config);
    add_filter('pre_option_kvc_frame_html', static fn() => ['documents' => [$key => [$id, 0, 'player.vimeo.com']]]);
    add_filter('pre_schedule_event', static fn($pre, $event) => $event->hook === 'kvc_cloud_tick' ? true : $pre, 10, 2);
    do_action('kvc_cloud_tick');
    $check($requests === 1 && $closed === 1 && isset(get_option('kvc_cloud_hosts')['dynamic.example.test']), 'No cloud result');
    $check(get_option('kvc_replay_runs')[$key]['state'] === 'done', 'Queue not completed');
    do_action('kvc_cloud_tick');
    $check($requests === 1, 'Duplicate job');
    delete_option('kvc_replay_runs');
    $status = 403;
    do_action('kvc_cloud_tick');
    $check(get_option('kvc_cloud_state')['error'] === 'auth' && $requests === 2, 'Authentication failure unhandled');
    delete_option('kvc_replay_runs');
    delete_option('kvc_cloud_state');
    do_action('kvc_cloud_tick');
    $check($requests === 2, 'Exceeded daily limit');
    echo "Cloud queue, API, cleanup, authentication and quota OK\n";
} finally {
    if ($id) wp_delete_post($id, true);
    wp_set_current_user($prior_user);
    foreach ($old as $name => $value) {
        if ($value === false) delete_option('kvc_' . $name);
        else update_option('kvc_' . $name, $value, false);
    }
}
