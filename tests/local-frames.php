<?php
// wp eval-file tests/local-frames.php on a test site. No external traffic.
defined('WP_CLI') && WP_CLI || exit;
$requests = [];
$mock = static function ($pre, $args, $url) use (&$requests) {
    $requests[] = $url;
    $code = <<<'JS'
function deferred(subdomain) {
    const host = subdomain + ".example.test";
    navigator.sendBeacon("https://" + host + "/collect");
}
setTimeout(deferred, 250, "metrics");
function neverCalled(){ fetch('https://unused.example.test/'); }
JS;
    return ['response' => ['code' => 200], 'headers' => ['content-type' => 'text/javascript'], 'body' => $code];
};
add_filter('pre_http_request', $mock, -100, 3);
$html = <<<'HTML'
<script type="application/json">{"value":"https://json.example.test"}</script>
<script>
const domain = 'dynamic.example.test';
setTimeout(() => fetch("@@TEMPLATE@@"), 100);
xhr.open('POST','//api.example.test/x');
img.src = "https://img.example.test/";
/* fetch('https://comment.example.test'); */
fetch(unknownArgument);
</script>
<script src="/js/app.js?secret=1"></script>
<script src="https://elsewhere.example.test/remote.js"></script>
<script src="//127.0.0.1/test.js"></script>
HTML;
$html = str_replace('"@@TEMPLATE@@"', chr(96) . 'https://$' . '{domain}/event' . chr(96), $html);
$stats = [];
\Kueste\Consent\inspect_frame_scripts('https://player.vimeo.com/video/123', $html, $stats);
remove_filter('pre_http_request', $mock, -100);
$hosts = array_column($stats['scripts']['pairs'], 1);
sort($hosts);
if ($hosts !== ['api.example.test', 'dynamic.example.test', 'img.example.test', 'metrics.example.test'] ||
    $requests !== ['https://player.vimeo.com/js/app.js'] || $stats['scripts']['unresolved'] !== 1 ||
    $stats['scripts']['skipped'] !== 2) {
    throw new RuntimeException(json_encode([$requests, $stats]));
}
$loop = new \Kueste\Consent\FrameExpressions('example.test');
$loop->inspect('function repeat(){ repeat(); } repeat();');
if (!$loop->limited) throw new RuntimeException('Missing recursion bound');
echo "Local expressions, callback, origin and recursion checks OK\n";
