#!/usr/bin/env bash
# Run only against your own single-site test shop with IA and Mollie, the completed scan and four pinned
# classes. Creates three consent records. No measurement data goes to a vendor.
set -eu
: "${KVC_WP_ROOT:?absolute path to the WordPress test site}"
: "${KVC_HOST:?test site HTTPS hostname}"
test -f "$KVC_WP_ROOT/wp-load.php"
export KVC_HOST KVC_WP_ROOT
work=$(mktemp -d)
cd "$work"
echo "Test files in $work"
cat > boot.php <<'PHP'
<?php
if (PHP_SAPI!=='cli') exit;

define('DISABLE_WP_CRON',true);
$_SERVER['HTTP_HOST']=getenv('KVC_HOST');
$_SERVER['HTTPS']='on';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['REQUEST_URI']='/';
$_COOKIE['kvc_choice_1']=trim(stream_get_contents(STDIN));
require getenv('KVC_WP_ROOT').'/wp-load.php';
PHP
cat > test.php <<'PHP'
<?php
// Test-only, private PHP CLI process with the four known transports and a local listener.
namespace Kueste\Consent;
if (PHP_SAPI!=='cli') exit(2);
require __DIR__.'/boot.php';
foreach (['inventory','host_activity','blocks','probe','retained','curl','candidates','server'] as $name)
    add_filter('pre_update_option_kvc_'.$name,static fn($new,$old)=>$old,PHP_INT_MAX,2);
$phase=$argv[1];
if (!array_key_exists('iawp',choices()) || allowed('iawp')!==($phase==='custom')) throw new \RuntimeException('Receipt mismatch');
add_filter('home_url',static fn()=>'http://127.0.0.1:38182');
$base='http://127.0.0.1:38182/';
$host='127.0.0.1:38182';
$compiler='Minify_JS_ClosureCompiler';
if(!class_exists($compiler)) TransportReader::load($compiler);
foreach(transport_profiles() as $c=>$p){
 if(!class_exists($c)||empty(TransportReader::$loaded[$c])) throw new \RuntimeException('Not loaded: '.$p[0]);
 echo $p[0]." guarded\n";
}
$clients=[
 'mollie'=>static function ($path) use($base) {
  $client=new \Mollie\Api\HttpAdapter\CurlMollieHttpAdapter();
  if (empty(TransportReader::$loaded[get_class($client)])) throw new \RuntimeException('Missing automatic guard');
  try {return $client->send('GET',$base.$path,[],null);}
  catch (\Mollie\Api\Exceptions\ApiException $e) {
    if (!str_ends_with(trim($e->getMessage()),'Curl error:') || !transport_denied($base.$path)) throw $e;
    throw new \RuntimeException('KVC: consent required');
  }
 },
 'unirest'=>static function ($path) use($base){
  $client=new \WPForms\Vendor\Unirest\HttpClient();
  $req=new \WPForms\Vendor\Unirest\Request\Request($base.$path);
  return $client->execute($req);
 },
 'stripe'=>static function ($path) use($base){
  $client=new \WPForms\Vendor\Stripe\HttpClient\CurlClient();
  return $client->request('get',$base.$path,[],[],false);
 },
 'mixpanel'=>static function ($path) use ($host) {
  $client=new \ConsumerStrategies_CurlConsumer(['host'=>$host,'endpoint'=>'/'.$path,'use_ssl'=>false,'num_threads'=>1,'fork'=>false,'timeout'=>3]);
  return $client->persist([['sample'=>1]]);
 },
 'compiler'=>static function ($path) use ($base){
  $client=new \Minify_JS_ClosureCompiler(['compilerUrl'=>$base.$path]);
  return $client->min('var sample=1;');
 },
];
if (getenv('KVC_BLOCKSY_TEST')==='1') {
    foreach (['helpers.php','request.php'] as $file) {
        if ((EntryReader::$status['blocksy-companion-pro/framework/helpers/'.$file] ?? '')!=='Mit Prüfung geladen')
            throw new \RuntimeException('Missing entry guard: '.$file);
    }
    if (ini_get('allow_url_fopen')) throw new \RuntimeException('Expected cURL branch');
    $clients=[
        'helper'=>static fn($path)=>\blocksy_companion_load_xml_file($base.$path),
        'request'=>static fn($path)=>(new \Blocksy\CurlRequest())->request($base.$path),
    ];
}
$ok=true;
foreach ($clients as $name=>$run) {
 foreach (['control','matomo.php','wp-json/iawp/search'] as $target) {
  $path=$name.'/'.$target;
  $expected=$target==='control'||($target==='wp-json/iawp/search' && $phase==='custom');
  $n=count(file(__DIR__.'/requests'));
  try { $run($path); }
  catch (\Throwable $e) {
    if($expected||!str_contains($e->getMessage(),'KVC: consent required')){echo get_class($e).' '.substr($e->getMessage(),0,120)."\n";$ok=false;}
  }
  $hits=count(file(__DIR__.'/requests'))-$n;
  echo $path.' hits '.$hits."\n";
  if($hits!==($expected?1:0))$ok=false;
 }
}
// The former unguarded counterexample, now run through PHP auto_prepend_file.
foreach (['control','matomo.php','wp-json/iawp/search'] as $target) {
    $count=count(file(__DIR__.'/requests'));
    $raw=\curl_init($base.'raw/'.$target);
    \curl_setopt_array($raw,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>3,CURLOPT_PROXY=>'']);
    \curl_exec($raw);
    $hits=count(file(__DIR__.'/requests'))-$count;
    echo 'standalone '.$target.' hits '.$hits."\n";
    $expected=$target==='control'||($phase==='custom' && $target==='wp-json/iawp/search');
    if($hits!==(int)$expected)$ok=false;
}
if(!$ok)exit(4);
PHP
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
    command=['php','-d','auto_prepend_file='+os.environ['KVC_WP_ROOT']+'/wp-content/plugins/kuesten-consent/standalone.php']
    if os.getenv('KVC_BLOCKSY_TEST')=='1':
        command+=['-d','allow_url_fopen=0']
    subprocess.run(command+['test.php',mode],input=token.encode(),check=True)
PY
mkdir -p sink
cat > sink/index.php <<'PHP'
<?php
if(PHP_SAPI!=='cli-server'||$_SERVER['REMOTE_ADDR']!=='127.0.0.1')exit;
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(!preg_match('~^/(helper|request|raw|mollie|unirest|stripe|mixpanel|compiler)/(control|matomo\.php|wp-json/iawp/search)$~D',$path)){http_response_code(404);exit;}
file_put_contents(dirname(__DIR__).'/requests',$path."\n",FILE_APPEND|LOCK_EX);
header('Content-Type: application/json');echo str_starts_with($path,'/mollie/')?'{}':'1';
PHP
: > requests
php -S 127.0.0.1:38182 -t sink sink/index.php >listen.log 2>&1 & pid=$!
trap 'kill "$pid" 2>/dev/null || true' EXIT
sleep 1;kill -0 "$pid"
export NO_PROXY=127.0.0.1 no_proxy=127.0.0.1
python3 choices.py
