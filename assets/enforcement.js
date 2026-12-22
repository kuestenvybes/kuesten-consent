// Run the production hooks in an empty document. No live provider URLs or visitor choices.
(async () => {
    const output = document.getElementById('kvc-check-result');
    const src = document.currentScript.dataset.runtime;
    const [paths,actions] = JSON.parse(document.currentScript.dataset.local || '[{},{}]');
    const frame = document.createElement('iframe');
    frame.hidden = true;
    frame.title = 'Lokaler Sperrtest';
    document.body.append(frame);
    const doc = frame.contentDocument;
    const win = frame.contentWindow;
    const key = 'kvc_test_' + Math.random().toString(36).slice(2);
    const failed = [];
    let total = 0;
    function check(ok, label) {
        total++;
        if (!ok) failed.push(label);
    }
    try {
        // Never send a simulated visitor event, even if a rule fails.
        win.fetch = async () => ({ok:true});
        const local = Object.fromEntries([...Object.values(paths),...Object.values(actions)].map(id=>[id,{hosts:[],allowed:true}]));
        const script = doc.createElement('script');
        script.dataset.config = JSON.stringify({selfTest:true, cookiePrefixes:[], measure:[],
            paths, actions, rules:{...local,probe:{allowed:false, hosts:['blocked.invalid'], cookies:[key]}}});
        script.src = src;
        await new Promise((resolve,reject) => {
            const timer = setTimeout(reject, 5000);
            script.onload = () => { clearTimeout(timer); resolve(); };
            script.onerror = reject;
            doc.head.append(script);
        });
        // Positive control: a cookie-disabled browser cannot verify cookie filtering.
        const has = name => doc.cookie.split(';').some(part => part.trim().startsWith(name + '='));
        doc.cookie = key + '_ok=1; Path=/; Max-Age=10; SameSite=Strict';
        check(has(key + '_ok'), 'Cookie-Kontrolle');
        doc.cookie = key + '=1; Path=/; Max-Age=10; SameSite=Strict';
        check(!has(key), 'document.cookie');
        if (win.cookieStore?.set) {
            await win.cookieStore.set({name:key,value:'1',expires:Date.now()+10000});
            check(!has(key), 'Cookie Store');
        }
        const test = doc.createElement('iframe');
        test.src = 'https://blocked.invalid/video';
        check(!test.hasAttribute('src'), 'Frame');
        const node = doc.createElement('div');
        node.insertAdjacentHTML('beforeend','<iframe src="https://unknown.invalid/"></iframe>');
        check(node.firstChild && !node.firstChild.hasAttribute('src'), 'HTML-Fragmente');
        const img = doc.createElement('img');
        // Use a detached template to avoid a remote request if a hook is missing.
        const template = doc.createElement('template');
        template.content.append(img);
        img.srcset = 'https://blocked.invalid/image 1x';
        check(!img.hasAttribute('srcset'), 'srcset');
        const request = new win.XMLHttpRequest();
        try { request.open('GET','https://blocked.invalid/'); } catch {}
        check(request.readyState === 0, 'XMLHttpRequest');
        const probes = Object.entries(paths).concat(Object.entries(actions)
            .map(([action,id])=>['/wp-admin/admin-ajax.php?action='+action,id]));
        for (const grant of [true,false]) {
            if (!grant) win.dispatchEvent(new win.CustomEvent('kvc:restrict',{detail:{}}));
            for (const [url,id] of probes) {
                const sent = await win.fetch(url).then(()=>true,()=>false);
                check(sent===grant,id+' '+(grant?'Freigabe':'Widerruf'));
            }
        }
        output.textContent = (total-failed.length) + ' von ' + total + ' lokalen Prüfungen bestanden.' +
            (failed.length ? ' Prüfen – ' + failed.join(', ') : '') + (win.cookieStore?.set ? '' : ' Cookie Store nicht verfügbar.');
    } catch {
        output.textContent = 'Browser-Selbsttest unvollständig. Skriptfreigabe und Cookie-Einstellungen prüfen.';
    } finally {
        try {
            for (const name of [key, key + '_ok']) doc.cookie = name + '=; Path=/; Max-Age=0';
        } finally { frame.remove(); }
    }
})();
