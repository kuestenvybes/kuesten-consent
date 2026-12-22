<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function frame_domains(): array {
    $defaults = ['www.youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com', 'www.google.com', 'maps.google.com'];
    return array_merge($defaults, explode("\n", (string) get_option('kvc_frame_domains', '')));
}

function validate_frame_domains($value): string {
    $domains = [];
    foreach (preg_split('/[\s,]+/', strtolower((string) $value), -1, PREG_SPLIT_NO_EMPTY) as $domain) {
        if (strlen($domain) > 253 || !preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,63}$/D', $domain) || count($domains) >= 30) {
            add_settings_error('kvc_frame_domains', 'domain', 'Bis zu 30 vollständige Hostnamen ohne Pfad und Protokoll eintragen.');
            return (string) get_option('kvc_frame_domains', '');
        }
        $domains[$domain] = true;
    }
    return implode("\n", array_keys($domains));
}

// Only fetch public embed paths. Never forward a visitor's query, credentials or cookies.
function frame_url(string $raw): ?string {
    $url = trim($raw);
    if (str_starts_with($url, '//')) {
        $url = 'https:' . $url;
    }
    $parts = wp_parse_url($url);
    $host = strtolower($parts['host'] ?? '');
    $path = $parts['path'] ?? '/';
    if (!$host || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['port']) ||
        !in_array($host, frame_domains(), true) || !preg_match('~^/[a-zA-Z0-9._/-]{0,512}$~D', $path) ||
        str_contains($path, '..') || str_starts_with($path, '//')) {
        return null;
    }
    if (in_array($host, ['www.youtube.com', 'www.youtube-nocookie.com'], true) &&
        !preg_match('~^/embed/[a-zA-Z0-9_-]+/?$~D', $path)) {
        return null;
    }
    if ($host === 'player.vimeo.com' && !preg_match('~^/video/[0-9]+/?$~D', $path)) {
        return null;
    }
    if (in_array($host, ['www.google.com', 'maps.google.com'], true) && !str_starts_with($path, '/maps/embed')) {
        return null;
    }
    return 'https://' . $host . $path;
}

function frame_document_hosts(string $html, string $source): array {
    $tags = new \WP_HTML_Tag_Processor($html);
    $hosts = [];
    $attributes = [
        'SCRIPT' => 'src', 'IMG' => 'src', 'IFRAME' => 'src', 'LINK' => 'href',
        'SOURCE' => 'src', 'VIDEO' => 'src', 'AUDIO' => 'src', 'EMBED' => 'src', 'OBJECT' => 'data',
    ];
    while ($tags->next_tag() && count($hosts) < 100) {
        $tag = $tags->get_tag();
        if (!isset($attributes[$tag])) {
            continue;
        }
        if ($tag === 'LINK' && !preg_match('/\b(stylesheet|preload|modulepreload|icon|prefetch)\b/i', (string) $tags->get_attribute('rel'))) {
            continue;
        }
        $value = trim((string) $tags->get_attribute($attributes[$tag]));
        if (!$value || str_starts_with($value, '#')) {
            continue;
        }
        $parts = wp_parse_url($value);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? 'https'), ['https', 'http'], true)) {
            continue;
        }
        $host = strtolower($parts['host'] ?? $source);
        if (preg_match('/^[a-z0-9.-]{1,253}$/D', $host)) {
            $hosts[$host] = true;
        }
    }
    return array_keys($hosts);
}

function embedded_documents(string $content): \Generator {
    $tags = new \WP_HTML_Tag_Processor($content);
    while ($tags->next_tag('IFRAME')) {
        $raw = (string) ($tags->get_attribute('src') ?: $tags->get_attribute('data-src'));
        if ($raw !== '') {
            yield frame_url($raw);
        }
    }
    // WordPress stores core video embeds as bare URLs. Resolve only public video IDs.
    preg_match_all('~^\h*https://(?:www\.)?(?:(?:youtube\.com/watch\?v=|youtu\.be/)([\w-]{11})|vimeo\.com/([0-9]+))(?:[?&#][^\s<>]*)?\s*$~mi', $content, $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
        yield $match[1] !== '' ? 'https://www.youtube.com/embed/' . $match[1] : 'https://player.vimeo.com/video/' . $match[2];
    }
}

function collect_frames(string $content, int $post_id, array &$job): void {
    foreach (embedded_documents($content) as $index => $url) {
        if (!$url) {
            $job['frame_skipped'] = ($job['frame_skipped'] ?? 0) + 1;
            continue;
        }
        $key = hash('sha256', $url);
        if (isset($job['frames'][$key])) {
            continue;
        }
        if (count($job['frames'] ?? []) >= 30) {
            $job['frame_limit'] = true;
            break;
        }
        $job['frames'][$key] = [$post_id, $index];
    }
}

function resolve_embed(string $key, int $post_id, int $index): ?string {
    $post = get_post($post_id);
    $url = null;
    if ($post && $post->post_status === 'publish' && !$post->post_password && is_post_type_viewable($post->post_type)) {
        foreach (embedded_documents($post->post_content) as $position => $candidate) {
            if ($position === $index) {
                $url = $candidate;
                break;
            }
        }
    }
    return $url && hash('sha256', $url) === $key ? $url : null;
}

function audit_get(string $url, array $args, ?array &$client = null) {
    $GLOBALS['kvc_auditing_embed'] = $url;
    try {
        $args['sslverify'] = true;
        return func_num_args() >= 3 ? client_fetch($url, $args, $client) : wp_safe_remote_get($url, $args);
    } finally {
        unset($GLOBALS['kvc_auditing_embed']);
    }
}

function read_embed(string $key, int $post_id, int $index): ?array {
    $url = resolve_embed($key, $post_id, $index);
    return $url ? fetch_frame_document($url) : null;
}

// All callers supply a URL reconstructed from an approved embed path.
function fetch_frame_document(string $url, int $timeout = 5): ?array {
    if (frame_url($url) !== $url && public_player_url($url) !== $url) return null;
    $response = audit_get($url, [
        'timeout' => $timeout, 'redirection' => 0, 'limit_response_size' => 524288,
        'cookies' => [], 'user-agent' => 'KuesteConsent/' . VERSION,
        'headers' => ['Accept' => 'text/html'],
    ], $client);
    if (!$response || is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200 ||
        !preg_match('~^text/html(?:\s*;|$)~i', (string) wp_remote_retrieve_header($response, 'content-type'))) {
        return null;
    }
    return [$url, wp_remote_retrieve_body($response), frame_cookie_headers($response), $client];
}

function scan_frame_batch(array &$job): bool {
    $job['frames'] ??= [];
    $job['frame_result'] ??= ['checked' => 0, 'failed' => 0, 'pairs' => []];
    $result = &$job['frame_result'];
    if (!empty($job['player_results'])) {
        $result += $job['player_results'];
        unset($job['player_results']);
    }
    if ($job['frames']) {
        $key = array_key_first($job['frames']);
        [$post_id, $index] = $job['frames'][$key];
        unset($job['frames'][$key]);
        $document = read_embed($key, $post_id, $index);
        if (!$document) {
            // Some providers deny server-side HTML requests but permit a real browser.
            $candidate = resolve_embed($key, $post_id, $index);
            if ($candidate) {
                $result['browser_only'][$key] = [$post_id, $index, wp_parse_url($candidate, PHP_URL_HOST)];
            }
            ++$result['failed'];
        } else {
            ++$result['checked'];
            [$url, $html] = $document;
            $source = wp_parse_url($url, PHP_URL_HOST);
            frame_cookie_rows($result, $source, 'document', $document[2]);
            collect_client_result($result, $source, 'document', $document[2], $document[3]);
            inspect_frame_scripts($url, $html, $result);
            inspect_child_frame($url, $html, $result);
            $result['documents'][$key] = [$post_id, $index, $source];
            if (strlen($html) >= 524288) {
                $job['frame_limit'] = true;
            }
            foreach (frame_document_hosts($html, $source) as $target) {
                if (count($result['pairs']) >= 100) {
                    $job['frame_limit'] = true;
                    break;
                }
                $result['pairs'][$source . '>' . $target] = [$source, $target];
            }
        }
    }
    if ($job['frames']) {
        return true;
    }
    $result['skipped'] = $job['frame_skipped'] ?? 0;
    $result['time'] = time();
    $result['limited'] = !empty($job['frame_limit']);
    update_option('kvc_frame_html', $result, false);
    $targets = [];
    foreach ($result['pairs'] as [, $host]) {
        $unknown = [];
        $targets[$host] = array_key_first(match_url('https://' . $host . '/', $unknown)) ?? '';
    }
    update_option('kvc_frame_resources', $targets, false);
    $script_hosts = [];
    foreach ($result['scripts']['pairs'] ?? [] as [, $host]) {
        $unknown = [];
        $script_hosts[$host] = array_key_first(match_url('https://' . $host . '/', $unknown)) ?? '';
    }
    update_option('kvc_script_hints', $script_hosts, false);
    unset($job['frame_skipped'], $job['frames'], $job['frame_result'], $job['frame_limit']);
    return false;
}
