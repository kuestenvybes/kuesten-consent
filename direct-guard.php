<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

// A fully qualified \curl_exec cannot be replaced by a PHP namespace function.
// Only suppress isolated measurement callbacks, never a shared transport.
function direct_sender(string $code): ?string {
    if (!class_exists(\PhpToken::class) || strlen($code)>32768) return null;
    $tokens = array_values(array_filter(\PhpToken::tokenize("<?php\n".$code),static fn($t)=>!$t->isIgnorable()));
    $id = null;
    $transfers = $functions = 0;
    $safe = ['curl_init','curl_exec','curl_setopt','curl_setopt_array','curl_close','curl_getinfo',
        'curl_multi_init','curl_multi_add_handle','curl_multi_exec','curl_multi_select','curl_multi_remove_handle',
        'curl_multi_close','json_encode','wp_json_encode','http_build_query','time','microtime','array'];
    foreach ($tokens as $i=>$t) {
        if ($t->id===T_FUNCTION) ++$functions;
        if ($t->id===T_VARIABLE && $t->text==='$GLOBALS') return null;
        if ($t->id===T_STATIC && ($tokens[$i+1]->id ?? 0)!==T_FUNCTION) return null;
        if ($t->id===T_VARIABLE && str_starts_with($t->text,'$_') && ($tokens[$i+1]->text ?? '')==='=') return null;
        if (in_array($t->id,[T_NEW,T_INCLUDE,T_REQUIRE,T_INCLUDE_ONCE,T_REQUIRE_ONCE,T_ECHO,T_PRINT,T_EVAL,T_GLOBAL,T_EXIT,T_GOTO,T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON],true)) return null;
        if (($tokens[$i+1]->text ?? '')!=='(') continue;
        if ($t->id===T_VARIABLE || $t->id===T_NAME_QUALIFIED || $t->id===T_NAME_RELATIVE) return null;
        if (!in_array($t->id,[T_STRING,T_NAME_FULLY_QUALIFIED],true) || ($tokens[$i-1]->id ?? 0)===T_FUNCTION) continue;
        $name = strtolower(ltrim($t->text,'\\'));
        if (!in_array($name,$safe,true)) return null;
        if ($name==='curl_exec' || $name==='curl_multi_exec') ++$transfers;
        if ($name!=='curl_init') continue;
        $arg=$tokens[$i+2] ?? null;
        if ($id || !$arg || $arg->id!==T_CONSTANT_ENCAPSED_STRING || ($tokens[$i+3]->text ?? '')!==')') return null;
        $id=guard_measurement(substr($arg->text,1,-1));
        if (!$id) return null;
    }
    if (preg_match('/\b(?:CURLOPT_URL|CURLOPT_FOLLOWLOCATION|curl_reset|curl_copy_handle)\b/i',$code)) return null;
    return $functions===1 && $transfers===1 ? $id : null;
}

function callback_service($callback, array $files): ?string {
    if (!$files) return null;
    try {
        if ($callback instanceof \Closure || (is_string($callback) && function_exists($callback))) {
            $r=new \ReflectionFunction($callback);
        } elseif (is_array($callback) && count($callback)===2 &&
            (is_object($callback[0]) || (is_string($callback[0]) && class_exists($callback[0],false))) && is_string($callback[1])) {
            $r=new \ReflectionMethod($callback[0],$callback[1]);
        } else return null;
    } catch (\ReflectionException $e) { return null; }
    $path=$r->getFileName();
    if (!$path || !isset($files[$path]) || !is_readable($path) || $r->getEndLine()-$r->getStartLine()>160) return null;
    static $cache=[];
    $key=$path.':'.$r->getStartLine().':'.$r->getEndLine().':'.$files[$path];
    if (array_key_exists($key,$cache)) return $cache[$key];
    $code=file_get_contents($path,false,null,0,1048577);
    if (!is_string($code) || hash('sha256',$code)!==$files[$path]) return $cache[$key]=null;
    $lines=array_slice(explode("\n",$code),$r->getStartLine()-1,$r->getEndLine()-$r->getStartLine()+1);
    return $cache[$key]=direct_sender(implode("\n",$lines));
}

function restrict_senders(string $hook, array $files): void {
    foreach ($GLOBALS['wp_filter'][$hook]->callbacks ?? [] as $priority=>$callbacks) {
        foreach ($callbacks as $item) {
            $id=callback_service($item['function'],$files);
            if (!$id || !isset(services()[$id])) continue;
            record_findings([$id=>true],[],[],[],'curl');
            if ((!allowed($id) || (wp_doing_ajax() && ($_POST['action'] ?? '')==='kvc_record')) &&
                remove_action($hook,$item['function'],$priority)) record_blocks(['curl|'.$id]);
        }
    }
}

add_action('plugins_loaded',static function () {
    $prefs=guard_preferences();
    if (is_multisite() || !$prefs['enabled'] || background_mode()==='off' ||
        (defined('KVC_DISABLE_PROBES') && KVC_DISABLE_PROBES)) return;
    $sources=get_option('kvc_sources',[]);
    $files=[];
    foreach (gate_candidates() as $plugin) {
        if (shop_component($plugin) || isset($prefs['overrides'][$plugin])) continue;
        $source=$sources['Plugin · '.$plugin] ?? [];
        if (!empty($source['skipped'])) continue;
        foreach ($source['sender_files'] ?? [] as $relative=>$digest) {
            if (validate_file($relative)!==0) continue;
            $file=WP_PLUGIN_DIR.'/'.dirname($plugin).'/'.$relative;
            $path=realpath($file);
            if ($path && str_starts_with($path,WP_PLUGIN_DIR.'/')) $files[$path]=$digest;
        }
    }
    if (!$files) return;
    foreach (['init','wp_loaded','wp','template_redirect','wp_head','wp_footer','shutdown'] as $hook) {
        add_action($hook,static function () use ($hook,$files) { restrict_senders($hook,$files); },PHP_INT_MIN,0);
    }
}, PHP_INT_MIN);

function render_direct_guard(): void {
    $last=get_option('kvc_click_check',[]);
    $status=(int)($last['status'] ?? 0);
    $active=array_keys($GLOBALS['kvc_installed_names'] ?? []);
    ?>
    <h3>Klickmessung und direkte cURL-Aufrufe</h3>
    <p>Independent Analytics · WordPress prüft die Freigabe am Klickendpunkt. Der Pro-Handler muss zum geprüften Dateistand passen.</p>
    <p>Direkte PHP-Datei · <?php echo esc_html($last ? wp_date('d.m. H:i',$last['time']).' · '.($status ? 'HTTP '.$status : 'Nicht erreichbar') : 'Prüfung ausstehend'); ?>
    <?php if (!in_array($status,[403,404],true)) echo ' · Zugriff im Webserver prüfen'; ?></p>
    <p>Für direkte Messziele registrierte Namespaces · <?php echo esc_html(implode(', ',array_intersect($active,array_keys(automatic_names()))) ?: 'Keine'); ?></p>
    <?php render_transports(); render_entry_guard(); render_global_coverage(); render_standalone(); ?>
    <p>Die Zahl der Fundstellen ist kein Sperrnachweis. Die zusätzliche Prüfung greift bei passender Datei und rechtzeitigem Laden über Composer oder ein festes Profil. Andere globale Aufrufe benötigen Startschutz, einen erkannten Messcallback oder eine Integration an der Quelle.</p>
    <?php
}

function render_standalone(): void {
    $file=__DIR__.'/standalone.php';
    $ini=WP_CONTENT_DIR.'/kvc-scripts/.user.ini';
    $configured=is_file($ini) && !is_link($ini) && is_readable($ini) &&
        trim((string)file_get_contents($ini,false,null,0,4096))==='auto_prepend_file="'.$file.'"';
    echo '<h4>Eigenständige PHP-Skripte</h4>';
    echo '<p>'.esc_html($configured ? 'Startregel im Beispielordner vorhanden. Wirksamkeit im Zielprozess prüfen.' :
        'Keine passende Startregel im Beispielordner wp-content/kvc-scripts erkannt. Andere Verzeichnisse und CLI-Aufrufe sind hier nicht einsehbar.').'</p>';
    echo '<details><summary>Startregel für einen eigenen Skriptordner oder Cronjob</summary>';
    echo '<p>Für eigene vertrauenswürdige PHP-Dateien bis 1 MiB. Die Regel nur im eigenen Skriptordner in .user.ini setzen. Vorhandene Startregeln beibehalten und Konflikte zuerst klären. Niemals für die gesamte Website oder den Upload-Ordner setzen.</p>';
    echo '<code>'.esc_html('auto_prepend_file="'.$file.'"').'</code>';
    echo '<p>Für einen CLI-Aufruf den Programmpfad anpassen.</p>';
    echo '<code>'.esc_html('php -d '.("'auto_prepend_file=".str_replace("'","'\\''",$file)."'").' /pfad/zum/skript.php').'</code>';
    echo '<p>Ohne geladenes WordPress bleiben bekannte Messziele gesperrt. Die Startregel arbeitet unabhängig von der Plugin-Aktivierung. Vor Löschen oder Verschieben zuerst die Regel entfernen und die PHP-Cachefrist abwarten.</p></details>';
}
