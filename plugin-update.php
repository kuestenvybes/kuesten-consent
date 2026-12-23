<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

const UPDATE_PLUGIN = 'kuesten-consent/kuesten-consent.php';

function can_install_release(): bool {
    return current_user_can('manage_options') && current_user_can('update_plugins')
        && wp_is_file_mod_allowed('kuesten_consent_update')
        && plugin_basename(__DIR__.'/kuesten-consent.php') === UPDATE_PLUGIN;
}

function installable_release(array $release): bool {
    $v = $release['version'] ?? '';
    return is_string($v) && preg_match('/^\d+\.\d+\.\d+$/D', $v) && version_compare($v, VERSION, '>')
        && ($release['download'] ?? '') === RELEASE_PAGE . "/download/v$v/kuesten-consent-$v.zip"
        && preg_match('/^[a-f0-9]{64}$/D', $release['sha256'] ?? '');
}

function release_nonce(array $release): string {
    return 'kvc_install_' . VERSION . '_' . $release['version'] . '_' . $release['sha256'];
}

// Expose the verified package to WordPress only during this single, manual update.
function install_release_package(array $release, string $file): bool|\WP_Error {
    if (!can_install_release() || !installable_release($release) || !is_file($file) ||
        !hash_equals($release['sha256'], (string) hash_file('sha256', $file))) {
        return new \WP_Error('kvc_package', 'Die Paketprüfung ist fehlgeschlagen. Die Installation wurde abgebrochen.');
    }
    $upgrader = new \Plugin_Upgrader(new \Automatic_Upgrader_Skin());
    $offer = static function ($current) use ($release) {
        $current = is_object($current) ? clone $current : new \stdClass();
        $current->response[UPDATE_PLUGIN] = (object) [
            'slug'=>'kuesten-consent', 'plugin'=>UPDATE_PLUGIN,
            'package'=>$release['download'], 'new_version'=>$release['version'],
        ];
        return $current;
    };
    $download = static function ($result, $package, $owner) use ($upgrader, $file, $release) {
        if ($owner !== $upgrader || is_wp_error($result)) return $result;
        return $package === $release['download'] ? $file : new \WP_Error('kvc_source', 'Unerwartete Paketquelle.');
    };
    $validate = static function ($source, $remote, $owner) use ($upgrader, $release) {
        if ($owner !== $upgrader || is_wp_error($source)) return $source;
        global $wp_filesystem;
        $dir = str_replace($wp_filesystem->wp_content_dir(), trailingslashit(WP_CONTENT_DIR), $source);
        $main = trailingslashit($dir).'kuesten-consent.php';
        $meta = is_readable($main) ? get_plugin_data($main, false, false) : [];
        if (basename($dir) !== 'kuesten-consent' || ($meta['Name'] ?? '') !== 'Küsten Consent' ||
            $meta['Version'] !== $release['version'] || !is_php_version_compatible($meta['RequiresPHP']) ||
            !is_wp_version_compatible($meta['RequiresWP'])) {
            return new \WP_Error('kvc_incompatible', 'Paket, Version oder Systemanforderungen passen nicht zu dieser Installation.');
        }
        return $source;
    };
    add_filter('site_transient_update_plugins', $offer, PHP_INT_MAX);
    add_filter('upgrader_pre_download', $download, PHP_INT_MAX, 3);
    add_filter('upgrader_source_selection', $validate, PHP_INT_MAX, 3);
    try {
        // The bulk API preserves activation and uses core maintenance and backup handling.
        $results = $upgrader->bulk_upgrade([UPDATE_PLUGIN]);
        $result = $results[UPDATE_PLUGIN] ?? false;
        if (is_wp_error($result)) return $result;
        if (!$result || get_plugin_data(WP_PLUGIN_DIR.'/'.UPDATE_PLUGIN, false, false)['Version'] !== $release['version']) {
            return new \WP_Error('kvc_install', 'WordPress konnte das Update nicht abschließen. Prüfe die Schreibrechte oder nutze den ZIP-Download.');
        }
        delete_option('kvc_release_status');
        return true;
    } finally {
        remove_filter('site_transient_update_plugins', $offer, PHP_INT_MAX);
        remove_filter('upgrader_pre_download', $download, PHP_INT_MAX);
        remove_filter('upgrader_source_selection', $validate, PHP_INT_MAX);
    }
}

function install_latest_release(array $expected): bool|\WP_Error {
    if (!can_install_release() || !installable_release($expected)) {
        return new \WP_Error('kvc_permission', 'Dieses Update ist nicht verfügbar.');
    }
    require_once ABSPATH.'wp-admin/includes/file.php';
    require_once ABSPATH.'wp-admin/includes/plugin.php';
    require_once ABSPATH.'wp-admin/includes/class-wp-upgrader.php';
    if (!\WP_Upgrader::create_lock('kvc_update', 300)) {
        return new \WP_Error('kvc_busy', 'Eine Aktualisierung läuft bereits.');
    }
    $file = null;
    try {
        $fresh = github_release();
        if (!$fresh || !installable_release($fresh) || release_nonce($fresh) !== release_nonce($expected) ||
            get_plugin_data(WP_PLUGIN_DIR.'/'.UPDATE_PLUGIN, false, false)['Version'] !== VERSION) {
            return new \WP_Error('kvc_changed', 'Das Release konnte nicht bestätigt werden. Bitte prüfe die Version erneut.');
        }
        $file = download_url($fresh['download'], 60);
        if (is_wp_error($file)) return new \WP_Error('kvc_download', 'Das GitHub-Paket konnte nicht geladen werden.');
        return install_release_package($fresh, $file);
    } finally {
        if (is_string($file) && file_exists($file)) wp_delete_file($file);
        \WP_Upgrader::release_lock('kvc_update');
    }
}

add_action('admin_post_kvc_install_release', static function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !can_install_release()) wp_die('Zugriff verweigert.', '', ['response'=>403]);
    $state = get_option('kvc_release_status', []);
    $release = $state['latest'] ?? [];
    if (!empty($state['failed']) || !installable_release($release)) wp_die('Bitte prüfe die verfügbare Version erneut.');
    check_admin_referer(release_nonce($release));
    $result = install_latest_release($release);
    if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()), 'Küsten Consent', ['back_link'=>true]);
    wp_safe_redirect(admin_url('options-general.php?page=kuesten-consent&tab=system&kvc_updated='.$release['version']));
    exit;
});
