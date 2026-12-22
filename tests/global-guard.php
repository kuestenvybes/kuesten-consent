<?php
namespace Kueste\Consent;
defined('WP_CLI') && WP_CLI || exit;
$verify=static function ($ok,$what) { if (!$ok) throw new \RuntimeException($what); };
$plugin='kuesten-consent/kuesten-consent.php';
$relative='tests/fixtures/global-class.php';
$path=realpath(WP_PLUGIN_DIR.'/kuesten-consent/'.$relative);
$code=file_get_contents($path);
$class='KvcExample\Transport';
$scan=scan_curl_component($path);
$digest=$scan['global_classes'][$class][1] ?? '';
$verify($digest===hash('sha256',$code),'scan');
$verify(global_transport_body($class,$code.' ',$digest)===null,'changed');
$verify(global_match([[$class,$plugin,'wrong.php',$digest]],$path)===null,'different owner');
$verify(substr_count(global_transport_body($class,$code,$digest),'guarded_curl_')===5,'token replacement');
foreach (['$this->curl_exec($h);','self::curl_exec($h);','echo "curl_exec(";','/* curl_exec() */'] as $negative) {
    $verify(!global_transport_plan('<?php class Example { function x(){ '.$negative.' } }'),'false positive');
}
foreach (['inventory','host_activity','blocks','probe','retained','curl','candidates','server'] as $name)
    add_filter('pre_update_option_kvc_'.$name,static fn($new,$old)=>$old,PHP_INT_MAX,2);
TransportReader::scanned([[$class,$plugin,$relative,$digest]],$path);
$verify(isset(TransportReader::$loaded[$class]),'load');
$h=curl_init('http://127.0.0.1:1/matomo.php');
curl_setopt($h,CURLOPT_TIMEOUT,1);
$verify($class::direct($h)===false && curl_errno($h)===0,'direct');
$verify($class::alias($h)===false && curl_errno($h)===0,'alias');
$m=curl_multi_init();
$verify($class::parallel($m,$h,'')===CURLM_BAD_EASY_HANDLE,'early');
curl_setopt($h,CURLOPT_URL,'http://127.0.0.1:1/control');
$verify($class::parallel($m,$h,'http://127.0.0.1:1/matomo.php')===CURLM_OK && !curl_multi_info_read($m),'late');
$verify(guard_measurement('https://www.google-analytics.com/r/collect')==='google-analytics','measurement');
echo "Global scan, aliases, named parameters, hash, multi and late changes OK\n";
