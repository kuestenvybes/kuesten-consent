<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

// Only the current include_once in the main WordPress plugin loop is eligible.
// WordPress remains the caller, preserving global scope, order and include identity.
final class EntryReader extends \php_user_filter {
    private const PREFIX='php://filter/read=kvc.entry.116/resource=';
    private static array $next=[];
    public static array $status=[];
    private static array $owners=[];
    private string $digest;
    private string $path;
    private string $file;
    private string $body='';

    public static function arm(string $file,string $path,string $digest): void {
        if (self::$next || ($GLOBALS['plugin'] ?? null)!==$path) return;
        self::$owners[$path]=[$file,0];
        self::$next=[$file,$path,$digest,true];
        $GLOBALS['plugin']=self::PREFIX.$path;
    }

    public function onCreate(): bool {
        if (!self::$next) return false;
        [$this->file,$this->path,$this->digest,$main]=self::$next;
        self::$next=[];
        if (!$main) return true;
        $path=$this->path;
        $uri=self::PREFIX.$path;
        if (($GLOBALS['plugin'] ?? null)!==$uri || ($GLOBALS['_wp_plugin_file'] ?? null)!==$uri) return false;
        // Restore WordPress bookkeeping before the first plugin statement.
        $GLOBALS['plugin']=$GLOBALS['_wp_plugin_file']=$path;
        return true;
    }

    // Keep require/include in the original scope. Only route local PHP files
    // under the same plugin root, with names already selected by the scan.
    public static function child(string $path,string $parent): string {
        if (self::$next || !isset(self::$owners[$parent]) || !str_starts_with($path,WP_PLUGIN_DIR.'/')) return $path;
        [$owner,$depth]=self::$owners[$parent];
        if ($depth>=3 || !str_contains($owner,'/')) return $path;
        $real=realpath($path);
        $root=WP_PLUGIN_DIR.'/'.dirname($owner).'/';
        if (!$real || !str_starts_with($real,$root) || !is_readable($real) || !is_file($real) ||
            !str_ends_with($real,'.php') || filesize($real)>1048576 || in_array($real,get_included_files(),true)) return $path;
        $relative=substr($real,strlen($root));
        $files=entry_targets($owner);
        if (!isset($files[$relative]) && !entry_bridge(basename($relative))) return $path;
        $source=file_get_contents($real,false,null,0,1048577);
        if (!is_string($source)) return $path;
        $digest=hash('sha256',$source);
        $file=dirname($owner).'/'.$relative;
        if (isset($files[$relative]) && $digest!==$files[$relative]) {
            self::$status[$file]='Datei geändert – Analyse wiederholen';
            return $path;
        }
        if (entry_body($source,$owner,$digest)===null) return $path;
        self::$owners[$real]=[$owner,$depth+1];
        self::$next=[$file,$real,$digest,false];
        return self::PREFIX.$real;
    }

    public function filter($in,$out,&$consumed,bool $closing): int {
        while ($bucket=stream_bucket_make_writeable($in)) {
            $consumed+=$bucket->datalen;
            $this->body.=$bucket->data;
        }
        if (!$closing) return PSFS_FEED_ME;
        $checked=false;
        $body=entry_body($this->body,self::$owners[$this->path][0],$this->digest,$checked);
        self::$status[$this->file]=$checked ? 'Mit Prüfung geladen' :
            ($body!==null ? 'Nur Ladeweg erfasst' : 'Unverändert geladen – Datei oder Namensauflösung prüfen');
        stream_bucket_append($out,stream_bucket_new($this->stream,$body ?? $this->body));
        return PSFS_PASS_ON;
    }
}

function register_entry_guard(): void {
    if (did_action('plugins_loaded') || is_multisite() || !function_exists('curl_exec') ||
        !class_exists(\PhpToken::class) || empty(guard_preferences()['enabled']) ||
        background_mode()==='off' || (defined('KVC_DISABLE_PROBES') && KVC_DISABLE_PROBES) ||
        !transport_filter_ready() || !stream_filter_register('kvc.entry.116',EntryReader::class)) return;
    add_filter('extra_plugin_headers',__NAMESPACE__.'\\inspect_entry',PHP_INT_MAX);
    add_action('plugins_loaded',static function () {
        remove_filter('extra_plugin_headers',__NAMESPACE__.'\\inspect_entry',PHP_INT_MAX);
    },PHP_INT_MIN);
}

function inspect_entry($headers) {
    $path=$GLOBALS['plugin'] ?? null;
    if (!is_string($path) || !str_starts_with($path,WP_PLUGIN_DIR.'/') ||
        !did_action('muplugins_loaded') || did_action('plugins_loaded') || wp_installing() || wp_is_recovery_mode()) return $headers;
    // Do not touch plugin lists, scans, activation, updates or calls from other code.
    $stack=debug_backtrace(0,6);
    $caller=$stack[4] ?? [];
    if (($caller['function'] ?? '')!=='get_plugin_data' || ($caller['file'] ?? '')!==ABSPATH.'wp-settings.php' ||
        ($caller['args'] ?? [])!==[$path,false,false] || ($stack[3]['function'] ?? '')!=='get_file_data') return $headers;
    $file=substr($path,strlen(WP_PLUGIN_DIR)+1);
    if (validate_file($file) || !str_ends_with($file,'.php') || realpath($path)!==$path ||
        !is_readable($path) || !transport_enabled($file) || in_array($path,get_included_files(),true)) return $headers;
    if (filesize($path)>1048576) {
        EntryReader::$status[$file]='Übersprungen – größer als 1 MiB';
        return $headers;
    }
    $source=file_get_contents($path,false,null,0,1048577);
    if (!is_string($source) || (!entry_targets($file) && !preg_match('/\bcurl_(?:exec|multi_add_handle)\b/i',$source))) return $headers;
    $digest=hash('sha256',$source);
    EntryReader::$status[$file]='Nicht erfasst – Aufruf oder Ladeweg prüfen';
    if (entry_body($source,$file,$digest)!==null) EntryReader::arm($file,$path,$digest);
    return $headers;
}

function render_entry_guard(): void {
    echo '<h4>Freistehende cURL-Aufrufe in Plugin-Dateien</h4>';
    foreach (EntryReader::$status as $file=>$state) echo '<p>'.esc_html($file.' · '.$state).'</p>';
    if (!EntryReader::$status) echo '<p>In dieser Anfrage wurde keine passende Hauptdatei erfasst.</p>';
    echo '<p>Nur später geladene reguläre Hauptdateien im WordPress-Start. Bekannte lokale Hilfsdateien können über feste Ladewege folgen. Dynamische Pfade und unabhängige Skripte benötigen eine eigene Prüfung.</p>';
}

function entry_targets(string $owner): array {
    static $sources;
    $sources ??= get_option('kvc_sources',[]);
    $files=$sources['Plugin · '.$owner]['sender_files'] ?? [];
    return array_filter($files,static fn($file)=>!preg_match('~(?:^|/)(?:vendor|vendor_prefixed|node_modules)/~i',$file),ARRAY_FILTER_USE_KEY);
}

function entry_bridge(string $name): bool {
    return in_array($name,['plugin.php','bootstrap.php','loader.php','init.php'],true);
}

function entry_body(string $source,string $owner,string $digest,?bool &$checked=null): ?string {
    if (strlen($source)>1048576 || !hash_equals($digest,hash('sha256',$source))) return null;
    $direct=global_transport_body('@entry',$source,$digest);
    $checked=$direct!==null;
    $files=entry_targets($owner);
    if (!$files || !str_contains($owner,'/') || !preg_match('/\b(?:include|require)(?:_once)?\b/i',$source)) return $direct;
    $names=array_map('basename',array_keys($files));
    $body=$direct ?? $source;
    $tokens=array_values(array_filter(\PhpToken::tokenize($body),static fn($t)=>!$t->isIgnorable()));
    $edits=[];
    foreach ($tokens as $i=>$t) {
        if (!in_array($t->id,[T_REQUIRE,T_REQUIRE_ONCE,T_INCLUDE,T_INCLUDE_ONCE],true)) continue;
        $first=$tokens[$i+1] ?? null;
        $last=$tokens[$i+3] ?? null;
        if (!$first || !$last || ($first->id!==T_DIR && !($first->id===T_STRING &&
            preg_match('/^[A-Z][A-Z0-9_]*_(?:PATH|DIR)$/D',$first->text)))) continue;
        if ($tokens[$i+2]->text!=='.' || $last->id!==T_CONSTANT_ENCAPSED_STRING ||
            ($tokens[$i+4]->text ?? '')!==';') continue;
        $part=substr($last->text,1,-1);
        if (!preg_match('~^/?(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.php$~D',$part)) continue;
        if (!in_array(basename($part),$names,true) && !entry_bridge(basename($part))) continue;
        $edits[]=[$first->pos,$last->pos+strlen($last->text)-$first->pos];
    }
    foreach (array_reverse($edits) as [$pos,$len]) {
        $expr=substr($body,$pos,$len);
        $body=substr_replace($body,' \Kueste\Consent\EntryReader::child('.$expr.',__FILE__)',$pos,$len);
    }
    return $edits ? $body : $direct;
}
