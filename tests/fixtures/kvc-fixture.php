<?php
add_action('wp_head', static function () {
    echo '<script id="kvc-ga-js-before">window.gaBeforeExecuted=true;</script>';
    echo '<script id="kvc-ga-js" src="https://www.google-analytics.com/analytics.js"></script>';
    echo '<script id="kvc-analytics-inline">window.tracked=true; window.gtag=function(){}; gtag("config", "G-FIXTURE");</script>';
    echo '<script id="kvc-required">window.requiredWorked=true;</script>';
    echo '<link id="kvc-font" rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter">';
    echo '<link id="kvc-preconnect" rel="preconnect" href="https://www.googletagmanager.com">';
});
add_action('wp_footer', static function () {
    echo '<iframe id="kvc-video" title="Fixture" src="https://www.youtube-nocookie.com/embed/fixture"></iframe>';
    echo '<noscript><img id="kvc-pixel" src="https://www.facebook.com/tr?id=1" alt=""></noscript>';
    echo '<img id="kvc-local" src="/wp-includes/images/blank.gif" alt="">';
    echo '<script type="application/json" id="kvc-json">{"description":"gtag(foo)"}</script>';
    echo '<iframe id="kvc-unknown" title="Fixture" src="https://unclassified.example.test/"></iframe>';
});
add_action('send_headers', static function () {
    setcookie('wp_woocommerce_session_fixture', 'required', 0, '/');
    setcookie('_ga', 'optional', 0, '/');
    header('Link: <https://www.google-analytics.com/analytics.js>; rel=preload; as=script, </required.css>; rel=preload; as=style', false);
});
