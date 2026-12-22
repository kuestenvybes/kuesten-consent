// Two unrelated HTTPS origins, served entirely by Playwright. No external traffic.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from '../scanner/node_modules/playwright-core/index.mjs';
const main = 'https://publisher.test';
const child = 'https://player.example';
const runtime = await readFile(new URL('../assets/runtime.js', import.meta.url), 'utf8');
const reporter = await readFile(new URL('../assets/frame-reporter.js', import.meta.url), 'utf8');
const browser = await chromium.launch({ channel: process.env.KVC_TEST_CHANNEL || 'chrome', chromiumSandbox: true });
try {
    for (const mode of ['allow', 'reject', 'wrong-parent', 'opaque', 'wrong-path', 'wrong-host']) {
        const page = await browser.newPage();
        const reports = [];
        const rules = {video: {allowed: mode !== 'reject', essential: false,
            hosts: [mode === 'wrong-host' ? 'different.example/embed' : 'player.example/embed'],
            frameNames: ['player_id', 'later', 'private_session', 'invisible']}};
        const config = {rules, endpoint: main + '/report', nonce: 'test', cookiePrefixes: []};
        const recipients = {[mode === 'wrong-parent' ? 'https://other.test' : main]: ['player_id', 'later', 'invisible']};
        const sandbox = mode === 'opaque' ? 'allow-scripts' : 'allow-scripts allow-same-origin';
        const path = mode === 'wrong-path' ? '/embedX' : '/embed';
        await page.route('**/*', route => {
            const req = route.request();
            if (req.url() === main + '/') return route.fulfill({contentType: 'text/html',
                body: `<script data-config='${JSON.stringify(config)}' src="/runtime.js"></script>
                    <iframe sandbox="${sandbox}" src="${child}${path}?secret=private"></iframe>`});
            if (req.url() === main + '/runtime.js') return route.fulfill({contentType: 'application/javascript', body: runtime});
            if (req.url().startsWith(child + path)) return route.fulfill({contentType: 'text/html',
                headers: {'Set-Cookie':'invisible=private; Secure; SameSite=None; HttpOnly; Partitioned; Max-Age=70'},
                body: `<script>
                    try {
                        document.cookie='player_id=private; Max-Age=7200; SameSite=None; Secure; Partitioned; Path=/';
                        document.cookie='private_session=private; SameSite=None; Secure; Partitioned; Path=/';
                        setTimeout(()=>document.cookie='later=private; SameSite=None; Secure; Partitioned; Path=/',250);
                    } catch {}
                </script><script data-kvc-parents='${JSON.stringify(recipients)}' src="/frame-reporter.js"></script>`});
            if (req.url() === child + '/frame-reporter.js') return route.fulfill({contentType: 'application/javascript', body: reporter});
            if (req.url() !== config.endpoint) return route.abort();
            const payload = new URLSearchParams(req.postData()).get('frameTimes');
            if (payload) reports.push(...JSON.parse(payload));
            return route.fulfill({json: {success:true, data:[]}});
        });
        await page.goto(main);
        await page.waitForTimeout(1000);
        if (mode === 'allow') {
            assert.ok(await page.evaluate(() => document.querySelector('iframe').contentDocument === null));
            assert.ok(reports.some(r => r.name === 'player_id' && r.source === 'initial' && Math.abs(7200-r.seconds) <= 2), JSON.stringify(reports));
            assert.ok(reports.some(r => r.name === 'later' && r.source === 'change' && r.seconds === -1));
            assert.doesNotMatch(JSON.stringify(reports), /private|invisible|secret/);
        } else assert.equal(reports.length, 0, mode);
        console.log(mode, reports.length);
        await page.close();
    }
} finally { await browser.close(); }
