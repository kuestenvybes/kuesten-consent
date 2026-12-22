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
        if (rule.id) card.id = 'kvc-edit-' + rule.id;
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
            edit({ ...JSON.parse(button.dataset.kvcDraft || '{}'), hosts: [host], id: host.replaceAll('.', '-').slice(0, 40) }, true);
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
    const activity = document.getElementById('kvc-activity');
    if (!activity) return;
    activity.addEventListener('click', event => {
        const link = event.target.closest('a[href^="#kvc-edit-"]');
        if (!link) return;
        const editor = document.getElementById(link.hash.slice(1));
        if (!editor) return;
        event.preventDefault();
        editor.open = true;
        editor.scrollIntoView({block: 'start'});
        editor.querySelector('input:not([type="hidden"])')?.focus({preventScroll: true});
    });
})();
