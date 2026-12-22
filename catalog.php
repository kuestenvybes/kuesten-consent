<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function catalog(): array {
    static $cache;
    if (isset($cache)) return $cache;
    $services = [
        'google-analytics' => ['Google Analytics', 'Statistik', 'Google Ireland Limited', 'https://policies.google.com/privacy', 'Reichweitenmessung', ['google-analytics.com', 'analytics.google.com', 'googletagmanager.com/gtag/js'], ['ga-google-analytics/', 'google-analytics-for-wordpress/', 'google-analytics-dashboard-for-wp/'], '~\bgtag\s*\(|\bGoogleAnalyticsObject\b|\bga\s*\(\s*[\x27"](?:create|send)[\x27"]~i', ['_ga', '_ga_*', '_gid', '_gat', '_gat_*']],
        'google-tag-manager' => ['Google Tag Manager', 'Marketing', 'Google Ireland Limited', 'https://policies.google.com/privacy', 'Laden der im Container konfigurierten Tags', ['googletagmanager.com/gtm.js', 'googletagmanager.com/ns.html'], ['duracelltomi-google-tag-manager/'], '~googletagmanager\.com/(?:gtm\.js|ns\.html)|\bGTM-[A-Z0-9]+\b~i', []],
        'google-ads' => ['Google Ads', 'Marketing', 'Google Ireland Limited', 'https://policies.google.com/privacy', 'Werbezuordnung und Conversion-Messung', ['googleadservices.com', 'doubleclick.net', 'googlesyndication.com', 'google.com/pagead'], [], '~\bAW-\d+\b~', ['_gcl_*', '__gads', '__gpi']],
        'meta-pixel' => ['Meta Pixel', 'Marketing', 'Meta Platforms Ireland Limited', 'https://www.facebook.com/privacy/policy/', 'Werbezuordnung und Conversion-Messung', ['connect.facebook.net', 'facebook.com/tr'], ['facebook-for-woocommerce/'], '~\bfbq\s*\(|\b_fbp\b~', ['_fbp', '_fbc']],
        'matomo' => ['Matomo', 'Statistik', 'Betreiber der Matomo-Instanz', 'https://matomo.org/privacy-policy/', 'Reichweitenmessung', ['matomo.cloud'], ['matomo/', 'wp-matomo/'], '~\b_paq\s*\.\s*push\s*\(|/(?:matomo|piwik)\.(?:php|js)(?:[?\x27"\s]|$)~i', ['_pk_id.*', '_pk_ses.*', '_pk_ref.*', '_pk_cvar.*']],
        'microsoft-clarity' => ['Microsoft Clarity', 'Statistik', 'Microsoft', 'https://privacy.microsoft.com/privacystatement', 'Nutzungsanalyse und Sitzungsaufzeichnungen', ['clarity.ms'], ['microsoft-clarity/'], '~\bclarity\s*\(|clarity\.ms/tag/~i', ['_clck', '_clsk']],
        'hotjar' => ['Hotjar', 'Statistik', 'Hotjar Ltd.', 'https://www.hotjar.com/legal/policies/privacy/', 'Nutzungsanalyse und Sitzungsaufzeichnungen', ['hotjar.com', 'hotjar.io'], ['hotjar/'], '~\b_hjSettings\b|\bhj\s*\(~', ['_hj*']],
        'tiktok-pixel' => ['TikTok Pixel', 'Marketing', 'TikTok', 'https://www.tiktok.com/legal/page/eea/privacy-policy/de', 'Werbezuordnung und Conversion-Messung', ['analytics.tiktok.com'], [], '~\bttq\.(?:load|page|track)\b~', ['_ttp', '_tt_enable_cookie']],
        'youtube' => ['YouTube', 'Externe Medien', 'Google Ireland Limited', 'https://policies.google.com/privacy', 'Einbindung von Videos', ['youtube.com', 'youtube-nocookie.com', 'youtu.be', 'ytimg.com'], [], null, []],
        'vimeo' => ['Vimeo', 'Externe Medien', 'Vimeo.com, Inc.', 'https://vimeo.com/privacy', 'Einbindung von Videos', ['vimeo.com', 'vimeocdn.com'], [], null, []],
        'google-maps' => ['Google Maps', 'Externe Medien', 'Google Ireland Limited', 'https://policies.google.com/privacy', 'Einbindung von Karten', ['maps.googleapis.com', 'maps.gstatic.com', 'maps.google.com', 'google.com/maps', 'google.de/maps'], [], '~\bgoogle\.maps\b~', []],
        'google-fonts' => ['Google Fonts', 'Externe Medien', 'Google Ireland Limited', 'https://policies.google.com/privacy', 'Abruf externer Schriftdateien', ['fonts.googleapis.com', 'fonts.gstatic.com'], [], null, []],
        'gravatar-images' => ['Gravatar', 'Externe Medien', 'Aut O’Mattic A8C Ireland Ltd.', 'https://automattic.com/privacy/', 'Externe Profilbilder anzeigen. Dabei werden IP-Adresse und die Bildkennung, häufig ein Hash der E-Mail-Adresse, übermittelt.', ['secure.gravatar.com/avatar', 'www.gravatar.com/avatar', '0.gravatar.com/avatar', '1.gravatar.com/avatar', '2.gravatar.com/avatar'], [], null, []],
        'wordpress-emoji' => ['WordPress Emojis', 'Komfort', 'WordPress.org', 'https://wordpress.org/about/privacy/', 'Fehlende Emoji-Grafiken nachladen. Dabei erhält der Bildserver die IP-Adresse und den angeforderten Bildpfad.', ['s.w.org/images/core/emoji'], [], null, []],
        'instagram-media' => ['Instagram', 'Externe Medien', 'Meta Platforms Ireland Limited', 'https://privacycenter.instagram.com/policy/', 'Instagram-Beiträge, Reels und Medien anzeigen. Meta erhält Verbindungsdaten und kann den Abruf einem angemeldeten Konto zuordnen.', ['www.instagram.com/embed.js', 'www.instagram.com/p', 'www.instagram.com/reel', 'www.instagram.com/tv', 'cdninstagram.com', 'graph.instagram.com'], [], null, []],
        'wc-attribution' => ['WooCommerce Bestellzuordnung', 'Statistik', 'Websitebetreiber', '', 'Erfassung der Zugriffsquelle für Bestellungen', [], [], null, ['sbjs_current', 'sbjs_current_add', 'sbjs_first', 'sbjs_first_add', 'sbjs_migrations', 'sbjs_session', 'sbjs_udata']],
    ];

    // Provider defaults are descriptive and can be overridden for a specific site.
    $storage = [
        'google-analytics' => 'GA4-Standard: _ga und _ga_* bis zu 2 Jahre. Die tatsächliche Laufzeit ist konfigurierbar.',
        'google-ads' => 'Beispiele laut Google: _gcl_*-Cookies 90 Tage, __gads bis zu 13 Monate.',
        'meta-pixel' => 'Übliche Laufzeit von _fbp und _fbc: bis zu 90 Tage.',
        'matomo' => 'Standard: _pk_id 13 Monate, _pk_ses 30 Minuten, _pk_ref 6 Monate.',
        'microsoft-clarity' => 'Üblicherweise _clck bis zu 1 Jahr und _clsk bis zu 1 Tag.',
        'hotjar' => 'Üblicherweise _hjSessionUser_* bis zu 365 Tage und _hjSession_* bis zu 30 Minuten.',
        'tiktok-pixel' => 'Laut TikTok bis zu 13 Monate ab der letzten Nutzung der Cookies.',
        'youtube' => 'Beispiele laut Google: YSC für die Sitzung, __Secure-YNID bis zu 6 Monate und __Secure-YENID bis zu 13 Monate.',
        'vimeo' => 'Beispiele laut Vimeo: vuid bis zu 2 Jahre, player bis zu 1 Jahr, _cf_bm 30 Minuten.',
        'google-maps' => 'Abhängig von der Einbindung. Google nennt für das Einstellungs-Cookie NID 6 Monate.',
        'google-fonts' => 'Die Google Fonts API setzt beim Abruf keine Cookies.',
        'gravatar-images' => 'Automattic nennt für Webserver-Protokolle als Richtwert etwa 30 Tage. Der Abruf kann im Browser zwischengespeichert werden.',
        'wordpress-emoji' => 'Bilddateien können bis zur Aktualisierung oder Leerung des Browsercaches verbleiben. WordPress.org nennt keine feste Löschfrist für betriebsnotwendige Protokolle.',
        'instagram-media' => 'Meta richtet die Aufbewahrung nach Zweck, Kontoeinstellungen und rechtlichen Pflichten. Cookies und ihre Dauer hängen unter anderem vom Anmeldestatus ab.',
        'wc-attribution' => 'Bis zum Ende der Browsersitzung. WooCommerce rechnet für die Zuordnung standardmäßig mit 30 Minuten je Besuch.',
    ];
    $catalog = [];
    foreach ($services as $id => [$name, $category, $provider, $privacy, $purpose, $hosts, $plugins, $inline, $cookies]) {
        $catalog[$id] = compact('name', 'category', 'provider', 'privacy', 'purpose', 'hosts', 'plugins', 'inline', 'cookies') +
            ['essential' => false, 'duration' => $storage[$id] ?? '', 'recipients' => $provider];
    }
    $catalog['gravatar-images']['recipients'] = 'Aut O’Mattic A8C Ireland Ltd. und Automattic Inc.';
    return $cache = $catalog + local_profiles() + extra_profiles();
}

function plugin_hints(array $services): array {
    $active = array_merge((array) get_option('active_plugins'), array_keys((array) get_site_option('active_sitewide_plugins', [])));
    $found = [];
    foreach ($services as $id => $service) {
        foreach ($service['plugins'] as $prefix) {
            foreach ($active as $plugin) {
                if (str_starts_with($plugin, $prefix)) {
                    $found[$id] = true;
                }
            }
        }
    }
    if (class_exists('WooCommerce') && get_option('woocommerce_feature_order_attribution_enabled', 'yes') === 'yes') {
        $found['wc-attribution'] = true;
    }
    return $found;
}

function protected_cookie(string $name): bool {
    if (preg_match('/^(?:wp_woocommerce_session_|wp-settings-(?:time-)?[0-9]+$|woocommerce_(?:cart_hash|items_in_cart)$|wp_lang$|kvc_choice_)/', $name)) {
        return true;
    }
    foreach (['AUTH_COOKIE', 'SECURE_AUTH_COOKIE', 'LOGGED_IN_COOKIE', 'TEST_COOKIE', 'PASS_COOKIE'] as $constant) {
        if (defined($constant) && $name === constant($constant)) {
            return true;
        }
    }
    return false;
}

function cookie_service(string $name, array $services): ?string {
    if (protected_cookie($name)) {
        return null;
    }
    foreach ($services as $id => $service) {
        if ($service['essential']) {
            continue;
        }
        foreach ($service['cookies'] as $pattern) {
            if ($pattern === $name || (str_ends_with($pattern, '*') && str_starts_with($name, substr($pattern, 0, -1)))) {
                return $id;
            }
        }
    }
    return null;
}
