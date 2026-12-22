#!/usr/bin/env bash
# Private CLI test. No test plugin installed or activated in the site database.
set -eu
: "$KVC_WP_ROOT" "$KVC_HOST"
test -f "$KVC_WP_ROOT/wp-load.php"
work=$(mktemp -d)
cd "$work"
mkdir plugins sink
for item in "$KVC_WP_ROOT"/wp-content/plugins/*;do
    if test "$(basename "$item")" = kuesten-consent && test -n "${KVC_STAGE:-}";then
        ln -s "$KVC_STAGE" plugins/kuesten-consent
    else
        ln -s "$item" plugins/
    fi
done
mkdir plugins/kvc-entry-test
cat > plugins/kvc-entry-test/plugin.php <<'PHP'
<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/helper.php';
require_once __DIR__.'/helper.php';
PHP
cat > plugins/kvc-entry-test/helper.php <<'PHP'
<?php
defined('ABSPATH') || exit;
if (!function_exists('kvc_example_helper')) {
function kvc_example_helper($url) {
    $h=\curl_init($url);
    \curl_setopt_array($h,[CURLOPT_TIMEOUT=>2,CURLOPT_RETURNTRANSFER=>true,CURLOPT_PROXY=>'']);
    return \curl_exec($h);
}
}
PHP
cat > plugins/kvc-entry-test/entry-test.php <<'PHP'
<?php
/** Plugin Name: KVC isolated entry test */
if (PHP_SAPI!=='cli') exit;
define('KVC_SAMPLE_PATH',__DIR__.'/');
require KVC_SAMPLE_PATH.'plugin.php';
if (__FILE__!==WP_PLUGIN_DIR.'/kvc-entry-test/entry-test.php' || $plugin!==__FILE__) throw new RuntimeException('Scope mismatch');
$entryRuns=($entryRuns ?? 0)+1;
$entryBase='http://127.0.0.1:38182/';
$entryHandle=\curl_init($entryBase.'control');
\curl_setopt_array($entryHandle,[CURLOPT_TIMEOUT=>2,CURLOPT_RETURNTRANSFER=>true,CURLOPT_PROXY=>'']);
\curl_exec($entryHandle);
\curl_setopt($entryHandle,CURLOPT_URL,$entryBase.'matomo.php');
\curl_exec($entryHandle);
function kvc_example_sender($url) {
    $h=curl_init();
    curl_setopt_array($h,[CURLOPT_URL=>$url,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>2,CURLOPT_PROXY=>'']);
    return curl_exec($h);
}
PHP
cat > test.php <<'PHP'
<?php
if (PHP_SAPI!=='cli') exit;
define('WP_PLUGIN_DIR',__DIR__.'/plugins');
if (getenv('KVC_HOST')!=='127.0.0.1:8899') define('DISABLE_WP_CRON',true);
$_SERVER['HTTP_HOST']=getenv('KVC_HOST');
$_SERVER['HTTPS']='on';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/';
$_COOKIE['kvc_choice_1']=trim(stream_get_contents(STDIN));
function test_hook($name,$callback) {
    $GLOBALS['wp_filter'][$name][9999][]=['accepted_args'=>2,'function'=>$callback];
}
test_hook('option_active_plugins',static function ($active) {
    $active[]='kvc-entry-test/entry-test.php';
    return $active;
});
test_hook('option_kvc_sources',static function ($rows) {
    $rows['Plugin · kvc-entry-test/entry-test.php']['sender_files']['helper.php']=hash_file('sha256',WP_PLUGIN_DIR.'/kvc-entry-test/helper.php');
    return $rows;
});
test_hook('plugin_loaded',static function ($file) {
    if ($file===WP_PLUGIN_DIR.'/kvc-entry-test/entry-test.php') $GLOBALS['entryObserved']=true;
});
foreach (['active_plugins','kvc_sources','kvc_guard_plan','kvc_inventory','kvc_blocks','kvc_host_activity','kvc_server'] as $name)
    test_hook('pre_update_option_'.$name,static fn($new,$old)=>$old);
if ($argv[1]==='local') test_hook('pre_option_kvc_guard_preferences',static fn()=>['enabled'=>true,'overrides'=>[]]);
require getenv('KVC_WP_ROOT').'/wp-load.php';
if (Kueste\Consent\VERSION!=='1.18.0') throw new RuntimeException('Unexpected version');
if (empty($entryObserved) || ($entryRuns ?? 0)!==1) throw new RuntimeException('Plugin order or identity');
$expected=$argv[1]==='custom';
if ($argv[1]!=='local' && (Kueste\Consent\allowed('iawp')!==$expected || !array_key_exists('iawp',Kueste\Consent\choices()))) throw new RuntimeException('Receipt');
add_filter('home_url',static fn()=>'http://127.0.0.1:38182');
kvc_example_sender($entryBase.'wp-json/iawp/search');
kvc_example_sender($entryBase.'matomo.php');
kvc_example_sender($entryBase.'functional');
kvc_example_helper($entryBase.'nested/wp-json/iawp/search');
kvc_example_helper($entryBase.'nested/matomo.php');
kvc_example_helper($entryBase.'nested/functional');
$actual=file(__DIR__.'/requests',FILE_IGNORE_NEW_LINES);
echo 'Entry '.(Kueste\Consent\EntryReader::$status['kvc-entry-test/entry-test.php'] ?? 'missing').' hits '.implode(' ',$actual)."\n";
if ($actual!==($expected?['/control','/wp-json/iawp/search','/functional','/nested/wp-json/iawp/search','/nested/functional']:['/control','/functional','/nested/functional'])) exit(4);
PHP
cat > sink/index.php <<'PHP'
<?php
if (PHP_SAPI!=='cli-server'||$_SERVER['REMOTE_ADDR']!=='127.0.0.1')exit;
file_put_contents(dirname(__DIR__).'/requests',$_SERVER['REQUEST_URI']."\n",FILE_APPEND|LOCK_EX);
echo 'ok';
PHP
: > requests
php -S 127.0.0.1:38182 -t sink sink/index.php >listen.log 2>&1 & pid=$!
trap 'kill "$pid" 2>/dev/null || true' EXIT
sleep 1;kill -0 "$pid"
if test "$KVC_HOST" = '127.0.0.1:8899';then php test.php local </dev/null;exit;fi

cat > choices.py <<'PY'
import json,urllib.parse as p,urllib.request as u,re,subprocess
import os
root="https://"+os.environ["KVC_HOST"]
headers={'Origin':root,'X-KVC':'1','User-Agent':'KVC QA'}
def call(path,body=None):
    with u.urlopen(u.Request(root+path,body,headers),timeout=15) as r:
        return r.read().decode()
for mode in ('reject','custom','reject'):
    data=call('/')
    attrs=re.search('id="kvc-interface"([^>]+)>',data)[1]
    d=dict(re.findall('data-([a-z]+)="([^"]*)"',attrs))
    names=re.findall('type="checkbox" name="([^"]+)"',data.split('id="kvc-interface"')[1].split('</form>')[0])
    assert 'iawp' in names and d['cookie']=='kvc_choice_1'
    form=dict(action='kvc_record',_ajax_nonce=d['nonce'],previous=d['previous'],event=d['event'],policy=d['version'],mode=mode,selection=json.dumps({n:mode=='custom' and n=='iawp' for n in names}))
    result=json.loads(call('/wp-admin/admin-ajax.php',p.urlencode(form).encode()))
    assert result['success']
    token=result['data']['token']
    headers['Cookie']=d['cookie']+'='+token
    print(mode,flush=True)
    open('requests','w').close()
    subprocess.run(['php','test.php',mode],input=token.encode(),check=True)
PY
python3 choices.py
