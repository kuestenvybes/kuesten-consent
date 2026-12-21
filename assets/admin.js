(() => {
    const run = document.querySelector('.kvc-run');
    if (!run) return;
    const status = document.querySelector('.kvc-hero output');
    run.addEventListener('click', async () => {
        run.disabled = true;
        status.textContent = 'Inhalte werden geprüft …';
        try {
            let more = true;
            while (more) {
                const response = await fetch(window.ajaxurl, {
                    method: 'POST',
                    body: new URLSearchParams({action: 'kvc_scan', _ajax_nonce: run.dataset.nonce})
                });
                const result = await response.json();
                if (!result.success || result.data.error) throw new Error();
                if (result.data.busy) {
                    status.textContent = 'Eine Analyse läuft bereits. Aktualisiere die Seite in Kürze.';
                    return;
                }
                status.textContent = result.data.count + ' Inhalte geprüft';
                more = result.data.more;
            }
            location.reload();
        } catch {
            status.textContent = 'Analyse unterbrochen. Bitte Seite aktualisieren und erneut starten.';
        } finally {
            run.disabled = false;
        }
    });
})();

(() => {
    const rules = document.getElementById('kvc-rules');
    if (!rules) return;
    const items = document.getElementById('kvc-items');
    const add = document.getElementById('kvc-add');
    const fields = {
        name: 'Dienstname', id: 'Kennung', category: 'Kategorie', provider: 'Anbieter',
        purpose: 'Zweck', recipients: 'Empfänger', duration: 'Speicherdauer',
        privacy: 'Datenschutz-URL', hosts: 'Hosts oder Pfade', cookies: 'Cookie-Namen'
    };
    let next = 0;

    function edit(rule, expanded = false) {
        const index = next++;
        const card = document.createElement('details');
        const title = document.createElement('summary');
        title.textContent = rule.name || 'Neuer Dienst';
        const grid = document.createElement('div');
        grid.className = 'kvc-editor';
        const inputs = {};
        for (const [key, caption] of Object.entries(fields)) {
            const label = document.createElement('label');
            label.textContent = caption;
            const field = document.createElement(key === 'category' ? 'select' : 'input');
            if (key === 'category') {
                for (const category of ['Statistik', 'Marketing', 'Externe Medien', 'Komfort', 'Erforderlich']) {
                    field.add(new Option(category, category));
                }
            }
            if (key === 'privacy') field.type = 'url';
            if (key === 'id') {
                field.maxLength = 40;
                field.pattern = '[a-z0-9_\\-]+';
                field.title = 'Kleinbuchstaben, Zahlen, Unterstriche und Bindestriche';
            }
            field.name = 'kvc_settings[items][' + index + '][' + key + ']';
            field.required = !['privacy', 'hosts', 'cookies'].includes(key);
            field.value = Array.isArray(rule[key]) ? rule[key].join(', ') : (rule[key] ?? field.value);
            inputs[key] = field;
            label.append(field);
            grid.append(label);
        }
        inputs.name.addEventListener('input', () => {
            title.textContent = inputs.name.value || 'Neuer Dienst';
        });
        card.addEventListener('invalid', () => { card.open = true; }, true);
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'button-link-delete';
        remove.textContent = 'Dienst entfernen';
        remove.addEventListener('click', () => card.remove());
        card.append(title, grid, remove);
        card.open = expanded;
        items.append(card);
        if (expanded) inputs.name.focus();
    }

    JSON.parse(rules.value).forEach(rule => edit(rule));
    const marker = document.createElement('input');
    marker.type = 'hidden';
    marker.name = 'kvc_settings[editor]';
    marker.value = '1';
    rules.after(marker);
    rules.disabled = true;
    rules.hidden = true;
    add.hidden = false;
    add.addEventListener('click', () => edit({}, true));
    for (const button of document.querySelectorAll('[data-kvc-host]')) {
        button.addEventListener('click', () => {
            const host = button.dataset.kvcHost;
            edit({ hosts: [host], id: host.replaceAll('.', '-').slice(0, 40) }, true);
        });
    }
})();

(() => {
    const panel = document.querySelector('#kvc-network > details');
    if (!panel) return;
    const input = panel.querySelector('input');
    const status = panel.querySelector('[role=status]');
    const button = panel.querySelector('button');
    let hosts = [];
    input.addEventListener('change', async () => {
        button.hidden = true;
        hosts = [];
        status.textContent = '';
        const file = input.files[0];
        if (!file) return;
        if (file.size > 32 * 1024 * 1024) {
            status.textContent = 'Bitte eine Datei bis 32 MB verwenden.';
            return;
        }
        try {
            const entries = JSON.parse(await file.text()).log.entries;
            if (file !== input.files[0]) return;
            if (!Array.isArray(entries)) throw new Error();
            const domains = new Set();
            for (const entry of entries) {
                let url;
                try {
                    url = new URL(entry.request.url);
                } catch {
                    continue;
                }
                if (!['http:', 'https:'].includes(url.protocol) || url.hostname === location.hostname) continue;
                if (/^(?:[a-z0-9-]+\.)+[a-z]{2,63}$/.test(url.hostname)) domains.add(url.hostname);
            }
            hosts = [...domains].slice(0, 100);
            status.textContent = hosts.length ? hosts.join(' · ') : 'Keine externen Hosts gefunden.';
            button.hidden = !hosts.length;
        } catch {
            status.textContent = 'Die Datei enthält kein lesbares HAR-Protokoll.';
        }
    });
    button.addEventListener('click', async () => {
        const body = new URLSearchParams({action: 'kvc_network', _ajax_nonce: button.dataset.nonce});
        for (const host of hosts) body.append('hosts[]', host);
        button.disabled = true;
        try {
            const result = await fetch(window.ajaxurl, {method: 'POST', body});
            if (!(await result.json()).success) throw new Error();
            location.reload();
        } catch {
            status.textContent = 'Übernahme fehlgeschlagen. Bitte die Seite neu laden.';
            button.disabled = false;
        }
    });
})();

(() => {
    const panel = document.querySelector('.kvc-appearance');
    if (!panel) return;
    const preview = panel.querySelector('.kvc-preview');
    function refresh() {
        const value = key => panel.querySelector('[name="kvc_icon[' + key + ']"]').value;
        const [vertical, horizontal] = value('position').split('-');
        for (const picture of preview.children) {
            picture.hidden = picture.dataset.picture !== value('symbol');
            picture.style.inset = 'auto';
            picture.style[vertical] = Math.min(200, Number(value('y'))) + 'px';
            picture.style[horizontal] = Math.min(120, Number(value('x'))) + 'px';
            picture.style.width = picture.style.height = Math.min(60, Number(value('size'))) + 'px';
            picture.style.color = value('color');
            const [r, g, b] = value('color').slice(1).match(/../g).map(hex => parseInt(hex, 16));
            picture.style.background = 299 * r + 587 * g + 114 * b > 145000 ? '#142824' : '#ffffff';
        }
    }
    panel.addEventListener('input', refresh);
    refresh();
})();

(() => {
    const panel = document.querySelector('#kvc-replay');
    if (!panel) return;
    const run = panel.querySelector('button');
    const select = panel.querySelector('select');
    const status = panel.querySelector('output');
    if (!('credentialless' in HTMLIFrameElement.prototype) || !window.isSecureContext) {
        run.disabled = true;
        status.textContent = ' Bitte über HTTPS in einem Browser mit credentialless-Unterstützung öffnen.';
        return;
    }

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

    run.addEventListener('click', async () => {
        run.disabled = select.disabled = true;
        const key = select.value;
        const request = async fields => {
            const response = await fetch(window.ajaxurl, {
                method: 'POST', body: new URLSearchParams({
                    action: 'kvc_replay', _ajax_nonce: panel.dataset.nonce, key, ...fields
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
            const {url, html} = await request({});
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
            panel.appendChild(frame);
            status.textContent = ' Test läuft …';
            await new Promise(resolve => setTimeout(resolve, 8000));
            frame.remove();
            if (!port) throw new Error();
            await request({hosts: JSON.stringify([...hosts])});
            status.textContent = ' Test beendet · ' + (Array.from(hosts).join(', ') || 'Keine Ressourcen gemeldet');
        } catch {
            status.textContent = ' Test unvollständig. Frame-Abruf, Browser und Skriptrichtlinien prüfen.';
        } finally {
            frame.remove();
            port?.close();
            window.removeEventListener('message', receive);
            run.disabled = select.disabled = false;
        }
    });
})();
