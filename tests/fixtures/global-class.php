<?php
namespace KvcExample;
use function curl_exec as send;
final class Transport {
    public static function direct($h) { return \curl_exec(handle:$h); }
    public static function alias($h) { return send($h); }
    public static function parallel($multi,$h,$late) {
        $code=\curl_multi_add_handle($multi,$h);
        if ($code!==CURLM_OK) return $code;
        curl_setopt($h,CURLOPT_URL,$late);
        do {
            $code=\curl_multi_exec($multi,$running);
            if ($running) curl_multi_select($multi,0.2);
        } while ($running && $code===CURLM_OK);
        \curl_multi_remove_handle($multi,$h);
        return $code;
    }
}
