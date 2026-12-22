<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

function shop_component(string $file): bool {
    return in_array(explode('/', $file, 2)[0], [
        'woocommerce', 'woocommerce-germanized', 'woocommerce-germanized-pro', 'woocommerce-german-market',
        'mollie-payments-for-woocommerce','woocommerce-payments','woocommerce-gateway-stripe',
        'woocommerce-paypal-payments','woo-paypalplus','sumup-payment-gateway-for-woocommerce',
    ], true);
}

// A shared cached document cannot safely represent different receipts, nonces
// and per-visitor CSP headers. Do not enable a cache bypass for the WP admin.
add_filter('wpo_can_cache_page', '__return_false', PHP_INT_MAX);
add_filter('do_rocket_generate_caching_files', '__return_false', PHP_INT_MAX);
add_filter('autoptimize_filter_noptimize', '__return_true', PHP_INT_MAX);
add_filter('rocket_delay_js_exclusions', static function ($list) {
    return array_merge((array)$list, ['kuesten-consent/assets/', 'kvc-runtime']);
});
add_filter('script_loader_tag', static function ($tag,$handle) {
    if ($handle !== 'kvc-consent') return $tag;
    return str_replace('<script ', '<script data-no-optimize="1" data-cfasync="false" ', $tag);
}, 20, 2);
