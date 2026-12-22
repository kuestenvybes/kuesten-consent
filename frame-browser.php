<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// The embedded site explicitly chooses both the recipients and the names it can report.
function reportable_frame_cookie(string $name): bool {
    return preg_match('/^[a-zA-Z0-9_.-]{1,64}$/D', $name) &&
        !preg_match('/^(?:wp[-_]|wordpress|woocommerce_|kvc_|phpsessid$)|[a-f0-9]{16,}|\d{8,}/i', $name) &&
        !protected_cookie($name);
}

function frame_recipients(string $raw): ?array {
    $result = [];
    if (strlen($raw) > 8192) return null;
    foreach (preg_split('/\R/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) as $line) {
        $names = preg_split('/[\s,]+/', trim($line), -1, PREG_SPLIT_NO_EMPTY);
        if (!$names) continue;
        $origin = strtolower(array_shift($names));
        if (!$names || count($names) > 12 || strlen($origin) > 261 ||
            !preg_match('~^https://(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$~D', $origin) ||
            isset($result[$origin]) || count($result) >= 8) return null;
        foreach ($names as $name) {
            if (!reportable_frame_cookie($name)) return null;
        }
        $result[$origin] = array_values(array_unique($names));
    }
    return $result;
}

function sanitize_frame_recipients($input): string {
    if (!is_string($input) || frame_recipients($input) === null) {
        add_settings_error('kvc_recipients', 'invalid', 'Pro Zeile eine eindeutige HTTPS-Adresse ohne Pfad und 1 bis 12 konkrete Cookie-Namen angeben. Maximal acht Empfänger.');
        return (string) get_option('kvc_recipients', '');
    }
    return trim($input);
}

function frame_reporter_script(): void {
    $parents = frame_recipients((string) get_option('kvc_recipients', ''));
    if (!$parents || is_user_logged_in()) return;
    echo wp_get_script_tag([
        'src' => plugins_url('assets/frame-reporter.js', __FILE__) . '?ver=' . VERSION,
        'data-kvc-parents' => wp_json_encode($parents),
    ]);
}
add_action('wp_head', __NAMESPACE__ . '\frame_reporter_script', PHP_INT_MIN + 1);

function frame_report_names(string $id, array $service): array {
    $catalog = [
        'youtube' => ['YSC', '__Secure-YNID', '__Secure-YENID', 'VISITOR_INFO1_LIVE', 'VISITOR_PRIVACY_METADATA'],
        'vimeo' => ['player', 'vuid', '__cf_bm'], 'kvc-spotify' => ['sp_t', 'sp_landing'],
        'kvc-wistia' => ['_distillery'], 'kvc-tiktok-videos' => ['ttwid'],
        'kvc-dailymotion' => ['v1st', 'v1st_dm'],
    ];
    $names = array_merge($service['cookies'], measurement_profiles()[$id] ?? [], $catalog[$id] ?? []);
    return array_slice(array_values(array_unique(array_filter($names, __NAMESPACE__ . '\reportable_frame_cookie'))), 0, 40);
}

function frame_browser_rows(): array {
    return array_filter(get_option('kvc_frame_browser', []), static fn($row) => $row['time'] > time() - 30 * DAY_IN_SECONDS);
}

// A shared Domain cookie must be visible to the main site as well as the
// declared frame host. Never treat a client assertion as issuer verification.
function shared_scope(string $site, string $host, string $scope): bool {
    return $site !== $host && strlen($scope) <= 253 &&
        preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,63}$/D', $scope) &&
        host_matches($site, $scope) && host_matches($host, $scope);
}

// Client reports are untrusted. Keep them out of activation, policy version and public disclosures.
function store_frame_browser(array $batch): void {
    $rows = frame_browser_rows();
    $updates = [];
    foreach (array_slice($batch, 0, 20) as $entry) {
        if (!is_array($entry)) continue;
        $id = $entry['id'] ?? null;
        $host = $entry['host'] ?? null;
        $name = $entry['name'] ?? null;
        $seconds = $entry['seconds'] ?? null;
        $source = $entry['source'] ?? null;
        if (!is_string($id) || !is_string($host) || !is_string($name) ||
            !is_int($seconds) || ($seconds !== -1 && ($seconds < 1 || $seconds > 3155760000)) ||
            !in_array($source, ['initial', 'change', 'shared'], true)) continue;
        $service = services()[$id] ?? null;
        if (!$service || $service['essential'] || !allowed($id) ||
            !in_array($name, frame_report_names($id, $service), true) ||
            strlen($host) > 253 || !preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,63}$/D', $host)) continue;
        $matches = false;
        foreach ($service['hosts'] as $rule) {
            if (host_matches($host, explode('/', $rule)[0])) $matches = true;
        }
        if (!$matches) continue;
        $scope = '';
        if ($source === 'shared') {
            $scope = $entry['scope'] ?? null;
            $site = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
            if (!is_string($scope) || !shared_scope($site, $host, $scope)) continue;
        }
        $key = implode('|', [$id, $host, $name, $source]) . ($scope ? '|' . $scope : '');
        $prior = $rows[$key] ?? null;
        if ($prior && $prior['time'] > time() - HOUR_IN_SECONDS &&
            ($source !== 'change' || abs($prior['seconds'] - $seconds) <= 1)) continue;
        $updates[$key] = compact('id', 'host', 'name', 'seconds', 'source', 'scope') + ['time' => time()];
    }
    if ($updates) update_option('kvc_frame_browser', array_slice($updates + $rows, 0, 100, true), false);
}

add_action('kvc_daily', static function (): void {
    if (get_option('kvc_frame_browser')) update_option('kvc_frame_browser', frame_browser_rows(), false);
});

function render_frame_browser(): void {
    $all = frame_browser_rows();
    $shared = array_filter($all, static fn($row) => $row['source'] === 'shared');
    $rows = array_diff_key($all, $shared);
    ?>
    <section class="kvc-panel">
        <h2>Im Browser sichtbare Domain-Cookies</h2>
        <p>Nach der Einwilligung meldet die Hauptseite die Restlaufzeit lesbarer Cookies mit gemeinsamer Domain. Der Frame-Host gibt den Kontext an. Wer das Cookie gesetzt hat, bleibt offen. Die Meldungen sind unbestätigt.</p>
        <?php if (!$shared) : ?>
            <p>Keine gemeinsame Cookie-Domain mit auslesbarer Laufzeit beobachtet. Das schließt Cookies in fremden Frames nicht aus.</p>
        <?php else : ?>
            <div class="kvc-review"><table class="widefat striped"><thead><tr>
                <th>Frame-Host</th><th>Cookie-Domain</th><th>Cookie</th><th>Restlaufzeit</th><th>Zuletzt</th>
            </tr></thead><tbody>
            <?php foreach ($shared as $row) : ?>
                <tr><td><?php echo esc_html($row['host']); ?></td><td><?php echo esc_html($row['scope']); ?></td>
                <td><code><?php echo esc_html($row['name']); ?></code></td>
                <td><?php echo esc_html(duration_label($row['seconds'])); ?></td>
                <td><?php echo esc_html(wp_date('d.m.Y H:i', $row['time'])); ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>
    <section class="kvc-panel">
        <h2>Browsermessungen aus mitwirkenden Frames</h2>
        <p>Der eingebettete Dienst meldet seine eigene Restlaufzeit nach Einwilligung. Eine Änderung zeigt den Stand unmittelbar nach dem Ereignis. Die Angaben sind unbestätigt und ändern den Dialog nicht.</p>
        <?php if (!$rows) : ?>
            <p>Noch keine Meldungen. Der Frame muss die Messung unterstützen und auf seine Cookies zugreifen dürfen. Externe Serverabrufe erscheinen separat.</p>
        <?php else : ?>
            <div class="kvc-review"><table class="widefat striped"><thead><tr>
                <th>Dienst und Host</th><th>Cookie</th><th>Messzeitpunkt</th><th>Restlaufzeit</th><th>Zuletzt</th>
            </tr></thead><tbody>
            <?php foreach ($rows as $row) : ?>
                <tr><td><?php echo esc_html(services()[$row['id']]['name'] ?? $row['id']); ?><br><?php echo esc_html($row['host']); ?></td>
                <td><code><?php echo esc_html($row['name']); ?></code></td>
                <td><?php echo $row['source'] === 'change' ? 'Bei Änderung' : 'Beim Verbinden'; ?></td>
                <td><?php echo esc_html(duration_label($row['seconds'])); ?></td>
                <td><?php echo esc_html(wp_date('d.m.Y H:i', $row['time'])); ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>
    <?php
}
