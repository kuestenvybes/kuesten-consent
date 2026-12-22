<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

// A separate policy intersects with any policy already provided by the site.
// Keep path restrictions for shared hosts, including the GA and GTM split.
function consent_policy(): string {
    $sources = ["'self'", "'unsafe-inline'", 'data:', 'blob:'];
    foreach (services() as $id => $service) {
        if (!allowed($id)) continue;
        foreach ($service['hosts'] as $rule) {
            if (!preg_match('~^(?:[a-z0-9-]+\.)+[a-z0-9-]+(?:/[a-zA-Z0-9._/-]*)?$~D', $rule)) continue;
            $sources[] = 'https://' . $rule;
            if ($service['essential']) continue;
            $sources[] = 'https://*.' . $rule;
            if (str_contains($rule, '/') && !str_ends_with($rule, '/')) {
                $sources[] = 'https://' . $rule . '/';
                $sources[] = 'https://*.' . $rule . '/';
            }
        }
    }
    return "default-src " . implode(' ', array_unique($sources)) . "; base-uri 'self'; object-src 'none'";
}

// Record only the latest block per channel and service. No cookie data, URLs or visitor IDs.
function record_blocks(array $events): void {
    if (!$events || !empty($GLOBALS['kvc_auditing_embed'])) return;
    $old = get_option('kvc_blocks', []);
    $updates = [];
    foreach ($events as $key) {
        if (!is_string($key) || !preg_match('/^(html|http|curl|gate|header|cookie|request|policy|worker|endpoint)\|([a-z0-9_-]{1,80})$/D', $key, $m)) continue;
        if ($m[2] !== 'unknown' && !isset(services()[$m[2]])) continue;
        if (($old[$key] ?? 0) < time() - 60) $updates[$key] = time();
    }
    if ($updates) update_option('kvc_blocks', array_slice($updates + $old, 0, 100, true), false);
}

function recent_blocks(): array {
    return array_filter(get_option('kvc_blocks', []), static fn($t) => $t > time() - 30 * DAY_IN_SECONDS);
}
add_action('kvc_daily', static function () {
    if (get_option('kvc_blocks')) update_option('kvc_blocks', recent_blocks(), false);
});

// Only used on resource URLs. Do not treat links or configuration strings as embeds.
function resource_rules(string $url, array &$unknown, bool $hint = false): array {
    $hosts = [];
    $rules = match_url($url, $hosts, $hint);
    $unknown += $hosts;
    return $hosts ? ['@unknown' => true] : $rules;
}

function render_enforcement(): void {
    $channels = ['endpoint'=>'Lokale Verarbeitung','html'=>'HTML', 'http'=>'WordPress HTTP', 'curl'=>'cURL-Adapter', 'gate'=>'Plugin-Start', 'header'=>'Set-Cookie',
        'cookie'=>'Browser-Cookie', 'request'=>'Browser-Anfrage', 'policy'=>'Browser-Richtlinie', 'worker'=>'Worker / Stream'];
    $rows = recent_blocks();
    arsort($rows);
    $runtime = plugins_url('assets/runtime.js', __FILE__) . '?ver=' . VERSION;
    ?>
    <section class="kvc-panel">
        <h2>Wirksamkeit der Sperren</h2>
        <p id="kvc-check-result" role="status">Browser-Selbsttest ausstehend</p>
        <p>Der Test verwendet lokale Testregeln in einem separaten Frame. Er prüft keine Live-Seiten oder direkten cURL-Aufrufe fremder Plugins.</p>
        <script defer src="<?php echo esc_url(plugins_url('assets/enforcement.js', __FILE__) . '?ver=' . VERSION); ?>" data-local="<?php echo esc_attr(wp_json_encode([local_paths(),local_actions()])); ?>" data-runtime="<?php echo esc_url($runtime); ?>"></script>
        <?php render_local_checks($rows); render_direct_guard(); ?>
        <h3>Letzte Sperren</h3>
        <p>Je Dienst und Kanal, auf eine Meldung pro Minute begrenzt. Browserberichte sind ungeprüft. Unbekannte externe Ressourcen unter „Dienste &amp; Einstellungen“ zuordnen. Direkte Aufrufe bereits geladener Plugins sind nur über passende Schnittstellen kontrollierbar.</p>
        <?php if (!$rows) : ?><p>Keine Sperren in den letzten 30 Tagen gemeldet.</p>
        <?php else : ?><div class="kvc-review"><table class="widefat striped"><thead><tr><th>Zeit</th><th>Kanal</th><th>Dienst</th></tr></thead><tbody>
        <?php foreach (array_slice($rows, 0, 20, true) as $key => $time) :
            [$channel,$id] = explode('|', $key, 2); ?>
            <tr><td><?php echo esc_html(wp_date('d.m.Y H:i', $time)); ?></td><td><?php echo esc_html($channels[$channel] ?? '–'); ?></td>
            <td><?php echo esc_html(services()[$id]['name'] ?? 'Nicht zugeordnet'); ?></td></tr>
        <?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
    <?php
}
