<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function register_days(): int {
    return max(1, min(3650, (int) get_option('kvc_retention', 365)));
}

function choice_age(): int {
    return min(MAX_AGE, register_days() * DAY_IN_SECONDS);
}

function retention_label(int $days): string {
    return $days === 1 ? '1 Tag' : $days . ' Tage';
}

function validate_retention($value): int {
    $days = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3650]]);
    if ($days === false) {
        add_settings_error('kvc_retention', 'invalid', 'Die Aufbewahrung muss zwischen 1 und 3650 Tagen liegen.');
        return register_days();
    }
    return $days;
}

function register_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'kvc_receipts';
}

function install_register(): void {
    global $wpdb;
    if (get_option('kvc_schema') === '1') {
        return;
    }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = register_table();
    dbDelta("CREATE TABLE $table (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        receipt char(36) NOT NULL,
        token_hash char(64) NOT NULL,
        predecessor char(36) DEFAULT NULL,
        recorded bigint unsigned NOT NULL,
        policy char(16) NOT NULL,
        decision varchar(20) NOT NULL,
        selection text NOT NULL,
        disclosure longtext NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY receipt (receipt),
        UNIQUE KEY token_hash (token_hash),
        UNIQUE KEY predecessor (predecessor),
        KEY recorded (recorded)
    ) " . $wpdb->get_charset_collate() . ';');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
        update_option('kvc_schema', '1', false);
    }
}
add_action('init', __NAMESPACE__ . '\\install_register', 1);

function purge_receipts(): void {
    global $wpdb;
    $wpdb->query($wpdb->prepare('DELETE FROM ' . register_table() . ' WHERE recorded < %d', time() - register_days() * DAY_IN_SECONDS));
}
add_action('kvc_daily', __NAMESPACE__ . '\\purge_receipts');

function current_receipt(): ?array {
    global $wpdb;
    $token = $_COOKIE[cookie_name()] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token) || !get_option('kvc_schema')) {
        return null;
    }
    $table = register_table();
    return $wpdb->get_row($wpdb->prepare(
        "SELECT a.receipt,a.selection,a.policy,a.recorded,a.disclosure FROM $table a
         LEFT JOIN $table b ON b.predecessor=a.receipt
         WHERE a.token_hash=%s AND b.id IS NULL AND a.recorded >= %d",
        hash('sha256', $token), time() - choice_age()
    ), ARRAY_A);
}

function service_scope(string $id): string {
    $service = services()[$id] ?? null;
    if (!$service) return '';
    $plugins = array_keys(gate_map(), $id, true);
    sort($plugins);
    $scope=[$service,$plugins];
    if ($id === JETPACK_STATS) $scope[] = STATS_PROOF;
    if (isset(service_states()[$id]['epoch'])) $scope[]=service_states()[$id]['epoch'];
    return hash('sha256', wp_json_encode($scope));
}

function record_action(string $event, string $parent, array $ids): string {
    return 'kvc_record_' . $event . $parent . policy_version() .
        wp_json_encode([$ids, array_map(__NAMESPACE__ . '\\service_scope', $ids)]);
}

function receipt_choices(?array $row): array {
    if (!$row) return [];
    $values = json_decode($row['selection'], true);
    if (!is_array($values) || !$values || array_filter($values, static fn($v) => !is_bool($v))) return [];
    $details = json_decode($row['disclosure'], true);
    foreach (service_states() as $id=>$state) {
        if (isset($values[$id]) && (!empty($state['disabled']) || $row['policy']!==policy_version())) $values[$id]=false;
    }
    if ($row['policy'] !== policy_version()) {
        // Do not carry grants forward from an unknown policy.
        return ($details['plugin'] ?? '') === '1.11.0' && $row['policy'] === legacy_policy_version() ? $values : [];
    }
    foreach ($values as $id => $grant) {
        // A changed service needs a fresh opt-in. Preserve all unrelated decisions.
        if ($grant && (!isset(services()[$id]) || ($details['scopes'][$id] ?? null) !== service_scope($id))) {
            $values[$id] = false;
        }
    }
    return $values;
}

function choices(): array {
    static $result;
    return $result ??= receipt_choices(current_receipt());
}

function ajax_guard(string $action): void {
    $origin = get_http_origin();
    $home = wp_parse_url(home_url('/'));
    $expected = $home['scheme'] . '://' . $home['host'] . (isset($home['port']) ? ':' . $home['port'] : '');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$origin ||
        $origin !== $expected ||
        ($_SERVER['HTTP_X_KVC'] ?? '') !== '1' ||
        !check_ajax_referer($action, '_ajax_nonce', false)) {
        wp_send_json_error('reload', 403);
    }
}

function save_receipt(): void {
    global $wpdb;
    $raw = $_POST['selection'] ?? '';
    if (!is_string($raw) || strlen($raw) > 4000) {
        wp_send_json_error('invalid', 400);
    }
    $values = json_decode(wp_unslash($raw), true);
    if (!is_array($values)) {
        wp_send_json_error('invalid', 400);
    }
    ksort($values);
    $event = sanitize_text_field($_POST['event'] ?? '');
    $parent = sanitize_text_field($_POST['previous'] ?? '');
    if (!wp_is_uuid($event, 4)) {
        wp_send_json_error('invalid', 400);
    }
    ajax_guard(record_action($event, $parent, array_keys($values)));
    $mode = $_POST['mode'] ?? '';
    if (array_intersect_key($values,disabled_services())) wp_send_json_error('reload',409);
    $active = array_filter(services(), static fn($service, $id) => $service['essential'] || isset($values[$id]), ARRAY_FILTER_USE_BOTH);
    $optional = array_filter($active, static fn($service) => !$service['essential']);
    if (!$optional || array_diff_key($values, $optional) ||
        array_diff_key($optional, $values) || !in_array($mode, ['reject', 'accept', 'custom'], true) ||
        ($_POST['policy'] ?? '') !== policy_version()) {
        wp_send_json_error('reload', 409);
    }
    foreach ($optional as $id => $service) {
        if (!is_bool($values[$id]) || ($values[$id] && (!$service['duration'] || $mode === 'reject')) ||
            ($mode === 'accept' && $service['duration'] && !$values[$id])) {
            wp_send_json_error('invalid', 400);
        }
    }
    $previous = current_receipt();
    if (($previous['receipt'] ?? '') !== ($_POST['previous'] ?? '')) {
        wp_send_json_error('reload', 409);
    }
    $before = $previous ? json_decode($previous['selection'], true) : [];
    $revoked = array_diff_key(array_filter($before), array_filter($values));
    $decision = $revoked ? 'withdraw' : $mode;
    $snapshot = $scopes = [];
    foreach ($active as $id => $service) {
        if (!empty($values[$id])) $scopes[$id] = service_scope($id);
        $snapshot[$id] = array_diff_key($service, array_flip(['inline', 'plugins', 'hosts']));
    }
    if ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . register_table() . ' WHERE receipt=%s', $event))) {
        wp_send_json_error('reload', 409);
    }
    $token = bin2hex(random_bytes(32));
    $inserted = $wpdb->insert(register_table(), [
        'receipt' => $event,
        'token_hash' => hash('sha256', $token),
        'predecessor' => $previous['receipt'] ?? null,
        'recorded' => time(),
        'policy' => policy_version(),
        'decision' => $decision,
        'selection' => wp_json_encode($values),
        'disclosure' => wp_json_encode([
            'plugin' => VERSION, 'retention_days' => register_days(), 'revision' => settings()['revision'], 'action' => $mode,
            'privacy' => settings()['legal'] ?: get_privacy_policy_url(),
            'services' => $snapshot, 'scopes' => $scopes, 'withdrawn' => array_keys($revoked),
        ]),
    ]);
    if (!$inserted) {
        wp_send_json_error('storage', 503);
    }
    wp_send_json_success(['token' => $token]);
}
add_action('wp_ajax_kvc_record', __NAMESPACE__ . '\\save_receipt');
add_action('wp_ajax_nopriv_kvc_record', __NAMESPACE__ . '\\save_receipt');

function register_page(): void {
    global $wpdb;
    $table = register_table();
    $page = max(1, absint($_GET['paged'] ?? 1));
    $search = sanitize_text_field(wp_unslash($_GET['receipt'] ?? ''));
    $where = $search === '' ? '' : $wpdb->prepare(' WHERE receipt=%s OR predecessor=%s', $search, $search);
    $rows = $wpdb->get_results("SELECT receipt,predecessor,recorded,policy,decision,selection,disclosure FROM $table $where ORDER BY id DESC " .
        $wpdb->prepare('LIMIT 21 OFFSET %d', ($page - 1) * 20), ARRAY_A);
    $labels = ['withdraw' => 'Widerruf', 'accept' => 'Alle erlaubt', 'reject' => 'Abgelehnt', 'custom' => 'Einzelauswahl'];
    ?>
    <section class="kvc-hero"><div><h2>Einwilligungsregister</h2>
    <p>Entscheidungen dieser Website · Aufbewahrung <?php echo esc_html(retention_label(register_days())); ?> · Bereinigung per WP-Cron</p></div></section>
    <form method="get" class="kvc-search">
        <input type="hidden" name="page" value="kuesten-consent">
        <input type="hidden" name="tab" value="register">
        <input name="receipt" type="search" class="regular-text" aria-label="Beleg-ID" placeholder="Beleg-ID oder Vorgänger suchen" value="<?php echo esc_attr($search); ?>">
        <button class="button">Suchen</button>
        <a href="<?php echo esc_url(remove_query_arg(['receipt', 'paged'])); ?>">Alle anzeigen</a>
    </form>
    <?php if (!$rows) : ?><p>Keine passenden Belege vorhanden.</p><?php endif; ?>
    <?php foreach (array_slice($rows, 0, 20) as $row) :
        $details = json_decode($row['disclosure'], true);
        $values = json_decode($row['selection'], true);
        ?>
        <details><summary><strong><?php echo esc_html($labels[$row['decision']]); ?></strong>
            · <?php echo esc_html(wp_date('d.m.Y · H:i:s', $row['recorded'])); ?>
            · <?php echo count(array_filter($values)) . ' von ' . count($values); ?> erlaubt</summary>
            <p>Beleg <code><?php echo esc_html($row['receipt']); ?></code></p>
            <?php if ($row['predecessor']) : ?><p>Vorgänger <a href="<?php echo esc_url(add_query_arg('receipt', $row['predecessor'], remove_query_arg('paged'))); ?>"><?php echo esc_html($row['predecessor']); ?></a></p><?php endif; ?>
            <p>Informationsstand <?php echo esc_html($details['revision'] . ' · ' . $row['policy']); ?></p>
            <?php foreach ($values as $id => $value) : ?>
                <div class="kvc-check"><strong><?php echo esc_html($details['services'][$id]['name']); ?></strong>
                <?php echo $value ? 'Erlaubt' : 'Gesperrt'; ?></div>
            <?php endforeach; ?>
            <details><summary>Gespeicherte Dienstangaben</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere"><?php echo esc_html(wp_json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></pre></details>
        </details>
    <?php endforeach;
    echo '<div class="kvc-tools">';
    if ($page > 1) {
        echo '<a class="button" href="' . esc_url(add_query_arg('paged', $page - 1)) . '">Zurück</a>';
    }
    if (count($rows) > 20) {
        echo '<a class="button" href="' . esc_url(add_query_arg('paged', $page + 1)) . '">Weiter</a>';
    }
    echo '</div></div>';
}
