<?php
// wp eval-file tests/retention.php on a disposable WordPress site.
defined('WP_CLI') && WP_CLI || exit;
$check = static function ($condition, string $message) {
    if (!$condition) throw new RuntimeException($message);
};
$profiles = \Kueste\Consent\extra_profiles();
$refs = \Kueste\Consent\retention_references();
$matched = [];
foreach ($profiles as $id => $profile) {
    $check($profile['duration'] !== '' && !$profile['essential'], $id);
    if (!isset($refs[$profile['name']])) continue;
    $matched[] = $profile['name'];
    [$label, $text, $url] = $refs[$profile['name']];
    $check($text && ($label === 'Open Cookie Database' || filter_var($url, FILTER_VALIDATE_URL)), 'Source missing ' . $id);
    $card = \Kueste\Consent\service_card($id, $profile);
    $check(!preg_match('/<input[^>]*\sdisabled\b/', $card) && str_contains($card, esc_html($text)), 'Disabled ' . $id);
}
$check(count($matched) === 55 && !array_diff(array_keys($refs), $matched), 'Profile mapping');
$check(\Kueste\Consent\catalog()['google-tag-manager']['duration'] === '', 'Unconfigured container');
$id = 'kvc-microsoft-uet';
$rules = \Kueste\Consent\catalog();
$now = time();
$cookie = static fn($source, $ttl, $when) => ['name' => '_uetvid', 'source' => $source, 'seconds' => $ttl, 'time' => $when];
$rows = [$cookie('js', 60, $now), $cookie('store', 17, $now), $cookie('scanner', 32, $now),
    $cookie('blocked', 3600, $now - 100), $cookie('header', 7200, $now - 1)];
$report = \Kueste\Consent\site_duration_report($rows, $profiles, $rules);
$check($report === [$id => ['_uetvid' => 7200]], 'Server precedence');
$check(!\Kueste\Consent\site_duration_report([$cookie('header', 60, $now - 31 * DAY_IN_SECONDS)], $profiles, $rules), 'Stale');
foreach (['_uet*', '_uetvid'] as $pattern) {
    $other = ['manual' => ['cookies' => [$pattern]]];
    $check(!\Kueste\Consent\site_duration_report($rows, $profiles, $rules + $other), 'Ambiguous name');
}
$derived = \Kueste\Consent\apply_site_durations($rules, $report, []);
$check(str_contains($derived[$id]['duration'], '2 Std.'), 'Missing evidence');
$rules[$id]['duration'] = 'Eigene Dauer';
$check(\Kueste\Consent\apply_site_durations($rules, $report, [$id => $rules[$id]]) === $rules, 'Manual override');
echo "55 duration profiles, consent eligibility, expiration, collisions and overrides OK\n";
