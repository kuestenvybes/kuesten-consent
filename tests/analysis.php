<?php
// Run with wp eval-file tests/analysis.php on a test site with Küsten Consent active.
defined('WP_CLI') && WP_CLI || exit;

$documents = iterator_to_array(\Kueste\Consent\embedded_documents(
    '<iframe sandbox src="https://player.vimeo.com/video/123?secret=x"></iframe>' .
    '<iframe src="http://player.vimeo.com/video/123"></iframe>' .
    "\nhttps://youtu.be/123456789ab\nhttps://vimeo.com/123"
));
if ($documents !== ['https://player.vimeo.com/video/123', null, 'https://www.youtube.com/embed/123456789ab', 'https://player.vimeo.com/video/123']) {
    throw new RuntimeException('Unexpected frame selection');
}
$hosts = \Kueste\Consent\frame_document_hosts(
    '<script src="//script.example.test/js"></script><a href="https://ignored.example.test/">link</a><img src="/image">',
    'player.vimeo.com'
);
if ($hosts !== ['script.example.test', 'player.vimeo.com']) {
    throw new RuntimeException('Unexpected frame resources');
}
$t=['calls'=>0,'locations'=>[],'hosts'=>[],'hits'=>0];
\Kueste\Consent\find_curl_calls(<<<'CODE'
<?php
use function curl_exec as send;
$url="https://track.example.test/path"; $h=curl_init($url);
\curl_exec($h); send($h); // curl_exec()
$fn='curl_multi_exec'; $fn($h); $test->curl_exec(); call_user_func('curl_exec',$h);
CODE,'test.php',$t);
if($t['calls']!==4||!isset($t['hosts']['track.example.test']))throw new Exception(json_encode($t));
echo "cURL source OK\n";
