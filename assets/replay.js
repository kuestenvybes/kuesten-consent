(() => {
    const panel = document.querySelector('#kvc-replay');
    const automatic = Number(kvcReplayConfig.automatic) === 1;
    const run = panel?.querySelector('button');
    const select = panel?.querySelector('select');
    const background = document.getElementById('kvc-background-status') || document.createElement('span');
    if (!('credentialless' in HTMLIFrameElement.prototype) || !window.isSecureContext) {
        if (run) run.disabled = true;
        const message = ' Bitte über HTTPS in einem Browser mit credentialless-Unterstützung öffnen.';
        if (panel) panel.querySelector('output').textContent = message;
        if (automatic) background.textContent = message;
        return;
    }
    let busy = false;

    // Executed inside the opaque sandbox. No WordPress data or nonce is passed into it.
    function observe() {
        const hosts = new Set();
        const channel = new MessageChannel();
        const send = channel.port1.postMessage.bind(channel.port1);
        const observer = new PerformanceObserver(list => {
            for (const entry of list.getEntries()) {
                if (hosts.size >= 100) break;
                try {
                    const url = new URL(entry.name);
                    if (url.protocol === 'https:' && /^[a-z0-9][a-z0-9.-]{0,252}$/.test(url.hostname)
                        && !hosts.has(url.hostname)) {
                        hosts.add(url.hostname);
                        send(url.hostname);
                    }
                } catch { /* skip non-network entries */ }
            }
        });
        observer.observe({type: 'resource', buffered: true});
        parent.postMessage({kvcReady: true}, '*', [channel.port2]);
    }

    async function replay(auto) {
        if (busy) return false;
        busy = true;
        if (run) run.disabled = select.disabled = true;
        const status = auto ? background : panel.querySelector('output');
        let key = auto ? '' : select.value;
        let token = '';
        const request = async fields => {
            const response = await fetch(window.ajaxurl, {
                method: 'POST', signal: AbortSignal.timeout(20000), body: new URLSearchParams({
                    action: 'kvc_replay', _ajax_nonce: kvcReplayConfig.nonce, key, token, ...fields
                })
            });
            const result = await response.json();
            if (!result.success) throw new Error();
            return result.data;
        };
        const frame = document.createElement('iframe');
        const hosts = new Set();
        let port;
        const receive = event => {
            if (!frame.contentWindow || event.source !== frame.contentWindow || event.origin !== 'null') return;
            if (port || event.data?.kvcReady !== true || event.ports.length !== 1) return;
            port = event.ports[0];
            port.onmessage = ({data: host}) => {
                if (hosts.size < 100 && typeof host === 'string' && /^[a-z0-9][a-z0-9.-]{0,252}$/.test(host)) {
                    hosts.add(host);
                    status.textContent = ' Test läuft · ' + hosts.size + ' Ziele';
                }
            };
        };
        try {
            status.textContent = ' Testkopie wird geladen …';
            const task = await request(auto ? {next: '1'} : {});
            if (!task) {
                status.textContent = ' Keine freie Prüfung fällig.';
                return false;
            }
            key = task.key;
            token = task.token;
            const {url, html} = task;
            const base = document.createElement('base');
            base.href = url;
            if (new URL(base.href).protocol !== 'https:') throw new Error();
            frame.credentialless = true;
            frame.setAttribute('sandbox', 'allow-scripts');
            frame.referrerPolicy = 'no-referrer';
            frame.setAttribute('aria-hidden', 'true');
            frame.tabIndex = -1;
            frame.style.cssText = 'position:fixed;left:-2000px;top:0;width:800px;height:500px;pointer-events:none';
            const policy = "default-src 'none'; script-src https: 'unsafe-inline'; connect-src https:; img-src https: data:; style-src https: 'unsafe-inline'; media-src https:; font-src https:; form-action 'none'; base-uri https:";
            frame.srcdoc = '<!doctype html><meta name="referrer" content="no-referrer">' +
                '<meta http-equiv="Content-Security-Policy" content="' + policy + '">' +
                base.outerHTML + '<script>(' + observe.toString() + ')();<\/script>' + html;
            window.addEventListener('message', receive);
            document.body.appendChild(frame);
            status.textContent = ' Test läuft …';
            await new Promise(resolve => setTimeout(resolve, 8000));
            frame.remove();
            if (!port) throw new Error();
            await request({hosts: JSON.stringify([...hosts])});
            status.textContent = ' Test beendet · ' + (Array.from(hosts).join(', ') || 'Keine Ressourcen gemeldet');
            return true;
        } catch {
            if (token) request({failed: '1'}).catch(() => {});
            status.textContent = ' Test unvollständig. Frame-Abruf, Browser und Skriptrichtlinien prüfen.';
        } finally {
            frame.remove();
            port?.close();
            window.removeEventListener('message', receive);
            busy = false;
            if (run) run.disabled = select.disabled = false;
        }
    }

    run?.addEventListener('click', () => replay(false));
    if (automatic) {
        const tick = async () => {
            const progress = await replay(true);
            window.setTimeout(tick, progress ? 3000 : 120000);
        };
        window.setTimeout(tick, 2500);
    }
})();
