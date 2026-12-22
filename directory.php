<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// Local reference only. Never load the index in the public request path.
function cookie_directory(): array {
    static $index;
    if (isset($index)) return $index;
    $index = ['rows' => [], 'domains' => [], 'names' => []];
    $file = __DIR__ . '/data/cookies.json';
    if (!is_readable($file)) return $index;
    $index['rows'] = json_decode(file_get_contents($file), true) ?: [];
    foreach ($index['rows'] as [$platform, $type, $key, $domain, $duration, $owner, $wildcard]) {
        if ($domain) $index['domains'][$domain][$platform][$type] = true;
        if (!$wildcard) $index['names'][$key][] = $platform . ($duration ? ' · ' . $duration : '');
    }
    return $index;
}

function assess_host(string $host, array $signals, bool $candidate, bool $frame): array {
    $platforms = cookie_directory()['domains'][$host] ?? [];
    $integration = known_integration($host);
    $name = $integration ?: (count($platforms) === 1 ? array_key_first($platforms) : $host);
    $browser = isset($signals['browser']);
    $reason = [];
    $category = '';
    if ($platforms) {
        $reason[] = 'Domain im Katalog · ' . implode(', ', array_keys($platforms));
        $types = array_merge(...array_values($platforms));
        if (count($types) === 1) {
            $category = ['Analytics' => 'Statistik', 'Marketing' => 'Marketing'][array_key_first($types)] ?? '';
        }
    }
    if ($candidate) $reason[] = 'Möglicher Messpfad';
    if ($frame) $reason[] = 'Frame-Hinweis';
    if (!$integration && !$category) {
        foreach (['Marketing' => 'ads?|adserver|retargeting|remarketing|conversion',
                  'Statistik' => 'analytics|tracking|track|telemetry|stats|metrics|pixel|collect',
                  'Externe Medien' => 'player|video|embed|maps|fonts',
                  'Komfort' => 'chat|support|booking'] as $label => $tokens) {
            if (preg_match('/(?:^|[.-])(' . $tokens . ')(?:[.-]|$)/', $host, $match)) {
                $category = $label;
                $reason[] = 'Namenshinweis „' . $match[1] . '“';
                break;
            }
        }
        if (!$category && $candidate) $category = 'Statistik';
        if (!$category && $frame) $category = 'Externe Medien';
    }
    $priority = !$browser ? (isset($signals['server']) ? 'Server prüfen' : 'Beobachten') :
        ($candidate || in_array($category, ['Marketing', 'Statistik'], true) ? 'Hohe Prüfpriorität' : 'Einbindung prüfen');
    $summary = implode(' · ', array_merge([$priority, $category ? 'Vermutlich ' . $category : 'Zweck offen'], $reason));
    $draft = ['name' => $name];
    if ($category) $draft['category'] = $category;
    return compact('summary', 'draft');
}

function directory_page(): void {
    $index = cookie_directory();
    $timings = recent_lifetimes();
    render_frame_lifetimes();
    measurement_summary($timings);
    $sources = ['verified' => 'Browser · nach Schreiben gelesen', 'scanner' => 'Chromium · Restlaufzeit', 'js' => 'JavaScript · Setzversuch', 'store' => 'Browser · Restlaufzeit',
        'header' => 'HTTP · Vorgabe', 'blocked' => 'HTTP · blockiert'];
    $query = is_string($_GET['q'] ?? null) ? trim(sanitize_text_field(wp_unslash($_GET['q']))) : '';
    $matches = static fn($fields) => $query === '' || stripos(implode(' ', $fields), $query) !== false;
    $rows = array_values(array_filter($index['rows'], $matches));
    $pages = max(1, (int) ceil(count($rows) / 40));
    $page = max(1, min($pages, absint($_GET['pnum'] ?? 1)));
    ?>
    <section class="kvc-panel">
        <h2>Cookie-Laufzeiten · letzte 30 Tage</h2>
        <p>Letzter Messwert pro Name oder Muster und Quelle. HTTP und JavaScript zeigen Vorgaben, auch bei erfolglosen Schreibversuchen. Browserwerte sind unbestätigt. Sie ändern keine Freigaben. Der Referenzwert ist ein möglicher Treffer anhand des Namens.</p>
        <?php if (!$timings) : ?><p>Noch keine Laufzeiten erfasst.</p><?php else : ?>
        <div class="kvc-review"><table class="widefat striped">
            <thead><tr><th>Cookie · Dienst</th><th>Quelle</th><th>Laufzeit</th><th>Referenz</th><th>Zuletzt</th></tr></thead><tbody>
            <?php foreach ($timings as $item) :
                $name = $item['name'];
                $id = $item['source'] === 'scanner' ? null : (measurement_owner($name) ?? cookie_service($name, services()));
                ?>
                <tr><td><code><?php echo esc_html($name); ?></code><br><?php echo esc_html(($item['host'] ?? '') ?: (services()[$id]['name'] ?? 'Offen')); ?></td>
                    <td><?php echo esc_html($sources[$item['source']]); ?></td>
                    <td><strong><?php echo esc_html(duration_label($item['seconds'])); ?></strong></td>
                    <td><?php echo esc_html(implode(' / ', array_slice($index['names'][$name] ?? ['–'], 0, 3))); ?></td>
                    <td><?php echo esc_html(wp_date('d.m.Y H:i', $item['time'])); ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>
    <section class="kvc-panel">
        <h2><?php echo count(catalog()); ?> Dienstprofile · <?php echo count($index['rows']); ?> Referenzeinträge</h2>
        <form method="get">
            <input type="hidden" name="page" value="kuesten-consent"><input type="hidden" name="tab" value="catalog">
            <input type="search" class="regular-text" name="q" aria-label="Katalog durchsuchen" placeholder="Dienst, Cookie oder Host" value="<?php echo esc_attr($query); ?>">
            <button class="button button-primary">Suchen</button>
        </form>
        <h3>Automatische Erkennung</h3>
        <p>Die Regeln gelten für passende Einbindungen. Die 55 nachgerüsteten Profile verwenden automatisch Anbieterangaben oder Vergleichswerte. Eindeutige lokale HTTP-Vorgaben ergänzt der tägliche Scan.</p>
        <div class="kvc-review"><table class="widefat striped"><thead><tr><th>Dienst</th><th>Kategorie</th><th>Hosts oder Pfade</th><th>Cookie-Muster</th><th>Speicherdauer und Quelle</th></tr></thead><tbody>
        <?php foreach (array_intersect_key(services(), catalog()) as $id => $profile) :
            if (!$matches([$profile['name'], $profile['provider'], $profile['category'], ...$profile['hosts'], ...$profile['cookies']])) continue; ?>
            <tr><?php foreach ([$profile['name'], $profile['category'], implode(', ', $profile['hosts']), implode(', ', $profile['cookies'])] as $cell) : ?>
                <td><?php echo esc_html($cell ?: '–'); ?></td>
            <?php endforeach; ?>
            <td><?php echo esc_html($profile['duration'] ?: 'Konfiguration erforderlich'); ?><br><?php echo duration_source($id, $profile); ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <h3>Open Cookie Database · <?php echo count($rows); ?> Treffer</h3>
        <p>Lokale Hinweise ohne Sperrwirkung. Ein Name allein belegt weder Anbieter noch Einsatz oder tatsächliche Laufzeit. * kennzeichnet Muster.</p>
        <div class="kvc-review"><table class="widefat striped"><thead><tr><th>Plattform</th><th>Kategorie</th><th>Schlüssel</th><th>Domain</th><th>Referenzdauer</th></tr></thead><tbody>
        <?php foreach (array_slice($rows, ($page - 1) * 40, 40) as [$platform, $type, $key, $domain, $duration, , $wildcard]) : ?>
            <tr><?php foreach ([$platform, $type, $key . ($wildcard ? ' *' : ''), $domain, $duration] as $cell) : ?>
                <td><?php echo esc_html($cell ?: '–'); ?></td>
            <?php endforeach; ?></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <p><?php echo esc_html("Seite $page von $pages"); ?>
        <?php foreach ([-1 => 'Zurück', 1 => 'Weiter'] as $offset => $caption) :
            if ($page + $offset < 1 || $page + $offset > $pages) continue; ?>
            <a class="button" href="<?php echo esc_url(add_query_arg('pnum', $page + $offset)); ?>"><?php echo esc_html($caption); ?></a>
        <?php endforeach; ?></p>
    </section></div>
    <?php
}
