<?php
namespace Kueste\Consent;
defined('WP_CLI') && WP_CLI || exit;
foreach (transport_profiles() as $class=>$profile) {
    if (checked_transport_body($class,'<?php '.$profile[4][0])!==null) throw new \RuntimeException('Digest mismatch ignored');
}
foreach (['inventory','host_activity','blocks','probe','retained','curl','candidates','server'] as $name)
    add_filter('pre_update_option_kvc_'.$name,static fn($new,$old)=>$old,PHP_INT_MAX,2);
$handle=curl_init('https://example.test/checkout');
if (transport_denied($handle)) throw new \RuntimeException('Business request blocked');
curl_setopt($handle,CURLOPT_URL,'https://example.test/matomo.php');
if (!transport_denied($handle)) throw new \RuntimeException('Late URL change missed');
curl_setopt_array($handle,[CURLOPT_URL=>'https://api.mixpanel.com/billing']);
if (transport_denied($handle)) throw new \RuntimeException('Handle reuse');
$plugins=['shop/shop.php','mailpoet/mailpoet.php','kuesten-consent/kuesten-consent.php'];
add_filter('pre_option_kvc_guard_preferences',static fn()=>['enabled'=>false,'overrides'=>[]]);
if (transport_load_order($plugins)!==$plugins || transport_enabled($plugins[1])) throw new \RuntimeException('Disabled');
echo "Dynamic URLs, changed sources, handle reuse and disabled mode OK\n";
