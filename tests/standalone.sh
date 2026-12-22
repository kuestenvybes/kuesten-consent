#!/usr/bin/env bash
# No WordPress bootstrap, only a loopback receiver. One ordinary script, two launch modes.
set -eu
guard=$(cd "$(dirname "$0")/.." && pwd -P)/standalone.php
test -f "$guard"
work=$(mktemp -d)
cd "$work"
mkdir sink
cat > sink/index.php <<'PHP'
<?php
if (PHP_SAPI!=='cli-server'||$_SERVER['REMOTE_ADDR']!=='127.0.0.1')exit;
file_put_contents(dirname(__DIR__).'/events',$_SERVER['REQUEST_URI']."\n",FILE_APPEND|LOCK_EX);
echo 'ok';
PHP
cat > sender.php <<'PHP'
<?php
if (PHP_SAPI!=='cli' || __FILE__!==realpath($argv[0])) exit(10);
$base='http://127.0.0.1:38183/';
$h=curl_init($base.'functional');
curl_setopt_array($h,[CURLOPT_TIMEOUT=>3,CURLOPT_RETURNTRANSFER=>true,CURLOPT_PROXY=>'']);
if (\curl_exec($h)!=='ok') exit(11);
curl_setopt($h,CURLOPT_URL,$base.'matomo.php');
\curl_exec($h);
$m=curl_multi_init();
curl_setopt($h,CURLOPT_URL,$base.'iawp/search');
$rc=curl_multi_add_handle($m,$h);
if ($rc===CURLM_OK) {
    do {
        curl_multi_exec($m,$running);
        if ($running) curl_multi_select($m,0.2);
    } while ($running);
    curl_multi_remove_handle($m,$h);
}
curl_setopt($h,CURLOPT_URL,$base.'billing');
if (curl_exec($h)!=='ok') exit(12);
echo "sender ran\n";
PHP
php -S 127.0.0.1:38183 -t sink sink/index.php >listen.log 2>&1 & pid=$!
trap 'kill "$pid" 2>/dev/null || true' EXIT
sleep 1;kill -0 "$pid"
php sender.php
printf '/functional\n/matomo.php\n/iawp/search\n/billing\n' > expected
cmp events expected
: > events
php -d "auto_prepend_file=$guard" sender.php
printf '/functional\n/billing\n' > expected
cmp events expected
printf '<?php echo "once";' > plain.php
test "$(php -d "auto_prepend_file=$guard" plain.php)" = once
echo 'Direct, parallel, handle reuse, no bootstrap, unchanged plain script OK'
