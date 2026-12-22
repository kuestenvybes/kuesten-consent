// Disposable loopback WP with the test-only kvc-fixture mu-plugin.
import assert from 'node:assert/strict';
import {chromium} from '../scanner/node_modules/playwright-core/index.mjs';
const url='http://127.0.0.1:8899/';
const browser=await chromium.launch({channel:'chrome',chromiumSandbox:true});
try {
    const clients=await Promise.all(Array.from({length:6},async (_,i)=>{
        const page=await browser.newPage();
        const allowed=i%2===1;
        await page.route('**/*',r=>r.request().url().startsWith(url)?r.continue():r.abort());
        await page.goto(url);
        await Promise.all([page.waitForEvent('load'), page.locator('[data-kvc-decision='+ (allowed?'accept':'reject')+']').click()]);
        return {allowed,page};
    }));
    const elapsed=[];
    await Promise.all(clients.map(async ({page,allowed})=>{
        for(let i=0;i<8;i++){
            const start=Date.now();
            const r=await page.request.get(url);
            elapsed.push(Date.now()-start);
            assert.equal(r.status(),200);
            assert.match(r.headers()['cache-control'],/no-store/);
            assert.equal(r.headers()['content-security-policy'].includes('google-analytics.com'),allowed);
            assert.equal((await r.text()).includes('src="https://www.google-analytics.com/analytics.js"'),allowed);
        }
    }));
    elapsed.sort((a,b)=>a-b);
    console.log(elapsed.length,'responses, p50',elapsed[24],'ms p95',elapsed[45],'ms');
} finally {await browser.close();}
