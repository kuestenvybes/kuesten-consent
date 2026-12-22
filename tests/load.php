<?php
// Synthetic documents only. No outbound traffic.
defined('WP_CLI') && WP_CLI || exit;
foreach ([100, 1000, 5000] as $n) {
    $html = '';
    for ($i=0;$i<$n;$i++) {
        $html .= '<img src="/product-'.$i.'.jpg"><img src="https://www.google-analytics.com/pixel/'.$i.'">';
    }
    $times=[];
    for ($j=0;$j<3;$j++){
        $start=hrtime(true);
        [$page]=Kueste\Consent\filter_html($html);
        $times[]=round((hrtime(true)-$start)/1000000,1);
        if (substr_count($page,'/product-')!==$n || str_contains($page,'google-analytics.com')) throw new RuntimeException('Unexpected filter result');
    }
    sort($times);
    echo (2*$n).' images: '.$times[1].' ms median, '.round(memory_get_peak_usage(true)/1048576).' MiB process peak'.PHP_EOL;
}
