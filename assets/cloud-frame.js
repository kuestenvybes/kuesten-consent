(async ({ page }) => {
    const target = "__KVC_FRAME__";
    const hosts = new Set();
    let limited = false;
    await page.setContent('<iframe title="Test" sandbox="allow-scripts allow-same-origin" referrerpolicy="no-referrer" width="960" height="540"></iframe>');
    const frame = page.mainFrame().childFrames()[0];
    if (!frame) return { loaded: false };
    page.on('request', request => {
        try {
            const owner = request.frame();
            if (owner === page.mainFrame() || (owner === frame && request.isNavigationRequest())) return;
            const url = new URL(request.url());
            if (!['https:', 'http:'].includes(url.protocol)) return;
            if (!/^[a-z0-9][a-z0-9.-]{0,252}$/.test(url.hostname)) return;
            if (hosts.size < 100) hosts.add(url.hostname);
            else if (!hosts.has(url.hostname)) limited = true;
        } catch { /* Requests without a frame cannot be attributed. */ }
    });
    try {
        const response = await frame.goto(target, {waitUntil: 'domcontentloaded', timeout: 8500});
        if (!response?.ok()) return {loaded: false};
        await page.waitForTimeout(6000);
        if (frame.isDetached() || !frame.url().startsWith('https://')) return {loaded: false};
        return {loaded: true, hosts: [...hosts], limited};
    } catch {
        return {loaded: false};
    }
})
