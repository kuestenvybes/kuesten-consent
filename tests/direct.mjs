import {chromium} from '../scanner/node_modules/playwright-core/index.mjs';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const root='http://127.0.0.1:8899/';
const log=async ()=>(await readFile(process.env.KVC_GATE_LOG,'utf8')).split('\n').filter(Boolean);
const b=await chromium.launch({channel:'chrome',chromiumSandbox:true});
try {
    const p=await b.newPage();
    await p.route('**/*',r=>r.request().url().startsWith(root)?r.continue():r.abort());
    let last=await log();
    for(const mode of ['initial','reject','custom','accept','reject']) {
        if(mode==='initial') await p.goto(root+'?mixed_test=1&direct_test=1');
        else {
            const ui=p.locator('#kvc-interface');
            if(!await ui.locator('dialog').isVisible()) await ui.locator('.kvc-float').click();
            if(mode==='custom') await ui.locator('input[name=iawp]').evaluate(x=>x.click());
            await Promise.all([p.waitForEvent('load'),ui.locator(mode==='custom'?'.kvc-save':'[data-kvc-decision='+mode+']').click()]);
        }
        const now=await log(),hits=now.slice(last.length);
        last=now;
        const route=await p.evaluate(()=>window.iawpRoute);
        const permitted=['custom','accept'].includes(mode);
        const res=await p.request.post(root+'wp-admin/admin-ajax.php?action=kvc_iawp_click',{headers:{Origin:root.slice(0,-1)},data:{}});
        console.log(mode,hits,res.status(),route);
        assert.equal(res.status(),permitted?422:403);
        if(permitted)assert.match(route,/kvc_iawp_click/);else assert.equal(route,undefined);
        assert.equal(hits.filter(x=>x==='/essential').length,3);
        assert.equal(hits.filter(x=>x==='/matomo.php').length,mode==='accept'?3:0);
    }
}finally{await b.close()}
