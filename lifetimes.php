<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// -1 session, 0 removal, null invalid/unsupported. Do not retain the cookie value.
function header_seconds(string $header, int $now): ?int {
    $parts = explode(';', $header);
    array_shift($parts);
    $expires = -1;
    $age = null;
    foreach ($parts as $part) {
        [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
        $value = trim($value);
        if (strtolower(trim($key)) === 'max-age' && preg_match('/^-?\d+$/D', $value)) {
            $age = max(0, (int) $value);
        }
        if (strtolower(trim($key)) === 'expires') {
            $date = preg_match('/^\w{3},? \d{1,2}[ -]\w{3}[ -]\d{2,4} \d\d:\d\d:\d\d (GMT|UTC)$/iD', $value)
                ? strtotime($value) : false;
            $expires = $date === false ? null : max(0, $date - $now);
        }
    }
    return $age ?? $expires;
}

function lifetime_name(string $name): ?string {
    if ($name === 'aw#') return $name;
    if (!preg_match('/^[a-zA-Z0-9_.-]{1,80}[*]?$/D', $name) || protected_cookie($name)) return null;
    foreach (measurement_profiles() as $patterns) {
        $pattern = observed_pattern($name, $patterns);
        if ($pattern !== null) return $pattern;
    }
    foreach (services() as $service) {
        foreach ($service['cookies'] as $pattern) {
            if (str_ends_with($pattern, '*') && str_starts_with($name, substr($pattern, 0, -1))) return $pattern;
        }
    }
    if (str_contains($name, '*')) return null;
    if (preg_match('/[a-f0-9]{16,}|\d{8,}|[A-Za-z0-9]{32,}/i', $name)) return null;
    return $name;
}

function recent_lifetimes(): array {
    return array_filter(get_option('kvc_lifetimes', []), static fn($item) => $item['time'] > time() - 30 * DAY_IN_SECONDS);
}

function save_lifetimes(array $batch, string $channel): void {
    if (!$batch || !empty($GLOBALS['kvc_auditing_embed'])) return;
    $allowed = ['browser' => ['js', 'store', 'verified'], 'server' => ['header', 'blocked'], 'scanner' => ['scanner']];
    $rows = recent_lifetimes();
    $updates = [];
    foreach (array_slice($batch, 0, 40) as $item) {
        $source = $item['source'] ?? '';
        $seconds = $item['seconds'] ?? null;
        if (!in_array($source, $allowed[$channel] ?? [], true) ||
            !is_int($seconds) || !$seconds || $seconds < -1 || $seconds > 3155760000 ||
            !is_string($item['name'] ?? null) || ($name = lifetime_name($item['name'])) === null) continue;
        if ($source === 'verified') {
            $id = measurement_owner($name);
            if (!$id || !allowed($id)) continue;
        }
        $host = $channel === 'scanner' ? ($item['host'] ?? null) : '';
        if (!is_string($host) || ($channel === 'scanner' && !preg_match('/^[a-z0-9.-]{1,253}$/D', $host))) continue;
        $key = $source . ':' . ($host ? $host . ':' : '') . $name;
        $previous = $rows[$key] ?? [];
        if (($previous['time'] ?? 0) > time() - HOUR_IN_SECONDS && $previous['seconds'] === $seconds) continue;
        $updates[$key] = compact('source', 'name', 'seconds', 'host') + ['time' => time()];
    }
    if (!$updates) return;
    // Browser input cannot evict HTTP evidence.
    $counts = [];
    $result = [];
    foreach ($updates + $rows as $key => $row) {
        $group = $row['source'];
        $counts[$group] = ($counts[$group] ?? 0) + 1;
        if ($counts[$group] <= 60) $result[$key] = $row;
    }
    update_option('kvc_lifetimes', $result, false);
}

function duration_label(int $seconds): string {
    if ($seconds === -1) return 'Sitzung';
    foreach ([86400 => 'Tage', 3600 => 'Std.', 60 => 'Min.'] as $unit => $label) {
        if ($seconds % $unit === 0) return ($seconds / $unit) . ' ' . ($seconds === 86400 ? 'Tag' : $label);
    }
    return $seconds . ' Sek.';
}

add_action('kvc_daily', static function (): void {
    if (get_option('kvc_lifetimes')) update_option('kvc_lifetimes', recent_lifetimes(), false);
});
