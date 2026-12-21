<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function cloud_enabled(): bool {
    return !empty(get_option('kvc_cloud', [])['enabled']) && !empty(get_option('kvc_cloud', [])['opt_in']);
}

function cloud_key(): string {
    return hash_hmac('sha256', 'kuesten-consent/browser/' . get_current_blog_id(), wp_salt('auth'), true);
}

function cloud_secret(string $token): string {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($token, $nonce, cloud_key()));
}

function cloud_token(string $secret): string {
    $bytes = base64_decode($secret, true);
    if (!function_exists('sodium_crypto_secretbox_open') || !$bytes || strlen($bytes) <= 40) {
        return '';
    }
    return (string) sodium_crypto_secretbox_open(substr($bytes, 24), substr($bytes, 0, 24), cloud_key());
}

// Only send a freshly revalidated public embed URL. Never follow API redirects with credentials.
function cloud_request(array $config, string $url): array {
    $token = cloud_token($config['secret']);
    if (!$token || !preg_match('/^[a-f0-9]{32}$/D', $config['account'])) {
        return ['error' => 'auth'];
    }
    $base = 'https://api.cloudflare.com/client/v4/accounts/' . $config['account'] . '/browser-run/';
    $headers = ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'];
    $code = file_get_contents(__DIR__ . '/assets/cloud-frame.js');
    if (!$code || frame_url($url) !== $url) {
        return ['error' => 'frame'];
    }
    $code = str_replace('"__KVC_FRAME__"', wp_json_encode($url), $code);
    $response = wp_remote_post($base . 'script?keep_alive=10000', [
        'headers' => $headers, 'timeout' => 22, 'redirection' => 0, 'limit_response_size' => 65536,
        'body' => wp_json_encode(['library' => 'playwright', 'timeout' => 18000, 'code' => $code]),
    ]);
    if (is_wp_error($response)) {
        return ['error' => 'network'];
    }
    $session = wp_remote_retrieve_header($response, 'cf-browser-session-id');
    if (is_string($session) && preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $session)) {
        wp_remote_request($base . 'devtools/browser/' . $session, [
            'method' => 'DELETE', 'headers' => $headers, 'timeout' => 3, 'redirection' => 0,
        ]);
    }
    $status = (int) wp_remote_retrieve_response_code($response);
    if ($status !== 200) {
        return ['error' => match ($status) {
            401, 403 => 'auth', 429 => 'rate', default => 'api',
        }, 'http' => $status];
    }
    $body = json_decode(wp_remote_retrieve_body($response), true);
    $result = $body['result'] ?? null;
    if (($body['success'] ?? false) !== true || !is_array($result)) {
        return ['error' => 'api'];
    }
    if (($result['loaded'] ?? null) === false) {
        return ['error' => 'frame'];
    }
    $hosts = $result['hosts'] ?? null;
    if (($result['loaded'] ?? null) !== true || !is_array($hosts) || !array_is_list($hosts) || count($hosts) > 100) {
        return ['error' => 'api'];
    }
    foreach ($hosts as $host) {
        if (!is_string($host) || !preg_match('/^[a-z0-9][a-z0-9.-]{0,252}$/D', $host)) {
            return ['error' => 'api'];
        }
    }
    return ['hosts' => array_values(array_unique($hosts)), 'limited' => !empty($result['limited'])];
}

function schedule_cloud(int $delay = 60): void {
    if (cloud_enabled() && !wp_next_scheduled('kvc_cloud_tick')) {
        wp_schedule_single_event(time() + $delay, 'kvc_cloud_tick');
    }
}
add_action('init', __NAMESPACE__ . '\\schedule_cloud', 10, 0);

function cloud_usage(): int {
    $usage = get_option('kvc_cloud_usage', []);
    return ($usage['day'] ?? '') === gmdate('Y-m-d') ? (int) $usage['count'] : 0;
}

function cloud_documents(): array {
    $scan = get_option('kvc_frame_html', []);
    return ($scan['documents'] ?? []) + ($scan['browser_only'] ?? []);
}

function cloud_tick(): void {
    if (!cloud_enabled()) {
        return;
    }
    $config = get_option('kvc_cloud');
    $state = get_option('kvc_cloud_state', []);
    $count = cloud_usage();
    if ($count >= $config['limit'] || ($state['pause'] ?? 0) > time()) {
        schedule_cloud(900);
        return;
    }
    $documents = cloud_documents();
    $lease = claim_replay($documents, true);
    if (!$lease) {
        schedule_cloud(600);
        return;
    }
    $key = $lease['key'];
    [$post, $index, $source] = $documents[$key];
    $url = resolve_embed($key, $post, $index);
    if (!$url) {
        complete_replay($key, $lease['token'], false);
        schedule_cloud();
        return;
    }
    update_option('kvc_cloud_usage', ['day' => gmdate('Y-m-d'), 'count' => $count + 1], false);
    $result = cloud_request($config, $url);
    if (get_option('kvc_cloud') !== $config || (get_option('kvc_replay_lease', [])['token'] ?? '') !== $lease['token']) {
        return;
    }
    $ok = !isset($result['error']);
    $state = ['time' => time(), 'source' => $source] + $result;
    if ($ok) {
        $targets = [];
        foreach ($result['hosts'] as $host) {
            $unknown = [];
            $targets[$host] = array_key_first(match_url('https://' . $host . '/', $unknown)) ?? '';
        }
        record_channel('cloud_hosts', $targets);
        $pairs = get_option('kvc_cloud_pairs', []);
        foreach ($result['hosts'] as $host) {
            $pairs = [$source . '>' . $host => [$source, $host]] + $pairs;
        }
        update_option('kvc_cloud_pairs', array_slice($pairs, 0, 100, true), false);
    } elseif ($result['error'] !== 'frame') {
        $state['pause'] = time() + ($result['error'] === 'auth' ? DAY_IN_SECONDS : HOUR_IN_SECONDS);
    }
    update_option('kvc_cloud_state', $state, false);
    complete_replay($key, $lease['token'], $ok);
    schedule_cloud();
}
add_action('kvc_cloud_tick', __NAMESPACE__ . '\\cloud_tick');

add_action('admin_post_kvc_cloud_save', static function (): void {
    check_admin_referer('kvc_cloud_save');
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Zugriff verweigert.', '', ['response' => 403]);
    }
    $config = get_option('kvc_cloud', []);
    $command = $_POST['operation'] ?? 'save';
    if ($command === 'forget') {
        delete_option('kvc_cloud');
    } elseif ($command === 'pause') {
        $config['enabled'] = false;
        update_option('kvc_cloud', $config, false);
    } else {
        $account = strtolower(trim(sanitize_text_field(wp_unslash($_POST['account'] ?? ''))));
        $token = is_string($_POST['token'] ?? null) ? trim(wp_unslash($_POST['token'])) : '';
        $secret = $account === ($config['account'] ?? '') ? ($config['secret'] ?? '') : '';
        if (!is_ssl() || !function_exists('sodium_crypto_secretbox') || empty($_POST['confirm']) ||
            !preg_match('/^[a-f0-9]{32}$/D', $account) ||
            ($token === '' ? !cloud_token($secret) : !preg_match('/^[!-~]{20,512}$/D', $token))) {
            wp_die('HTTPS, PHP-Sodium, Freigabe, Konto-ID und API-Token prüfen. Die bisherigen Einstellungen bleiben erhalten.', '', ['back_link' => true]);
        }
        update_option('kvc_cloud', [
            'enabled' => true, 'opt_in' => true, 'account' => $account, 'secret' => $token ? cloud_secret($token) : $secret,
            'limit' => max(1, min(30, (int) ($_POST['limit'] ?? 10))),
        ], false);
    }
    wp_clear_scheduled_hook('kvc_cloud_tick');
    delete_option('kvc_cloud_state');
    schedule_cloud(10);
    wp_safe_redirect(admin_url('options-general.php?page=kuesten-consent#kvc-cloud'));
    exit;
});

function render_cloud(): void {
    $config = get_option('kvc_cloud', []);
    $enabled = cloud_enabled();
    $state = get_option('kvc_cloud_state', []);
    $pairs = get_option('kvc_cloud_pairs', []);
    $next = wp_next_scheduled('kvc_cloud_tick');
    $late = !$next || $next < time() - HOUR_IN_SECONDS;
    $messages = [
        'auth' => 'Zugriff abgelehnt. Konto-ID, Token und Browser-Run-Berechtigung prüfen.',
        'network' => 'Cloudflare war nicht erreichbar. Ausgehende HTTPS-Verbindungen prüfen.',
        'rate' => 'Cloudflare hat das Anfragelimit gemeldet. Automatische Pause.',
        'api' => 'Unerwartete API-Antwort. Browser Run und Kontostatus prüfen.',
        'frame' => 'Der Frame konnte nicht geladen werden. Einbettung oder Zugriffsregeln prüfen.',
    ];
    $available = is_ssl() && function_exists('sodium_crypto_secretbox');
    ?>
    <section class="kvc-panel kvc-cloud" id="kvc-cloud">
        <div class="kvc-check">
            <div><h2>Optionaler externer Browser</h2>
                <p>WordPress startet über WP-Cron einen isolierten Browser bei Cloudflare. Dein Backend kann geschlossen bleiben.</p>
            </div>
            <span class="<?php echo $enabled && !$late && empty($state['error']) ? 'good' : 'review'; ?>"><?php
                echo !$enabled ? 'Aus' : ($late || isset($state['error']) ? 'Prüfen' : ($state ? 'Aktiv' : 'Eingeplant')); ?></span>
        </div>
        <?php if (!empty($config['enabled']) && empty($config['opt_in'])) : ?>
            <p>Seit Version 0.12 arbeitet die Analyse lokal. Die bisherige Cloud-Verbindung ruht bis zur erneuten Freigabe.</p>
        <?php endif; ?>
        <?php if ($enabled) : ?>
            <div class="kvc-cloud-stats">
                <div>Heute · UTC<strong><?php echo cloud_usage() . ' / ' . (int) $config['limit']; ?> Starts</strong></div>
                <div>Nächste Warteschlangenprüfung<strong><?php echo esc_html($next ? wp_date('d.m. · H:i', $next) : 'Ausstehend'); ?></strong></div>
                <div>Letzter Browserlauf<strong><?php echo esc_html($state ? wp_date('d.m. · H:i', $state['time']) : 'Ausstehend'); ?></strong></div>
            </div>
            <?php if ($late) : ?><p>Die Warteschlange ist verspätet. Prüfe WP-Cron und den Zeitplan im Hosting.</p><?php endif; ?>
            <?php if ($state) : ?>
                <p><?php echo esc_html($state['source'] . ' · ' . (isset($state['error']) ?
                    $messages[$state['error']] . (isset($state['http']) ? ' HTTP ' . $state['http'] : '') :
                    count($state['hosts']) . ' Zielhosts' . ($state['limited'] ? ' · Erfassung begrenzt' : ''))); ?></p>
            <?php endif; ?>
            <?php if (cloud_usage() >= $config['limit']) : ?><p>Tageslimit erreicht. Fortsetzung nach Mitternacht UTC.</p>
            <?php elseif (!empty($state['pause']) && $state['pause'] > time()) : ?><p>Pause bis <?php echo esc_html(wp_date('d.m. H:i', $state['pause'])); ?>.</p>
            <?php elseif (!cloud_documents()) : ?><p>Wartet auf eine öffentliche Einbettung aus der Inhaltsanalyse.</p><?php endif; ?>
        <?php endif; ?>
        <?php if ($pairs) : ?>
            <details><summary>Beobachtete Verbindungen · <?php echo count($pairs); ?></summary>
            <?php foreach ($pairs as [$source, $target]) : ?>
                <div class="kvc-check"><?php echo esc_html($source . ' → ' . $target); ?></div>
            <?php endforeach; ?>
            </details>
        <?php endif; ?>
        <?php if (!$available) : ?><p>Für die sichere Einrichtung sind HTTPS und PHP-Sodium erforderlich.</p><?php endif; ?>
        <details <?php echo $enabled && isset($state['error']) ? 'open' : ''; ?>>
            <summary><?php echo $config ? 'Verbindung verwalten' : 'Cloudflare Browser Run einrichten'; ?></summary>
            <p>Erstelle ein auf dein Konto begrenztes <a href="https://dash.cloudflare.com/profile/api-tokens" target="_blank" rel="noopener noreferrer">API-Token</a> mit der Berechtigung „Browser Run · Edit“. Die Schnittstelle ist in der Betaphase. <a href="https://developers.cloudflare.com/browser-run/pricing/" target="_blank" rel="noopener noreferrer">Preise und Kontingente</a></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('kvc_cloud_save'); ?>
                <input type="hidden" name="action" value="kvc_cloud_save">
                <?php if ($available) : ?>
                <div class="kvc-editor">
                    <label>Cloudflare-Konto-ID<input type="text" name="account" required pattern="[a-fA-F0-9]{32}" value="<?php echo esc_attr($config['account'] ?? ''); ?>"></label>
                    <label>API-Token<input type="password" name="token" autocomplete="new-password" <?php echo $config ? 'placeholder="Gespeichert · leer lassen zum Behalten"' : 'required'; ?>></label>
                    <label>Maximale Starts pro Tag<input type="number" name="limit" min="1" max="30" required value="<?php echo (int) ($config['limit'] ?? 10); ?>"></label>
                </div>
                <p><label><input type="checkbox" name="confirm" required> Ich erlaube die Übermittlung öffentlicher Frame-Adressen ohne URL-Parameter an Cloudflare und den automatischen Abruf externer Ressourcen. Dabei können Kosten entstehen. Der Token wird verschlüsselt gespeichert.</label></p>
                <button class="button button-primary" name="operation" value="save">Automatik aktivieren und speichern</button>
                <?php endif; ?>
                <?php if ($enabled) : ?><button class="button" name="operation" value="pause" formnovalidate>Pausieren</button><?php endif; ?>
                <?php if ($config) : ?><button class="button" name="operation" value="forget" formnovalidate>Zugangsdaten entfernen</button><?php endif; ?>
            </form>
        </details>
    </section>
    <?php
}
