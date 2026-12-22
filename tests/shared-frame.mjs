// Playwright routes two HTTPS origins locally. The iframe has no reporting script.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from '../scanner/node_modules/playwright-core/index.mjs';
const main = 'https://www.publisher.test';
const runtime = await readFile(new URL('../assets/runtime.js', import.meta.url), 'utf8');
const browser = await chromium.launch({ channel: process.env.KVC_TEST_CHANNEL || 'chrome', chromiumSandbox: true });
try {
    for (const mode of ['shared', 'reject', 'host-only', 'unrelated', 'sandbox', 'dynamic']) {
        const page = await browser.newPage();
        const host = mode === 'unrelated' ? 'player.unrelated.test' : 'player.publisher.test';
        const scope = mode === 'unrelated' ? 'unrelated.test' : 'publisher.test';
        const origin = 'https://' + host;
        const reports = [];
        const rules = {media: {allowed: mode !== 'reject', essential:false,
            hosts:[host + '/embed'], frameNames:['player_id','session_id','hidden_id','host_only']}};
        const config = {rules, endpoint:main + '/report', nonce:'test', cookiePrefixes:[]};
        await page.route('**/*', route => {
            const req = route.request();
            if (req.url() === main + '/') return route.fulfill({contentType:'text/html',
                body: `<script data-config='${JSON.stringify(config)}' src="/runtime.js"></script>
                    ${mode === 'dynamic' ? '' : '<iframe ' + (mode==='sandbox'?'sandbox':'') + ' src="' + origin + '/embed?private"></iframe>'}`});
            if (req.url() === main + '/runtime.js') return route.fulfill({contentType:'application/javascript', body:runtime});
            if (req.url().startsWith(origin + '/embed')) return route.fulfill({
                contentType:'text/html', headers:{'Set-Cookie':'hidden_id=private; Domain=' + scope + '; Path=/; HttpOnly; Secure'},
                body: `<script>
                    document.cookie='player_id=private; Max-Age=7200; Secure; Path=/${mode === 'host-only' ? '' : '; Domain=' + scope}';
                    document.cookie='host_only=private; Max-Age=500; Secure; Path=/';
                    setTimeout(()=>document.cookie='session_id=private; Secure; Path=/${mode === 'host-only' ? '' : '; Domain=' + scope}', 200);
                </script>`});
            if (req.url() !== config.endpoint) return route.abort();
            const payload = new URLSearchParams(req.postData()).get('frameTimes');
            if (payload) reports.push(...JSON.parse(payload));
            return route.fulfill({json:{success:true, data:[]}});
        });
        await page.goto(main);
        if (mode === 'dynamic') await page.evaluate(url => {
            const frame = document.createElement('iframe');
            frame.src = url;
            document.body.append(frame);
        }, origin + '/embed');
        await page.waitForTimeout(1000);
        if (mode === 'shared' || mode === 'dynamic') {
            assert.ok(await page.evaluate(() => document.querySelector('iframe').contentDocument === null));
            assert.ok(reports.some(r => r.source === 'shared' && r.scope === scope && r.name === 'player_id' &&
                Math.abs(r.seconds - 7200) <= 2), JSON.stringify(reports));
            assert.ok(reports.some(r => r.name === 'session_id' && r.seconds === -1));
            assert.doesNotMatch(JSON.stringify(reports), /private|hidden_id|host_only/);
        } else assert.equal(reports.length, 0, mode);
        console.log(mode, reports.length);
        await page.close();
    }
} finally { await browser.close(); }
