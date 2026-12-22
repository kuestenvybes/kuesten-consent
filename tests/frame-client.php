<?php
// wp eval-file tests/frame-client.php on a disposable WordPress site. No external traffic.
defined('WP_CLI') && WP_CLI || exit;
$check = static function ($condition, string $message) {
    if (!$condition) throw new RuntimeException($message);
};
$now = 1700000000;
$line = static fn($name, $expires) => "#HttpOnly_.example.org\tTRUE\t/private\tTRUE\t$expires\t$name\tsecret";
$items = \Kueste\Consent\client_expiries([
    $line('session_id', 0), $line('example', $now + 90), $line('gone', $now - 1),
    $line('wp_woocommerce_session_private', 0), $line('malformed', 'next'),
    $line('aw12345', $now + 60), $line('same', 0), $line('same', $now + 60), 'broken',
], $now);
$check($items === ['session_id'=>-1, 'example'=>90, 'aw#'=>60, 'same'=>null], 'Session, expiry, masking or ambiguity');
$scan = ['time'=>time()];
\Kueste\Consent\collect_client_result($scan, 'example.org', 'document', ['example'=>95,'absent'=>3600], $items);
\Kueste\Consent\collect_client_result($scan, 'example.org', 'child', [], []);
\Kueste\Consent\collect_client_result($scan, 'example.org', 'script', ['unreadable'=>90], null);
$check($scan['client']['checked'] === 2 && $scan['client']['unavailable'] === 1, 'Unavailable transport');
$check(!preg_match('/secret|private|malformed|unreadable|12345/', wp_json_encode($scan)), 'Metadata isolation');
$rows = array_column($scan['client']['rows'], null, 'name');
$check($rows['example']['expected'] === 95 && $rows['example']['actual'] === 90, 'Header is not client duration');
$check($rows['absent']['status'] === 'absent' && $rows['same']['status'] === 'ambiguous', 'Missing/ambiguous');
ob_start();
\Kueste\Consent\render_client_result($scan);
$panel = ob_get_clean();
if (\Kueste\Consent\client_supported()) {
    $check(str_contains($panel,'Nicht im Speicher') && str_contains($panel,'Mehrere Laufzeiten'), 'Admin');
    $handle = curl_init('https://example.org/');
    curl_setopt($handle, CURLOPT_COOKIEFILE, '');
    curl_setopt($handle, CURLOPT_COOKIELIST, "example.org\tFALSE\t/\tTRUE\t0\tfixture\tprivate");
    $check(\Kueste\Consent\client_expiries(curl_getinfo($handle, CURLINFO_COOKIELIST), time()) === ['fixture'=>-1], 'Native cookie store');
    unset($handle);
}
$mock = static fn() => ['response'=>['code'=>200], 'headers'=>['content-type'=>'text/html', 'set-cookie'=>'fixture=secret; Max-Age=30'], 'body'=>''];
add_filter('pre_http_request', $mock, -100);
try {
    $doc = \Kueste\Consent\fetch_frame_document('https://player.vimeo.com/video/123');
    $check($doc[2] === ['fixture'=>30] && $doc[3] === null, 'HTTP fallback presented as storage');
} finally {
    remove_filter('pre_http_request', $mock, -100);
}
echo "Server test client, native storage, redaction, expiry and unavailable transport OK\n";
