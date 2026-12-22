<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// Only reviewed, immutable class bodies qualify. No URL, option, request field or
// scanned PHP string can supply a replacement or extend this list.
function transport_profiles(): array {
    return [
        'WPForms\Vendor\Unirest\HttpClient'=>[
            'WPForms · Unirest','wpforms-lite/wpforms.php','vendor_prefixed/apimatic/unirest-php/src/HttpClient.php',
            '297d6efda1394fada8e903f1eb9ae0bacf1b662e010819430b34cd8d6c5068b8',
            ['$response = \curl_exec($this->handle);'],'$this->handle',
            'throw $request->toApiException("KVC: consent required");',
        ],
        'WPForms\Vendor\Stripe\HttpClient\CurlClient'=>[
            'WPForms · Stripe','wpforms-lite/wpforms.php','vendor_prefixed/stripe/stripe-php/lib/HttpClient/CurlClient.php',
            'd54c23dddf6c613608c57361471c0ec0f65594297c8c96d299f516e0c572d078',
            ['$result = \curl_exec($this->curlHandle);','$rbody = \curl_exec($this->curlHandle);'],'$this->curlHandle',
            'throw new Exception\ApiConnectionException("KVC: consent required");',
        ],
        'ConsumerStrategies_CurlConsumer'=>[
            'MailPoet · Mixpanel','mailpoet/mailpoet.php','vendor/mixpanel/mixpanel-php/lib/ConsumerStrategies/CurlConsumer.php',
            '65ee55eb8da07b966374e6a5382d738d5970d37cdba5f3ae7ca65f36ea12727b',
            ['if ($this->_fork) {'],'$url','return false;',
        ],
        'Minify_JS_ClosureCompiler'=>[
            'WP-Optimize · Closure Compiler','wp-optimize/wp-optimize.php','vendor/mrclay/minify/lib/Minify/JS/ClosureCompiler.php',
            'cae38318b55cd0e201b8ebde850af79e29a5caa0dccb5b0b79e0900fc2ae31cc',
            ['$postBody = $this->buildPostBody($js);'],'$this->serviceUrl','return $js;',
        ],
    ];
}

function transport_denied($target): bool {
    if ($target instanceof \CurlHandle) $target = curl_getinfo($target,CURLINFO_EFFECTIVE_URL);
    if (!is_string($target) || $target==='') return false;
    $id=guard_measurement($target);
    if (!$id || !isset(services()[$id])) return false;
    if (did_action('init') && !local_receiver($target)) record_findings([$id=>true],[],[],[],'curl');
    if (!(wp_doing_ajax() && ($_POST['action'] ?? '')==='kvc_record')) {
        // During plugin startup read the receipt without populating the later choices cache.
        if (did_action('plugins_loaded') ? allowed($id) : permitted_for($id,receipt_choices(current_receipt()))) return false;
    }
    record_blocks(['curl|'.$id]);
    return true;
}

function checked_transport_body(string $class, string $body): ?string {
    $profile=transport_profiles()[$class] ?? null;
    if (!$profile || hash('sha256',$body)!==$profile[3]) return null;
    $check='if (\function_exists("Kueste\\\\Consent\\\\transport_denied") && \Kueste\Consent\transport_denied('.$profile[5].')) { '.$profile[6].' } ';
    foreach ($profile[4] as $statement) {
        if (substr_count($body,$statement)!==1) return null;
        $body=str_replace($statement,$check.$statement,$body);
    }
    return $body;
}

// A read-only, one-use filter keeps the original path, __FILE__ and require_once
// identity. The original source on disk is never opened for writing.
final class TransportReader extends \php_user_filter {
    private static string $pending='';
    private string $className='';
    private string $body='';
    private static string $digest='';
    private string $expected='';
    public static array $loaded=[];

    public function onCreate(): bool {
        if (self::$pending==='') return false;
        $this->className=self::$pending;
        $this->expected=self::$digest;
        self::$pending='';
        return true;
    }

    public function filter($in,$out,&$consumed,bool $closing): int {
        while ($bucket=stream_bucket_make_writeable($in)) {
            $consumed+=$bucket->datalen;
            $this->body.=$bucket->data;
        }
        if (!$closing) return PSFS_FEED_ME;
        $body=$this->expected===''
            ? checked_transport_body($this->className,$this->body)
            : global_transport_body($this->className,$this->body,$this->expected);
        if ($body!==null) self::$loaded[$this->className]=true;
        stream_bucket_append($out,stream_bucket_new($this->stream,$body ?? $this->body));
        return PSFS_PASS_ON;
    }

    public static function load(string $class): void {
        $profile=transport_profiles()[$class] ?? null;
        if (!$profile || class_exists($class,false) || !transport_enabled($profile[1])) return;
        $path=transport_file($profile);
        if (!$path || !transport_filter_ready()) return;
        self::read($class,$path,'');
    }

    public static function scanned(array $rows,string $file): void {
        $match=global_match($rows,$file);
        if (!$match || !transport_filter_ready() || class_exists($match[0],false)) return;
        self::read(...$match);
    }

    private static function read(string $class,string $path,string $digest): void {
        self::$digest=$digest;
        self::$pending=$class;
        try {
            require_once 'php://filter/read=kvc.transport.114/resource='.$path;
        } finally {
            self::$pending='';
            self::$digest='';
        }
    }
}

function transport_file(array $profile): ?string {
    $root=realpath(WP_PLUGIN_DIR.'/'.dirname($profile[1]));
    if (!$root) return null;
    $file=realpath($root.'/'.$profile[2]);
    if (!$file || !str_starts_with($file,$root.DIRECTORY_SEPARATOR) || !is_readable($file) ||
        filesize($file)>131072 || hash_file('sha256',$file)!==$profile[3]) return null;
    return $file;
}

function transport_enabled(string $file): bool {
    $prefs=guard_preferences();
    return !is_multisite() && !empty($prefs['enabled']) && !isset($prefs['overrides'][$file]) &&
        background_mode()!=='off' && !(defined('KVC_DISABLE_PROBES') && KVC_DISABLE_PROBES) &&
        in_array($file,(array)get_option('active_plugins',[]),true);
}

function transport_filter_ready(): bool {
    static $ready;
    return $ready ??= function_exists('stream_filter_register') && function_exists('stream_bucket_new') &&
        function_exists('stream_bucket_make_writeable') && function_exists('stream_bucket_append') &&
        in_array('php',stream_get_wrappers(),true) && stream_filter_register('kvc.transport.114',TransportReader::class);
}

function register_transports(): void {
    if (!function_exists('curl_exec') || !guard_preferences()['enabled'] || is_multisite()) return;
    // Mixpanel uses require_once instead of Composer. Load only its verified
    // consumer, not a worker or a tracker, before MailPoet includes the file.
    $class='ConsumerStrategies_CurlConsumer';
    if (!class_exists('Base_MixpanelBase',false) && !class_exists('ConsumerStrategies_AbstractConsumer',false))
        TransportReader::load($class);
    if (did_action('plugins_loaded')) register_transport_loader();
    else add_action('plugins_loaded',__NAMESPACE__.'\\register_transport_loader',PHP_INT_MIN);
    // Some plugins prepend their own Composer loader during initialization.
    foreach (['plugins_loaded','init','wp_loaded'] as $hook)
        add_action($hook,__NAMESPACE__.'\\register_transport_loader',PHP_INT_MAX,0);
}

function register_transport_loader(): void {
    static $guard;
    if ($guard) {
        if ((spl_autoload_functions()[0] ?? null)===$guard) return;
        spl_autoload_unregister($guard);
        spl_autoload_register($guard,true,true);
        return;
    }
    $candidates=global_candidates();
    $guard=static function ($class) use ($candidates) {
        $rows=$candidates[strtolower($class)] ?? [];
        if ($class==='ConsumerStrategies_CurlConsumer' || (!$rows && !isset(transport_profiles()[$class]))) return;
        // Do not substitute another plugin's copy of a shared dependency.
        foreach (spl_autoload_functions() as $loader) {
            if (!is_array($loader) || !is_object($loader[0]) || $loader[1]!=='loadClass' ||
                !str_ends_with(get_class($loader[0]),'Composer\Autoload\ClassLoader')) continue;
            $file=$loader[0]->findFile($class);
            if (!$file) continue;
            if ($rows) TransportReader::scanned($rows,$file);
            elseif (realpath($file)===transport_file(transport_profiles()[$class])) TransportReader::load($class);
            return;
        }
    };
    spl_autoload_register($guard,true,true);
}

function render_transports(): void {
    echo '<h4>Dynamische globale Messziele</h4>';
    foreach (transport_profiles() as $class=>$profile) {
        if (!in_array($profile[1],(array)get_option('active_plugins',[]),true)) continue;
        if (!transport_enabled($profile[1])) $state='Automatik aus oder Ausnahme';
        elseif (!transport_file($profile)) $state='Dateistand unbekannt – prüfen';
        elseif (!function_exists('curl_exec')) $state='cURL nicht verfügbar';
        elseif (!transport_filter_ready()) $state='PHP-Lesefilter nicht verfügbar';
        elseif (class_exists($class,false)) $state=isset(TransportReader::$loaded[$class]) ? 'Mit Prüfung geladen' : 'Ohne Prüfung geladen';
        else $state='Datei geprüft, Klasse in dieser Anfrage noch nicht geladen';
        echo '<p>'.esc_html($profile[0].' · '.$state).'</p>';
    }
}


// WordPress sorts plugins on activation. Keep all other plugins in their
// existing relative order. Never persist a request-specific gate selection.
function transport_load_order($plugins) {
    $owner=plugin_basename(__DIR__.'/kuesten-consent.php');
    if (!is_array($plugins) || is_multisite() || !in_array($owner,$plugins,true) ||
        reset($plugins)===$owner || !in_array('mailpoet/mailpoet.php',$plugins,true)) return $plugins;
    $prefs=guard_preferences();
    if (empty($prefs['enabled']) || isset($prefs['overrides']['mailpoet/mailpoet.php']) ||
        background_mode()==='off' || (defined('KVC_DISABLE_PROBES') && KVC_DISABLE_PROBES) ||
        !transport_file(transport_profiles()['ConsumerStrategies_CurlConsumer']) ||
        !function_exists('curl_exec') || !transport_filter_ready()) return $plugins;
    return array_merge([$owner],array_values(array_diff($plugins,[$owner])));
}
add_filter('pre_update_option_active_plugins',__NAMESPACE__.'\\transport_load_order',90);

function prioritize_transport_guard(): void {
    global $wpdb;
    $active=get_option('active_plugins');
    $ordered=transport_load_order($active);
    if ($active===$ordered) return;
    $raw=$wpdb->get_var("SELECT option_value FROM $wpdb->options WHERE option_name='active_plugins'");
    if (maybe_unserialize($raw)===$active) update_option('active_plugins',$ordered);
}
