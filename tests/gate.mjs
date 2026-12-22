// Disposable site only. See SETUP.md. The receiver writes one line per loopback request.
import {chromium} from '../scanner/node_modules/playwright-core/index.mjs';
import {readFile} from 'node:fs/promises';
import assert from 'node:assert/strict';
if (!process.env.KVC_GATE_LOG) {
    console.log('Set KVC_GATE_LOG with the disposable loopback fixtures to run the gate test.');
    process.exit(0);
}
const url = 'http://127.0.0.1:8899/?gate_test=1';
const log = async () => (await readFile(process.env.KVC_GATE_LOG,'utf8')).split('\n').filter(Boolean);
const browser = await chromium.launch({channel:process.env.KVC_TEST_CHANNEL || 'chrome',chromiumSandbox:true});
try {
    const page = await browser.newPage();
    page.setDefaultTimeout(6000);
    await page.route('**/*', route => new URL(route.request().url()).origin === new URL(url).origin ?
        route.continue() : route.abort());
    // Also trigger the synthetic plugin during a receipt submission with a still-valid old token.
    await page.route('**/admin-ajax.php', route => {
        const request = route.request();
        const body = new URLSearchParams(request.postData() || '');
        return body.get('action') === 'kvc_record' ? route.continue({url:request.url()+'?gate_test=1'}) : route.continue();
    });
    let previous = await log();
    for (const stage of ['initial','reject','reload','youtube','analytics','approved-reload','revoke','persist']) {
        if (stage === 'initial') await page.goto(url);
        else if (['reload','approved-reload','persist'].includes(stage)) await page.reload();
        else {
            const form = page.locator('#kvc-interface');
            if (!await form.locator('dialog').isVisible()) await form.locator('.kvc-float').click();
            const service = {youtube:'youtube',analytics:'google-analytics'}[stage];
            if (service) await form.locator('input[type=checkbox]:enabled').evaluateAll((inputs,id) => {
                for (const input of inputs) if (input.checked !== (input.name === id)) input.click();
            },service);
            await Promise.all([page.waitForEvent('load'),form.locator(service ? '.kvc-save' : '[data-kvc-decision=reject]').click()]);
        }
        const accepted = stage === 'analytics' || stage === 'approved-reload';
        assert.equal(await page.locator('#kvc-interface input[name=google-analytics]').isChecked(),accepted);
        const lines = await log();
        const hits = lines.slice(previous.length);
        previous = lines;
        console.log(stage, hits.length, hits.join(' '));
        assert.deepEqual(hits, accepted ? ['/global','/namespace','/multi'] : []);
    }
    await page.goto('http://127.0.0.1:8899/?mixed_test=1');
    const mixed = (await log()).slice(previous.length);
    assert.deepEqual(mixed,['/essential','/essential']);
    console.log('Mixed plugin: tracking blocked, control reached receiver');
} finally { await browser.close(); }
