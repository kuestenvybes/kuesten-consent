<?php
// wp eval-file tests/frame-browser.php in a fresh CLI process on a disposable site.
defined('WP_CLI') && WP_CLI || exit;
$check = static function ($condition, string $message) {
    if (!$condition) throw new RuntimeException($message);
};
$origin = 'https://publisher.example';
$check(\Kueste\Consent\frame_recipients($origin . ' vuid,player') === [$origin => ['vuid', 'player']], 'Recipient parsing');
foreach (['*', 'http://publisher.example', 'https://*.example', $origin . '/private', $origin . ':444', 'https://user@publisher.example'] as $bad) {
    $check(\Kueste\Consent\frame_recipients($bad . ' player') === null, 'Origin accepted');
}
foreach (['wp_logged_in', 'wordpress_secret', 'kvc_choice_1', '*', '_ga_*', 'PHPSESSID', 'id123456789'] as $bad) {
    $check(\Kueste\Consent\frame_recipients($origin . ' ' . $bad) === null, 'Sensitive pattern accepted');
}
global $wpdb;
$old = get_option('kvc_frame_browser');
$token = bin2hex(random_bytes(32));
$receipt = wp_generate_uuid4();
$table = \Kueste\Consent\register_table();
try {
    delete_option('kvc_frame_browser');
    $policy = \Kueste\Consent\policy_version();
    $check($wpdb->insert($table, [
        'receipt' => $receipt, 'token_hash' => hash('sha256', $token),
        'recorded' => time(), 'policy' => $policy, 'decision' => 'custom',
        'selection' => wp_json_encode(['vimeo'=>true, 'youtube'=>false]), 'disclosure' => wp_json_encode(['scopes'=>['vimeo'=>\Kueste\Consent\service_scope('vimeo')]]),
    ]), 'Test consent');
    $_COOKIE[\Kueste\Consent\cookie_name()] = $token;
    $valid = ['id'=>'vimeo', 'host'=>'player.vimeo.com', 'source'=>'initial', 'name'=>'vuid',
        'seconds'=>300, 'value'=>'private', 'url'=>'private'];
    \Kueste\Consent\store_frame_browser([
        ['host'=>'vimeo.com.example'] + $valid,
        ['name'=>'other'] + $valid,
        ['seconds'=>0] + $valid,
        ['source'=>'header'] + $valid,
        ['id'=>'youtube','host'=>'www.youtube.com','name'=>'YSC'] + $valid,
        ['name'=>['vuid']] + $valid,
    ]);
    $check(!\Kueste\Consent\frame_browser_rows(), 'Invalid report stored');
    \Kueste\Consent\store_frame_browser([$valid, ['source'=>'change', 'seconds'=>-1] + $valid]);
    $rows = \Kueste\Consent\frame_browser_rows();
    $check(count($rows) === 2 && !str_contains(wp_json_encode($rows), 'private'), 'Metadata filtering');
    $home = static fn() => 'https://www.vimeo.com/';
    add_filter('home_url', $home);
    try {
        $shared = ['source'=>'shared', 'scope'=>'vimeo.com'] + $valid;
        \Kueste\Consent\store_frame_browser([
            ['scope'=>'com'] + $shared,
            ['scope'=>'player.vimeo.com'] + $shared,
            ['scope'=>'meo.com'] + $shared,
            ['scope'=>null] + $shared,
            ['host'=>'www.vimeo.com'] + $shared,
        ]);
        $check(count(\Kueste\Consent\frame_browser_rows()) === 2, 'Invalid shared scope');
        \Kueste\Consent\store_frame_browser([$shared]);
        $saved = \Kueste\Consent\frame_browser_rows();
        $check(count($saved) === 3 && !str_contains(wp_json_encode($saved), 'private'), 'Shared metadata isolation');
    } finally {
        remove_filter('home_url', $home);
    }
    $check(\Kueste\Consent\policy_version() === $policy, 'Policy changed');
    ob_start();
    \Kueste\Consent\render_frame_browser();
    $panel = ob_get_clean();
    $check(str_contains($panel,'5 Min.') && str_contains($panel,'Sitzung'), 'Admin display');
    update_option('kvc_frame_browser', [['time'=>time()-31*DAY_IN_SECONDS]], false);
    $check(!\Kueste\Consent\frame_browser_rows(), 'Old data');
    echo "Frame origin validation, consent, privacy, expiration and UI OK\n";
} finally {
    $wpdb->delete($table, ['receipt'=>$receipt]);
    unset($_COOKIE[\Kueste\Consent\cookie_name()]);
    if ($old === false) delete_option('kvc_frame_browser');
    else update_option('kvc_frame_browser', $old, false);
}
