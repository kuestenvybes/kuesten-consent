<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

function gate_path(): string {
    return WPMU_PLUGIN_DIR . '/kuesten-consent-gate.php';
}

function gate_owned(): bool {
    $path = gate_path();
    return is_file($path) && !is_link($path) && is_readable($path)
        && hash_file('sha256', $path) === hash_file('sha256', __DIR__ . '/includes/gate-loader.php');
}

function gate_remove(): void {
    if (!is_multisite() && gate_owned()) wp_delete_file(gate_path());
}

function gate_install(): bool {
    if (is_multisite() || (defined('KVC_DISABLE_GATE') && KVC_DISABLE_GATE) ||
        plugin_basename(__DIR__ . '/kuesten-consent.php') !== 'kuesten-consent/kuesten-consent.php') return false;
    if (gate_owned()) return true;
    if (!wp_is_file_mod_allowed('kuesten_consent_gate') || !wp_mkdir_p(WPMU_PLUGIN_DIR)) return false;
    if (file_exists(gate_path()) || is_link(gate_path())) return false;
    $source = file_get_contents(__DIR__ . '/includes/gate-loader.php');
    if (!$source) return false;
    // Publish a complete file exclusively. Never truncate another plugin or follow a destination link.
    $tmp = @tempnam(WPMU_PLUGIN_DIR, 'kvc-');
    if (!$tmp) return false;
    try {
        if (file_put_contents($tmp, $source) !== strlen($source)) return false;
        if (function_exists('link') && @link($tmp, gate_path())) return gate_owned();
        // Hosts may disable hard links. Exclusive creation never replaces an existing file.
        $out = @fopen(gate_path(), 'xb');
        if (!$out) return false;
        $ok = fwrite($out, $source) === strlen($source);
        fclose($out);
        if (!$ok) {
            wp_delete_file(gate_path());
            return false;
        }
        return gate_owned();
    } finally {
        wp_delete_file($tmp);
    }
}

function gate_map(): array {
    if (is_multisite()) return [];
    return array_filter((array) get_option('kvc_plugin_gate', []), static fn($file) => !shop_component($file), ARRAY_FILTER_USE_KEY);
}

function gate_plugins(array $active, array $map): array {
    $stopped = [];
    foreach ($active as $key => $plugin) {
        if (shop_component($plugin) || !isset($map[$plugin]) || $plugin === 'kuesten-consent/kuesten-consent.php') continue;
        $id = $map[$plugin];
        // Never start the plugin on the request submitting a withdrawal, even with an old receipt.
        $saving = wp_doing_ajax() && ($_POST['action'] ?? '') === 'kvc_record';
        if (!$saving && is_string($id) && isset(services()[$id]) && !services()[$id]['essential'] && allowed($id)) continue;
        unset($active[$key]);
        $stopped[] = 'gate|' . (is_string($id) && isset(services()[$id]) ? $id : 'unknown');
    }
    $GLOBALS['kvc_gate_applied'] = true;
    if ($stopped) add_action('init', static function () use ($stopped) { record_blocks($stopped); });
    return array_values($active);
}

function gate_candidates(): array {
    $files = array_diff((array) get_option('active_plugins', []), [plugin_basename(__DIR__ . '/kuesten-consent.php')]);
    $candidates = [];
    foreach ($files as $file) {
        if (!is_string($file) || validate_file($file) || !str_ends_with($file, '.php')) continue;
        $candidates[hash('sha256', $file)] = $file;
    }
    return $candidates;
}

add_action('admin_post_kvc_gate', static function (): void {
    if (!current_user_can('manage_options') || !current_user_can('install_plugins') || is_multisite() ||
        ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Zugriff verweigert.');
    check_admin_referer('kvc_gate');
    $items = wp_unslash($_POST['mapping'] ?? []);
    $candidates = gate_candidates();
    if (!is_array($items) || array_diff_key($candidates, $items) || empty($_POST['complete'])) wp_die('Formular unvollständig. Bitte neu laden.');
    $map = [];
    $enabled = !empty($_POST['automatic']);
    foreach ($candidates as $key => $file) {
        $id = $items[$key];
        if ($id === '@auto') continue;
        if (shop_component($file) && $id !== '') wp_die('Basis- und Zahlungsplugins dürfen nicht vollständig gesperrt werden.');
        if ($id === '') {
            $map[$file] = '';
            continue;
        }
        if (!is_string($id) || !isset(services()[$id]) || services()[$id]['essential'] || !services()[$id]['duration']) {
            wp_die('Nur vollständige optionale Dienstprofile können zugeordnet werden.');
        }
        $map[$file] = $id;
    }
    $prefs = ['enabled'=>$enabled, 'overrides'=>$map];
    $previous = guard_preferences();
    update_option('kvc_guard_preferences', $prefs, false);
    if (guard_preferences() !== $prefs) wp_die('Auswahl konnte nicht gespeichert werden.');
    sync_guard_plan();
    if (!empty(get_option('kvc_guard_plan')['error'])) {
        update_option('kvc_guard_preferences', $previous, false);
        sync_guard_plan();
        wp_die('Startschutz nicht eingerichtet. Pluginverzeichnis, Dateirechte und vorhandene Startdatei prüfen.');
    }
    if ($enabled) prioritize_transport_guard();
    if ($enabled && !wp_next_scheduled('kvc_continue')) wp_schedule_single_event(time() + 10, 'kvc_continue');
    wp_safe_redirect(admin_url('options-general.php?page=kuesten-consent#kvc-gate'));
    exit;
});

function render_gate(): void {
    if (is_multisite()) {
        echo '<p>Der Startschutz für ganze Plugins ist nur für WordPress-Einzelinstallationen verfügbar.</p>';
        return;
    }
    if (!current_user_can('install_plugins')) return;
    $map = gate_map();
    $prefs = guard_preferences();
    $report = get_option('kvc_guard_plan', []);
    $sources = get_option('kvc_sources', []);
    $candidates = gate_candidates();
    $missing = array_diff_key($map, array_flip($candidates));
    $profiles = array_filter(services(), static fn($s) => !$s['essential'] && $s['duration'] !== '');
    uasort($profiles, static fn($a,$b) => strcasecmp($a['name'],$b['name']));
    ?>
    <div id="kvc-gate">
    <h3>Automatische Zuordnung und cURL-Schutz</h3>
    <p>Die Analyse ordnet Plugins nach Katalog und Quellcode zu. Nur geprüfte PHP-Dateistände reiner Tracking-Plugins ohne deklarierte Abhängigkeiten erhalten automatischen Startschutz. Sonst werden geeignete Einzelaufrufe geprüft oder zur Prüfung angezeigt.</p>
    <?php if (!empty($report['error'])) : ?><p><strong>Startschutz konnte nicht aktualisiert werden. Startdatei und Dateirechte prüfen.</strong></p><?php endif; ?>
    <p><strong><?php echo !$map ? 'Kein ganzer Pluginstart gesperrt' : (gate_owned() && !empty($GLOBALS['kvc_gate_applied']) ?
        'Startschutz aktiv' : 'Startschutz nicht bestätigt – Konfiguration und Dateirechte prüfen'); ?></strong></p>
    <p>Ohne gültige Einwilligung wird das gesamte zugeordnete Plugin beim WordPress-Start ausgelassen. Das erfasst auch globale und parallele cURL-Aufrufe. Es betrifft ebenfalls Adminbereich, AJAX und Hintergrundjobs. Nur eigenständige optionale Plugins mit einem Zweck zuordnen. Keine Shop-, Zahlungs-, Sicherheits- oder Basisplugins auswählen.</p>
    <p>Beim ersten Speichern einer Zuordnung legt Küsten Consent die mitgelieferte Startdatei in wp-content/mu-plugins an. Alle Zuordnungen entfernen und speichern löscht die eigene Startdatei wieder. Die Änderung erfordert eine neue Einwilligung.</p>
    <?php if ($missing) : ?>
        <p>Plugin nicht mehr aktiv oder umbenannt. Die Zuordnung wird beim Speichern entfernt. Bitte prüfen – <?php echo esc_html(implode(', ', array_keys($missing))); ?></p>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('kvc_gate'); ?>
        <input type="hidden" name="action" value="kvc_gate">
        <p><label><input type="checkbox" name="automatic" value="1" <?php checked($prefs['enabled']); ?>>
        Schutz nach jeder Analyse automatisch auswählen und aktivieren</label></p>
        <p>Manuelle Auswahl hat Vorrang. „Normal laden“ nimmt das Plugin von der automatischen Zuordnung aus. Die allgemeine Hintergrundoption „Automatik aus“ unterbindet die Einzelprüfung. Eine manuelle globale Einzelprüfung bleibt unabhängig davon wirksam.</p>
        <?php foreach ($candidates as $key => $file) :
            $row = $report['rows'][$file] ?? [];
            $choice = $prefs['overrides'][$file] ?? '@auto';
            $labels = array_map(static fn($id) => services()[$id]['name'] ?? $id, $row['ids'] ?? []);
            $status = 'Normaler Start';
            if (isset($map[$file])) $status = gate_owned() && !empty($GLOBALS['kvc_gate_applied']) ? 'Startschutz' : 'Startschutz nicht bestätigt';
            elseif ($choice === '@auto' && ($row['mode'] ?? '') === 'selective' && $prefs['enabled']) {
                $status = array_diff($row['names'], array_keys($GLOBALS['kvc_installed_names'] ?? [])) ? 'Einzelprüfung unvollständig' : 'Einzelprüfung registriert';
            }
        ?>
            <p><label><strong><?php echo esc_html($file); ?></strong>
            <?php echo esc_html(isset($sources['Plugin · ' . $file]) ? ' · ' . (int) $sources['Plugin · ' . $file]['calls'] . ' cURL-Fundstellen' : ' · Scan ausstehend'); ?><br>
            <?php echo esc_html(implode(' · ', array_filter([$status, implode(', ', $labels), $row['reason'] ?? 'Analyse ausstehend']))); ?><br>
            <select name="mapping[<?php echo esc_attr($key); ?>]">
                <option value="@auto" <?php selected($choice, '@auto'); ?>>Automatisch entscheiden</option>
                <option value="" <?php selected($choice, ''); ?>>Normal laden</option>
                <?php if (isset($map[$file]) && !isset($profiles[$map[$file]])) : ?>
                    <option selected value="!">Dienst fehlt – gesperrt, bitte neu zuordnen</option>
                <?php endif; ?>
                <?php foreach (shop_component($file) ? [] : $profiles as $id=>$row) : ?>
                    <option value="<?php echo esc_attr($id); ?>" <?php selected($choice, $id); ?>><?php echo esc_html($row['name']); ?></option>
                <?php endforeach; ?>
            </select></label></p>
        <?php endforeach; ?>
        <input type="hidden" name="complete" value="1">
        <button type="submit" class="button button-primary">Schutz speichern</button>
    </form>
    </div>
    <?php
}
