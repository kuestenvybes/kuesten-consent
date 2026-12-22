import {chromium} from '../scanner/node_modules/playwright-core/index.mjs';
import assert from 'node:assert/strict';
const browser=await chromium.launch({channel:'chrome',chromiumSandbox:true});
try {
    const page=await browser.newPage();
    const root='http://127.0.0.1:8899/';
    await page.route('**/*',r=>r.request().url().startsWith(root)?r.continue():r.abort());
    await page.goto(root+'?kvc_tracking_fixture=1');
    for (const stage of ['initial','reject','accept','reject']) {
        if (stage!=='initial') {
            if (!await page.locator('#kvc-interface dialog').isVisible()) await page.locator('.kvc-float').first().click();
            await Promise.all([page.waitForEvent('load'),page.locator('[data-kvc-decision='+stage+']').click()]);
        }
        const on=stage==='accept';
        assert.equal(await page.locator('#form-submitted').count(),1);
        assert.equal(await page.locator('#signup').count(),1);
        assert.equal(await page.locator('#unexpected').count(),0);
        assert.equal(await page.locator('#stats-saved').count(),Number(on));
        assert.equal(await page.locator('#mail-on').count(),Number(on));
        assert.equal(await page.evaluate(()=>!!window.wpformsStats),on);
        console.log(stage,'form preserved, analytics and MailPoet',on);
    }
} finally { await browser.close(); }
