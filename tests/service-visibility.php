<?php
namespace Kueste\Consent;
defined('WP_CLI') && WP_CLI || exit;
$verify=static function ($ok,$what) {if (!$ok) throw new \RuntimeException($what);};
$backup=[];
foreach (['inventory','service_states','blocks','host_activity','retained','server','curl'] as $name)
    $backup[$name]=get_option('kvc_'.$name);
try {
    delete_option('kvc_inventory');
    delete_option('kvc_service_states');
    foreach (['127.0.0.1','127.0.1.1','[::1]','localhost','qa.localhost'] as $host) {
        $url='http://'.$host.':38184/matomo.php';
        $verify(transport_denied($url),'Loopback must still be blocked');
        record_curl_url($url,'retained');
        $verify(is_wp_error(server_request(false,[],$url)),'WP HTTP guard');
        $verify(!isset(inventory()['services']['matomo']),'Loopback falsely activated Matomo');
    }
    $verify(transport_denied('https://metrics.example.org/matomo.php'),'External guard');
    $verify(isset(inventory()['services']['matomo']),'Real measurement absent');
    $scope=service_scope('matomo');
    $row=['policy'=>policy_version(),'selection'=>wp_json_encode(['matomo'=>true,'youtube'=>true]),
        'disclosure'=>wp_json_encode(['scopes'=>['matomo'=>$scope,'youtube'=>service_scope('youtube')]])];
    $verify(receipt_choices($row)['matomo'],'Precondition');
    $verify(set_service_disabled('matomo',true),'Disable');
    $verify(!set_service_disabled('not-a-service',true),'Unknown service');
    record_findings(['matomo'=>true],[],[],[],'frontend');
    $verify(!isset(active_services(['matomo'=>true])['matomo']),'Reactivated by scan');
    $verify(!permitted_for('matomo',['matomo'=>true]),'Old permission');
    $verify(receipt_choices($row)===['matomo'=>false,'youtube'=>true],'Selective invalidation');
    $verify(isset(services()['matomo']) && isset(disabled_services()['matomo']),'Rule removed');
    $verify(set_service_disabled('matomo',false),'Enable');
    $verify(!receipt_choices($row)['matomo'],'Stale grant restored');
    $verify(isset(active_services(['matomo'=>true])['matomo']),'Missing after enable');
    $updated=validate_settings(['details'=>['matomo'=>['name'=>'Eigene Statistik','purpose'=>'Besucherzahlen']]]);
    $verify($updated['custom']['matomo']['name']==='Eigene Statistik' && $updated['custom']['matomo']['hosts']===catalog()['matomo']['hosts'],'Edit');
    echo "Loopback exclusion, real Matomo, disable, rescan, scope, edit, reactivation OK\n";
} finally {
    foreach ($backup as $name=>$value) {
        if ($value===false) delete_option('kvc_'.$name);
        else update_option('kvc_'.$name,$value);
    }
}
