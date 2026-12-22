<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// Extra public player routes are for local server checks only. They do not
// expand the list of documents eligible for replay or cloud submission.
function public_player_url(string $raw): ?string {
    $raw = trim($raw);
    if (str_starts_with($raw, '//')) $raw = 'https:' . $raw;
    $parts = wp_parse_url($raw);
    if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) return null;
    $host = strtolower($parts['host'] ?? '');
    $path = $parts['path'] ?? '';
    $paths = [
        'open.spotify.com' => '~^/embed/(?:track|album|playlist|episode|show|artist)/[A-Za-z0-9]{22}/?$~D',
        'www.dailymotion.com' => '~^/embed/video/[a-zA-Z0-9]{1,20}/?$~D',
        'fast.wistia.net' => '~^/embed/iframe/[a-zA-Z0-9]{1,24}/?$~D',
        'fast.wistia.com' => '~^/embed/iframe/[a-zA-Z0-9]{1,24}/?$~D',
        'www.tiktok.com' => '~^/(?:player/v1|embed/v2)/[0-9]{1,22}/?$~D',
        'www.instagram.com' => '~^/(?:p|reel)/[a-zA-Z0-9_-]{1,32}/embed/?$~D',
    ];
    return isset($paths[$host]) && preg_match($paths[$host], $path) ? 'https://' . $host . $path : null;
}

function frame_cookie_headers($response): array {
    $headers = wp_remote_retrieve_headers($response);
    $lines = is_object($headers) && method_exists($headers, 'getValues')
        ? $headers->getValues('set-cookie') : wp_remote_retrieve_header($response, 'set-cookie');
    $date = wp_remote_retrieve_header($response, 'date');
    $now = is_string($date) && preg_match('/^\w{3}, \d\d \w{3} \d{4} \d\d:\d\d:\d\d GMT$/D', $date)
        ? (strtotime($date) ?: time()) : time();
    $values = [];
    foreach (array_slice((array) $lines, 0, 40) as $line) {
        if (!is_string($line) || strlen($line) > 8192 || !preg_match('/^([a-zA-Z0-9_.-]{1,80})=/', $line, $match)) continue;
        $name = lifetime_name($match[1]);
        if ($name === null) continue;
        $seconds = header_seconds($line, $now);
        if ($seconds === 0) unset($values[$name]);
        elseif ($seconds !== null && $seconds <= 3155760000) $values[$name] = $seconds;
    }
    return $values;
}

function frame_cookie_rows(array &$result, string $host, string $source, array $values): void {
    foreach ($values as $name => $seconds) {
        $key = $host . '|' . $source . '|' . $name . '|' . $seconds;
        if (count($result['lifetimes'] ?? []) >= 100) {
            $result['lifetimes_limited'] = true;
            return;
        }
        $result['lifetimes'][$key] = compact('host', 'source', 'name', 'seconds');
    }
}

// Read only approved iframe destinations. Never pass a nested URL on to replay.
function inspect_child_frame(string $url, string $html, array &$result): void {
    $tags = new \WP_HTML_Tag_Processor($html);
    while ($tags->next_tag('IFRAME')) {
        $raw = (string) ($tags->get_attribute('src') ?: $tags->get_attribute('data-src'));
        $child = frame_url($raw) ?? public_player_url($raw);
        if (!$child || $child === $url) continue;
        $hash = hash('sha256', $child);
        if (isset($result['children'][$hash])) continue;
        if (count($result['children'] ?? []) >= 6) {
            $result['lifetimes_limited'] = true;
            return;
        }
        $host = wp_parse_url($child, PHP_URL_HOST);
        $result['children'][$hash] = $host;
        $document = fetch_frame_document($child, 3);
        if (!$document) {
            $result['children_failed'] = ($result['children_failed'] ?? 0) + 1;
            return;
        }
        frame_cookie_rows($result, $host, 'child', $document[2]);
        collect_client_result($result, $host, 'child', $document[2], $document[3]);
        inspect_frame_scripts($child, $document[1], $result, false);
        return;
    }
}

function render_frame_lifetimes(): void {
    render_frame_browser();
    $scan = get_option('kvc_frame_html', []);
    render_player_reference($scan);
    render_client_result($scan);
    $rows = $scan['lifetimes'] ?? [];
    $labels = ['document' => 'HTTP · Frame', 'child' => 'HTTP · Unterframe', 'script' => 'HTTP · Skript',
        'player' => 'HTTP · Player', 'code' => 'JavaScript · Quelltexthinweis'];
    ?>
    <section class="kvc-panel" id="kvc-frame-ttl">
        <h2>Cookie-Laufzeiten in isolierten Frames</h2>
        <p><?php echo empty($scan['time']) ? 'Der erste vollständige Scan steht aus.' :
            esc_html(sprintf('%s · %d Frame-Dokumente geprüft · %d zusätzliche Player · %d Unterframes abgerufen · %d fehlgeschlagene Abrufe',
                wp_date('d.m.Y H:i', $scan['time']), $scan['checked'], $scan['players'] ?? 0,
                count($scan['children'] ?? []), $scan['failed'] + ($scan['children_failed'] ?? 0) + ($scan['players_failed'] ?? 0))); ?></p>
        <?php if (defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL) : ?>
            <p><strong>Externe Abrufe sind eingeschränkt.</strong> WordPress kann nur freigegebene Anbieter erreichen.</p>
        <?php endif; ?>
        <p>HTTP zeigt die Vorgabe beim Serverabruf. Quelltexthinweise belegen keine Ausführung. Ob der Besucherbrowser ein Cookie annimmt, verkürzt oder blockiert, bleibt bei fremden Frames offen.</p>
        <?php if (!empty($scan['lifetimes_limited']) || !empty($scan['scripts']['limited']) || !empty($scan['limited'])) : ?>
            <p><strong>Scanlimit erreicht.</strong> Weitere Angaben können fehlen.</p>
        <?php endif; ?>
        <?php if ($rows) : ?>
            <div class="kvc-review"><table class="widefat striped"><thead>
                <tr><th>Frame-Host</th><th>Cookie oder Muster</th><th>Quelle</th><th>Vorgabe</th></tr>
            </thead><tbody>
            <?php foreach ($rows as $item) : ?>
                <tr><td><?php echo esc_html($item['host']); ?></td><td><code><?php echo esc_html($item['name']); ?></code></td>
                <td><?php echo esc_html($labels[$item['source']]); ?></td><td><?php echo esc_html(duration_label($item['seconds'])); ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
        <?php elseif (!empty($scan['time'])) : ?>
            <p>Keine auswertbaren Laufzeiten gefunden. Das schließt Cookies im Browser nicht aus.</p>
        <?php endif; ?>
    </section>
    <?php
}

// Only known host/name pairs from a top-level document are eligible for public
// disclosure. Never turn arbitrary frame data into a consent or blocking rule.
function apply_frame_durations(array $rules, array $scan, array $custom): array {
    if (($scan['time'] ?? 0) <= time() - 30 * DAY_IN_SECONDS) return $rules;
    $bindings = [
        'www.youtube.com' => ['youtube', ['YSC', '__Secure-YNID', '__Secure-YENID', 'VISITOR_INFO1_LIVE', 'VISITOR_PRIVACY_METADATA']],
        'player.vimeo.com' => ['vimeo', ['vuid', 'player', '__cf_bm']],
        'open.spotify.com' => ['kvc-spotify', ['sp_t', 'sp_landing']],
        'www.dailymotion.com' => ['kvc-dailymotion', ['v1st', 'v1st_dm']],
        'fast.wistia.net' => ['kvc-wistia', ['_distillery']],
        'fast.wistia.com' => ['kvc-wistia', ['_distillery']],
        'www.tiktok.com' => ['kvc-tiktok-videos', ['ttwid']],
    ];
    $matches = [];
    foreach ($scan['lifetimes'] ?? [] as $row) {
        $host = $row['host'];
        if (!isset($bindings[$host]) || !in_array($row['source'], ['document', 'player'], true)) continue;
        [$id, $names] = $bindings[$host];
        if (!in_array($row['name'], $names, true) || !isset($rules[$id]) || !$rules[$id]['hosts'] ||
            (isset($custom[$id]) && $custom[$id]['duration'] !== catalog()[$id]['duration'])) continue;
        $matches[$id][$host][$row['name']][$row['seconds']] = true;
    }
    foreach ($matches as $id => $hosts) {
        $parts = [];
        ksort($hosts);
        foreach ($hosts as $host => $cookies) {
            ksort($cookies);
            foreach ($cookies as $name => $durations) {
                if (count($durations) === 1) $parts[] = $host . ' · ' . $name . ' ' . duration_label(array_key_first($durations));
            }
        }
        if (!$parts) continue;
        $text = 'HTTP-Vorgabe beim Frame-Abruf · ' . implode(', ', $parts) . '. Im Browser sind Abweichungen möglich.';
        // Preserve the other examples for cookies that were not observed.
        if (!empty($rules[$id]['cookies']) || in_array($id, ['youtube', 'vimeo'], true)) {
            $text .= ' Katalogangabe zum Vergleich · ' . $rules[$id]['duration'];
        }
        $rules[$id]['duration'] = $text;
    }
    return $rules;
}
