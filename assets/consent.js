(() => {
    const controls = document.getElementById('kvc-interface');
    if (!controls) return;

    const dialog = controls.querySelector('dialog');
    const form = controls.querySelector('form');
    const heading = controls.querySelector('#kvc-title');
    const error = controls.querySelector('.kvc-error');
    let opener;

    function updateCounts() {
        for (const section of form.querySelectorAll('.kvc-category')) {
            const count = section.querySelector('.kvc-count');
            const total = section.querySelectorAll('input:enabled').length;
            if (count && total) {
                count.textContent = section.querySelectorAll('input:checked').length + ' von ' + total + ' erlaubt';
            }
        }
    }

    form.addEventListener('change', updateCounts);

    function open(button, ids = []) {
        opener = button;
        form.reset();
        updateCounts();
        error.hidden = true;
        form.querySelector('.kvc-services').scrollTop = 0;
        dialog.showModal();
        const match = Array.from(form.querySelectorAll('input[type="checkbox"]:enabled'))
            .find(input => ids.includes(input.name));
        (match || heading).focus();
    }

    let channel;
    try {
        channel = new BroadcastChannel('kvc:' + controls.dataset.cookie);
    } catch { /* Storage restrictions can disable cross-tab notifications. */ }
    const restrict = choices => window.dispatchEvent(new CustomEvent('kvc:restrict', {detail:choices}));
    channel?.addEventListener('message', event => {
        if (event.data !== 'changed') return;
        restrict({});
        location.reload();
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            restrict({});
            location.reload();
        }
    });
    let saving = false;
    async function save(action) {
        if (saving) return;
        saving = true;
        form.setAttribute('aria-busy', 'true');
        error.hidden = true;
        const choices = Object.create(null);
        for (const input of form.querySelectorAll('input[type="checkbox"]')) {
            choices[input.name] = !input.disabled && (action === 'accept' || (action === 'custom' && input.checked));
        }
        const revoked = Array.from(form.querySelectorAll('input[type="checkbox"]:enabled'))
            .some(input => input.defaultChecked && !choices[input.name]);
        if (revoked) restrict(choices);
        const { cookie, version, path, age, endpoint, nonce, previous } = controls.dataset;
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        const expires = cookie + '=; Path=' + path + '; Max-Age=0; SameSite=Lax' + secure;
        try {
            const response = await fetch(endpoint, {
                method: 'POST', mode: 'same-origin', headers: {'X-KVC': '1'},
                body: new URLSearchParams({
                    action: 'kvc_record', _ajax_nonce: nonce, selection: JSON.stringify(choices),
                    policy: version, mode: action, previous, event: controls.dataset.event
                }),
                signal: AbortSignal.timeout(12000)
            });
            const result = await response.json();
            if (!result.success || !/^[a-f0-9]{64}$/.test(result.data.token)) throw new Error();
            const entry = cookie + '=' + result.data.token;
            document.cookie = entry + '; Path=' + path + '; Max-Age=' + age + '; SameSite=Lax' + secure;
            if (!document.cookie.split('; ').includes(entry)) throw new Error();
        } catch {
            saving = false;
            form.removeAttribute('aria-busy');
            error.textContent = 'Speichern fehlgeschlagen. Bitte die Seite neu laden und erneut versuchen.';
            error.hidden = false;
            if (previous && action !== 'accept') {
                document.cookie = expires;
                channel?.postMessage('changed');
                location.reload();
            }
            return;
        }
        if (revoked) channel?.postMessage('changed');
        for (const [name, owner] of Object.entries(JSON.parse(controls.dataset.cleanup))) {
            if (choices[owner]) continue;
            for (const scope of new Set(['/', path])) {
                const expired = name + '=; Max-Age=0; Path=' + scope + '; SameSite=Lax' + secure;
                document.cookie = expired;
                const labels = location.hostname.split('.');
                while (labels.length > 1 && !/^[0-9.]+$/.test(location.hostname)) {
                    document.cookie = expired + '; Domain=' + labels.join('.');
                    labels.shift();
                }
            }
        }
        location.reload();
    }

    controls.hidden = false;
    for (const button of document.querySelectorAll('[data-kvc-open]')) {
        button.hidden = false;
        button.addEventListener('click', () => open(button));
    }
    for (const embed of document.querySelectorAll('[data-kvc-blocked="embed"]')) {
        const placeholder = document.createElement('button');
        placeholder.type = 'button';
        placeholder.className = 'kvc-open kvc-embed';
        const ids = (embed.dataset.kvcServices || '').split(' ');
        const names = Array.from(form.querySelectorAll('.kvc-service'))
            .filter(card => ids.includes(card.querySelector('input')?.name))
            .map(card => card.querySelector('h4').textContent);
        placeholder.textContent = (names.join(' · ') || 'Externer Inhalt') + ' – Datenschutzeinstellungen öffnen';
        placeholder.addEventListener('click', () => open(placeholder, ids));
        embed.after(placeholder);
    }
    for (const button of form.querySelectorAll('[data-kvc-decision]')) {
        button.addEventListener('click', () => save(button.dataset.kvcDecision));
    }
    for (const button of form.querySelectorAll('[data-kvc-dismiss]')) {
        button.addEventListener('click', () => dialog.close());
    }
    form.addEventListener('submit', event => {
        event.preventDefault();
        save('custom');
    });
    dialog.addEventListener('close', () => opener?.focus());
    if (controls.dataset.prompt === '1') {
        open(controls.querySelector('.kvc-float'));
    }
})();
