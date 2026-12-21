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

$sample = ['calls' => 0, 'locations' => [], 'hosts' => [], 'hits' => 0];
\Kueste\Consent\find_curl_calls(<<<'CODE'
<?php
namespace Vendor\Runtime {
    curl_exec($h);
    curl_multi_info_read($m);
}
namespace Vendor\GlobalCalls {
    \curl_exec($h);
    $class->curl_exec($h);
}
CODE, 'sample.php', $sample);
if (($sample['probes'] ?? []) !== ['Vendor\Runtime' => ['curl_exec' => true, 'curl_multi_info_read' => true]]) {
    throw new RuntimeException('Unexpected namespace selection');
}
if (\Kueste\Consent\install_probe('Invalid; Namespace', 'curl_exec') ||
    \Kueste\Consent\install_probe('Vendor\Runtime', 'other')) {
    throw new RuntimeException('Invalid probe accepted');
}
if (function_exists('curl_exec')) {
    if (!\Kueste\Consent\install_probe('KvcTest\Fixture', 'curl_exec') ||
        \Kueste\Consent\install_probe('KvcTest\Fixture', 'curl_exec') ||
        !\Kueste\Consent\install_probe('KvcTest\Fixture', 'curl_multi_info_read')) {
        throw new RuntimeException('Probe registration failed');
    }
    $handle = curl_init('file://' . ABSPATH . 'wp-includes/version.php');
    curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
    if (\KvcTest\Fixture\curl_exec($handle) !== curl_exec($handle)) {
        throw new RuntimeException('Unexpected transfer result');
    }
    $multi = curl_multi_init();
    $queued = 0;
    if (\KvcTest\Fixture\curl_multi_info_read($multi, $queued) !== false) {
        throw new RuntimeException('Unexpected queue result');
    }
}
echo "Runtime probe checks OK\n";

$runs = static fn() => [
    'recent' => ['next' => time() + DAY_IN_SECONDS],
    'expired' => ['next' => time() - 1],
    'retry' => ['next' => time() + 300],
];
add_filter('pre_option_kvc_replay_runs', $runs);
$docs = array_fill_keys(['recent', 'new', 'expired', 'retry'], [1, 0, 'player.vimeo.com']);
$docs['unapproved'] = [1, 0, 'not-a-domain:443'];
if (array_keys(\Kueste\Consent\replay_due($docs)) !== ['new', 'expired']) {
    throw new RuntimeException('Automatic frame queue selected unexpected jobs');
}
remove_filter('pre_option_kvc_replay_runs', $runs);
$lease = static fn() => ['until' => time() + 60];
add_filter('pre_option_kvc_replay_lease', $lease);
if (\Kueste\Consent\claim_replay($docs) !== []) {
    throw new RuntimeException('Duplicate background job during active lease');
}
remove_filter('pre_option_kvc_replay_lease', $lease);
echo "Background queue OK\n";
