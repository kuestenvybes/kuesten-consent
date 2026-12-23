<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

const RELEASE_REPO = 'kuestenvybes/kuesten-consent';
const RELEASE_PAGE = 'https://github.com/' . RELEASE_REPO . '/releases';

function release_summary(string $body): array {
    $bullets = $paragraphs = [];
    foreach (preg_split('/\R/u', $body) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '---')) continue;
        $bullet = preg_match('/^(?:[-*+] |\d+[.)] )/', $line, $match);
        if ($bullet) $line = substr($line, strlen($match[0]));
        $line = preg_replace('/!?\[([^\]]*)\]\([^)]+\)/u', '$1', $line);
        $line = trim(str_replace(['**','__',chr(96)], '', wp_strip_all_tags($line)));
        if ($line === '') continue;
        $line = wp_html_excerpt($line, 200, '…');
        if ($bullet) $bullets[] = $line;
        else $paragraphs[] = $line;
        if (count($bullets) >= 4) break;
    }
    return array_slice($bullets ?: $paragraphs, 0, 4);
}

// Only the fixed public repository is queried. Never forward site or visitor details.
function github_release(string $version = ''): ?array {
    if ($version !== '' && !preg_match('/^\d+\.\d+\.\d+$/D', $version)) return null;
    $endpoint = $version === '' ? 'latest' : 'tags/v' . $version;
    $response = wp_safe_remote_get('https://api.github.com/repos/' . RELEASE_REPO . '/releases/' . $endpoint, [
        'timeout'=>5, 'redirection'=>0, 'limit_response_size'=>262144, 'cookies'=>[],
        'user-agent'=>'Kuesten-Consent-Update-Check', 'headers'=>['Accept'=>'application/vnd.github+json'],
    ]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return null;
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($data) || ($data['draft'] ?? true) !== false || ($data['prerelease'] ?? true) !== false ||
        !is_string($data['tag_name'] ?? null) || !preg_match('/^v(\d+\.\d+\.\d+)$/D', $data['tag_name'], $matches) ||
        ($version !== '' && $matches[1] !== $version) || !is_string($data['published_at'] ?? null) ||
        !is_array($data['assets'] ?? null)) return null;
    $date = strtotime($data['published_at']);
    if (!$date || gmdate('Y-m-d\TH:i:s\Z', $date) !== $data['published_at']) return null;
    $version = $matches[1];
    $name = 'kuesten-consent-' . $version . '.zip';
    $url = RELEASE_PAGE . '/download/v' . $version . '/' . $name;
    $download = $digest = '';
    foreach ($data['assets'] as $asset) {
        if (($asset['state'] ?? '') === 'uploaded' && ($asset['name'] ?? '') === $name &&
            ($asset['browser_download_url'] ?? '') === $url) {
            $download = $url;
            if (is_string($asset['digest'] ?? null) && preg_match('/^sha256:([a-f0-9]{64})$/D', $asset['digest'], $hash)) {
                $digest = $hash[1];
            }
            break;
        }
    }
    return ['version'=>$version, 'date'=>$date, 'download'=>$download, 'sha256'=>$digest,
        'notes'=>release_summary(is_string($data['body'] ?? null) ? $data['body'] : '')];
}

function release_status(bool $manual = false): array {
    $cache = (array) get_option('kvc_release_status', []);
    $same = ($cache['installed'] ?? '') === VERSION;
    $interval = !empty($cache['failed']) ? HOUR_IN_SECONDS : 23 * HOUR_IN_SECONDS;
    if (!$manual && $same && time() - ($cache['attempt'] ?? 0) < $interval) return $cache;
    $release = github_release();
    $state = ['installed'=>VERSION, 'attempt'=>time(), 'failed'=>!$release,
        'latest'=>$release ?? ($cache['latest'] ?? null),
        'checked'=>$release ? time() : ($cache['checked'] ?? 0),
        'published'=>$same ? ($cache['published'] ?? 0) : 0];
    if (($state['latest']['version'] ?? '') === VERSION) {
        $state['published'] = $state['latest']['date'];
    } elseif ($release && !$state['published']) {
        $state['published'] = github_release(VERSION)['date'] ?? 0;
    }
    // Bundled release metadata also works when WordPress blocks external HTTP.
    if (!$state['published'] && VERSION === '1.20.0') {
        $state['published'] = (new \DateTimeImmutable('2026-12-23', wp_timezone()))->getTimestamp();
    }
    update_option('kvc_release_status', $state, false);
    return $state;
}

add_action('kvc_daily', __NAMESPACE__ . '\\release_status', 10, 0);
add_action('admin_post_kvc_release_check', static function () {
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Zugriff verweigert.');
    check_admin_referer('kvc_release_check');
    release_status(true);
    wp_safe_redirect(admin_url('options-general.php?page=kuesten-consent&tab=system'));
    exit;
});

function system_info_page(): void {
    $state = release_status();
    $latest = $state['latest'];
    $comparison = $latest ? version_compare($latest['version'], VERSION) : 0;
    $title = $state['failed'] ? 'Versionsprüfung fehlgeschlagen' :
        ($comparison > 0 ? 'Update auf ' . $latest['version'] . ' verfügbar' :
        ($comparison < 0 ? 'Lokale Version ist neuer' : 'Küsten Consent ist aktuell'));
    $format = static fn($time) => $time ? wp_date('d.m.Y', $time) : 'Nicht verfügbar';
    $page = $latest ? RELEASE_PAGE . '/tag/v' . $latest['version'] : RELEASE_PAGE;
    ?>
    <?php if (($_GET['kvc_updated'] ?? '') === VERSION) : ?>
        <div class="notice notice-success inline"><p>Küsten Consent wurde auf Version <?php echo esc_html(VERSION); ?> aktualisiert.</p></div>
    <?php endif; ?>
    <section class="kvc-hero">
        <div>
            <h2><?php echo esc_html($title); ?></h2>
            <?php if ($state['failed']) : ?>
                <p role="alert"><?php echo $latest ? 'Die angezeigten Release-Daten stammen aus der letzten erfolgreichen Prüfung und können veraltet sein.' : 'GitHub liefert derzeit keine gültigen Release-Daten.'; ?></p>
                <?php if (defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL) : ?>
                    <p>WordPress beschränkt externe Anfragen. Prüfe, ob api.github.com freigegeben ist.</p>
                <?php endif; ?>
            <?php endif; ?>
            <p><?php echo $state['checked'] ? 'Zuletzt erfolgreich geprüft am ' . esc_html(wp_date('d.m.Y · H:i', $state['checked'])) . ' Uhr' : 'Noch keine erfolgreiche Prüfung'; ?></p>
        </div>
        <form class="kvc-tools" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="kvc_release_check">
            <?php wp_nonce_field('kvc_release_check'); ?>
            <button type="submit">Jetzt prüfen</button>
        </form>
    </section>
    <div class="kvc-metrics kvc-versions">
        <div>Installierte Version<strong><?php echo esc_html(VERSION); ?></strong></div>
        <div>Veröffentlicht am<strong><?php echo esc_html($format($state['published'])); ?></strong></div>
        <div>Stabile Version auf GitHub<strong><?php echo esc_html($latest['version'] ?? 'Unbekannt'); ?></strong></div>
    </div>
    <div class="kvc-columns">
        <section class="kvc-panel kvc-release">
            <h2><?php echo $latest ? 'Änderungen in ' . esc_html($latest['version']) : 'Versionshinweise'; ?></h2>
            <?php if ($latest) : ?><p>Veröffentlicht am <?php echo esc_html($format($latest['date'])); ?></p><?php endif; ?>
            <?php if (!empty($latest['notes'])) : ?>
                <ul><?php foreach ($latest['notes'] as $note) : ?><li><?php echo esc_html($note); ?></li><?php endforeach; ?></ul>
            <?php else : ?><p>Keine Zusammenfassung verfügbar.</p><?php endif; ?>
            <?php if ($comparison > 0 && $latest['download']) : ?>
                <?php if (!$state['failed'] && can_install_release() && installable_release($latest)) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="kvc-install">
                        <input type="hidden" name="action" value="kvc_install_release">
                        <?php wp_nonce_field(release_nonce($latest)); ?>
                        <button class="button button-primary" type="submit">Update auf <?php echo esc_html($latest['version']); ?> installieren</button>
                        <p>WordPress prüft das Paket und schaltet die Website während des Austauschs kurz in den Wartungsmodus.</p>
                    </form>
                <?php endif; ?>
                <a class="button" href="<?php echo esc_url($latest['download']); ?>">Version <?php echo esc_html($latest['version']); ?> als ZIP herunterladen</a>
            <?php endif; ?>
            <p><a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url($page); ?>">Vollständige Release Notes auf GitHub ↗</a></p>
        </section>
        <section class="kvc-panel">
            <h2>Systemumgebung</h2>
            <?php foreach (['WordPress'=>get_bloginfo('version'), 'PHP'=>PHP_VERSION,
                'Zeitzone'=>wp_timezone_string(), 'Aktive Dienste'=>count(active_services(inventory()['services'] ?? []))] as $label=>$value) : ?>
                <div class="kvc-check"><?php echo esc_html($label); ?><strong><?php echo esc_html((string)$value); ?></strong></div>
            <?php endforeach; ?>
        </section>
    </div>
    <p>WordPress prüft täglich über WP-Cron die öffentlichen GitHub-Releases. Updates werden nicht automatisch installiert.</p>
    </div>
    <?php
}
