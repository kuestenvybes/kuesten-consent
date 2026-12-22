<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

// Only reviewed, dedicated packages qualify for whole-plugin blocking. A slug,
// tracking string or cURL call alone cannot establish that a plugin is optional.
function dedicated_packages(): array {
    return apply_filters('kvc_dedicated_packages', [
        'ga-google-analytics/ga-google-analytics.php' => [
            'be4f6237a693dca1e85bc3d903a1f5ddedc7e187236b2473642c23d7b414780e' => 'google-analytics',
        ],
        'hotjar/hotjar.php' => [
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
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    if ($host === 'www.facebook.com' && rtrim($path, '/') === '/tr') return 'meta-pixel';
    if (host_matches($host, 'clarity.ms') && $path === '/collect') return 'microsoft-clarity';
    return measurement_service($host, $path, (string) wp_parse_url($url, PHP_URL_QUERY));
}

function guard_plan(array $files, array $sources, array $required): array {
    $profiles = services();
    $packages = dedicated_packages();
    $owners = [];
    foreach ($sources as $key=>$source) {
        foreach (['declared','probes'] as $type) {
            foreach ($source[$type] ?? [] as $ns=>$functions) {
                if (!empty($functions['curl_exec'])) $owners[strtolower($ns)][$type][$key] = true;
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
        if (!$source || empty($source['php_digest'])) $reason = 'Analyse ausstehend';
        elseif (!empty($source['skipped'])) $reason = 'Scan unvollständig';
        elseif (isset($required[explode('/', $file)[0]])) $reason = 'Abhängigkeit eines aktiven Plugins';
        elseif ($dedicated && $ids === [$dedicated] && !$profiles[$dedicated]['essential'] && $profiles[$dedicated]['duration'] !== '') {
            $mode = 'gate';
            $reason = 'Geprüftes Einzelprofil und passender PHP-Dateistand';
        } else {
            // Only consider unambiguous namespaces from files with tracking evidence.
            foreach ($source['guard_names'] ?? [] as $ns=>$found) {
                $owner = $owners[strtolower($ns)] ?? [];
                if (empty($owner['declared']) && array_keys($owner['probes'] ?? []) === [$key] &&
                    strcasecmp($ns, __NAMESPACE__) !== 0) $names[] = strtolower($ns);
            }
            if ($names && array_intersect($ids, ['google-analytics','matomo','meta-pixel','tiktok-pixel','microsoft-clarity'])) {
                $mode = 'selective';
                $reason = 'Einzelprüfung erkannter Messziele';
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
    $plan = guard_plan($files, get_option('kvc_sources', []), guard_dependencies($files));
    $gates = $names = [];
    foreach ($plan as $file=>$row) {
        if (isset($prefs['overrides'][$file])) {
            if ($prefs['overrides'][$file] !== '') $gates[$file] = $prefs['overrides'][$file];
            continue;
        }
        if (!$prefs['enabled']) continue;
        if ($row['mode'] === 'gate') $gates[$file] = $row['ids'][0];
        if ($row['mode'] === 'selective') {
            foreach ($row['names'] as $ns) $names[$ns] = $row['ids'];
        }
    }
    // Never discard manual rules for temporarily inactive plugins during a scan.
    foreach ($prefs['overrides'] as $file=>$id) if ($id !== '') $gates[$file] = $id;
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

function selective_transfer(\CurlHandle $handle, array $ids): string|bool {
    $url = curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
    if (is_string($url) && $url !== '') {
        $id = guard_measurement($url);
        $saving = wp_doing_ajax() && ($_POST['action'] ?? '') === 'kvc_record';
        if ($id && in_array($id, $ids, true) && ($saving || !allowed($id))) {
            record_blocks(['curl|' . $id]);
            return false;
        }
    }
    // Preserve the original handle and redirect behavior for business requests.
    return \curl_exec($handle);
}

// Invalidate only the affected evidence. Unrelated plugin changes must not lift existing gates.
function guard_rescan(array $changed): void {
    if (!guard_preferences()['enabled'] || is_multisite()) return;
    $sources = get_option('kvc_sources', []);
    $job = get_option('kvc_job', []);
    foreach ($changed as $file) {
        if (!is_string($file)) continue;
        unset($sources['Plugin · ' . $file], $job['components']['Plugin · ' . $file]);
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
