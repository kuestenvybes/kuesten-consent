<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

const PLAYER_HOSTS = ['www.youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com'];

// Only retain typed metadata. Never pass through unknown JSON properties.
function player_reference_decode(string $json): ?array {
    $data = json_decode($json, true, 8);
    if (!is_int($data['time'] ?? null) || $data['time'] < 1 || $data['time'] > time() + 300 ||
        !is_string($data['chrome'] ?? null) || !preg_match('/^[0-9]{1,4}(?:\.[0-9]{1,6}){3}$/D', $data['chrome'])) return null;
    $players = [];
    foreach (PLAYER_HOSTS as $host) {
        $item = $data['players'][$host] ?? null;
        if (!is_bool($item['loaded'] ?? null) || !is_array($item['cookies'] ?? null) ||
            count($item['cookies']) > 40 || (!$item['loaded'] && $item['cookies'])) return null;
        $cookies = [];
        foreach ($item['cookies'] as $row) {
            if (!is_string($row['name'] ?? null) || !preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D', $row['name']) ||
                !is_string($row['domain'] ?? null) || strlen($row['domain']) > 150 ||
                !preg_match('/^\.?(?:[a-z0-9-]+\.)*(?:youtube|youtube-nocookie|vimeo)\.com$/D', $row['domain']) ||
                !is_int($row['seconds'] ?? null) || $row['seconds'] < -1 || $row['seconds'] === 0 || $row['seconds'] > 400 * DAY_IN_SECONDS ||
                !is_bool($row['httpOnly'] ?? null) || !is_bool($row['partitioned'] ?? null)) return null;
            $cookies[] = array_intersect_key($row, array_flip(['name','domain','seconds','httpOnly','partitioned']));
        }
        $players[$host] = ['loaded'=>$item['loaded'], 'cookies'=>$cookies];
    }
    return ['time'=>$data['time'], 'chrome'=>$data['chrome'], 'players'=>$players];
}

function player_reference(): array {
    $file = __DIR__ . '/data/players.json';
    $local = is_readable($file) ? player_reference_decode((string) file_get_contents($file)) : null;
    $remote = get_option('kvc_player_reference', []);
    return !empty($remote['enabled']) && ($remote['report']['time'] ?? 0) > ($local['time'] ?? 0)
        ? $remote['report'] : ($local ?? []);
}

function refresh_player_reference(): void {
    $state = get_option('kvc_player_reference', []);
    if (empty($state['enabled'])) return;
    $response = wp_safe_remote_get('https://raw.githubusercontent.com/kuestenvybes/kuesten-consent/player-data/data/players.json', [
        'timeout'=>5, 'redirection'=>0, 'limit_response_size'=>32768, 'user-agent'=>'KuestenConsent-Reference',
        'cookies'=>[],
    ]);
    $report = wp_remote_retrieve_response_code($response) === 200
        ? player_reference_decode(wp_remote_retrieve_body($response)) : null;
    if (empty(get_option('kvc_player_reference', [])['enabled'])) return;
    $state['failed'] = !$report || $report['time'] < time() - 15 * DAY_IN_SECONDS;
    if (!$state['failed'] && $report['time'] > ($state['report']['time'] ?? 0)) $state['report'] = $report;
    update_option('kvc_player_reference', $state, false);
}
add_action('kvc_daily', __NAMESPACE__ . '\\refresh_player_reference');

add_action('admin_post_kvc_reference', static function (): void {
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Zugriff verweigert.');
    check_admin_referer('kvc_reference');
    if (!empty($_POST['sync'])) {
        update_option('kvc_player_reference', ['enabled'=>true] + get_option('kvc_player_reference', []), false);
        refresh_player_reference();
    } else delete_option('kvc_player_reference');
    wp_safe_redirect(admin_url('options-general.php?page=kuesten-consent#kvc-reference'));
    exit;
});

function render_player_reference(array $scan): void {
    $data = player_reference();
    $state = get_option('kvc_player_reference', []);
    $found = array_column(array_merge($scan['documents'] ?? [], $scan['browser_only'] ?? []), 2);
    ?>
    <section class="kvc-panel" id="kvc-reference">
        <h2>YouTube und Vimeo · Browser-Referenz</h2>
        <p>Separate Testprofile mit öffentlichen Beispielvideos, vor dem Abspielen. Restzeit zum Messzeitpunkt. Keine Messung bei deinen Besuchern und kein Nachweis einer aktiven Einbindung. Die Werte ändern keine Freigaben oder Bannertexte.</p>
        <?php if ($data) : ?>
            <p><strong><?php echo esc_html('Chrome ' . $data['chrome'] . ' · ' . wp_date('d.m.Y H:i', $data['time'])); ?></strong>
            <?php if ($data['time'] < time() - 15 * DAY_IN_SECONDS) echo ' · Veraltete Messung'; ?></p>
            <div class="kvc-review"><table class="widefat striped"><thead><tr><th>Test-Frame</th><th>Cookie</th><th>Restzeit</th><th>Eigenschaften</th></tr></thead><tbody>
            <?php foreach ($data['players'] as $host => $result) :
                foreach ($result['cookies'] ?: [null] as $cookie) : ?>
                <tr><td><?php echo esc_html($host); if (in_array($host, $found, true)) echo '<br><strong>Im Website-Scan gefunden</strong>'; ?></td>
                <?php if (!$cookie) : ?>
                    <td colspan="3"><?php echo $result['loaded'] ? 'Kein passendes Cookie beobachtet' : 'Dokument nicht geladen'; ?></td>
                <?php else :
                    $s = $cookie['seconds'];
                    $label = $s >= 86400 ? '≈ ' . number_format_i18n($s / 86400, 1) . ' Tage' :
                        ($s >= 60 ? '≈ ' . number_format_i18n($s / 60, 1) . ' Min.' : duration_label($s)); ?>
                    <td><code><?php echo esc_html($cookie['name']); ?></code><br><?php echo esc_html($cookie['domain']); ?></td>
                    <td><?php echo esc_html($label); if ($s >= 60) echo '<br>' . esc_html(number_format_i18n($s) . ' Sek.'); ?></td>
                    <td><?php echo esc_html(implode(' · ', array_filter([$cookie['httpOnly'] ? 'HttpOnly' : '', $cookie['partitioned'] ? 'Partitioniert' : ''])) ?: '–'); ?></td>
                <?php endif; ?></tr>
            <?php endforeach; endforeach; ?>
            </tbody></table></div>
        <?php else : ?><p>Keine Referenzmessung verfügbar.</p><?php endif; ?>
        <?php if (!empty($state['failed'])) : ?><p>Abgleich fehlgeschlagen oder Daten veraltet. Die bisherige Messung bleibt erhalten.</p><?php endif; ?>
        <?php if (defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL) : ?>
            <p>Externe Abrufe sind eingeschränkt. Der Abgleich benötigt eine Freigabe für raw.githubusercontent.com.</p>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('kvc_reference'); ?>
            <input type="hidden" name="action" value="kvc_reference">
            <p><label><input type="checkbox" name="sync" value="1" <?php checked(!empty($state['enabled'])); ?>>
            Wöchentliche Messungen täglich über WP-Cron abgleichen</label></p>
            <p>Optionaler Abruf von GitHub (raw.githubusercontent.com). GitHub sieht die Server-IP. Es werden keine Video-URLs deiner Website oder Besucher-Cookies übermittelt. Ausschalten löscht die abgerufene Kopie.</p>
            <button type="submit" class="button">Abgleich speichern</button>
        </form>
    </section>
    <?php
}
