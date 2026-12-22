// Runs on the cooperating frame origin. No network requests or cookie writes.
(() => {
    if (window.parent === window || window.parent !== window.top || !window.isSecureContext ||
        self.origin === 'null' || location.protocol !== 'https:' || !window.cookieStore) return;
    const parents = JSON.parse(document.currentScript.dataset.kvcParents || '{}');
    const origins = Object.keys(parents).filter(origin => /^https:\/\/(?:[a-z0-9-]+\.)+[a-z]{2,63}$/.test(origin));
    if (!origins.length) return;
    let connected = false;
    function connect(event) {
        if (connected || event.source !== window.parent || !origins.includes(event.origin) ||
            event.data?.type !== 'kvc:measure:1' || event.ports.length !== 1 || !Array.isArray(event.data.names)) return;
        const names = parents[event.origin].slice(0, 12).filter(name =>
            /^[a-zA-Z0-9_.-]{1,64}$/.test(name) && !/^(?:wp[-_]|wordpress|woocommerce_|kvc_|phpsessid$)/i.test(name)
            && event.data.names.includes(name));
        if (!names.length) return;
        connected = true;
        window.removeEventListener('message', connect);
        const port = event.ports[0];
        let count = 0;
        let closed = false;
        async function read(name, source) {
            if (closed || count >= 40) return;
            count++;
            try {
                const matches = await window.cookieStore.getAll({name});
                if (closed || matches.length !== 1 || matches[0].name !== name) return;
                const expires = matches[0].expires;
                const seconds = expires === null ? -1 : Math.ceil((expires - Date.now()) / 1000);
                if (Number.isSafeInteger(seconds) && (expires === null || seconds > 0)) {
                    port.postMessage({name, source, seconds});
                }
            } catch { /* Storage denied or unavailable. */ }
        }
        function change(event) {
            for (const {name} of event.changed) if (names.includes(name)) void read(name, 'change');
        }
        function close() {
            closed = true;
            window.cookieStore.removeEventListener('change', change);
            port.postMessage({type: 'kvc:close:1'});
            port.close();
        }
        window.addEventListener('pagehide', close, {once: true});
        port.onmessage = close;
        window.cookieStore.addEventListener('change', change);
        for (const name of names) void read(name, 'initial');
    }
    window.addEventListener('message', connect);
    function hello() {
        if (connected) return;
        const referrer = document.referrer && new URL(document.referrer).origin;
        for (const origin of origins) {
            if (!referrer || referrer === origin) window.parent.postMessage({type: 'kvc:ready:1'}, origin);
        }
    }
    hello();
    window.addEventListener('load', hello, {once: true});
    setTimeout(hello, 1200);
})();
