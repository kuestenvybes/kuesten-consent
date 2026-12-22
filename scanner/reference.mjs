import { chromium } from 'playwright-core';
import { writeFile } from 'node:fs/promises';

// Fixed public demo videos only. No site URLs, user input, credentials or profile reuse.
const players = {
    'www.youtube.com': '/embed/M7lc1UVf-VE',
    'www.youtube-nocookie.com': '/embed/M7lc1UVf-VE',
    'player.vimeo.com': '/video/76979871'
};
const origin = 'https://publisher.test/';
const browser = await chromium.launch({channel:'chrome', chromiumSandbox:true});
const report = {time:Math.floor(Date.now()/1000), chrome:browser.version(), players:{}};
try {
    await Promise.all(Object.entries(players).map(async ([host,path]) => {
        const url = 'https://' + host + path;
        const context = await browser.newContext({serviceWorkers:'block',acceptDownloads:false});
        const page = await context.newPage();
        const result = report.players[host] = {loaded:false, cookies:[]};
        let ok = false;
        page.on('response', r => {
            if (r.url() === url && r.ok() && r.request().resourceType() === 'document') ok = true;
        });
        await page.route(origin, route => route.fulfill({contentType:'text/html',
            body:'<iframe width="720" height="405" src="'+url+'"></iframe>'}));
        try {
            await page.goto(origin,{timeout:30000});
            await page.waitForTimeout(8000);
            if (!ok || !page.frames().some(f => f.url() === url && f.parentFrame() === page.mainFrame())) return;
            result.loaded = true;
            const cookies = await context.cookies();
            const now = Date.now()/1000;
            for (const {name,domain,expires,httpOnly,partitionKey} of cookies) {
                if (!/^[a-zA-Z0-9_.-]{1,80}$/.test(name) ||
                    !/(^|\.)(youtube\.com|youtube-nocookie\.com|vimeo\.com)$/.test(domain)) continue;
                if (expires !== -1 && expires <= now) continue;
                result.cookies.push({name,domain,seconds:expires === -1 ? -1 : Math.ceil(expires-now),
                    httpOnly,partitioned:Boolean(partitionKey)});
            }
        } finally { await context.close(); }
    }));
} finally { await browser.close(); }
if (!Object.values(report.players).some(r => r.loaded)) throw Error('No player document loaded');
await writeFile(new URL('../data/players.json',import.meta.url), JSON.stringify(report,null,2)+'\n');
