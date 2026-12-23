<?php
namespace Kueste\Consent;
defined('WP_CLI') && WP_CLI || exit;
$verify = static function ($ok, $case) { if (!$ok) throw new \RuntimeException($case); };
$user = get_current_user_id();
$old = get_option('kvc_release_status');
$version = '9.10.0';
$mode = 'normal';
$calls = 0;
$mock = static function ($pre, $args, $url) use (&$calls, &$mode, &$version, $verify) {
    $verify(str_starts_with($url,'https://api.github.com/repos/'.RELEASE_REPO.'/releases/'), 'Unexpected URL');
    $verify(!$args['redirection'] && !$args['cookies'] && !str_contains($args['user-agent'], home_url()), 'Request privacy');
    $calls++;
    if ($mode === 'offline') return new \WP_Error('timeout');
    if ($mode === 'invalid') return ['response'=>['code'=>200],'body'=>'{}'];
    $v = str_ends_with($url, '/latest') ? $version : VERSION;
    $name = 'kuesten-consent-'.$v.'.zip';
    return ['response'=>['code'=>200],'body'=>wp_json_encode([
        'tag_name'=>'v'.$v, 'draft'=>false,'prerelease'=>$mode==='preview',
        'published_at'=>'2026-12-22T14:11:39Z',
        'body'=>"## Titel\n- **Erste** Änderung\n- [Infos](https://example.org) <script>alert(1)</script>\n- Test\n- Vier\n- Fünf",
        'assets'=>[['name'=>$name,'state'=>'uploaded','digest'=>'sha256:'.str_repeat('a',64),'browser_download_url'=>$mode==='foreign' ? 'https://example.org/file.zip' : RELEASE_PAGE.'/download/v'.$v.'/'.$name]],
    ])];
};
add_filter('pre_http_request', $mock, -100, 3);
try {
    delete_option('kvc_release_status');
    $state = release_status();
    $verify($calls===2 && $state['published'] && !$state['failed'], 'Dates');
    ob_start(); admin_header('system'); system_info_page(); $html=ob_get_clean();
    $verify($calls===2 && str_contains($html,'Update auf 9.10.0') && str_contains($html,'Systeminfos · Update') && str_contains($html,'/download/v9.10.0/kuesten-consent-9.10.0.zip'), 'Update + cache');
    $verify(count($state['latest']['notes'])===4 && !str_contains($html,'alert(1)') && !str_contains($html,'example.org'), 'Plain summary');
    $verify(installable_release($state['latest']), 'Validated asset');
    $verify(!str_contains($html,'WooCommerce'), 'Optional shop row');
    wp_set_current_user(0);
    $verify(!can_install_release() && is_wp_error(install_latest_release($state['latest'])), 'No privileges');
    wp_set_current_user(get_users(['role'=>'administrator','fields'=>'ID','number'=>1])[0]);
    ob_start(); system_info_page(); $html=ob_get_clean();
    $verify(str_contains($html,'Update auf 9.10.0 installieren'), 'Install button');
    $verify(!installable_release(['sha256'=>'']+$state['latest']), 'No digest');
    $verify(!installable_release(['download'=>'https://example.org/other.zip']+$state['latest']), 'Foreign URL');
    $verify(!installable_release(['version'=>VERSION]+$state['latest']), 'Same version');
    $verify(install_release_package($state['latest'], __FILE__)->get_error_code()==='kvc_package','Checksum mismatch');
    $verify(install_latest_release(['sha256'=>str_repeat('b',64)]+$state['latest'])->get_error_code()==='kvc_changed','Changed release');
    $mode='offline';
    $failed=release_status(true);
    $verify($failed['failed'] && $failed['latest']===$state['latest'] && $failed['checked']===$state['checked'], 'Last known release');
    ob_start(); system_info_page(); $html=ob_get_clean();
    $verify(!str_contains($html,'kvc_install_release'), 'Stale package');
    foreach (['preview','invalid'] as $mode) $verify(github_release()===null,'Invalid release');
    $mode='foreign';
    $verify(github_release()['download']==='', 'Unexpected download host');
    $mode='normal';$version=VERSION;
    release_status(true);
    ob_start(); system_info_page(); $html=ob_get_clean();
    $verify(str_contains($html,'ist aktuell') && !str_contains($html,'als ZIP herunterladen'),'Current release');
    $mode='offline';delete_option('kvc_release_status');
    $verify(release_status()['latest']===null,'Offline start');
    echo "Systeminfos, release dates, cache, update, offline, summary and URL validation OK\n";
} finally {
    wp_set_current_user($user);
    remove_filter('pre_http_request',$mock,-100);
    if ($old===false) delete_option('kvc_release_status');
    else update_option('kvc_release_status',$old,false);
}
