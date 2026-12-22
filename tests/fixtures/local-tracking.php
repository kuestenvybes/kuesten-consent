<?php
// Only install as MU plugin on the disposable local site without WPForms/MailPoet.
namespace WPForms\Analytics;
if (PHP_SAPI !== 'cli-server' || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:8899' ||
    !isset($_GET['kvc_tracking_fixture'])) return;

class Process {
    public function handle_submission() { echo '<span id="stats-saved"></span>'; }
}
add_action('wpforms_process_complete',[new Process(),'handle_submission']);
add_action('wpforms_process_complete',static function () { echo '<span id="form-submitted"></span>'; });
add_action('wp_footer',static function () {
    if (apply_filters('mailpoet_is_cookie_tracking_enabled',true)) echo '<span id="mail-on"></span>';
    if (apply_filters('mailpoet_is_cookie_tracking_enabled',false)) echo '<span id="unexpected"></span>';
    echo '<script id="wpforms-analytics-js">window.wpformsStats=true;</script>';
    do_action('wpforms_process_complete');
    echo '<form id="signup"></form>';
});
