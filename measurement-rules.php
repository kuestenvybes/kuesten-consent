<?php
namespace Kueste\Consent;
defined('ABSPATH') || defined('KVC_PREPEND') || exit;

// Shared by WordPress and standalone PHP. No options or HTTP requests.
function measurement_host(string $host,string $domain): bool {
    return $host===$domain || str_ends_with($host,'.'.$domain);
}

function primary_measurement(string $host,string $path,string $query): ?string {
    if (preg_match('~^/(?:debug/)?(?:mp/|g/|j/)?(?:collect|batch)/?$~', $path) &&
        (measurement_host($host, 'google-analytics.com') ||
        preg_match('~(?:^|&)(?:tid|measurement_id)=G-[a-z0-9]+(?:&|$)~i', $query))) {
        return 'google-analytics';
    }
    if ($host === 'graph.facebook.com' && preg_match('~^/(?:v[\d.]+/)?\d+/events/?$~', $path)) {
        return 'meta-pixel';
    }
    if ($host === 'business-api.tiktok.com' && preg_match('~/event/track/?$~', $path)) {
        return 'tiktok-pixel';
    }
    if (preg_match('~/(?:matomo|piwik)\.php$~i', $path)) {
        return 'matomo';
    }
    return null;
}

function additional_measurement(string $host,string $path): ?string {
    if (measurement_host($host,'google-analytics.com') && in_array(rtrim($path,'/'),['/r/collect','/ccm/collect'],true)) return 'google-analytics';
    if (in_array($host,['api.mixpanel.com','api-eu.mixpanel.com','api-js.mixpanel.com'],true) &&
        in_array(rtrim($path,'/'),['/track','/engage','/import','/groups'],true)) return 'kvc-mixpanel';
    if ($host === 'www.facebook.com' && rtrim($path, '/') === '/tr') return 'meta-pixel';
    if (measurement_host($host, 'clarity.ms') && $path === '/collect') return 'microsoft-clarity';
    if ($host === 'plausible.io' && rtrim($path,'/') === '/api/event') return 'kvc-plausible';
    if ($host === 'px.ads.linkedin.com' && rtrim($path,'/') === '/collect') return 'kvc-linkedin-insight-tag';
    if ($host === 'ct.pinterest.com' && rtrim($path,'/') === '/v3') return 'kvc-pinterest-tag';
    if (in_array($host,['us.i.posthog.com','eu.i.posthog.com'],true) && in_array(rtrim($path,'/'),['/i/v0/e','/capture','/batch'],true)) return 'kvc-posthog';
    return null;
}
