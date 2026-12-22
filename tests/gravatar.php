<?php
namespace Kueste\Consent;
defined('WP_CLI') && WP_CLI || exit;
$verify = static function ($value, $case) { if (!$value) throw new \RuntimeException($case); };
$oldQuery = $GLOBALS['wp_query'];
$oldUser = get_current_user_id();
$oldInventory = get_option('kvc_inventory');
$oldBlocks = get_option('kvc_blocks');
try {
    delete_option('kvc_inventory');
    wp_set_current_user(0);
    $GLOBALS['wp_query'] = new \WP_Query();
    $GLOBALS['wp_query']->is_author = true;
    $id = 'gravatar-images';
    $url = 'https://secure.gravatar.com/avatar/example?s=60';
    $hint = '<link rel="preconnect" href="https://secure.gravatar.com"><a href="'.$url.'">Profil</a>';
    $verify(!isset(filter_html($hint)[5][$id]), 'Hint or link');
    [$out,,,,,$proof] = filter_html('<img width="60" src="'.$url.'">');
    $verify(isset($proof[$id]) && !str_contains($out,$url) && str_contains($out,'data-kvc-blocked'),'Avatar guard');
    $GLOBALS['wp_query']->is_preview = true;
    $verify(!isset(record_findings($proof,[])[$id]),'Preview');
    $GLOBALS['wp_query']->is_preview = false;
    $user = get_users(['number'=>1,'fields'=>'ID'])[0];
    wp_set_current_user($user);
    foreach (['frontend','browser','header','server','curl'] as $origin) {
        $verify(!isset(record_findings($proof,[],[],[],$origin)[$id]),'Private '.$origin);
    }
    $verify(isset(active_services($proof)[$id]),'Choice for current page');
    wp_set_current_user(0);
    $verify(isset(record_findings($proof,[])[$id]),'Guest');
    $verify(array_keys(inventory()['evidence'][$id]) === ['avatar-author'],'Archive attribution');
    $GLOBALS['wp_query']->is_author = false;
    $verify(gravatar_source('frontend') === 'frontend' && gravatar_source('browser') === 'browser','Other pages');
    $verify(!str_contains(wp_json_encode(inventory()),'example?s=60'),'Identifier in inventory');
    echo "Gravatar guest, archive, preview, private sessions and rejection OK\n";
} finally {
    $GLOBALS['wp_query'] = $oldQuery;
    wp_set_current_user($oldUser);
    foreach (['inventory'=>$oldInventory,'blocks'=>$oldBlocks] as $key=>$value) {
        if ($value === false) delete_option('kvc_'.$key);
        else update_option('kvc_'.$key,$value,false);
    }
}
