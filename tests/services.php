<?php
// wp eval-file tests/services.php on a disposable WordPress site.
defined('WP_CLI') && WP_CLI || exit;
$check = static function ($condition, string $message) {
    if (!$condition) throw new RuntimeException($message);
};
$old = [];
foreach (['public_check', 'inventory', 'frames', 'server', 'curl', 'host_activity'] as $name) {
    $old[$name] = get_option('kvc_' . $name);
    delete_option('kvc_' . $name);
}
try {
    $links = '<a href="https://www.instagram.com/p/abc/">Instagram</a>
        <script>const available = "https://secure.gravatar.com/avatar/user";</script>
        <link rel="preconnect" href="https://s.w.org/">
        <script type="application/json">{"url":"https://graph.instagram.com/"}</script>';
    $check(!\Kueste\Consent\filter_html($links)[5], 'Link or config activated a service');
    $plugins = static fn($list) => array_merge((array) $list, ['hotjar/test.php']);
    add_filter('option_active_plugins', $plugins);
    $check(!isset(\Kueste\Consent\active_services([])['hotjar']), 'Plugin name activated service');
    remove_filter('option_active_plugins', $plugins);
    foreach (['graph.instagram.com', 'api.mollie.com', 'api.sendgrid.com', 'api.wordpress.org'] as $host) {
        $url = 'https://' . $host . '/v1/sample';
        $check(\Kueste\Consent\server_request(false, [], $url) === false, 'Server API blocked');
        \Kueste\Consent\record_curl_url($url);
        $check(isset(\Kueste\Consent\recent_host_activity()[$host]['server']), 'Server signal lost');
    }
    $check(empty(\Kueste\Consent\inventory()['services']), 'Server API activated a banner');
    $html = '<img src="https://secure.gravatar.com/avatar/abc">
        <iframe src="https://www.instagram.com/p/abc/embed/"></iframe>
        <img src="https://s.w.org/images/core/emoji/16/emoji.png">';
    [$out, , , , , $ids] = \Kueste\Consent\filter_html($html);
    $check(substr_count($out, 'data-kvc-blocked') === 3, 'Resource not blocked');
    $active = \Kueste\Consent\active_services(\Kueste\Consent\record_findings($ids, []));
    foreach (['gravatar-images', 'instagram-media', 'wordpress-emoji'] as $id) {
        foreach (['name','purpose','category','provider','privacy','recipients','duration','hosts'] as $field) {
            $check(!empty($active[$id][$field]), $id . ' missing ' . $field);
        }
        $check(!$active[$id]['essential'], 'Implicit exemption');
    }
    $check(in_array('instagram-media', array_keys(\Kueste\Consent\inventory()['services']), true), 'Missing persistent record');
    $n = 0;
    $mock = static function ($pre, $args, $url) use ($html, $check, &$n) {
        ++$n;
        $check(wp_parse_url($url, PHP_URL_HOST) === wp_parse_url(home_url(), PHP_URL_HOST)
            && !$args['redirection'] && !$args['cookies'], 'Unsafe public check');
        return ['response' => ['code' => 200], 'headers' => ['content-type' => 'text/html'], 'body' => $html];
    };
    add_filter('pre_http_request', $mock, -100, 3);
    do_action('kvc_public_check');
    remove_filter('pre_http_request', $mock, -100);
    $check($n > 0 && $n <= 3 && isset(\Kueste\Consent\inventory()['evidence']['instagram-media']['public']), 'Public page detection');
    $expired = static fn() => ['format' => 3, 'evidence' => ['youtube' => ['browser' => time() - 31 * DAY_IN_SECONDS]]];
    add_filter('pre_option_kvc_inventory', $expired);
    $check(!isset(\Kueste\Consent\inventory()['services']['youtube']), 'Expired evidence');
    remove_filter('pre_option_kvc_inventory', $expired);
    echo "Service activation, metadata, negative controls and expiration OK\n";
} finally {
    foreach ($old as $name => $value) {
        if ($value === false) delete_option('kvc_' . $name);
        else update_option('kvc_' . $name, $value, false);
    }
}
