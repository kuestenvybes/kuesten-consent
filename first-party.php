<?php
namespace Kueste\Consent;
defined('ABSPATH') || exit;

function local_profiles(): array {
    $rows = [
        'iawp'=>['Independent Analytics','Statistik','Seitenaufrufe, Verweise, Kampagnen und Klicks auf dieser Website messen.',
            'Keine eigenen Statistikcookies vorgesehen. Auswertungen verbleiben gemäß den lokalen Löschregeln in WordPress.', ['independent-analytics/'], []],
        'wpforms-stats'=>['WPForms Analytics','Statistik','Sichtbarkeit und Nutzung von Formularen auswerten. Das Absenden bleibt ohne Freigabe möglich.',
            'Formularstatistiken werden in WordPress gemäß den lokalen Löschregeln gespeichert.', ['wpforms-lite/','wpforms/'], []],
        'cart-recovery'=>['Warenkorbwiederherstellung','Marketing','Kontaktdaten und Warenkorb vor Bestellabschluss für die Wiederherstellung erfassen. Die Freigabe ersetzt keine gesonderte Werbeeinwilligung.',
            'Zuordnungscookie bis zu zwei Tage. Warenkorbdaten gemäß den Löschregeln des Shops.', ['woo-cart-abandonment-recovery/'], ['wcf_ca_binding']],
        'mailpoet-tracking'=>['MailPoet · Website-Tracking','Statistik','Seitenbesuche und Käufe einem Newsletter-Abonnenten zuordnen. Das Anmeldeformular bleibt verfügbar.',
            'Je nach Funktion bis zu 14 Tage für die Umsatzzuordnung und bis zu zehn Jahre für Besucherkennung und Seitenaufrufe. Browser können dies verkürzen.', ['mailpoet/'],
            ['mailpoet_subscriber','mailpoet_page_view','mailpoet_revenue_tracking','mailpoet_abandoned_cart_tracking']],
        'instagram-api'=>['Instagram · Feed-Abfrage','Externe Medien','Profil und Beitragsliste über den Website-Server bei Meta abrufen. Für externe Bilder zusätzlich Instagram freigeben.',
            'Serverseitiger Zwischenspeicher gemäß Galerieeinstellungen. Meta speichert Anfragedaten nach eigenen Löschregeln.', ['insta-gallery/'], []],
    ];
    $result = [];
    foreach ($rows as $id=>[$name,$category,$purpose,$duration,$plugins,$cookies]) {
        $api = $id === 'instagram-api';
        $result[$id] = compact('name','category','purpose','duration','plugins','cookies') + [
            'essential'=>false, 'inline'=>null, 'hosts'=>[],
            'provider'=>$api ? 'Meta Platforms Ireland Limited' : 'Websitebetreiber',
            'recipients'=>$api ? 'Websitebetreiber und Meta Platforms Ireland Limited' : 'Websitebetreiber',
            'privacy'=>$api ? 'https://privacycenter.instagram.com/policy/' : '',
        ];
    }
    return $result;
}

function local_actions(): array {
    return ['kvc_iawp_click'=>'iawp','wpforms_analytics_snapshot'=>'wpforms-stats','cartflows_save_cart_abandonment_data'=>'cart-recovery'];
}

function local_paths(): array {
    return [
        '/iawp/search'=>'iawp',
        '/independent-analytics/iawp-click-endpoint.php'=>'iawp',
        '/wpforms-lite/assets/js/frontend/analytics.min.js'=>'wpforms-stats',
        '/wpforms-lite/assets/js/frontend/analytics.js'=>'wpforms-stats',
        '/wpforms/assets/js/frontend/analytics.min.js'=>'wpforms-stats',
        '/wpforms/assets/js/frontend/analytics.js'=>'wpforms-stats',
        '/woo-cart-abandonment-recovery/modules/cart-abandonment/assets/js/cart-abandonment-tracking.js'=>'cart-recovery',
        '/quadlayers/instagram/frontend/user-profile'=>'instagram-api',
        '/quadlayers/instagram/frontend/user-media'=>'instagram-api',
    ];
}

function local_match(string $path, string $query = ''): ?string {
    $path = rtrim(rawurldecode($path), '/');
    if ($query !== '' && (str_contains($query,'rest_route') || str_ends_with($path,'/admin-ajax.php'))) {
        parse_str($query, $args);
        if (is_string($args['rest_route'] ?? null)) $path = rtrim($args['rest_route'],'/');
        if (str_ends_with($path,'/admin-ajax.php') && is_string($args['action'] ?? null)) return local_actions()[$args['action']] ?? null;
    }
    foreach (local_paths() as $suffix=>$id) if (str_ends_with($path,$suffix)) return $id;
    return null;
}

function local_refused(string $id): bool {
    if (allowed($id)) return false;
    record_blocks(['endpoint|'.$id]);
    record_findings([$id=>true], [], [], [], 'endpoint');
    return true;
}

(static function () {
foreach (local_actions() as $action=>$service) {
    foreach (['wp_ajax_', 'wp_ajax_nopriv_'] as $prefix) {
        add_action($prefix.$action, static function () use ($service) {
            if (local_refused($service)) wp_send_json_error('kvc_no_consent', 403);
        }, PHP_INT_MIN);
    }
}
add_filter('rest_pre_dispatch', static function ($result,$server,$request) {
    $id = local_match($request->get_route());
    if ($id && local_refused($id)) return new \WP_Error('kvc_no_consent','Keine Freigabe für diese Messung.', ['status'=>403]);
    return $result;
}, PHP_INT_MIN, 3);

// Submission snapshots piggyback on normal form submissions. Remove only the analytics listener.
add_action('wpforms_process_complete', static function () {
    if (allowed('wpforms-stats')) return;
    foreach ($GLOBALS['wp_filter']['wpforms_process_complete']->callbacks ?? [] as $priority=>$callbacks) {
        foreach ($callbacks as $item) {
            $fn = $item['function'];
            if (is_array($fn) && $fn[0] instanceof \WPForms\Analytics\Process && $fn[1] === 'handle_submission') {
                remove_action('wpforms_process_complete',$fn,$priority);
                record_blocks(['endpoint|wpforms-stats']);
            }
        }
    }
}, PHP_INT_MIN, 0);

// Independent Analytics registers anonymous order attribution callbacks.
foreach (['woocommerce_paypal_payments_woocommerce_order_created_from_cart','woocommerce_store_api_checkout_order_processed','woocommerce_checkout_order_created'] as $hook) {
    add_action($hook, static function () use ($hook) {
        if (allowed('iawp')) return;
        foreach ($GLOBALS['wp_filter'][$hook]->callbacks ?? [] as $priority=>$callbacks) {
            foreach ($callbacks as $item) {
                if (!$item['function'] instanceof \Closure) continue;
                $file = (new \ReflectionFunction($item['function']))->getFileName();
                if ($file && str_ends_with(wp_normalize_path($file),'/independent-analytics/IAWP/Ecommerce/WooCommerce_Order.php')) {
                    remove_action($hook,$item['function'],$priority);
                    record_blocks(['endpoint|iawp']);
                }
            }
        }
    }, PHP_INT_MIN, 0);
}

add_filter('mailpoet_is_cookie_tracking_enabled', static function ($enabled) {
    if (!$enabled || (is_admin() && !wp_doing_ajax()) || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) return $enabled;
    if (!did_action('plugins_loaded')) return false;
    record_findings(['mailpoet-tracking'=>true],[],[],[],'integration');
    return allowed('mailpoet-tracking');
}, PHP_INT_MAX);

})();

function local_integrations(): array {
    $ids = [];
    foreach (local_actions() as $action=>$id) {
        if ($action === 'kvc_iawp_click') continue;
        // Our guard is always present. Require a second, actual handler.
        foreach (['wp_ajax_nopriv_', 'wp_ajax_'] as $prefix) {
            $callbacks = $GLOBALS['wp_filter'][$prefix.$action]->callbacks ?? [];
            unset($callbacks[PHP_INT_MIN]);
            if ($callbacks) $ids[$id] = true;
        }
    }
    if (has_action('iawp_output_tracking_script')) $ids['iawp'] = true;
    if (isset(inventory()['services']['instagram-media']) && isset(plugin_hints(services())['instagram-api'])) $ids['instagram-api'] = true;
    return $ids;
}

// Pure simulation. Never write a consent receipt or send a request.
function local_check(): array {
    $cases = [
        ['/wp-json/iawp/search','','iawp'],
        ['/index.php','rest_route=/quadlayers/instagram/frontend/user-media','instagram-api'],
        ['/wp-admin/admin-ajax.php','action=wpforms_analytics_snapshot','wpforms-stats'],
        ['/wp-admin/admin-ajax.php','action=cartflows_save_cart_abandonment_data','cart-recovery'],
        ['/wp-admin/admin-ajax.php','action=wpforms_submit',null],
        ['/wp-json/wc/store/v1/checkout','',null],
    ];
    $ok = 0;
    foreach ($cases as [$path,$query,$id]) {
        $match = local_match($path,$query);
        if ($match !== $id) continue;
        $pass = true;
        foreach ([[],[$id=>true],[$id=>false]] as $i=>$selection) {
            $denied = $match !== null && !permitted_for($match,$selection);
            if ($denied !== ($id !== null && ($i !== 1 || service_disabled($id)))) $pass = false;
        }
        if ($pass) ++$ok;
    }
    return ['at'=>time(),'ok'=>$ok,'total'=>count($cases)];
}
add_action('kvc_daily', static function () {
    update_option('kvc_local_check',local_check(),false);
});

function render_local_checks(array $blocks): void {
    $observed = inventory()['services'] ?? [];
    $active = active_services($observed);
    $sources = get_option('kvc_sources', []);
    $partial = array_filter($sources, static fn($s)=>!empty($s['skipped']));
    $retries = array_filter($sources, static fn($s)=>isset($s['retry_at']));
    ?>
    <h3>Messungen auf der eigenen Website</h3>
    <?php $check = local_check(); $last = get_option('kvc_local_check',[]); ?>
    <p>Lokale Zuordnungen · <?php echo (int)$check['ok']; ?> von <?php echo (int)$check['total']; ?> korrekt.
        Letzter täglicher Test · <?php echo $last ? esc_html(wp_date('d.m. H:i',$last['at']).' · '.$last['ok'].'/'.$last['total']) : 'Ausstehend'; ?></p>
    <?php foreach (get_option('kvc_local_hints',[]) as $kind=>$time) :
        if ($time < time()-30*DAY_IN_SECONDS) continue; ?>
        <p>Ungeprüfter Messhinweis · <?php echo esc_html(($kind==='local-ajax' ? 'AJAX-Aktion' : 'Lokaler URL-Pfad').' · '.wp_date('d.m. H:i',$time)); ?> · Keine automatische Sperre</p>
    <?php endforeach; ?>
    <p>Der Browser simuliert Freigabe und Widerruf ohne Versand. Die Tabelle zeigt separat, wo eine Sperre in den letzten 30 Tagen protokolliert wurde.</p>
    <div class="kvc-review"><table class="widefat striped">
    <thead><tr><th>Dienst</th><th>Erkennung</th><th>Letzte Sperre</th><th>Aktiver Schutz</th></tr></thead>
    <tbody>
    <?php foreach (local_profiles() as $id=>$row) :
        $events = array_filter($blocks,static fn($k)=>str_ends_with($k,'|'.$id),ARRAY_FILTER_USE_KEY);
        $channel = explode('|',array_key_first($events) ?? '')[0];
        $layers = ['iawp'=>'Skript, REST und Bestellzuordnung','wpforms-stats'=>'Skript, AJAX und Formularstatistik',
            'cart-recovery'=>'Skript, AJAX und Cookie','instagram-api'=>'Feed-REST und Graph-API im Frontend',
            'mailpoet-tracking'=>'Cookie-Filter und Website-Tracking'];
        ?>
        <tr><td><?php echo esc_html($row['name']); ?></td>
        <td><?php echo isset($observed[$id]) ? 'Beobachtet' : (isset($active[$id]) ? 'Funktion aktiv' : 'Kein Nachweis'); ?></td>
        <td><?php echo $events ? esc_html(wp_date('d.m. H:i',max($events)).' · '.$channel) : 'Keine Meldung'; ?></td>
        <td><?php echo esc_html($layers[$id]); ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <p>Für eigenständige PHP-Dateien außerhalb von WordPress ist zusätzlich eine Webserver-Sperre nötig. Newsletter-Öffnungen in Mailprogrammen sind davon unabhängig.</p>
    <p>Automatisch nachgeprüfte Komponenten · <?php echo count($retries); ?> · Noch unvollständig · <?php echo count($partial); ?></p>
    <?php if ($partial) echo '<p>'.esc_html(implode(', ',array_keys($partial))).'</p>';
}
