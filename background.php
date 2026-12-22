<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function background_mode(): string {
    return get_option('kvc_curl_mode', 'handles');
}

function replay_allowed(): bool {
    return !cloud_enabled() && current_user_can('manage_options') &&
        in_array(get_current_user_id(), (array) get_option('kvc_replay_users', []), true);
}

function replay_due(array $documents): array {
    $runs = get_option('kvc_replay_runs', []);
    foreach ($documents as $key => $document) {
        if (($runs[$key]['next'] ?? 0) > time() || !in_array($document[2], frame_domains(), true)) {
            unset($documents[$key]);
        }
    }
    // A small daily budget must also reach frames near the end of the inventory.
    uksort($documents, static fn($a, $b) => ($runs[$a]['time'] ?? 0) <=> ($runs[$b]['time'] ?? 0));
    return $documents;
}

// Serialize automatic jobs across tabs and users. Abandoned jobs expire on their own.
function claim_replay(array $documents, bool $cloud = false): array {
    $lease = get_option('kvc_replay_lease', []);
    if ($lease && $lease['until'] > time()) {
        return [];
    }
    if ($lease) {
        delete_option('kvc_replay_lease');
    }
    foreach (replay_due($documents) as $key => [$post]) {
        if (!$cloud && !current_user_can('read_post', $post)) {
            continue;
        }
        $lease = ['key' => $key, 'token' => wp_generate_uuid4(), 'until' => time() + 90];
        if (!add_option('kvc_replay_lease', $lease, '', false)) {
            return [];
        }
        $runs = array_intersect_key(get_option('kvc_replay_runs', []), $documents);
        $runs[$key] = ['time' => time(), 'state' => 'running', 'next' => time() + 300];
        update_option('kvc_replay_runs', $runs, false);
        return $lease;
    }
    return [];
}

function complete_replay(string $key, string $token, bool $success): void {
    $lease = get_option('kvc_replay_lease', []);
    if (!$lease || $lease['key'] !== $key || !hash_equals($lease['token'], $token)) {
        return;
    }
    $runs = get_option('kvc_replay_runs', []);
    $runs[$key] = [
        'time' => time(), 'state' => $success ? 'done' : 'failed',
        'next' => time() + ($success ? DAY_IN_SECONDS : HOUR_IN_SECONDS),
    ];
    update_option('kvc_replay_runs', $runs, false);
    delete_option('kvc_replay_lease');
}

add_action('admin_enqueue_scripts', static function ($hook): void {
    $automatic = replay_allowed() && !is_network_admin() && !is_user_admin();
    if (!$automatic && $hook !== 'settings_page_kuesten-consent') {
        return;
    }
    wp_enqueue_script('kvc-replay', plugins_url('assets/replay.js', __FILE__), [], VERSION, true);
    wp_localize_script('kvc-replay', 'kvcReplayConfig', [
        'nonce' => wp_create_nonce('kvc_replay'), 'automatic' => (int) $automatic,
    ]);
});

add_action('admin_post_kvc_automation', static function (): void {
    check_admin_referer('kvc_automation');
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Zugriff verweigert.', '', ['response' => 403]);
    }
    $mode = $_POST['mode'] ?? '';
    if (in_array($mode, ['off', 'handles', 'all', 'guard'], true)) {
        update_option('kvc_curl_mode', $mode);
    }
    if (!cloud_enabled()) {
        $users = array_diff((array) get_option('kvc_replay_users', []), [get_current_user_id()]);
        if (!empty($_POST['frames'])) {
            $users[] = get_current_user_id();
        }
        update_option('kvc_replay_users', array_values($users), false);
    }
    wp_safe_redirect(admin_url('options-general.php?page=kuesten-consent#kvc-background'));
    exit;
});

function render_automation(): void {
    $documents = cloud_enabled() ? cloud_documents() : (get_option('kvc_frame_html', [])['documents'] ?? []);
    $runs = array_intersect_key(get_option('kvc_replay_runs', []), $documents);
    $last = $runs ? max(array_column($runs, 'time')) : 0;
    $failed = count(array_filter($runs, static fn($run) => $run['state'] === 'failed' ||
        ($run['state'] === 'running' && time() - $run['time'] > 90)));
    $done = count(array_filter($runs, static fn($run) => $run['state'] === 'done' && $run['next'] > time()));
    ?>
    <section class="kvc-panel" id="kvc-background">
        <h2>Hintergrundanalyse</h2>
        <p><?php echo esc_html(sprintf('%d Einbettungen · %d in den letzten 24 Stunden geprüft · %d fällig · %d fehlgeschlagen oder unterbrochen',
            count($documents), $done, count(replay_due($documents)), $failed)); ?></p>
        <p><?php echo esc_html($last ? 'Letzte Aktivität am ' . wp_date('d.m.Y H:i', $last) : 'Noch kein automatischer Browserlauf.'); ?>
            <span id="kvc-background-status" role="status"></span></p>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <?php wp_nonce_field('kvc_automation'); ?>
            <input type="hidden" name="action" value="kvc_automation">
            <?php if (cloud_enabled()) : ?>
                <p>Cloudflare übernimmt die Warteschlange. Die automatische Prüfung im Admin-Browser pausiert.</p>
            <?php else : ?>
            <label><input type="checkbox" name="frames" value="1" <?php checked(replay_allowed()); ?>>
                Frame-Kopien automatisch in meinem WordPress-Backend prüfen</label>
            <p>Bei geöffnetem Backend lädt dein Browser täglich fällige Kopien aller freigegebenen Frame-Hosts in einer isolierten Sandbox. Fremde Skripte können reale Anfragen auslösen und deine IP-Adresse übermitteln. Nur für vertrauenswürdige Hosts aktivieren. Besucher sind davon ausgenommen.</p>
            <?php endif; ?>
            <label>cURL für die gesamte Website
                <select name="mode">
                    <?php foreach (['off' => 'Automatik aus', 'handles' => 'Globale Handles', 'all' => 'Globale Handles und erkannte Namespaces', 'guard' => 'Einzelaufrufe in erkannten Namespaces vor Versand prüfen'] as $mode => $label) : ?>
                        <option value="<?php echo $mode; ?>" <?php selected(background_mode(), $mode); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <p>Bei WordPress-Anfragen einschließlich Cronjobs prüfen wir erhaltene globale Handles mit HTTP-Antwort. Die erweiterte Prüfung leitet geeignete cURL-Aufrufe ab init im PHP-Namespace um. Spät geladene gleichnamige Funktionen können Konflikte verursachen. Vor dem Einsatz auf einer Testseite prüfen.</p>
            <p>Die Option „Einzelaufrufe“ prüft unqualifizierte curl_exec-Aufrufe nach der Analyse ab init gegen die Serverregeln. Gesperrte Ziele liefern false. Automatische Weiterleitungen am Handle werden auch bei Freigabe abgeschaltet. Geeignete curl_multi_add_handle-Aufrufe werden vor dem Einreihen geprüft. Globale und importierte Aufrufe bleiben außerhalb dieses Modus.</p>
            <?php if (in_array(background_mode(), ['all', 'guard'], true)) : ?>
                <p><?php echo esc_html(sprintf('%d mögliche Funktionen · %d automatisch in dieser Anfrage registriert · maximal 40',
                    count(probe_candidates()), apply_filters('kvc_installed_probes', 0))); ?></p>
                <?php if (defined('KVC_DISABLE_PROBES') && KVC_DISABLE_PROBES) : ?>
                    <p>Namespace-Prüfung in der WordPress-Konfiguration deaktiviert.</p>
                <?php elseif (background_mode() === 'all' && curl_observer()) : ?>
                    <p>Die installierte PHP-Laufzeitbeobachtung übernimmt die Prüfung.</p>
                <?php endif; ?>
            <?php endif; ?>
            <button type="submit" class="button button-primary">Automatik speichern</button>
        </form>
    </section>
    <?php
}
