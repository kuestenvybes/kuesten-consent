// Developer regression test. Run node tests/lifetimes.mjs after npm ci in scanner/.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from '../scanner/node_modules/playwright-core/index.mjs';

const script = await readFile(new URL('../assets/runtime.js', import.meta.url), 'utf8');
const browser = await chromium.launch({ channel: process.env.KVC_TEST_CHANNEL || 'chrome', chromiumSandbox: true });
try {
    const page = await browser.newPage();
    const origin = 'https://measurement.example.test';
    const config = {rules: {}, endpoint: origin + '/report', nonce: 'test',
        cookiePrefixes: ['uslk_umm_'], measure: ['_uetvid', '_uetsid', 'uslk_umm_*']};
    const reports = [];
    await page.route('**/*', route => {
        const request = route.request();
        if (request.url() === origin + '/') {
            return route.fulfill({contentType: 'text/html',
                body: `<script data-config='${JSON.stringify(config)}' src="/runtime.js"></script>`});
        }
        if (request.url() === origin + '/runtime.js') return route.fulfill({contentType: 'application/javascript', body: script});
        if (request.url() !== config.endpoint) return route.abort();
        reports.push(...JSON.parse(new URLSearchParams(request.postData()).get('lifetimes')));
        return route.fulfill({json: {success: true, data: []}});
    });
    await page.goto(origin);
    await page.evaluate(async () => {
        document.cookie = '_uetvid=private_content; Max-Age=63072000; Path=/';
        document.cookie = '_pin_unauth=private_content; Max-Age=3600; Path=/';
        document.cookie = 'uslk_umm_visitorid=private_content; Path=/';
        await cookieStore.set({name: '_uetsid', value: 'private_content', expires: Date.now() + 7200000});
    });
    await page.waitForTimeout(1200);
    const verified = reports.filter(row => row.source === 'verified');
    assert.doesNotMatch(JSON.stringify(reports), /private_content|visitorid/);
    assert.ok(verified.some(row => row.name === '_uetvid' && row.seconds > 0 && row.seconds < 63072000));
    assert.ok(verified.some(row => row.name === '_uetsid' && Math.abs(row.seconds - 7200) <= 1));
    assert.ok(verified.some(row => row.name === 'uslk_umm_*' && row.seconds === -1));
    assert.ok(!verified.some(row => row.name === '_pin_unauth'));
    console.log('Cookie Store, browser cap, session, masking and consent scope OK');
} finally {
    await browser.close();
}
