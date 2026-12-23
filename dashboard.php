<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function channel_status(string $channel): array {
    $items = get_option('kvc_' . $channel, []);
    if (!$items) {
        return [false, 'Noch keine externen Anfragen beobachtet.'];
    }
    $unknown = array_filter($items, static fn($id) => !isset(services()[$id]));
    return [!$unknown, count($items) . ' Hosts erfasst' . ($unknown ? ' · Zuordnung prüfen · ' . implode(' · ', array_keys($unknown)) : '')];
}

function checks(): array {
    $data = inventory();
    $history = get_option('kvc_history', []);
    $active = active_services($data['services'] ?? []);
    $missing = array_filter($active, static fn($service) => !$service['duration']);
    $unknown = array_diff_key($data['hosts'] ?? [], matched_inventory_hosts($data['hosts'] ?? []));
    $unmapped = array_filter(array_keys($data['cookies'] ?? []), static fn($name) => cookie_service($name, services()) === null);
    $last = $history[0]['finished'] ?? 0;
    $next = wp_next_scheduled('kvc_daily');
    $job = get_option('kvc_job');
    $recent = $last && time() - $last < 36 * HOUR_IN_SECONDS;
    $scheduled = $next && $next > time() - HOUR_IN_SECONDS && !(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON);
    $legal = settings()['legal'] ?: get_privacy_policy_url();
    $cloud = [];
    if (cloud_enabled()) {
        $tick = wp_next_scheduled('kvc_cloud_tick');
        $state = get_option('kvc_cloud_state', []);
        $ok = $tick && $tick > time() - HOUR_IN_SECONDS && !isset($state['error']);
        $cloud[] = ['Cloud-Browser', $ok, $ok ?
            ($state ? 'Letzter Lauf am ' . wp_date('d.m.Y H:i', $state['time']) : 'Wartet auf den ersten Lauf.') :
            'Zeitplan und letzte Meldung unter „Dynamische Frames rund um die Uhr“ prüfen.'];
    }
    $guard = get_option('kvc_guard_plan', []);
    $open = array_filter($guard['rows'] ?? [], static fn($row, $file) =>
        $row['mode'] === 'review' && !isset(guard_preferences()['overrides'][$file]), ARRAY_FILTER_USE_BOTH);
    $incomplete = array_diff(array_keys($guard['names'] ?? []), array_keys($GLOBALS['kvc_installed_names'] ?? []));
    return [
        ['Inhaltsanalyse', $recent && !get_option('kvc_error') && !$job,
            get_option('kvc_error') ? 'Datenbankabfrage fehlgeschlagen. Scan erneut starten.' :
            ($job ? 'In Bearbeitung · ' . $job['count'] . ' Inhalte geprüft' :
            ($last ? 'Letzter Abschluss am ' . wp_date('d.m.Y · H:i', $last) : 'Erster Durchlauf steht aus.'))],
        ['Zeitplan', $scheduled, $scheduled ? 'Nächster Start am ' . wp_date('d.m.Y · H:i', $next) : 'WP-Cron ist deaktiviert oder verspätet. Externen Zeitplan prüfen.'],
        ['Datenschutzerklärung', (bool) $legal, $legal ?: 'Eine veröffentlichte Seite verknüpfen.'],
        ['Dienstangaben', !$missing, $missing ? 'Fehlende Laufzeiten für ' . implode(', ', array_column($missing, 'name')) : 'Für alle erkannten Dienste liegen Laufzeitangaben vor.'],
        ['Externe Hosts', !$unknown, $unknown ? implode(' · ', array_keys($unknown)) : 'Keine offenen Zuordnungen erfasst.'],
        ['Cookie-Namen', !$unmapped, $unmapped ? implode(' · ', $unmapped) : 'Keine unbekannten Cookie-Namen erfasst.'],
        ['Browser-Speicher', empty($data['storage']), empty($data['storage']) ? 'Keine Hinweise im Inline-Code.' :
            'Verwendung im Browser prüfen · ' . implode(', ', array_keys($data['storage']))],
        ['Einwilligungsregister', (bool) get_option('kvc_schema'), get_option('kvc_schema') ? 'Register eingerichtet · ' . retention_label(register_days()) . ' Aufbewahrung' : 'Datenbankeinrichtung prüfen.'],
        ['Automatische Zuordnung', $guard && empty($guard['error']) && !$incomplete && !$open,
            !empty($guard['error']) ? 'Aktualisierung fehlgeschlagen. Dateirechte prüfen.' :
            (!$guard ? 'Analyse ausstehend.' : sprintf('%s · %d Plugins prüfen · %d Einzelprüfungen nicht registriert',
                guard_preferences()['enabled'] ? 'Automatik aktiviert' : 'Nur Bewertung', count($open), count($incomplete)))],
        ['Startregeln für Skripte und Cronjobs', ...launch_check()],
        ['Plugin-Startschutz', !gate_map() || (gate_owned() && !empty($GLOBALS['kvc_gate_applied'])),
            !gate_map() ? 'Keine optionalen Plugins zugeordnet.' : (gate_owned() && !empty($GLOBALS['kvc_gate_applied'])
                ? 'Startfilter geladen. Zuordnungen unter cURL im Webhosting prüfen.'
                : 'Startschutz nicht bestätigt. Startdatei, Verzeichnis und Konfiguration prüfen.')],
        ['Sperrprotokoll', !isset(recent_blocks()['html|unknown']) && !isset(recent_blocks()['request|unknown']),
            isset(recent_blocks()['html|unknown']) || isset(recent_blocks()['request|unknown'])
                ? 'Nicht zugeordnete Ressourcen wurden gesperrt. Externe Hosts und betroffene Funktionen prüfen.'
                : 'Keine Sperren unbekannter HTML- oder Browser-Anfragen gemeldet.'],
        ['Browser-Anfragen', ...channel_status('browser')],
        ['Server-Anfragen', ...channel_status('server')],
        ['Automatischer Frame-Scan', ...frame_scan_status()],
        ...$cloud,
        ['Externe Frames', ...(get_option('kvc_frames', []) ? channel_status('frames') : [true, 'Keine externen Frame-Ziele erfasst.'])],
        ['Messpfade ohne Zuordnung', !get_option('kvc_candidates', []), get_option('kvc_candidates', []) ? 'Siehe externe Verbindungen.' : 'Keine auffälligen Pfade erfasst.'],
        ['Verbindung', is_ssl(), is_ssl() ? 'Der aktuelle Aufruf verwendet HTTPS.' : 'Der aktuelle Aufruf verwendet HTTP.'],
    ];
}

function admin_header(string $tab): void {
    $tabs = ['health' => 'Healthcheck', 'services' => 'Dienste & Einstellungen', 'catalog' => 'Katalog & Laufzeiten', 'history' => 'Verlauf', 'register' => 'Einwilligungsregister', 'system' => 'Systeminfos'];
    $status = get_option('kvc_release_status', []);
    if (!empty($status['latest']['version']) && version_compare($status['latest']['version'], VERSION, '>')) {
        $tabs['system'] .= ' · Update';
    }
    ?>
    <div class="wrap kvc-admin">
        <h1>Küsten Consent</h1>
        <nav aria-label="Küsten Consent">
            <?php foreach ($tabs as $slug => $label) : ?>
                <a href="<?php echo esc_url(admin_url('options-general.php?page=kuesten-consent&tab=' . $slug)); ?>"
                   <?php if ($slug === $tab) { echo 'aria-current="page"'; } ?>><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </nav>
    <?php
}

function dashboard(string $tab): void {
    $data = inventory();
    $history = get_option('kvc_history', []);
    $checks = checks();
    $open = count(array_filter($checks, static fn($row) => !$row[1]));
    $active = active_services($data['services'] ?? []);
    $export = wp_nonce_url(admin_url('admin-post.php?action=kvc_export'), 'kvc_export');
    ?>
    <section class="kvc-hero">
        <div>
            <h2><?php echo $tab === 'history' ? 'Analyseverlauf' : esc_html($open ? sprintf(_n('%d offener Prüfpunkt', '%d offene Prüfpunkte', $open), $open) : 'Alle technischen Prüfungen bestanden'); ?></h2>
            <p>Der tägliche Scan prüft öffentliche Inhalte. Seitenaufrufe ergänzen die Analyse um ausgelieferte Ressourcen und HTTP-Cookies.</p>
        </div>
        <div class="kvc-tools">
            <button type="button" class="kvc-run" data-nonce="<?php echo esc_attr(wp_create_nonce('kvc_scan')); ?>">Analyse starten</button>
            <a href="<?php echo esc_url($export); ?>" download>Bericht als JSON</a>
        </div>
        <output role="status"></output>
    </section>
    <?php if ($tab === 'history') : ?>
        <section class="kvc-panel">
            <h2>Letzte 30 Inhaltsanalysen</h2>
            <?php if (!$history) : ?><p>Nach dem ersten Abschluss erscheint hier der Verlauf.</p><?php endif; ?>
            <?php foreach ($history as $index => $run) :
                $prior = $history[$index + 1]['services'] ?? [];
                $added = array_diff_key($run['services'], $prior);
                $removed = array_diff_key($prior, $run['services']);
                ?>
                <div class="kvc-check"><div>
                    <strong><?php echo esc_html(wp_date('d.m.Y · H:i:s', $run['finished'])); ?></strong>
                    <p><?php echo (int) $run['count']; ?> Inhalte · <?php echo count($run['services']); ?> Dienste im Inhalt</p>
                    <?php if (isset($history[$index + 1])) : ?>
                        <?php if ($added) : ?><p>Neu gefunden · <?php echo esc_html(implode(', ', array_keys($added))); ?></p><?php endif; ?>
                        <?php if ($removed) : ?><p>Im Inhalt entfallen · <?php echo esc_html(implode(', ', array_keys($removed))); ?></p><?php endif; ?>
                    <?php endif; ?>
                </div></div>
            <?php endforeach; ?>
        </section>
    <?php else : ?>
        <div class="kvc-metrics">
            <?php foreach (['Geprüfte Inhalte' => $history[0]['count'] ?? '–', 'Dienste im Dialog' => count($active), 'Cookie-Namen' => count($data['cookies'] ?? [])] as $label => $value) : ?>
                <div><strong><?php echo esc_html($value); ?></strong><?php echo esc_html($label); ?></div>
            <?php endforeach; ?>
        </div>
        <div class="kvc-columns">
            <section class="kvc-panel"><h2>Systemprüfung</h2>
                <?php foreach ($checks as [$label, $ok, $detail]) : ?>
                    <div class="kvc-check">
                        <div><strong><?php echo esc_html($label); ?></strong><p><?php echo esc_html($detail); ?></p></div>
                        <span class="<?php echo $ok ? 'good' : 'review'; ?>"><?php echo $ok ? 'OK' : 'Prüfen'; ?></span>
                    </div>
                <?php endforeach; ?>
            </section>
            <section class="kvc-panel"><h2>Erkannte Dienste</h2>
                <?php if (!$active) : ?><p>Bisher keine Treffer.</p><?php endif; ?>
                <?php foreach ($active as $id => $service) : ?>
                    <div class="kvc-check"><div><strong><?php echo esc_html($service['name']); ?></strong>
                    <p><?php echo esc_html($service['category'] . ' · ' . (isset($data['services'][$id]) ? 'Beobachtet' : (isset(settings()['custom'][$id]) ? 'Konfiguriert' : 'Plugin-Hinweis'))); ?></p></div></div>
                <?php endforeach; ?>
                <a href="<?php echo esc_url(admin_url('options-general.php?page=kuesten-consent&tab=services')); ?>">Dienste bearbeiten →</a>
            </section>
        </div>
        <section class="kvc-panel">
            <h2>Externe Verbindungen</h2>
            <?php foreach (channels() as $channel => $label) :
                foreach (get_option('kvc_' . $channel, []) as $host => $id) : ?>
                    <div class="kvc-check"><strong><?php echo esc_html($host); ?></strong>
                    <div><?php echo esc_html($label . ' · ' . (services()[$id]['name'] ?? 'Offen')); ?></div></div>
                <?php endforeach;
            endforeach; ?>
        </section>
        <?php render_enforcement(); render_frame_lifetimes(); render_script_results(); render_automation(); render_cloud(); render_transport(); ?>
        <p>Browserberichte sind technische Hinweise. Der Inhalts-Scan führt kein JavaScript aus. Messpfade sind Hinweise. Die fachliche Zuordnung erfolgt unter Dienste & Einstellungen.</p>
    <?php endif; ?>
    </div>
    <?php
}

add_action('admin_enqueue_scripts', static function ($hook): void {
    if ($hook !== 'settings_page_kuesten-consent') {
        return;
    }
    wp_enqueue_style('kvc-admin', plugins_url('assets/admin.css', __FILE__), [], VERSION);
    wp_enqueue_script('kvc-admin', plugins_url('assets/admin.js', __FILE__), [], VERSION, true);
});
