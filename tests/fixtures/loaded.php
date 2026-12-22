<?php
// Only in the isolated integration test shop.
defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL && home_url()==='http://127.0.0.1:8899' || exit;
add_action('plugins_loaded',function(){
 if (PHP_SAPI==='cli') return;
 $names=[];
 foreach(['ga'=>'ga-google-analytics/ga-google-analytics.php','hotjar'=>'hotjar/hotjar.php','fathom'=>'fathom-analytics/fathom-analytics.php'] as $name=>$file)
 if(in_array(WP_PLUGIN_DIR.'/'.$file,get_included_files(),true)) $names[]=$name;
 header('X-Kvc-Loaded: '.(implode(',',$names)?:'none'));
});
