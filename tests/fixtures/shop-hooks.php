<?php
// Disposable isolated shop only. The test MU plugin captures deliveries and mail.
defined('WP_CLI') && WP_CLI && home_url()==='http://127.0.0.1:8899' && defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL || exit(2);
$dir=dirname(ABSPATH);
$id=(int)file_get_contents($dir.'/order-id');
$order=wc_get_order($id);
if (!$order || $order->get_payment_method()!=='bacs' || !$order->has_status('on-hold')) throw new RuntimeException('Unexpected order state');
$hook=new WC_Webhook();
$hook->set_topic('order.updated');
$hook->set_status('active');
$hook->set_user_id(1);
$hook->set_secret(wp_generate_password(32));
$hook->set_delivery_url('https://webhook.invalid/kvc');
$count=static fn()=>is_file($dir.'/events.log') ? count(file($dir.'/events.log')) : 0;
$n=$count();
$hook->deliver($id);
if ($count()!==$n+1) throw new RuntimeException('Delivery missing');
echo "Signed WooCommerce webhook captured\n";
if (!has_action('woocommerce_api_mollie_return')) throw new RuntimeException('Mollie return missing');
$req=new WP_REST_Request('POST','/mollie/v1/webhook');
$res=rest_do_request($req);
if ($res->get_status()!==401) throw new RuntimeException('Unexpected Mollie response '.$res->get_status());
echo "Mollie return registered, webhook rejected unauthenticated request\n";
if (!wp_next_scheduled('kvc_daily')) throw new RuntimeException('Missing daily task');
echo "Scan scheduled, intercepted mail count ".count(file($dir.'/mails.log'))."\n";
$test=wp_generate_uuid4();
$key='mollie_webhook_test_'.$test;
set_transient($key,['webhook_received'=>false],300);
try {
    $request=new WP_REST_Request('POST','/mollie/v1/webhook');
    $request->set_query_params(['test_id'=>$test,'mollie_webhook_secret'=>(new \Mollie\WooCommerce\Payment\Webhooks\WebhookSecret())->getOrCreate()]);
    $request->set_body_params(['id'=>'tr_localtest']);
    $res=rest_do_request($request);
    if ($res->get_status()!==200 || empty(get_transient($key)['webhook_received'])) throw new RuntimeException('Mollie test callback not acknowledged: '.$res->get_status());
    echo "Authenticated local Mollie test webhook acknowledged\n";
} finally { delete_transient($key); }
if (!username_exists('kvc_local_customer')) {
    $password=wp_generate_password(32,false);
    $customer=wc_create_new_customer('customer@example.invalid','kvc_local_customer',$password);
    if (is_wp_error($customer)) throw new RuntimeException('Test customer');
    file_put_contents($dir.'/customer', $password);
}
