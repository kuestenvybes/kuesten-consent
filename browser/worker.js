const origins = ['https://*/*', 'http://*/*'];
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));

async function admin(tabId, origin, command, payload) {
    const [response] = await chrome.scripting.executeScript({
        target: {tabId},
        args: [origin, command, payload ?? null],
        func: async (expected, task, data) => {
            const panel = document.querySelector('#kvc-desktop');
            if (location.origin !== expected || !panel) return null;
            const endpoint = new URL(panel.dataset.endpoint);
            if (endpoint.origin !== expected || !endpoint.pathname.endsWith('/wp-admin/admin-ajax.php')) return null;
            const output = panel.querySelector('output');
            if (task === 'status') {
                output.textContent = data;
                return true;
            }
            const body = new URLSearchParams({action: 'kvc_frame_scan', _ajax_nonce: panel.dataset.nonce});
            if (task === 'targets') body.set('targets', '1');
            else body.set('report', JSON.stringify(data));
            const result = await fetch(endpoint, {method: 'POST', body, redirect: 'error'});
            if (!result.ok) return null;
            const json = await result.json();
            return json.success ? (json.data ?? true) : null;
        }
    });
    if (!response?.result) throw new Error('Healthcheck nicht verfügbar');
    return response.result;
}

// Chrome runs this isolated function inside each permitted document, including remote frames.
function resources() {
    if (window === window.top || !['https:', 'http:'].includes(location.protocol)) return null;
    const hosts = new Set();
    for (const entry of performance.getEntriesByType('resource')) {
        try {
            const url = new URL(entry.name);
            if (['https:', 'http:'].includes(url.protocol)) hosts.add(url.hostname);
        } catch {
            // Skip resources without a network URL.
        }
        if (hosts.size > 100) break;
    }
    return {source: location.hostname, targets: [...hosts]};
}

async function visit(tabId, url, pairs, report) {
    if ((await chrome.tabs.get(tabId)).active) throw new Error('Prüftab wurde aktiviert');
    await chrome.tabs.update(tabId, {url: url.href});
    const deadline = Date.now() + 18000;
    let loaded = false;
    while (Date.now() < deadline) {
        await wait(300);
        const tab = await chrome.tabs.get(tabId);
        if (tab.active) throw new Error('Prüftab wurde aktiviert');
        if (tab.status !== 'complete' || tab.pendingUrl) continue;
        if (!tab.url || new URL(tab.url).origin !== url.origin) return false;
        loaded = true;
        break;
    }
    if (!loaded) return false;
    await chrome.scripting.executeScript({
        target: {tabId}, args: [url.origin],
        func: expected => {
            if (location.origin !== expected) return;
            for (const frame of [...document.querySelectorAll('iframe[loading="lazy"]')].slice(0, 20)) {
                frame.loading = 'eager';
            }
        }
    });
    await wait(3500);
    const current = await chrome.tabs.get(tabId);
    if (!current.url || current.active || new URL(current.url).origin !== url.origin) return false;
    const frames = await chrome.scripting.executeScript({target: {tabId, allFrames: true}, func: resources});
    for (const {result} of frames) {
        if (!result) continue;
        for (const target of result.targets) {
            const pair = [result.source, target];
            if (!pair.every(host => /^[a-z0-9][a-z0-9.-]{0,252}$/.test(host))) continue;
            const key = pair.join('>');
            if (pairs.size < 100) pairs.set(key, pair);
            else if (!pairs.has(key)) report.limited = true;
        }
    }
    return true;
}

let busy = false;
async function scan(tab) {
    if (busy || !tab.url) return;
    const page = new URL(tab.url);
    if (!page.pathname.endsWith('/wp-admin/options-general.php') || page.searchParams.get('page') !== 'kuesten-consent') {
        await chrome.action.setBadgeText({tabId: tab.id, text: 'WP?'});
        return;
    }
    busy = true;
    let child;
    const status = text => admin(tab.id, page.origin, 'status', text);
    try {
        if (!await chrome.permissions.request({origins})) {
            await status('Für die Analyse werden Leserechte für die eingebetteten Websites benötigt.');
            return;
        }
        await chrome.action.setBadgeText({tabId: tab.id, text: ''});
        const urls = await admin(tab.id, page.origin, 'targets');
        const pairs = new Map();
        const report = {pages: 0, failed: 0, limited: urls.length >= 100};
        child = await chrome.tabs.create({active: false, url: 'about:blank', windowId: tab.windowId});
        for (const value of urls.slice(0, 100)) {
            const url = new URL(value);
            if (url.origin !== page.origin || url.username || url.password) {
                ++report.failed;
                continue;
            }
            await status('Frame-Analyse läuft · Seite ' + (report.pages + report.failed + 1) + ' von ' + urls.length);
            if (await visit(child.id, url, pairs, report)) ++report.pages;
            else ++report.failed;
        }
        report.pairs = [...pairs.values()];
        await admin(tab.id, page.origin, 'save', report);
        await chrome.tabs.reload(tab.id);
    } catch {
        await status('Scan unterbrochen. Healthcheck geöffnet und Prüftab im Hintergrund lassen.').catch(() => {});
        await chrome.action.setBadgeText({tabId: tab.id, text: '!'}).catch(() => {});
    } finally {
        if (child) {
            const current = await chrome.tabs.get(child.id).catch(() => null);
            if (current && !current.active) await chrome.tabs.remove(child.id).catch(() => {});
        }
        busy = false;
    }
}
chrome.action.onClicked.addListener(scan);
