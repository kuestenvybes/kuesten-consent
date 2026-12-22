<?php
namespace Kueste\Consent;
defined('WP_CLI') && WP_CLI || exit;
$verify = static function ($condition) {
    if (!$condition) throw new \RuntimeException('Consent persistence failed');
};
$row = [
    'selection'=>wp_json_encode(['youtube'=>false, 'vimeo'=>true, 'matomo'=>true]),
    'policy'=>policy_version(),
    'disclosure'=>wp_json_encode(['scopes'=>['vimeo'=>service_scope('vimeo'),'matomo'=>'old']]),
];
$verify(receipt_choices($row) === ['youtube'=>false,'vimeo'=>true,'matomo'=>false]);
$verify(receipt_choices(['policy'=>'expired']+$row) === []);
$verify(receipt_choices(null) === []);
$legacy = ['policy'=>legacy_policy_version(),'disclosure'=>'{"plugin":"1.11.0"}'] + $row;
$verify(receipt_choices($legacy) === json_decode($row['selection'],true));
$verify(receipt_choices(['policy'=>'changed']+$legacy) === []);
global $wpdb;
$token = bin2hex(random_bytes(32));
$receipt = wp_generate_uuid4();
try {
    $verify($wpdb->insert(register_table(), [
        'receipt'=>$receipt, 'token_hash'=>hash('sha256',$token), 'recorded'=>time(),
        'decision'=>'reject','selection'=>'{"youtube":false}',
    ] + $row));
    $_COOKIE[cookie_name()]=$token;
    $verify(choices()===['youtube'=>false]);
    $verify(!allowed('vimeo'));
    $verify(str_contains(controls(['vimeo'=>services()['vimeo']]), 'data-prompt="0"'));
    echo "Persistence, changed grants, legacy and new service OK\n";
} finally {
    $wpdb->delete(register_table(), ['receipt'=>$receipt]);
}
