<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

// No path is taken from a request, a URL or a database option.
function launch_folders(): array {
    $root=rtrim(ABSPATH,'/');
    return [
        'web'=>$root.'/kvc-scripts',
        'scheduled'=>$root.'/kvc-cron',
        'scripts'=>$root.'/scripts',
        'cron'=>$root.'/cron',
        'cronjobs'=>$root.'/cronjobs',
    ];
}

function launch_files(): array {
    return [
        '.htaccess'=>"# Kuesten Consent: private settings\nOptions -Indexes\n<Files \".user.ini\">\nRequire all denied\n</Files>\n",
        '.user.ini'=>"; Kuesten Consent: managed PHP start rule\nauto_prepend_file=\"".__DIR__."/standalone.php\"\n",
    ];
}

function launch_owned(string $path,string $contents): bool {
    return !is_link($path) && is_file($path) && is_readable($path) &&
        file_get_contents($path,false,null,0,strlen($contents)+1)===$contents;
}

// Publish a complete file exclusively. A concurrent writer always wins.
function launch_create(string $path,string $contents): bool {
    if (is_link($path) || file_exists($path)) return launch_owned($path,$contents);
    if (!function_exists('link')) return false;
    $tmp=@tempnam(dirname($path),'.kvc-');
    if (!$tmp) return false;
    try {
        if (dirname($tmp)!==dirname($path) || file_put_contents($tmp,$contents)!==strlen($contents)) return false;
        @chmod($tmp,0644);
        return @link($tmp,$path) || launch_owned($path,$contents);
    } finally { @unlink($tmp); }
}

function launch_busy(string $root): bool {
    $file=$root.'/.user.ini';
    if (is_link($file)) return true;
    if (!file_exists($file)) return false;
    if (!is_file($file) || !is_readable($file) || filesize($file)>65536) return true;
    $ini=file_get_contents($file);
    return $ini===false || preg_match('/^\s*auto_(?:pre|ap)pend_file\s*=/mi',$ini);
}

function launch_folder(string $key,bool $enable): string {
    $dir=launch_folders()[$key] ?? null;
    if (!$dir || is_multisite() || is_link($dir) || realpath(dirname($dir))!==dirname($dir)) return 'Pfad nicht geeignet';
    $reserved=in_array($key,['web','scheduled'],true);
    $files=launch_files();
    if (!$enable) {
        if (!is_dir($dir)) return 'Aus';
        foreach (array_reverse($files,true) as $name=>$body) {
            $file=$dir.'/'.$name;
            if (is_link($file) || (file_exists($file) && !launch_owned($file,$body))) return 'Fremde Datei beibehalten';
            if (is_file($file) && !@unlink($file)) return 'Entfernen fehlgeschlagen';
        }
        return 'Aus';
    }
    if (!wp_is_file_mod_allowed('kuesten_consent_rules') ||
        !is_readable(__DIR__.'/standalone.php') || preg_match('/["$\r\n]/',__DIR__) ||
        ini_get('user_ini.filename')!=='.user.ini') return 'Dateizugriff oder PHP-Einstellung prüfen';
    if (ini_get('auto_prepend_file') || ini_get('auto_append_file') ||
        launch_busy(rtrim(ABSPATH,'/')) || launch_busy(dirname($dir))) return 'Übergeordnete Startregel prüfen';
    if (!is_dir($dir) && (!$reserved || (!@mkdir($dir,0755) && !is_dir($dir)))) return 'Ordner fehlt oder ist gesperrt';
    if (is_link($dir) || realpath($dir)!==$dir) return 'Pfad nicht geeignet';
    foreach ($files as $name=>$body) {
        $file=$dir.'/'.$name;
        if (is_link($file) || (file_exists($file) && !launch_owned($file,$body))) return 'Vorhandene Datei beibehalten';
    }
    $owned=launch_owned($dir.'/.htaccess',$files['.htaccess']);
    if (!$owned && !is_file($dir.'/.user.ini')) {
        $entries=@scandir($dir);
        if (!$entries) return 'Ordner nicht lesbar';
        foreach (array_diff($entries,['.','..']) as $entry) {
            $path=$dir.'/'.$entry;
            if (($reserved && !in_array($key,(array)get_option('kvc_launch_known',[]),true)) || is_link($path) || !is_file($path) || !str_ends_with($entry,'.php') ||
                filesize($path)>1048576) return 'Ordner bereits belegt oder ungeeignet';
        }
    }
    foreach ($files as $name=>$body) {
        if (!launch_create($dir.'/'.$name,$body)) return 'Schreibzugriff prüfen';
    }
    return 'Regel eingerichtet';
}

function launch_enabled(): bool {
    return !is_multisite() && !get_option('kvc_launch_off') && !empty(guard_preferences()['enabled']) &&
        background_mode()!=='off' && !(defined('KVC_DISABLE_PROBES') && KVC_DISABLE_PROBES);
}

function launch_sync(): void {
    if (is_multisite()) return;
    $enabled=launch_enabled();
    $chosen=(array)get_option('kvc_launch_extra',[]);
    $status=[];
    foreach (launch_folders() as $key=>$dir) {
        $reserved=in_array($key,['web','scheduled'],true);
        if (!$reserved && !is_dir($dir)) continue;
        $status[$key]=launch_folder($key,$enabled && ($reserved || in_array($key,$chosen,true)));
    }
    $known=array_keys(array_filter($status,static fn($s)=>$s==='Regel eingerichtet'));
    if ($known) update_option('kvc_launch_known',array_values(array_unique(array_merge($known,(array)get_option('kvc_launch_known',[])))),false);
    update_option('kvc_launch_state',['time'=>time(),'status'=>$status],false);
}

function launch_remove(): void {
    if (is_multisite()) return;
    foreach (launch_folders() as $key=>$dir) launch_folder($key,false);
    delete_option('kvc_launch_state');
}

function launch_register(): void {
    add_action('kvc_daily',__NAMESPACE__.'\\launch_sync',3);
    add_action('admin_init',static function () {
        if (current_user_can('install_plugins') && !get_option('kvc_launch_state')) launch_sync();
    });
    foreach (['kvc_guard_preferences','kvc_curl_mode'] as $name) {
        add_action('update_option_'.$name,__NAMESPACE__.'\\launch_sync',99,0);
        add_action('add_option_'.$name,__NAMESPACE__.'\\launch_sync',99,0);
    }
    register_deactivation_hook(__DIR__.'/kuesten-consent.php',__NAMESPACE__.'\\launch_remove');
    add_action('admin_post_kvc_launch',static function () {
        if (!current_user_can('manage_options') || !current_user_can('install_plugins') ||
            is_multisite() || ($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') wp_die('Zugriff verweigert.');
        check_admin_referer('kvc_launch');
        $extra=[];
        foreach (['scripts','cron','cronjobs'] as $key) {
            if (!empty($_POST['extra'][$key]) && is_dir(launch_folders()[$key])) $extra[]=$key;
        }
        update_option('kvc_launch_extra',$extra,false);
        update_option('kvc_launch_off',empty($_POST['enabled']) ? 1 : 0,false);
        launch_sync();
        wp_safe_redirect(admin_url('options-general.php?page=kuesten-consent#kvc-launch'));
        exit;
    });
}

function launch_check(): array {
    if (!launch_enabled()) return [true,'Automatische Einrichtung ausgeschaltet.'];
    $files=launch_files();
    $folders=launch_folders();
    foreach (array_merge(['web','scheduled'],(array)get_option('kvc_launch_extra',[])) as $key) {
        $dir=$folders[$key] ?? '';
        if (!$dir || realpath($dir)!==$dir) return [false,'Ordner prüfen oder Startregeln abgleichen.'];
        foreach ($files as $name=>$body) {
            if (!launch_owned($dir.'/'.$name,$body)) return [false,'Startregel fehlt oder weicht ab. Details unter PHP-Skripte und HTTP-Cronjobs.'];
        }
    }
    return [true,'Verwaltete Dateien stimmen überein. Ausführung im Zielprozess separat prüfen.'];
}

function launch_commands(string $dir,string $url): void {
    $count=0;
    foreach (@scandir($dir) ?: [] as $name) {
        if (!preg_match('/^[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\.php$/D',$name) ||
            !is_file($dir.'/'.$name) || is_link($dir.'/'.$name) || filesize($dir.'/'.$name)>1048576) continue;
        if (++$count>50) break;
        $quote=static fn($arg)=>"'".str_replace("'","'\\''",$arg)."'";
        $cmd='php -d '.$quote('auto_prepend_file='.__DIR__.'/standalone.php').' '.$quote($dir.'/'.$name);
        echo '<details><summary>'.esc_html($name).'</summary><p>HTTP-Cronaufruf</p><code>'.esc_html($url.rawurlencode($name)).
            '</code><p>Separater CLI-Aufruf</p><code>'.esc_html($cmd).'</code></details>';
    }
}

function render_launch_rules(): void {
    if (is_multisite() || !current_user_can('install_plugins')) return;
    $state=get_option('kvc_launch_state',[]);
    $chosen=(array)get_option('kvc_launch_extra',[]);
    $files=launch_files();
    ?>
    <h3 id="kvc-launch">PHP-Skripte und HTTP-Cronjobs</h3>
    <p>Ein HTTP-Cronjob ruft eine Webadresse auf. Für Skripte in diesen Ordnern gilt dieselbe Startregel bei jedem HTTPS-Aufruf. Die Automatik verändert keine Zeitpläne.</p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('kvc_launch'); ?>
        <input type="hidden" name="action" value="kvc_launch">
        <label><input type="checkbox" name="enabled" value="1" <?php checked(!get_option('kvc_launch_off')); ?>> Startregeln zusammen mit der cURL-Schutzautomatik verwalten</label>
        <p><?php echo launch_enabled() ? 'Automatik aktiv' : 'Inaktiv · Schutzwahl und Hintergrundmodus prüfen'; ?>
        <?php if (!empty($state['time'])) echo esc_html(' · Letzter Abgleich '.wp_date('d.m.Y H:i',$state['time'])); ?></p>
        <div class="kvc-review"><table class="widefat striped">
        <thead><tr><th>Skriptordner</th><th>Letzter Abgleich</th><th>Startregel</th></tr></thead><tbody>
        <?php foreach (launch_folders() as $key=>$dir) :
            $reserved=in_array($key,['web','scheduled'],true);
            if (!$reserved && !is_dir($dir)) continue;
            $safe=!is_link($dir) && realpath($dir)===$dir;
            $present=$safe && launch_owned($dir.'/.user.ini',$files['.user.ini']);
            $url=site_url('/'.basename($dir).'/');
            ?>
            <tr><td>
            <?php if (!$reserved) : ?><label><input type="checkbox" name="extra[<?php echo esc_attr($key); ?>]" value="1" <?php checked(in_array($key,$chosen,true)); ?>> Mitverwalten</label><br><?php endif; ?>
            <code><?php echo esc_html($url); ?></code>
            <?php if ($present) launch_commands($dir,$url); ?></td>
            <td><?php echo esc_html($state['status'][$key] ?? 'Ausstehend'); ?></td>
            <td><?php echo $present ? 'Datei vorhanden' : 'Nicht bestätigt'; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <p>Nur eigene Skriptordner auswählen. Die Regel kann auch auf Unterordner wirken. Skripte bis 1 MiB verwenden und den Zugriff auf Cronjobs separat absichern. Eine vorhandene Datei belegt noch keine Ausführung durch PHP.</p>
        <?php submit_button('Speichern und Regeln abgleichen','secondary','submit',false); ?>
    </form>
    <p>Vor einem Plugin-Umzug oder Löschen die Regeln abschalten und die PHP-Cachefrist abwarten. Der Cronjob selbst bleibt bestehen.</p>
    <?php
}
