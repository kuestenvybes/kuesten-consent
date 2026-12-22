<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function host_matches(string $host, string $rule): bool {
    return $host === $rule || str_ends_with($host, '.' . $rule);
}

/** Match DNS label boundaries and path boundaries. Essential exceptions are exact. */
function match_url(string $url, array &$unknown, bool $connection_hint = false): array {
    $parts = wp_parse_url(trim($url));
    if (!is_array($parts) || (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['http', 'https'], true))) {
        return [];
    }
    $local = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
    $host = strtolower(rtrim($parts['host'] ?? $local, '.'));
    $path = $parts['path'] ?? '/';
    $matched = [];
    // Index the same request-scoped services once instead of traversing the
    // complete catalogue for each image, script, source candidate or link.
    static $index;
    if ($index === null) {
        $index = [];
        foreach (services() as $id=>$service) {
            foreach ($service['hosts'] as $rule) {
                [$domain,$prefix] = array_pad(explode('/', $rule, 2), 2, null);
                $index[$domain][] = [$id,$prefix,$service['essential']];
            }
        }
    }
    for ($suffix = $host; $suffix !== ''; $suffix = substr($suffix, $dot + 1)) {
        foreach ($index[$suffix] ?? [] as [$id,$prefix,$essential]) {
            if ($essential) {
                if ($host === $suffix && $path === '/' . $prefix) return [$id=>true];
                continue;
            }
            if ($prefix === null || $connection_hint || $path === '/' . $prefix ||
                str_starts_with($path, '/' . rtrim($prefix, '/') . '/')) $matched[$id] = true;
        }
        $dot = strpos($suffix, '.');
        if ($dot === false) break;
    }

    $measurement = measurement_service($host, $path, $parts['query'] ?? '');
    if ($measurement) {
        $matched[$measurement] = true;
    }
    if (!$matched && $host === $local && preg_match('~/(?:matomo|piwik)\.(?:js|php)$~i', $path)) {
        $matched['matomo'] = true;
    }
    if (!$matched && $host !== $local && preg_match('/^[a-z0-9][a-z0-9.-]{0,252}$/D', $host)) {
        $unknown[$host] = true;
    }
    return $matched;
}

function blocked(array $matched): bool {
    foreach ($matched as $id => $_) {
        if (!allowed($id)) {
            return true;
        }
    }
    return false;
}

function assets_in_text(string $text, array &$unknown): array {
    preg_match_all('~(?:https?:)?//[a-z0-9.-]+(?::\d+)?[^\s\x22\x27<>\x60)\\\\,;]*~i', $text, $urls);
    $matched = [];
    foreach ($urls[0] as $url) {
        $matched += match_url($url, $unknown);
    }
    return $matched;
}

function script_group(\WP_HTML_Tag_Processor $tags): string {
    $id = $tags->get_attribute('id');
    return is_string($id) && preg_match('/^(.+)-js(?:-(?:before|after|extra|translations))?$/D', $id, $match) ? $match[1] : '';
}

// WooCommerce Tracks and other Automattic clients share the pixel hosts.
function stats_resource(string $url): bool {
    $parts = wp_parse_url(trim($url));
    $host = strtolower(rtrim($parts['host'] ?? '', '.'));
    $path = $parts['path'] ?? '';
    if ($host === 'stats.wp.com') return (bool)preg_match('~^/e(?:-[0-9]{6})?\.js$~D', $path);
    if ($host !== 'pixel.wp.com' || $path !== '/g.gif') return false;
    $query = $parts['query'] ?? '';
    return preg_match('/(?:^|&)blog=[1-9][0-9]*(?:&|$)/D',$query) &&
        preg_match('/(?:^|&)post=[0-9]+(?:&|$)/D',$query) && preg_match('/(?:^|&)v=[^&]+/',$query);
}

function filter_html(string $html): array {
    $tags = new \WP_HTML_Tag_Processor($html);
    $seen = $confirmed = [];
    $stats = false;
    $unknown = [];
    $cookies = [];
    $storage = [];
    $events = [];
    $blocked_groups = [];
    $frames = [];
    $assets = [
        'SCRIPT' => ['src', 'data-src', 'data-rocket-src', 'data-litespeed-src', 'data-wpmeteor-src'], 'IFRAME' => ['src', 'srcdoc', 'data-src', 'data-lazy-src'],
        'AMP-PIXEL' => ['src'], 'FRAME' => ['src'], 'IMG' => ['src', 'srcset', 'data-src', 'data-lazy-src', 'data-srcset', 'data-lazy-srcset'],
        'SOURCE' => ['src', 'srcset', 'data-src', 'data-srcset'], 'LINK' => ['href', 'imagesrcset'],
        'VIDEO' => ['src', 'poster'], 'AUDIO' => ['src'], 'TRACK' => ['src'], 'EMBED' => ['src'],
        'OBJECT' => ['data'], 'IMAGE' => ['href', 'xlink:href'], 'USE' => ['href', 'xlink:href'],
    ];

    while ($tags->next_tag()) {
        $tag = $tags->get_tag();
        $required = (string) $tags->get_attribute('data-kvc-requires');
        $matched = array_fill_keys(preg_split('/[\s,]+/', trim($required), -1, PREG_SPLIT_NO_EMPTY), true);
        $rel = strtolower((string) $tags->get_attribute('rel'));
        $hint = $tag === 'LINK' && (bool) preg_match('/\b(?:dns-prefetch|preconnect)\b/', $rel);
        $attributes = $assets[$tag] ?? [];
        if ($tag === 'LINK' && !preg_match('/\b(?:stylesheet|preconnect|dns-prefetch|prefetch|prerender|preload|modulepreload|icon|manifest)\b/', $rel)) {
            $attributes = [];
        }

        foreach ($attributes as $attribute) {
            $value = $tags->get_attribute($attribute);
            if (!is_string($value) || $value === '') {
                continue;
            }
            if (str_contains($attribute, 'srcset') || $attribute === 'srcdoc') {
                $matched += assets_in_text($value, $unknown);
            } else {
                $resource = resource_rules($value, $unknown, $hint);
                $matched += $resource;
                if (isset($resource[JETPACK_STATS]) && in_array($tag,['SCRIPT','IMG','AMP-PIXEL'],true) && stats_resource($value)) $stats = true;
                if (in_array($tag, ['IFRAME', 'FRAME'], true)) {
                    $host = strtolower((string) wp_parse_url($value, PHP_URL_HOST));
                    if ($host !== wp_parse_url(home_url(), PHP_URL_HOST) && preg_match('/^[a-z0-9.-]{1,253}$/D', $host)) {
                        $frames[$host] = array_key_first($resource) ?? '';
                    }
                }
            }
        }

        $direct = $matched;
        $text = $tags->get_modifiable_text();
        $type = strtolower(trim((string) $tags->get_attribute('type')));
        if ($tag === 'SCRIPT' && ($type === '' || $type === 'module' || in_array($type, ['rocketlazyloadscript', 'litespeed/javascript', 'javascript/blocked'], true) || preg_match('~^(?:text|application)/(?:x-)?(?:java|ecma)script(?:\s*;|$)~', $type))) {
            if ($text !== '') {
                $direct += inspect_script($text, $cookies, $storage);
                $matched += $direct;
                $references = assets_in_text($text, $unknown);
                // A plain URL in plugin configuration isn't an executed request.
                if (preg_match('~(?:\b(?:fetch|sendBeacon|import|open|setAttribute|write|Worker|EventSource|importScripts)\s*\(|\.(?:src|href)\s*=)~i', $text)) {
                    $matched += $references;
                    preg_match_all('~(?:\b(?:fetch|sendBeacon|import|Worker|EventSource|importScripts)\s*\(|\.(?:open|setAttribute)\s*\(\s*["\x27](?:GET|POST|PUT|PATCH|HEAD|DELETE|src|href)["\x27]\s*,|\.(?:src|href)\s*=)\s*["\x27]((?:https?:)?//[^"\x27\s]+)~i', $text, $loads);
                    foreach ($loads[1] as $load) {
                        $loaded = match_url($load, $unknown);
                        $direct += $loaded;
                        if (isset($loaded[JETPACK_STATS]) && stats_resource($load)) $stats = true;
                    }
                }
            }
            foreach (services() as $id => $service) {
                if ($service['inline'] && preg_match($service['inline'], $text)) {
                    $direct[$id] = $matched[$id] = true;
                }
            }
            $source = (string) $tags->get_attribute('src');
            $owner = match (script_group($tags)) {
                'wpforms-analytics'=>'wpforms-stats',
                'cartflows-cart-abandonment-tracking'=>'cart-recovery',
                default=>null,
            };
            if ($tags->get_attribute('id') === 'independent-analytics-script' ||
                (str_contains($text,'iawp/search') && str_contains($text,'sendRequest('))) $owner = 'iawp';
            if ($owner === 'iawp') $tags->set_modifiable_text(click_script($text));
            if ($owner) $direct[$owner] = $matched[$owner] = true;
            if (str_contains($source,'/insta-gallery/')) {
                $confirmed['instagram-api'] = $confirmed['instagram-media'] = true;
            }
            if (preg_match('~/(?:sourcebuster/[^/?]+|order-attribution(?:\.min)?)\.js(?:[?#]|$)~i', $source) ||
                in_array(script_group($tags), ['sourcebuster', 'wc-order-attribution'], true)) {
                $direct['wc-attribution'] = $matched['wc-attribution'] = true;
            }
        } elseif ($tag === 'SCRIPT') {
            // JSON, structured data and templates do not load a script.
            $direct = [];
        } elseif ($tag === 'STYLE') {
            $direct += assets_in_text($text, $unknown);
            $matched += $direct;
        }

        $style = $tags->get_attribute('style');
        if (is_string($style) && $style !== '') {
            $style_matches = assets_in_text($style, $unknown);
            $seen += array_intersect_key($style_matches, services());
            $confirmed += array_intersect_key($style_matches, services());
            if (blocked($style_matches)) {
                $tags->remove_attribute('style');
            }
        }

        if (!$hint) {
            $seen += array_intersect_key($matched, services());
            if ($tag !== 'LINK' || preg_match('/\b(?:stylesheet|icon|manifest)\b/', $rel)) {
                $confirmed += array_intersect_key($direct, services());
            }
        }
        if (!blocked($matched)) {
            continue;
        }

        foreach ($matched as $id => $_) {
            if (!allowed($id)) $events['html|' . ($id === '@unknown' ? 'unknown' : $id)] = true;
        }
        foreach ($attributes as $attribute) {
            $tags->remove_attribute($attribute);
        }
        if ($tag === 'SCRIPT') {
            $tags->set_attribute('type', 'application/x-kuesten-consent');
            $group = script_group($tags);
            if ($group !== '') {
                $blocked_groups[$group] = true;
            }
        } elseif ($tag === 'SCRIPT') {
            // JSON, structured data and templates do not load a script.
            $direct = [];
        } elseif ($tag === 'STYLE') {
            $tags->set_modifiable_text('');
        } else {
            $tags->set_attribute('hidden', true);
            $embed = !isset($matched['@unknown']) && in_array($tag, ['IFRAME', 'OBJECT', 'EMBED'], true);
            $tags->set_attribute('data-kvc-blocked', $embed ? 'embed' : 'asset');
            if ($embed) {
                $tags->set_attribute('data-kvc-services', implode(' ', array_keys($matched)));
            }
        }
    }

    record_blocks(array_keys($events));
    if ($blocked_groups) {
        $tags = new \WP_HTML_Tag_Processor($tags->get_updated_html());
        while ($tags->next_tag('SCRIPT')) {
            if (isset($blocked_groups[script_group($tags)])) {
                $tags->remove_attribute('src');
                $tags->set_attribute('type', 'application/x-kuesten-consent');
            }
        }
    }
    if ($frames) {
        record_channel('frames', $frames);
    }
    if ($stats) $confirmed[JETPACK_STATS] = STATS_PROOF;
    else unset($confirmed[JETPACK_STATS]);
    return [$tags->get_updated_html(), $seen, $unknown, $cookies, $storage, $confirmed];
}
