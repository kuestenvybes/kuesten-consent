<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// Public examples describe one storage mechanism, not the entire provider's processing.
function retention_references(): array {
    static $references = [
        'Microsoft UET' => ['Vergleichswert', '_uetvid etwa 390 Tage.', 'https://www.cancer.ie/irish-cancer-society-cookie-policy'],
        'LinkedIn Insight Tag' => ['Open Cookie Database', 'li_fat_id 30 Tage.', ''],
        'Pinterest Tag' => ['Vergleichswert', '_pin_unauth 1 Jahr.', 'https://www.cookieconsent.com/cookies/pin-unauth/'],
        'Snap Pixel' => ['Open Cookie Database', '_scid 1 Jahr, _scid_r 13 Monate.', ''],
        'Reddit Pixel' => ['Open Cookie Database', '_rdt_uuid 90 Tage.', ''],
        'X Ads' => ['Vergleichswert', '_twclid 13 Monate.', 'https://www.cookieconsent.com/cookies/personalization-id/'],
        'Criteo' => ['Vergleichswert', 'cto_bundle 13 Monate.', 'https://freestarhelp.zendesk.com/hc/en-us/articles/55099778276244-Freestar-First-Party-Cookie-Library'],
        'Taboola' => ['Open Cookie Database', 't_gid 13 Monate.', ''],
        'Outbrain' => ['Open Cookie Database', 'obuid 3 Monate.', ''],
        'Awin' => ['Vergleichswert', 'Übliches Zuordnungsfenster für Affiliate-Cookies 30 Tage, je nach Partnerprogramm abweichend.', 'https://www.awin.com/gb/faqs'],
        'Amazon Ads' => ['Open Cookie Database', 'ad-id 190 Tage.', ''],
        'The Trade Desk' => ['Vergleichswert', 'TDID 365 Tage.', 'https://www.3ds.com/cookies'],
        'Klaviyo' => ['Anbieterangabe', '__kla_id bis zu 2 Jahre.', 'https://help.klaviyo.com/hc/en-us/articles/360034666712'],
        'Mailchimp Popup' => ['Vergleichswert', 'MCPopupClosed 1 Jahr.', 'https://academy.wcoomd.org/cookie-policy-eu/'],
        'Brevo Tracker' => ['Vergleichswert', 'sib_cuid 6 Monate.', 'https://conficert.org/cookie-policy/'],
        'Piwik PRO' => ['Open Cookie Database', '_pk_id.* 13 Monate, _pk_ses.* 30 Minuten.', ''],
        'Mixpanel' => ['Open Cookie Database', 'mp_* 1 Jahr.', ''],
        'Segment Analytics' => ['Anbieterangabe', 'Analytics.js-Cookies standardmäßig 1 Jahr in Chrome, je nach Browser abweichend.', 'https://www.twilio.com/docs/segment/connections/sources/catalog/libraries/website/javascript/index'],
        'Amplitude' => ['Open Cookie Database', 'AMP_* 1 Jahr.', ''],
        'PostHog' => ['Anbieterangabe', 'JavaScript-Cookies standardmäßig 365 Tage, konfigurierbar.', 'https://posthog.com/docs/libraries/js/1.x.x'],
        'Mouseflow' => ['Anbieterangabe', 'mf_user 90 Tage.', 'https://help.mouseflow.com/en/articles/4295271-compare-new-vs-returning-users'],
        'FullStory' => ['Anbieterangabe', 'fs_uid 1 Jahr.', 'https://help.fullstory.com/hc/en-us/articles/360020829513-Why-Fullstory-uses-First-Party-Cookies'],
        'Heap' => ['Anbieterangabe', '_hp2_id.* 13 Monate abzüglich eines Tages.', 'https://help.heap.io/hc/en-us/articles/37271939081617-What-cookies-does-Heap-set-and-what-are-they-used-for'],
        'Crazy Egg' => ['Open Cookie Database', '_CEFT 1 Jahr.', ''],
        'Contentsquare' => ['Open Cookie Database', '_cs_id 13 Monate.', ''],
        'Yandex Metrica' => ['Open Cookie Database', '_ym_uid 1 Jahr, _ym_isad 2 Tage.', ''],
        'Adobe Analytics' => ['Open Cookie Database', 's_cc und s_sq bis zum Sitzungsende.', ''],
        'etracker' => ['Anbieterangabe', '_et_coid standardmäßig 24 Monate, konfigurierbar.', 'https://help.etracker.com/article/tracking-code-parameter/'],
        'Jetpack Stats' => ['Anbieterangabe', 'tk_ai bei serverseitigem Setzen bis zum Sitzungsende, sonst 5 Jahre.', 'https://jetpack.com/support/cookies/'],
        'Spotify' => ['Open Cookie Database', 'sp_t 2 Monate, sp_landing 1 Tag.', ''],
        'SoundCloud' => ['Vergleichswert', 'sc_anonymous_id rund 10 Jahre vor möglichen Browserbegrenzungen.', 'https://www.philanthropy.cam.ac.uk/cookies-list'],
        'Twitch' => ['Open Cookie Database', 'device_id auf embed.twitch.tv 3.650 Tage vor möglichen Browserbegrenzungen.', ''],
        'Dailymotion' => ['Anbieterangabe', 'v1st oder v1st_dm 13 Monate.', 'https://legal.dailymotion.com/en/dailymotions-essential-cookies-set-through-the-dailymotion-video-player/'],
        'Wistia' => ['Open Cookie Database', '_distillery 1 Jahr.', ''],
        'TikTok Videos' => ['Open Cookie Database', 'ttwid 1 Jahr.', ''],
        'X Posts' => ['Vergleichswert', 'personalization_id 2 Jahre.', 'https://www.cookieconsent.com/cookies/personalization-id/'],
        'Facebook Plugins' => ['Open Cookie Database', 'fr 90 Tage.', ''],
        'Bandcamp' => ['Vergleichswert', 'client_id 13 Monate.', 'https://www.burninghotevents.com/cookie-policy/'],
        'Apple Podcasts' => ['Anbieterangabe', 'Aktivitätsdaten des Webplayers für Trendanalysen bis zu 2 Jahre. Das ist keine Cookie-Frist.', 'https://www.apple.com/legal/privacy/data/en/apple-podcasts-web/'],
        'Apple Music' => ['Anbieterangabe', 'Aktivitätsdaten des Webplayers für Trendanalysen bis zu 2 Jahre. Das ist keine Cookie-Frist.', 'https://www.apple.com/legal/privacy/data/en/apple-music-web/'],
        'OpenStreetMap' => ['Anbieterangabe', 'Rohprotokolle der Standard-Kartenkacheln 90 Tage laut OSMF (2022). Aufbereitete Daten können länger verbleiben.', 'https://operations.osmfoundation.org/2022/08/31/august.html'],
        'Mapbox' => ['Anbieterangabe', 'IP-Adressen regulär 30 Tage, bei Untersuchungen gegebenenfalls länger.', 'https://www.mapbox.com/legal/privacy'],
        'Adobe Fonts' => ['Anbieterangabe', 'Der Webfont-Dienst setzt laut Adobe beim Ausliefern der Schriften keine Cookies.', 'https://www.adobe.com/privacy/policies/adobe-fonts.html'],
        'Trustpilot' => ['Open Cookie Database', '__auc auf trustpilot.com 1 Jahr.', ''],
        'ProvenExpert' => ['Vergleichswert', 'PE_SESSION bis zum Sitzungsende.', 'https://schuldnerberatung-essen-anwalt.de/cookie-richtlinie/'],
        'Intercom' => ['Anbieterangabe', 'intercom-session-* 1 Woche.', 'https://www.intercom.com/help/en/articles/2361922-intercom-messenger-cookies'],
        'Zendesk Chat' => ['Open Cookie Database', '__zlcmid 1 Jahr.', ''],
        'Tawk.to' => ['Open Cookie Database', 'TawkConnectionTime bis zum Sitzungsende.', ''],
        'Crisp' => ['Open Cookie Database', 'crisp-client/* 6 Monate.', ''],
        'Drift' => ['Anbieterangabe', 'drift_aid 2 Jahre.', 'https://clari.my.site.com/customer/s/article/Drift-Cookies-Guide'],
        'LiveChat' => ['Open Cookie Database', '__lc_cid 3 Jahre.', ''],
        'Userlike' => ['Vergleichswert', 'uslk_umm* 1 Jahr.', 'https://www.ktr.com/de/de/datenschutz/'],
        'Calendly' => ['Vergleichswert', '_calendly_session 15 Tage.', 'https://static.ada.support/ada-web-storage-list.html'],
        'Typeform' => ['Open Cookie Database', 'tf_respondent_cc 6 Monate.', ''],
        'Jotform' => ['Anbieterangabe', 'JOTFORM_SESSION 30 Tage.', 'https://www.jotform.com/cookie-list/forms/'],
    ];
    return $references;
}

function reference_duration(array $reference): string {
    [$type, $text] = $reference;
    if ($type === 'Anbieterangabe') return 'Anbieterangabe · ' . $text;
    return 'Vergleichswert · ' . $text . ' Die tatsächliche Laufzeit kann abweichen.';
}

// Freeze local HTTP evidence at the daily scan boundary so that rendering a page
// cannot invalidate the consent nonce generated during that same request.
function site_duration_report(array $rows, array $profiles, array $rules): array {
    $owners = [];
    foreach ($rules as $id => $service) {
        foreach ($service['cookies'] as $name) {
            if (!str_contains($name, '*')) $owners[$name][] = $id;
        }
    }
    // Match additional observation-only names without extending the cookie blocker.
    foreach (measurement_profiles() as $id => $patterns) {
        foreach ($patterns as $pattern) {
            if ($pattern !== 'client_id' && !in_array($id, $owners[$pattern] ?? [], true)) $owners[$pattern][] = $id;
        }
    }
    $latest = [];
    foreach ($rows as $item) {
        $name = $item['name'];
        if (!in_array($item['source'], ['header', 'blocked'], true) || protected_cookie($name) ||
            count($owners[$name] ?? []) !== 1 || $item['time'] <= time() - 30 * DAY_IN_SECONDS) continue;
        $id = $owners[$name][0];
        if (!isset($profiles[$id]) || !isset(retention_references()[$profiles[$id]['name']]) ||
            !in_array($name, array_merge($profiles[$id]['cookies'], measurement_profiles()[$id] ?? []), true)) continue;
        // A custom prefix could assign this name to another service.
        foreach ($rules as $other => $rule) {
            if ($other === $id) continue;
            foreach ($rule['cookies'] as $pattern) {
                if (str_ends_with($pattern, '*') && str_starts_with($name, substr($pattern, 0, -1))) continue 3;
            }
        }
        if (($latest[$id][$name]['time'] ?? 0) < $item['time']) $latest[$id][$name] = $item;
    }
    $report = [];
    foreach ($latest as $id => $items) {
        ksort($items);
        foreach ($items as $name => $item) {
            $report[$id][$name] = $item['seconds'];
        }
    }
    ksort($report);
    return $report;
}

function refresh_site_durations(): void {
    $report = site_duration_report(recent_lifetimes(), extra_profiles(), services());
    if ($report) update_option('kvc_site_durations', $report, false);
    else delete_option('kvc_site_durations');
}
add_action('kvc_daily', __NAMESPACE__ . '\refresh_site_durations', 20);

function apply_site_durations(array $rules, array $report, array $custom): array {
    foreach ($report as $id => $items) {
        $profile = extra_profiles()[$id] ?? null;
        if (!$profile || !isset($rules[$id]) || (isset($custom[$id]) && $custom[$id]['duration'] !== $profile['duration'])) continue;
        $parts = [];
        foreach ($items as $name => $seconds) {
            if (in_array($name, array_merge($profile['cookies'], measurement_profiles()[$id] ?? []), true) && is_int($seconds) && ($seconds === -1 || $seconds > 0)) {
                $parts[] = $name . ' ' . duration_label($seconds);
            }
        }
        if (!$parts) continue;
        $rules[$id]['duration'] = 'Lokale HTTP-Vorgabe (auch bei blockierten Setzversuchen) · ' .
            implode(', ', $parts) . '.';
        $primary = measurement_profiles()[$id][0] ?? null;
        if (!$primary || !isset($items[$primary])) $rules[$id]['duration'] .= ' ' . $profile['duration'];
    }
    return $rules;
}

function duration_source(string $id, array $service): string {
    if (str_starts_with($service['duration'], 'HTTP-Vorgabe beim Frame-Abruf')) return 'Öffentlicher Frame-Abruf';
    $profile = extra_profiles()[$id] ?? null;
    if (!$profile || !isset(retention_references()[$profile['name']])) return '';
    [$label, , $url] = retention_references()[$profile['name']];
    $manual = settings()['custom'][$id]['duration'] ?? $profile['duration'];
    if ($manual !== $profile['duration']) return 'Eigene Angabe';
    $prefix = '';
    if (str_starts_with($service['duration'], 'HTTP-Vorgabe beim anonymen')) $prefix = 'Anbieterabruf · Referenz · ';
    elseif ($service['duration'] !== $profile['duration']) $prefix = 'Lokale HTTP-Vorgabe · Referenz · ';
    $url = $url ?: 'https://github.com/jkwakman/Open-Cookie-Database/tree/f4c74cb948703ec7392f541c75812b6ed97a3512';
    return esc_html($prefix) . '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($label) . '</a>';
}
