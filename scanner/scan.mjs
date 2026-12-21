import { chromium } from 'playwright-core';
import { setTimeout as delay } from 'node:timers/promises';

const endpoint = new URL(process.env.KVC_ENDPOINT);
const token = process.env.KVC_FRAME_TOKEN;
delete process.env.KVC_FRAME_TOKEN;
const loopback = ['localhost', '127.0.0.1', '[::1]'].includes(endpoint.hostname);
if (endpoint.protocol !== 'https:' && !(loopback && endpoint.protocol === 'http:')) {
    throw new Error('KVC_ENDPOINT benötigt HTTPS oder eine lokale Loopback-Adresse.');
}
if (!token || token.length < 32 || endpoint.username || endpoint.password) {
    throw new Error('Scanner-Konfiguration prüfen.');
}

async function exchange(fields) {
    const response = await fetch(endpoint, {
        method: 'POST', redirect: 'error', signal: AbortSignal.timeout(30000),
        headers: {'X-KVC-Scanner': token},
        body: new URLSearchParams({action: 'kvc_frame_scan', ...fields})
    });
    if (!response.ok) throw new Error('WordPress HTTP ' + response.status);
    const result = await response.json();
    if (!result.success) throw new Error('WordPress hat den Bericht abgelehnt.');
    return result.data;
}

function httpUrl(value) {
    try {
        const url = new URL(value);
        if (['http:', 'https:'].includes(url.protocol)) return url;
    } catch {
        // Documents such as about:blank have no HTTP host.
    }
}

async function scan() {
    const urls = await exchange({targets: '1'});
    const pairs = new Map();
    const lifetimes = new Map();
    const report = {pages: 0, failed: 0, limited: urls.length >= 100};
    const browser = await chromium.launch({
        executablePath: process.env.KVC_CHROME, chromiumSandbox: true,
        channel: process.env.KVC_CHROME ? undefined : 'chrome'
    });
    try {
        for (const value of urls.slice(0, 100)) {
            const url = httpUrl(value);
            if (!url || url.origin !== endpoint.origin || url.username || url.password) {
                report.failed++;
                continue;
            }
            const context = await browser.newContext({acceptDownloads: false, serviceWorkers: 'block'});
            try {
                const page = await context.newPage();
                await context.route('**/*', route => {
                    const request = route.request();
                    if (request.isNavigationRequest()) {
                        let frame;
                        try {
                            frame = request.frame();
                        } catch {
                            return route.continue();
                        }
                        if (!frame.parentFrame() && httpUrl(request.url())?.origin !== endpoint.origin) {
                            return route.abort();
                        }
                    }
                    return route.continue();
                });
                page.on('request', request => {
                    const dest = httpUrl(request.url());
                    if (!dest) return;
                    let frame;
                    try {
                        frame = request.frame();
                    } catch {
                        return;
                    }
                    // A frame navigation is initiated by the containing document.
                    if (request.isNavigationRequest()) frame = frame.parentFrame();
                    while (frame && frame !== page.mainFrame()) {
                        const source = httpUrl(frame.url());
                        if (source && source.origin !== endpoint.origin) {
                            const pair = [source.hostname, dest.hostname];
                            if (!pair.every(host => /^[a-z0-9][a-z0-9.-]*$/.test(host))) return;
                            const key = pair.join('>');
                            if (pairs.size < 100) pairs.set(key, pair);
                            else if (!pairs.has(key)) report.limited = true;
                            return;
                        }
                        frame = frame.parentFrame();
                    }
                });
                const response = await page.goto(url.href, {waitUntil: 'domcontentloaded', timeout: 25000});
                if (!response?.ok()) throw new Error('Page unavailable');
                await page.waitForTimeout(1000);
                for (const frame of (await page.locator('iframe').all()).slice(0, 20)) {
                    await frame.scrollIntoViewIfNeeded({timeout: 750}).catch(() => {});
                }
                await page.waitForTimeout(3000);
                // Fresh, anonymous context. Include HttpOnly and frame cookies but never send values or paths.
                for (const {domain, name, expires} of await context.cookies()) {
                    const host = domain.replace(/^\./, '');
                    if (!/^[a-z0-9.-]{1,253}$/.test(host) || !/^[a-zA-Z0-9_.-]{1,80}$/.test(name) ||
                        /^(wp_|wordpress_|wp-|woocommerce_|kvc_choice_)/i.test(name) ||
                        /[a-f0-9]{16,}|\d{8,}|[A-Za-z0-9]{32,}/i.test(name)) continue;
                    const seconds = expires === -1 ? -1 : Math.max(0, Math.ceil(expires - Date.now() / 1000));
                    if (seconds && lifetimes.size < 40) lifetimes.set(host + ':' + name, {host, name, seconds, source: 'scanner'});
                }
                report.pages++;
            } catch {
                report.failed++;
            } finally {
                await context.close();
            }
        }
    } finally {
        await browser.close();
    }
    report.lifetimes = [...lifetimes.values()];
    report.pairs = [...pairs.values()];
    await exchange({report: JSON.stringify(report)});
    console.log(new Date().toISOString(), report.pages, 'Seiten,', report.failed, 'Fehler,', pairs.size, 'Frame-Verbindungen');
    if (!report.pages) throw new Error('Keine Seite geladen');
}

const watch = process.argv.includes('--watch');
do {
    try {
        await scan();
    } catch (error) {
        console.error('Frame-Scan fehlgeschlagen:', error.message.split('\n')[0]);
        if (!watch) process.exitCode = 1;
    }
    if (watch) await delay(86400000);
} while (watch);
