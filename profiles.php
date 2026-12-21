<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// Only dedicated endpoints. Shared infrastructure and server APIs belong in review.
function extra_profiles(): array {
    static $result;
    if (isset($result)) return $result;
    $groups = [
        'Marketing' => [
            ['Microsoft UET', 'Microsoft', 'privacy.microsoft.com/privacystatement', 'bat.bing.com', '_uetvid _uetsid'],
            ['LinkedIn Insight Tag', 'LinkedIn', 'www.linkedin.com/legal/privacy-policy', 'snap.licdn.com px.ads.linkedin.com', 'li_fat_id'],
            ['Pinterest Tag', 'Pinterest', 'policy.pinterest.com/de/privacy-policy', 's.pinimg.com/ct ct.pinterest.com', '_pin_unauth _pinterest_ct_ua'],
            ['Snap Pixel', 'Snap', 'values.snap.com/privacy/privacy-policy', 'sc-static.net/scevent.min.js tr.snapchat.com', '_scid _scid_r'],
            ['Reddit Pixel', 'Reddit', 'redditinc.com/policies/privacy-policy', 'www.redditstatic.com/ads/pixel.js alb.reddit.com', '_rdt_uuid'],
            ['X Ads', 'X', 'x.com/privacy', 'static.ads-twitter.com analytics.twitter.com', '_twclid'],
            ['Criteo', 'Criteo', 'www.criteo.com/privacy/', 'criteo.net dis.criteo.com', 'cto_bundle cto_bidid'],
            ['Taboola', 'Taboola', 'www.taboola.com/policies/privacy-policy', 'cdn.taboola.com trc.taboola.com', '_taboola_id'],
            ['Outbrain', 'Outbrain', 'www.outbrain.com/privacy/', 'widgets.outbrain.com tr.outbrain.com'],
            ['Awin', 'Awin', 'www.awin.com/gb/privacy', 'dwin1.com zenaps.com', '_aw_m_*'],
            ['Amazon Ads', 'Amazon', 'advertising.amazon.com/legal/privacy-notice', 'amazon-adsystem.com'],
            ['The Trade Desk', 'The Trade Desk', 'www.thetradedesk.com/us/privacy', 'insight.adsrvr.org js.adsrvr.org'],
            ['HubSpot Tracking', 'HubSpot', 'legal.hubspot.com/privacy-policy', 'js.hs-scripts.com js-eu1.hs-scripts.com hs-analytics.net track.hubspot.com', 'hubspotutk __hstc __hssc __hssrc', 'Besuchszuordnung und Kontaktanalyse'],
            ['Klaviyo', 'Klaviyo', 'www.klaviyo.com/legal/privacy', 'static.klaviyo.com a.klaviyo.com/client', '__kla_id', 'Kontaktanalyse und personalisierte Angebote'],
            ['Mailchimp Popup', 'Intuit Mailchimp', 'www.intuit.com/privacy/statement/', 'chimpstatic.com/mcjs-connected mc.us1.list-manage.com/subscribe/popup', '', 'Einblendung der Newsletter-Anmeldung'],
            ['Brevo Tracker', 'Brevo', 'www.brevo.com/legal/privacypolicy/', 'sibautomation.com cdn.brevo.com/js/sdk-loader.js', 'sib_cuid', 'Besuchszuordnung und Marketingautomatisierung'],
        ],
        'Statistik' => [
            ['Plausible', 'Plausible Analytics', 'plausible.io/privacy', 'plausible.io/js plausible.io/api/event'],
            ['Fathom', 'Fathom Analytics', 'usefathom.com/privacy', 'cdn.usefathom.com'],
            ['Simple Analytics', 'Simple Analytics', 'www.simpleanalytics.com/privacy-policy', 'scripts.simpleanalyticscdn.com queue.simpleanalyticscdn.com'],
            ['Umami Cloud', 'Umami', 'umami.is/privacy', 'cloud.umami.is analytics.umami.is'],
            ['Piwik PRO', 'Piwik PRO', 'piwik.pro/privacy-policy/', 'piwik.pro/ppms containers.piwik.pro'],
            ['Mixpanel', 'Mixpanel', 'mixpanel.com/legal/privacy-policy/', 'cdn.mxpnl.com api-js.mixpanel.com api-eu.mixpanel.com'],
            ['Segment Analytics', 'Twilio Segment', 'www.twilio.com/en-us/legal/privacy', 'cdn.segment.com/analytics.js api.segment.io', 'ajs_anonymous_id ajs_user_id ajs_group_id'],
            ['Amplitude', 'Amplitude', 'amplitude.com/privacy', 'cdn.amplitude.com api2.amplitude.com api.eu.amplitude.com'],
            ['PostHog', 'PostHog', 'posthog.com/privacy', 'i.posthog.com'],
            ['Mouseflow', 'Mouseflow', 'mouseflow.com/privacy/', 'cdn.mouseflow.com o2.mouseflow.com', 'mf_user', 'Sitzungsaufzeichnungen und Interaktionsanalyse'],
            ['FullStory', 'FullStory', 'www.fullstory.com/legal/privacy-policy/', 'edge.fullstory.com rs.fullstory.com', 'fs_uid', 'Sitzungsaufzeichnungen und Interaktionsanalyse'],
            ['Heap', 'Heap', 'www.heap.io/privacy', 'cdn.heapanalytics.com heapanalytics.com/api', '_hp2_id.* _hp2_ses_props.*'],
            ['Crazy Egg', 'Crazy Egg', 'www.crazyegg.com/privacy', 'script.crazyegg.com tracking.crazyegg.com'],
            ['Contentsquare', 'Contentsquare', 'contentsquare.com/privacy-center/privacy-policy/', 'contentsquare.net', '_cs_id _cs_s'],
            ['Yandex Metrica', 'Yandex', 'yandex.com/legal/confidential/', 'mc.yandex.ru mc.yandex.com', '_ym_uid _ym_d _ym_isad'],
            ['Adobe Analytics', 'Adobe', 'www.adobe.com/privacy/policy.html', 'omtrdc.net/b/ss 2o7.net/b/ss'],
            ['etracker', 'etracker', 'www.etracker.com/datenschutz/', 'code.etracker.com www.etracker.de/cnt.php', '_et_coid'],
            ['Jetpack Stats', 'Automattic', 'automattic.com/privacy/', 'stats.wp.com pixel.wp.com', '', 'Jetpack-Besuchsstatistik'],
        ],
        'Externe Medien' => [
            ['Spotify', 'Spotify', 'www.spotify.com/legal/privacy-policy/', 'open.spotify.com/embed'],
            ['SoundCloud', 'SoundCloud', 'soundcloud.com/pages/privacy', 'w.soundcloud.com/player'],
            ['Twitch', 'Twitch', 'www.twitch.tv/p/en/legal/privacy-notice/', 'player.twitch.tv embed.twitch.tv'],
            ['Dailymotion', 'Dailymotion', 'legal.dailymotion.com/en/privacy-policy/', 'geo.dailymotion.com www.dailymotion.com/embed'],
            ['Wistia', 'Wistia', 'wistia.com/privacy', 'fast.wistia.net fast.wistia.com', 'wistia-http2-push-disabled'],
            ['TikTok Videos', 'TikTok', 'www.tiktok.com/legal/page/eea/privacy-policy/de', 'www.tiktok.com/embed www.tiktok.com/embed.js www.tiktok.com/player'],
            ['X Posts', 'X', 'x.com/privacy', 'platform.twitter.com syndication.twitter.com'],
            ['Facebook Plugins', 'Meta Platforms Ireland Limited', 'www.facebook.com/privacy/policy/', 'www.facebook.com/plugins'],
            ['Bandcamp', 'Bandcamp', 'bandcamp.com/privacy', 'bandcamp.com/EmbeddedPlayer'],
            ['Apple Podcasts', 'Apple', 'www.apple.com/legal/privacy/', 'embed.podcasts.apple.com'],
            ['Apple Music', 'Apple', 'www.apple.com/legal/privacy/', 'embed.music.apple.com'],
            ['OpenStreetMap', 'OpenStreetMap Foundation', 'osmfoundation.org/wiki/Privacy_Policy', 'tile.openstreetmap.org www.openstreetmap.org/export/embed.html', '', 'Darstellung interaktiver Karten'],
            ['Mapbox', 'Mapbox', 'www.mapbox.com/legal/privacy', 'api.mapbox.com/styles api.mapbox.com/mapbox-gl-js tiles.mapbox.com', '', 'Darstellung interaktiver Karten'],
            ['Adobe Fonts', 'Adobe', 'www.adobe.com/privacy/policy.html', 'use.typekit.net p.typekit.net', '', 'Laden externer Schriftarten'],
            ['Trustpilot', 'Trustpilot', 'legal.trustpilot.com/for-reviewers/end-user-privacy-terms', 'widget.trustpilot.com', '', 'Anzeige von Kundenbewertungen'],
            ['ProvenExpert', 'Expert Systems', 'www.provenexpert.com/de-de/datenschutzbestimmungen/', 'provenexpert.com/widget provenexpert.com/pe-seal', '', 'Anzeige von Kundenbewertungen'],
        ],
        'Komfort' => [
            ['Intercom', 'Intercom', 'www.intercom.com/legal/privacy', 'widget.intercom.io js.intercomcdn.com', 'intercom-id-* intercom-session-* intercom-device-id-*'],
            ['Zendesk Chat', 'Zendesk', 'www.zendesk.com/company/privacy-and-data-protection/', 'static.zdassets.com/ekr zopim.com', '__zlcmid'],
            ['Tawk.to', 'Tawk.to', 'www.tawk.to/privacy-policy/', 'embed.tawk.to', 'TawkConnectionTime'],
            ['Crisp', 'Crisp', 'crisp.chat/en/privacy/', 'client.crisp.chat', ''],
            ['Drift', 'Salesloft', 'www.salesloft.com/legal/privacy-notice', 'js.driftt.com js.drift.com', 'drift_aid'],
            ['LiveChat', 'Text', 'www.livechat.com/legal/privacy-policy/', 'cdn.livechatinc.com secure.livechatinc.com'],
            ['Userlike', 'Userlike', 'www.userlike.com/de/terms', 'userlike-cdn-widgets.s3-eu-west-1.amazonaws.com api.userlike.com'],
            ['Calendly', 'Calendly', 'calendly.com/privacy', 'calendly.com', '', 'Online-Terminbuchung'],
            ['Typeform', 'Typeform', 'www.typeform.com/privacy-policy/', 'embed.typeform.com form.typeform.com', '', 'Einbettung von Formularen'],
            ['Jotform', 'Jotform', 'www.jotform.com/privacy/', 'form.jotform.com form.jotformeu.com', '', 'Einbettung von Formularen'],
        ],
    ];
    $purposes = ['Komfort' => 'Einbindung des Support-Chats', 'Marketing' => 'Werbeausspielung und Erfolgsmessung',
        'Statistik' => 'Analyse von Besuchen und Interaktionen', 'Externe Medien' => 'Anzeige und Wiedergabe externer Inhalte'];
    $durations = array_fill_keys(['Plausible', 'Fathom', 'Simple Analytics', 'Umami Cloud'],
        'Laut Anbieter werden bei der Standard-Webanalyse keine Tracking-Cookies gesetzt.');
    $durations['HubSpot Tracking'] = '__hstc und hubspotutk bis zu 6 Monate, __hssc 30 Minuten, __hssrc für die Sitzung.';
    foreach (retention_references() as $name => $reference) {
        $durations[$name] = reference_duration($reference);
    }
    $result = [];
    foreach ($groups as $category => $profiles) {
        foreach ($profiles as $row) {
            [$name, $provider, $link, $domains] = $row;
            $id = 'kvc-' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
            $result[$id] = compact('name', 'provider', 'category') + [
                'privacy' => 'https://' . $link, 'recipients' => $provider, 'purpose' => $row[5] ?? $purposes[$category],
                'hosts' => explode(' ', $domains), 'cookies' => empty($row[4]) ? [] : explode(' ', $row[4]),
                'duration' => $durations[$name] ?? '', 'essential' => false, 'plugins' => [], 'inline' => null,
            ];
        }
    }
    return $result;
}
