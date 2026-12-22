<?php
/**
 * PHP auto_prepend_file for dedicated HTTP and CLI entry points.
 * Never use a query parameter or an HTTP header to choose the program.
 */
namespace Kueste\Consent;

if (ini_get('auto_prepend_file')!==__FILE__) return;

final class StandaloneReader extends \php_user_filter {
    private static ?string $digest=null;
    private static string $program='';
    private string $body='';
    private string $expected;

    public static function stop(): never {
        if (PHP_SAPI==='cli') fwrite(STDERR,"Küsten Consent: Skriptprüfung nicht möglich.\n");
        else http_response_code(503);
        exit(1);
    }

    public static function prepare(): bool {
        $script=$_SERVER['SCRIPT_FILENAME'] ?? '';
        if (!is_string($script) || $script==='' || str_contains($script,'://')) self::stop();
        $path=realpath($script);
        if (!$path || $path===__FILE__ || !is_file($path) || !is_readable($path) ||
            !str_ends_with(strtolower($path),'.php') || filesize($path)>1048576) self::stop();
        if (PHP_SAPI==='cli') {
            if (realpath($_SERVER['argv'][0] ?? '')!==$path) self::stop();
        } else {
            // Only a server-selected, regular script below the document root.
            $root=realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
            if (!$root || !str_starts_with($path,$root.DIRECTORY_SEPARATOR) ||
                $script!==$path || !empty($_SERVER['PATH_INFO'])) self::stop();
        }
        $source=file_get_contents($path,false,null,0,1048577);
        if (!is_string($source) || strlen($source)>1048576) self::stop();
        if (!preg_match('/\bcurl_(?:exec|multi_add_handle)\b/i',$source)) return false;
        if (!function_exists('curl_exec') || !function_exists('stream_filter_register') ||
            !stream_filter_register('kvc.standalone.117',self::class)) self::stop();
        self::$digest=hash('sha256',$source);
        self::$program='php://filter/read=kvc.standalone.117/resource='.$path;
        return true;
    }

    public static function program(): string {
        return self::$program;
    }

    public function onCreate(): bool {
        if (self::$digest===null) return false;
        $this->expected=self::$digest;
        self::$digest=null;
        return true;
    }

    public function filter($in,$out,&$consumed,bool $closing): int {
        while ($bucket=stream_bucket_make_writeable($in)) {
            $consumed+=$bucket->datalen;
            $this->body.=$bucket->data;
            if (strlen($this->body)>1048576) self::stop();
        }
        if (!$closing) return PSFS_FEED_ME;
        $body=global_transport_body('@entry',$this->body,$this->expected);
        if ($body===null) self::stop();
        stream_bucket_append($out,stream_bucket_new($this->stream,$body));
        return PSFS_PASS_ON;
    }
}

if (StandaloneReader::prepare()) {
    define('KVC_PREPEND',true);
    require_once __DIR__.'/measurement-rules.php';
    require_once __DIR__.'/global-guard.php';
    // The main file runs once in global scope, with its own __FILE__ and __DIR__.
    require StandaloneReader::program();
    exit;
}
