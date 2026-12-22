<?php
namespace Kueste\Consent;
defined('ABSPATH') || defined('KVC_PREPEND') || exit;

// Only replace function names. Never compile URLs, arguments or option values.
// Restrict inference to one named class in a single unbracketed namespace.
function global_transport_plan(string $source,bool $entry=false): array {
    if (!class_exists(\PhpToken::class) || strlen($source)>1048576 ||
        !preg_match('/\bcurl_(?:exec|multi_add_handle)\b/i',$source)) return [];
    $tokens=array_values(array_filter(\PhpToken::tokenize($source),static fn($t)=>!$t->isIgnorable()));
    $ns=$class='';
    $calls=$imports=[];
    $supported=['curl_exec','curl_multi_add_handle','curl_multi_remove_handle','curl_multi_exec'];
    foreach ($tokens as $i=>$t) {
        $prev=$tokens[$i-1]->id ?? 0;
        $next=$tokens[$i+1]->text ?? '';
        if ($t->id===T_NAMESPACE) {
            if ($ns!=='' || ($tokens[$i+2]->text ?? '')!==';') return [];
            $ns=$next.'\\';
        }
        if ($entry && $t->id===T_HALT_COMPILER) return [];
        if (!$entry && $t->id===T_CLASS && $prev!==T_DOUBLE_COLON) {
            if ($class!=='' || ($tokens[$i+1]->id ?? 0)!==T_STRING) return [];
            $class=$ns.$next;
        }
        if ($t->id===T_FUNCTION && $prev===T_USE) {
            if ($class!=='' || !in_array($tokens[$i+2]->text ?? '',[';','as'],true)) return [];
            $original=strtolower(ltrim($next,'\\'));
            $alias=($tokens[$i+2]->text==='as') ? strtolower($tokens[$i+3]->text ?? '') : $original;
            $imports[$alias]=$original;
        }
        if ($t->id===T_FUNCTION && in_array($prev,[ord('{'),ord(',')],true) &&
            ($tokens[$i+1]->id ?? 0)===T_STRING && $class==='' &&
            (!$entry || ($tokens[$i+2]->text ?? '')!=='(')) return [];
        if ($entry && $t->id===T_FUNCTION && in_array(strtolower($next),$supported,true)) return [];
        if ($next!=='(' || !in_array($t->id,[T_NAME_FULLY_QUALIFIED,T_STRING],true) ||
            in_array($prev,[T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON,T_FUNCTION,T_NEW,T_ATTRIBUTE,
                T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG],true)) continue;
        $name=strtolower(ltrim($t->text,'\\'));
        $bare=$t->id===T_STRING && !isset($imports[$name]) && $ns!=='';
        if ($t->id===T_STRING) $name=$imports[$name] ?? $name;
        if (!in_array($name,$supported,true)) continue;
        if (!$class && !$entry) return [];
        $calls[]=[$t->pos,strlen($t->text),$name,$bare ? $ns.$name : ''];
    }
    if ($entry) $class="@entry";
    if (!$class || !array_intersect(['curl_exec','curl_multi_add_handle'],array_column($calls,2))) return [];
    return [$class,$calls];
}

function global_transport_body(string $class,string $source,string $digest): ?string {
    if (!hash_equals($digest,hash('sha256',$source))) return null;
    $plan=global_transport_plan($source,$class==='@entry');
    if (!$plan || $plan[0]!==$class) return null;
    foreach (array_reverse($plan[1]) as [$pos,$length,$name,$local]) {
        if ($local && function_exists($local)) return null;
        $source=substr_replace($source,'\\Kueste\\Consent\\guarded_'.$name,$pos,$length);
        $changed=true;
    }
    return isset($changed) ? $source : null;
}

function guarded_handle_denied(\CurlHandle $handle): bool {
    if (function_exists(__NAMESPACE__.'\\transport_denied')) return transport_denied($handle);
    // Standalone execution without a WordPress receipt. Do not trust a cookie alone.
    $url=curl_getinfo($handle,CURLINFO_EFFECTIVE_URL);
    if (!is_string($url) || $url==='') return true;
    $parts=parse_url($url);
    $host=strtolower(rtrim($parts['host'] ?? '','.'));
    $path=$parts['path'] ?? '/';
    return additional_measurement($host,$path)!==null ||
        primary_measurement($host,$path,$parts['query'] ?? '')!==null ||
        (bool)preg_match('~/(?:iawp/search|independent-analytics/iawp-click-endpoint\.php)/?$~i',$path);
}

function guarded_curl_exec(\CurlHandle $handle): string|bool {
    return guarded_handle_denied($handle) ? false : \curl_exec($handle);
}

function global_queues(): \WeakMap {
    static $queues;
    return $queues ??= new \WeakMap();
}

function guarded_curl_multi_add_handle(\CurlMultiHandle $multi_handle,\CurlHandle $handle): int {
    if (guarded_handle_denied($handle)) return CURLM_BAD_EASY_HANDLE;
    $result=\curl_multi_add_handle($multi_handle,$handle);
    if ($result===CURLM_OK) {
        $queues=global_queues();
        $queues[$multi_handle] ??= new \WeakMap();
        $queues[$multi_handle][$handle]=true;
    }
    return $result;
}

function guarded_curl_multi_remove_handle(\CurlMultiHandle $multi_handle,\CurlHandle $handle): int {
    $queues=global_queues();
    $result=\curl_multi_remove_handle($multi_handle,$handle);
    if ($result===CURLM_OK && isset($queues[$multi_handle])) unset($queues[$multi_handle][$handle]);
    return $result;
}

function guarded_curl_multi_exec(\CurlMultiHandle $multi_handle, &$still_running): int {
    $queues=global_queues();
    $blocked=[];
    foreach ($queues[$multi_handle] ?? [] as $handle=>$_) {
        if (guarded_handle_denied($handle)) $blocked[]=$handle;
    }
    foreach ($blocked as $handle) {
        if (guarded_curl_multi_remove_handle($multi_handle,$handle)!==CURLM_OK) {
            $still_running=0;
            return CURLM_BAD_EASY_HANDLE;
        }
    }
    return \curl_multi_exec($multi_handle,$still_running);
}

// Never include a path from the database. Only accept the path independently
// returned by the owning Composer loader, under its active plugin directory.
function global_candidates(): array {
    $rows=[];
    $reserved=array_change_key_case(transport_profiles());
    foreach (get_option('kvc_sources',[]) as $label=>$source) {
        if (empty($source['global_classes']) || !is_string($label) || !str_starts_with($label,'Plugin · ')) continue;
        $plugin=substr($label,strlen('Plugin · '));
        if (!str_contains($plugin,'/') || validate_file($plugin) || !transport_enabled($plugin)) continue;
        foreach ($source['global_classes'] as $class=>[$relative,$digest]) {
            $key=strtolower($class);
            if (isset($reserved[$key]) || validate_file($relative) || !str_ends_with(strtolower($relative),'.php')) continue;
            $rows[$key][]=[$class,$plugin,$relative,$digest];
        }
    }
    return $rows;
}

function global_match(array $rows,string $file): ?array {
    if (str_contains($file,'://') || !stream_is_local($file)) return null;
    $path=realpath($file);
    if (!$path || !is_readable($path) || !is_file($path) || filesize($path)>1048576) return null;
    foreach ($rows as [$class,$plugin,$relative,$digest]) {
        $root=realpath(WP_PLUGIN_DIR.'/'.dirname($plugin));
        if ($root && $path===$root.'/'.$relative && hash_file('sha256',$path)===$digest)
            return [$class,$path,$digest];
    }
    return null;
}

function render_global_coverage(): void {
    $candidates=global_candidates();
    $loaded=0;
    foreach ($candidates as $rows) {
        if (isset(TransportReader::$loaded[$rows[0][0]])) ++$loaded;
    }
    echo '<p>'.esc_html(sprintf('Automatische Klassenprüfung · %d Kandidaten, davon %d in dieser Anfrage mit Prüfung geladen.',count($candidates),$loaded)).'</p>';
    foreach (get_option('kvc_sources',[]) as $label=>$source) {
        if (empty($source['calls']) && empty($source['skipped'])) continue;
        $count=count($source['global_classes'] ?? []);
        $details=[];
        foreach ($source['global_classes'] ?? [] as $class=>$_) {
            if (isset(TransportReader::$loaded[$class])) $state='mit Prüfung geladen';
            elseif (class_exists($class,false)) $state='ohne Klassenprüfung geladen';
            elseif (isset(transport_profiles()[$class])) $state='festes Profil';
            elseif (isset($candidates[strtolower($class)])) $state='Lader und Datei noch unbestätigt';
            else $state='keine automatische Klassenprüfung';
            $details[]=$class.' · '.$state;
        }
        echo '<details><summary>'.esc_html($label.' · '.(int)($source['calls'] ?? 0).' Versandstellen · '.$count.' erkannte Klassen · '.(int)($source['skipped'] ?? 0).' übersprungen').'</summary>';
        foreach ($details as $detail) echo '<p>'.esc_html($detail).'</p>';
        echo '</details>';
    }
}

