<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// libcurl exports Netscape cookie records. Ignore domain/path and discard the
// last field (value) before constructing any report or WordPress option.
function client_expiries(array $lines, int $now): array {
    $values = [];
    foreach (array_slice($lines, 0, 100) as $line) {
        if (!is_string($line) || strlen($line) > 8192 || substr_count($line, "\t") !== 6) continue;
        [, , , , $expiry, $raw] = explode("\t", $line, -1);
        if (!ctype_digit($expiry) || ($name = lifetime_name($raw)) === null) continue;
        $seconds = $expiry === '0' ? -1 : (int) $expiry - $now;
        if ($expiry !== '0' && ($seconds < 1 || $seconds > 3155760000)) continue;
        $values[$name][$seconds] = true;
    }
    $result = [];
    foreach ($values as $name => $durations) {
        $result[$name] = count($durations) === 1 ? array_key_first($durations) : null;
    }
    return $result;
}

function client_supported(): bool {
    return function_exists('curl_getinfo') && function_exists('curl_setopt') &&
        defined('CURLINFO_COOKIELIST') && defined('CURLOPT_COOKIELIST') && defined('CURLOPT_COOKIEFILE');
}

// Observe only this anonymous, redirect-free WordPress request. No second
// network call, persistent jar, browser credentials or cross-request state.
function client_fetch(string $url, array $args, ?array &$client) {
    $client = null;
    if (!client_supported() || ($args['redirection'] ?? null) !== 0 || !empty($args['cookies']) ||
        !str_starts_with($url, 'https://') || empty($args['sslverify'])) {
        return wp_safe_remote_get($url, $args);
    }
    $marker = wp_generate_uuid4();
    $args['kvc_client_probe'] = $marker;
    $handle = null;
    $before = static function ($candidate, $options, $address) use ($url, $marker, &$handle): void {
        if ($address !== $url || ($options['kvc_client_probe'] ?? '') !== $marker || $handle ||
            !($candidate instanceof \CurlHandle) || !empty($options['cookies']) || !empty($options['redirection']) ||
            empty($options['sslverify'])) return;
        try {
            if (curl_getinfo($candidate, CURLINFO_COOKIELIST) !== []) return;
            if (curl_setopt($candidate, CURLOPT_COOKIEFILE, '')) $handle = $candidate;
        } catch (\Throwable $error) {
            // Some PHP builds expose the constants but do not support the option.
        }
    };
    $after = static function () use (&$handle, &$client, $url): void {
        if (!$handle) return;
        try {
            if (curl_getinfo($handle, CURLINFO_EFFECTIVE_URL) !== $url) return;
            $lines = curl_getinfo($handle, CURLINFO_COOKIELIST);
            if (is_array($lines)) $client = client_expiries($lines, time());
        } catch (\Throwable $error) {
            $client = null;
        } finally {
            // Requests can retry a transfer after decoding failures.
            curl_setopt($handle, CURLOPT_COOKIELIST, 'ALL');
        }
    };
    add_action('http_api_curl', $before, PHP_INT_MAX, 3);
    add_action('requests-curl.after_send', $after, PHP_INT_MIN, 0);
    try {
        return wp_safe_remote_get($url, $args);
    } finally {
        remove_action('http_api_curl', $before, PHP_INT_MAX);
        remove_action('requests-curl.after_send', $after, PHP_INT_MIN);
        if ($handle) curl_setopt($handle, CURLOPT_COOKIELIST, 'ALL');
    }
}

function collect_client_result(array &$result, string $host, string $source, array $headers, ?array $client): void {
    $stats = &$result['client'];
    $stats ??= ['checked' => 0, 'unavailable' => 0, 'rows' => [], 'limited' => false];
    if ($client === null) {
        ++$stats['unavailable'];
        return;
    }
    ++$stats['checked'];
    foreach (array_keys($client + $headers) as $name) {
        $expected = $headers[$name] ?? null;
        $actual = $client[$name] ?? null;
        $status = !array_key_exists($name, $client) ? 'absent' : ($actual === null ? 'ambiguous' : 'stored');
        $key = implode('|', [$host, $source, $name, $expected, $actual, $status]);
        if (count($stats['rows']) >= 100) {
            $stats['limited'] = true;
            return;
        }
        $stats['rows'][$key] = compact('host', 'source', 'name', 'expected', 'actual', 'status');
    }
}

function render_client_result(array $scan): void {
    $stats = $scan['client'] ?? [];
    $sources = ['document' => 'Frame', 'child' => 'Unterframe', 'player' => 'Player', 'script' => 'Skript'];
    ?>
    <section class="kvc-panel">
        <h2>Fremde Frames im Server-Testclient</h2>
        <p>Der Test vergleicht den HTTP-Header mit dem Ablaufzeitpunkt im temporären Cookie-Speicher von cURL. Die angezeigte Restlaufzeit gilt beim Abruf. Im Besucherbrowser können Drittanbietersperren, Partitionierung und JavaScript zu anderen Ergebnissen führen.</p>
        <?php if (!client_supported()) : ?>
            <p>Die Cookie-Funktionen von PHP-cURL sind hier nicht verfügbar. Die Headeranalyse bleibt aktiv.</p>
        <?php elseif (!$stats) : ?>
            <p>Noch kein vollständiger Scan mit geeigneten Abrufen.</p>
        <?php else : ?>
            <p><?php echo esc_html(sprintf('%s · %d Abrufe mit Messung · %d ohne auslesbaren Speicher',
                wp_date('d.m.Y H:i', $scan['time']), $stats['checked'], $stats['unavailable'])); ?></p>
            <?php if ($stats['limited']) : ?><p>Die Anzeige ist auf 100 Befunde begrenzt.</p><?php endif; ?>
            <?php if ($stats['rows']) : ?>
                <div class="kvc-review"><table class="widefat striped"><thead><tr>
                    <th>Host</th><th>Quelle</th><th>Cookie oder Muster</th><th>HTTP-Vorgabe</th><th>Im Testclient</th>
                </tr></thead><tbody>
                <?php foreach ($stats['rows'] as $row) :
                    $observed = match ($row['status']) {
                        'stored' => duration_label($row['actual']),
                        'ambiguous' => 'Mehrere Laufzeiten',
                        default => 'Nicht im Speicher',
                    }; ?>
                    <tr><td><?php echo esc_html($row['host']); ?></td><td><?php echo esc_html($sources[$row['source']]); ?></td>
                    <td><code><?php echo esc_html($row['name']); ?></code></td>
                    <td><?php echo esc_html($row['expected'] === null ? 'Unbekannt' : duration_label($row['expected'])); ?></td>
                    <td><?php echo esc_html($observed); ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?php elseif ($stats['checked']) : ?><p>Keine auswertbaren Cookies beim Abruf.</p><?php endif; ?>
        <?php endif; ?>
    </section>
    <?php
}
