<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

// Only reviewed, dedicated packages qualify for whole-plugin blocking. A slug,
// tracking string or cURL call alone cannot establish that a plugin is optional.
function dedicated_packages(): array {
    return apply_filters('kvc_dedicated_packages', [
        'ga-google-analytics/ga-google-analytics.php' => [
            '7012677f456be5e0fc24ef25f6db785487782111bdaffe4adff1031cf614b1a4' => 'google-analytics',
            '3049a4e58582aa0e9f11f1d2c7afafa3399468ac36e742b898430fa80410f6ef' => 'google-analytics',
            'be4f6237a693dca1e85bc3d903a1f5ddedc7e187236b2473642c23d7b414780e' => 'google-analytics',
        ],
        'fathom-analytics/fathom-analytics.php' => [
            '3251940b6e0595260620faea449dbfb29accd7054523d2d8b3e3ee6dcc3af6c6' => 'kvc-fathom',
        ],
        'hotjar/hotjar.php' => [
            'ce77f5ebad367746dd87334c82764900b7b12f7275a4dad4e856874a1109cbe2' => 'hotjar',
            'b30544d7de46d2dee02eb0d6546e196955befa3e5e73f6dfa4b6fc52a1dc73ca' => 'hotjar',
            '63abc97860d5745de79f7a3858be650dfbd5a23c63691961e8f9819757966456' => 'hotjar',
        ],
    ]);
}

function guard_preferences(): array {
    // Migrate explicit 1.9 choices as manual overrides, never as inferred rules.
    $stored = get_option('kvc_guard_preferences');
    return is_array($stored) ? $stored : ['enabled'=>false, 'overrides'=>gate_map()];
}

function guard_signals(string $code): array {
    $patterns = [
        'google-analytics'=>'~google-analytics\.com|googletagmanager\.com/gtag/js|/mp/collect\?measurement_id=G-~i',
        'matomo'=>'~\b(?:matomo|piwik)\.php\b~i',
        'meta-pixel'=>'~facebook\.com/tr\b|connect\.facebook\.net/[^ ]{0,32}/fbevents\.js|graph\.facebook\.com/(?:v[0-9.]+/)?[0-9]+/events~i',
        'tiktok-pixel'=>'~analytics\.tiktok\.com|business-api\.tiktok\.com/[^ ]{0,80}/event/track~i',
        'microsoft-clarity'=>'~clarity\.ms~i',
        'kvc-fathom'=>'~cdn\.usefathom\.com/script\.js~i',
        'kvc-plausible'=>'~plausible\.io/(?:api/event|js/)~i',
        'kvc-posthog'=>'~(?:us|eu)\.i\.posthog\.com~i',
        'kvc-linkedin-insight-tag'=>'~px\.ads\.linkedin\.com/collect~i',
        'kvc-pinterest-tag'=>'~ct\.pinterest\.com/v3~i',
        'hotjar'=>'~static\.hotjar\.com/c/hotjar-~i',
    ];
    $result = [];
    foreach ($patterns as $id=>$pattern) {
        if (preg_match($pattern, $code)) $result[$id] = true;
    }
    return $result;
}

function guard_dependencies(array $files): array {
    $required = [];
    foreach ($files as $file) {
        $path = WP_PLUGIN_DIR . '/' . $file;
        if (!is_readable($path)) continue;
        $header = get_file_data($path, ['deps'=>'Requires Plugins']);
        foreach (explode(',', $header['deps']) as $slug) {
            if (trim($slug) !== '') $required[trim($slug)] = true;
        }
    }
    return $required;
}

// In mixed components match a measurement endpoint, never a whole API host.
function guard_measurement(string $url): ?string {
    $host = strtolower(rtrim((string) wp_parse_url($url, PHP_URL_HOST), '.'));
    if (!in_array(strtolower((string)wp_parse_url($url,PHP_URL_SCHEME)),['http','https'],true)) return null;
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    // An explicit optional host/path rule can describe a self-hosted collector.
    if (!empty(settings()['custom'])) {
        $unknown=[];
        foreach (match_url($url,$unknown) as $candidate=>$_) {
            $rule=settings()['custom'][$candidate] ?? null;
            if ($rule && !empty($rule['hosts']) && empty($rule['essential']) &&
                in_array($rule['category'],['Statistik','Marketing'],true)) return $candidate;
        }
    }
    if (host_matches($host,'google-analytics.com') && in_array(rtrim($path,'/'),['/r/collect','/ccm/collect'],true)) return 'google-analytics';
    if (in_array($host,['api.mixpanel.com','api-eu.mixpanel.com','api-js.mixpanel.com'],true) &&
        in_array(rtrim($path,'/'),['/track','/engage','/import','/groups'],true)) return 'kvc-mixpanel';
    if ($host === 'www.facebook.com' && rtrim($path, '/') === '/tr') return 'meta-pixel';
    if (host_matches($host, 'clarity.ms') && $path === '/collect') return 'microsoft-clarity';
    if ($host === 'plausible.io' && rtrim($path,'/') === '/api/event') return 'kvc-plausible';
    if ($host === 'px.ads.linkedin.com' && rtrim($path,'/') === '/collect') return 'kvc-linkedin-insight-tag';
    if ($host === 'ct.pinterest.com' && rtrim($path,'/') === '/v3') return 'kvc-pinterest-tag';
    if (in_array($host,['us.i.posthog.com','eu.i.posthog.com'],true) && in_array(rtrim($path,'/'),['/i/v0/e','/capture','/batch'],true)) return 'kvc-posthog';
    return measurement_service($host, $path, (string) wp_parse_url($url, PHP_URL_QUERY));
}

function guard_plan(array $files, array $sources, array $required): array {
    $profiles = services();
    $packages = dedicated_packages();
    $owners = [];
    foreach ($sources as $key=>$source) {
        foreach (['declared','probes'] as $type) {
            foreach ($source[$type] ?? [] as $ns=>$functions) {
                if (!empty($functions['curl_exec']) || !empty($functions['curl_multi_add_handle'])) $owners[strtolower($ns)][$type][$key] = true;
            }
        }
    }
    $plan = [];
    foreach ($files as $file) {
        $key = 'Plugin · ' . $file;
        $source = $sources[$key] ?? [];
        $ids = $source['signals'] ?? [];
        foreach ($profiles as $id=>$profile) {
            foreach ($profile['plugins'] as $prefix) {
                if (str_starts_with($file, $prefix)) $ids[$id] = true;
            }
        }
        $ids = array_keys(array_intersect_key($ids, $profiles));
        $dedicated = $packages[$file][$source['php_digest'] ?? ''] ?? '';
        $mode = 'review';
        $names = [];
        if (shop_component($file)) {
            $mode = 'normal';
            $reason = 'Shop- oder Zahlungsfunktion bleibt aktiv';
        } elseif (!$source || empty($source['php_digest'])) $reason = 'Analyse ausstehend';
        elseif (!empty($source['skipped'])) $reason = 'Scan unvollständig';
        elseif (isset($required[explode('/', $file)[0]])) $reason = 'Abhängigkeit eines aktiven Plugins';
        elseif ($dedicated && $ids === [$dedicated] && !$profiles[$dedicated]['essential'] && $profiles[$dedicated]['duration'] !== '') {
            $mode = 'gate';
            $reason = 'Geprüftes Einzelprofil und passender PHP-Dateistand';
        } else {
            // Mixed libraries also receive URLs from callers outside the scanned file.
            foreach ($source['probes'] ?? [] as $ns=>$functions) {
                if (empty($functions['curl_exec']) && empty($functions['curl_multi_add_handle'])) continue;
                $owner = $owners[strtolower($ns)] ?? [];
                if (empty($owner['declared']) && array_keys($owner['probes'] ?? []) === [$key] &&
                    strcasecmp($ns, __NAMESPACE__) !== 0) $names[] = strtolower($ns);
            }
            if ($names) {
                $mode = 'selective';
                $reason = 'Dynamische cURL-Ziele vor Versand prüfen';
            } elseif ($ids || !empty($source['calls'])) {
                $reason = 'Kein eindeutiger Startschutz oder geeigneter Einzelaufruf';
            } else {
                $mode = 'normal';
                $reason = 'Kein passender Messhinweis';
            }
        }
        $plan[$file] = compact('ids','mode','names','reason');
    }
    return $plan;
}

function sync_guard_plan(): void {
    if (is_multisite()) return;
    $prefs = guard_preferences();
    $files = array_values(gate_candidates());
    $required = guard_dependencies($files);
    $plan = guard_plan($files, get_option('kvc_sources', []), $required);
    $gates = $names = [];
    $previous = gate_map();
    $packages = dedicated_packages();
    foreach ($plan as $file=>$row) {
        if (shop_component($file)) continue;
        if (isset($prefs['overrides'][$file])) {
            if ($prefs['overrides'][$file] !== '') $gates[$file] = $prefs['overrides'][$file];
            continue;
        }
        if (!$prefs['enabled']) continue;
        if ($row['mode'] === 'gate') $gates[$file] = $row['ids'][0];
        // An update cannot silently lift an existing verified gate. Keep it
        // pending operator review. Never extend that rule to a new dependency.
        elseif (isset($previous[$file], $packages[$file]) && in_array($previous[$file], $packages[$file], true)
            && !shop_component($file) && !isset($required[explode('/', $file)[0]])) {
            $gates[$file] = $previous[$file];
            $plan[$file]['mode'] = 'review';
            $plan[$file]['reason'] = 'Dateistand geändert – bisheriger Startschutz bleibt bis zur Prüfung aktiv';
            continue;
        }
        if ($row['mode'] === 'selective') {
            foreach ($row['names'] as $ns) $names[$ns] = $row['ids'] ?: ['@targets'];
        }
    }
    // Never discard manual rules for temporarily inactive plugins during a scan.
    foreach ($prefs['overrides'] as $file=>$id) if ($id !== '' && !shop_component($file)) $gates[$file] = $id;
    ksort($gates);
    $configured = get_option('kvc_guard_preferences') !== false;
    $error = $gates && $configured && !gate_install();
    if (!$error && $configured) {
        if ($gates) update_option('kvc_plugin_gate', $gates, false);
        else delete_option('kvc_plugin_gate');
        $error = gate_map() !== $gates;
        if (!$error && !$gates && gate_owned()) gate_remove();
    }
    update_option('kvc_guard_plan', ['rows'=>$plan,'names'=>$names,'error'=>$error,'time'=>time()], false);
}

function automatic_names(): array {
    if (is_multisite() || !guard_preferences()['enabled'] || background_mode() === 'off' ||
        (defined('KVC_DISABLE_PROBES') && KVC_DISABLE_PROBES)) return [];
    return get_option('kvc_guard_plan', [])['names'] ?? [];
}

function refused_handle(\CurlHandle $handle, array $ids): bool {
    $url = curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
    if (is_string($url) && $url !== '') {
        $id = guard_measurement($url);
        $saving = wp_doing_ajax() && ($_POST['action'] ?? '') === 'kvc_record';
        if (!$ids || !$id || !isset(services()[$id])) return false;
        if (did_action('init')) record_findings([$id=>true],[],[],[],'curl');
        if ($saving || !allowed($id)) {
            record_blocks(['curl|' . $id]);
            return true;
        }
    }
    return false;
}

function selective_transfer(\CurlHandle $handle, array $ids): string|bool {
    if (refused_handle($handle, $ids)) return false;
    // Preserve the original handle and redirect behavior for business requests.
    return \curl_exec($handle);
}

// Invalidate only the affected evidence. Unrelated plugin changes must not lift existing gates.
function guard_rescan(array $changed): void {
    if (!guard_preferences()['enabled'] || is_multisite()) return;
    $sources = get_option('kvc_sources', []);
    $job = get_option('kvc_job', []);
    $active = array_flip(gate_candidates());
    $targets = curl_sources();
    foreach ($changed as $file) {
        if (!is_string($file)) continue;
        $key = 'Plugin · ' . $file;
        unset($sources[$key], $job['components'][$key]);
        // Refresh previously guarded integrations during the update request.
        if (isset($active[$file], $targets[$key]) && !shop_component($file) &&
            (isset(dedicated_packages()[$file]) || (get_option('kvc_guard_plan', [])['rows'][$file]['mode'] ?? '') === 'selective')) {
            $sources[$key] = scan_curl_component($targets[$key]);
        }
    }
    update_option('kvc_sources', $sources, false);
    if ($job) {
        unset($job['curl_done']);
        update_option('kvc_job', $job, false);
    }
    sync_guard_plan();
    if (!wp_next_scheduled('kvc_continue')) wp_schedule_single_event(time() + 10, 'kvc_continue');
}
foreach (['activated_plugin','deactivated_plugin'] as $hook) {
    add_action($hook, static function ($file) {
        if ($file !== plugin_basename(__DIR__ . '/kuesten-consent.php')) guard_rescan([$file]);
    });
}
add_action('upgrader_process_complete', static function ($upgrader,$options) {
    if (($options['type'] ?? '') === 'plugin') guard_rescan((array) ($options['plugins'] ?? [$options['plugin'] ?? '']));
}, 10, 2);
