// Run on a disposable WordPress site with the fixture from tests/fixtures as a mu-plugin.
import assert from 'node:assert/strict';
import {chromium,firefox,webkit} from '../scanner/node_modules/playwright-core/index.mjs';
const root = new URL(process.env.KVC_TEST_SITE || 'http://127.0.0.1:8899');
assert.equal(root.hostname,'127.0.0.1');
const engine = process.env.KVC_ENGINE || 'chromium';
const browser = await ({chromium,firefox,webkit})[engine].launch(engine==='chromium'?{channel:process.env.KVC_TEST_CHANNEL || 'chrome',chromiumSandbox:true}:{executablePath:process.env.KVC_BROWSER_PATH});
console.log(engine,browser.version());
try {
    const context = await browser.newContext({serviceWorkers:'block'});
    const page = await context.newPage();
    page.setDefaultTimeout(15000);
    const errors = [];
    let hits = [];
    page.on('pageerror', e => errors.push(e.message));
    await context.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin === root.origin) return route.continue();
        hits.push(url.hostname + url.pathname);
        return route.fulfill({contentType:route.request().resourceType()==='document'?'text/html':'application/javascript',body:''});
    });
    const first = await page.goto(root.href);
    assert.match(first.headers()['content-security-policy'],/default-src 'self'/);
    let sibling;
    for (const stage of ['initial','reject','reload','custom','accept','revoke','persist']) {
        const full = stage === 'accept';
        if (stage === 'reload' || stage === 'persist') await page.goto(new URL('/?s='+stage,root).href);
        else if (stage !== 'initial') {
            if (!await page.locator('#kvc-interface dialog').isVisible()) await page.locator('#kvc-interface .kvc-float').click();
            if (stage === 'custom') await page.locator('input[name=youtube]').evaluate(e => e.click());
            const sel = stage === 'custom' ? '.kvc-save' : '[data-kvc-decision='+(full?'accept':'reject')+']';
            await Promise.all([page.waitForEvent('load'), ...(sibling?[sibling.waitForEvent('load',{timeout:15000})]:[]),page.locator(sel).click()]);
        }
        assert.equal(await page.locator('#kvc-interface dialog').isVisible(),stage==='initial',stage);
        assert.equal(await page.evaluate(()=>window.requiredWorked),true);
        if(stage==='reject') {
            const stopped = await page.evaluate(async ()=>{
                const endpoint='/wp-admin/admin-ajax.php';
                const form=new FormData();
                form.append('action','wpforms_analytics_snapshot');
                const result=await fetch(endpoint,{method:'POST',body:form}).then(()=>false,()=>true);
                const x=new XMLHttpRequest();
                x.open('POST',endpoint);
                let xhr=false;
                try {x.send('action=cartflows_save_cart_abandonment_data')} catch(e){xhr=e.name==='SecurityError'}
                document.cookie='mailpoet_page_view=1; Path=/';
                return [result,xhr,!navigator.sendBeacon(endpoint,form),!document.cookie.includes('mailpoet_page_view=')];
            });
            assert.deepEqual(stopped,[true,true,true,true]);
            for(const action of ['wpforms_analytics_snapshot','cartflows_save_cart_abandonment_data']) {
                const response=await context.request.post(root.origin+'/wp-admin/admin-ajax.php',{form:{action}});
                assert.equal(response.status(),403);
                assert.equal((await response.json()).data,'kvc_no_consent');
            }
        }
        assert.equal(await page.evaluate(()=>!!window.tracked),full);
        const result = await page.evaluate(async () => {
            const ga = 'https://www.google-analytics.com/';
            fetch(ga+'fetch').catch(()=>{});
            navigator.sendBeacon(ga+'beacon','test');
            try { const x=new XMLHttpRequest(); x.open('GET',ga+'xhr'); x.send(); } catch {}
            new Image().src=ga+'img';
            const frame=document.createElement('iframe');
            frame.src='https://www.youtube.com/embed/dynamic';
            document.body.append(frame);
            document.cookie='_gid=test; Path=/';
            if (window.cookieStore?.set) {
                await cookieStore.set('_gat','test');
                await cookieStore.set({name:'_ga_CASE',value:'test'});
            } else {
                document.cookie='_gat=test; Path=/';
                document.cookie='_ga_CASE=test; Path=/';
            }
            const div=document.createElement('div');
            document.body.append(div);
            div.innerHTML='<iframe src="https://player.vimeo.com/video/123"></iframe><img src="https://www.google-analytics.com/fragment">';
            div.insertAdjacentHTML('beforeend','<iframe src="https://player.vimeo.com/video/345"></iframe>');
            const img=new Image(); img.srcset=ga+'srcset 1x'; document.body.append(img);
            div.style.backgroundImage='url(https://unknown.example.test/csp)';
            div.style.height='10px';
            const denied = [];
            for (const [type,url] of [['WebSocket','wss://unknown.example.test/ws'],['Worker','https://unknown.example.test/w.js'],['EventSource','https://unknown.example.test/stream']]) {
                try { new window[type](url); } catch(e) { if(e.name==='SecurityError' && e.message.includes('gesperrt')) denied.push(type); }
            }
            return denied;
        });
        assert.equal(result.length,3);
        await page.waitForTimeout(600);
        const cookies=(await context.cookies()).map(c=>c.name);
        assert.ok(cookies.includes('wp_woocommerce_session_fixture'));
        for(const name of ['_ga','_gid','_gat','_ga_CASE']) assert.equal(cookies.includes(name),full,name+' '+stage);
        assert.ok(!hits.some(h=>h.includes('example.test')),hits.join(','));
        if(full) {
            for(const path of ['/analytics.js','/fetch','/beacon','/xhr','/img','/fragment','/srcset','/video/123','/video/345','/embed/dynamic','/embed/fixture']) assert.ok(hits.some(h=>h.endsWith(path)),path);
            sibling=await context.newPage();
            await sibling.goto(root.href);
        } else if(stage==='custom') {
            assert.deepEqual(hits.sort(),['www.youtube-nocookie.com/embed/fixture','www.youtube.com/embed/dynamic']);
        } else assert.deepEqual(hits,[]);
        if(stage==='revoke') {
            assert.equal(await sibling.evaluate(()=>!!window.tracked),false);
            await sibling.close(); sibling=null;
        }
        console.log(stage, hits.length, 'intercepted requests');
        hits=[];
    }
    const localRules=await page.evaluate(()=>{
        const config=JSON.parse(document.querySelector('#kvc-runtime').dataset.config);
        return JSON.stringify([config.paths,config.actions]).replaceAll('"','&quot;');
    });
    await page.route(root.origin+'/health-fixture', route => route.fulfill({contentType:'text/html; charset=utf-8',body:
        '<p id="kvc-check-result"></p><script src="/wp-content/plugins/kuesten-consent/assets/enforcement.js" data-local="'+localRules+'" data-runtime="/wp-content/plugins/kuesten-consent/assets/runtime.js"></script>'}));
    await page.goto(root.origin+'/health-fixture');
    await page.waitForFunction(()=>document.querySelector('#kvc-check-result').textContent.length);
    const result=await page.locator('#kvc-check-result').textContent();
    console.log(result);
    assert.match(result,/(?:31 von 31|30 von 30)/);
    assert.deepEqual(errors,[]);
    assert.deepEqual(hits,[]);
} finally { await browser.close(); }
