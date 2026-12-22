(() => {
    const config = JSON.parse(document.currentScript.dataset.config);
    const rules = Object.entries(config.rules);
    const reported = new Set();
    let pending = [], lifetimes = [];
    let timer;
    const blocks = new Set();
    function logBlock(channel, id = 'unknown') {
        if (config.selfTest || blocks.size >= 40) return;
        blocks.add(channel + '|' + id);
        timer ??= setTimeout(flush, 350);
    }

    function cookieBlocked(name) {
        if (!name || config.protected?.includes(name) ||
            /^(?:wp_woocommerce_session_|wp-settings-(?:time-)?[0-9]+$|woocommerce_(?:cart_hash|items_in_cart)$|wp_lang$|kvc_choice_)/.test(name)) return false;
        for (const [id, rule] of rules) {
            if (rule.essential || rule.allowed) continue;
            if (rule.cookies?.some(p => p === name || (p.endsWith('*') && name.startsWith(p.slice(0,-1))))) {
                logBlock('cookie', id);
                return true;
            }
        }
        return false;
    }
    function deleting(parts) {
        let age, expires;
        for (const part of parts) {
            const [key, val] = part.trim().split('=');
            if (/^max-age$/i.test(key) && /^-?\d+$/.test(val)) age = Number(val);
            if (/^expires$/i.test(key)) expires = Date.parse(val);
        }
        return age !== undefined ? age <= 0 : expires <= Date.now();
    }

    function report(host, id, kind = 'resource', rule = '') {
        const key = kind + ':' + host + ':' + id;
        if (config.selfTest || reported.has(key) || reported.size >= 40) return;
        reported.add(key);
        pending.push({host, id, kind, rule});
        timer ??= setTimeout(flush, 350);
    }

    async function flush() {
        timer = null;
        const batch = pending;
        const events = JSON.stringify([...blocks]);
        blocks.clear();
        pending = [];
        const metadata = lifetimes.splice(0, 40);
        try {
            const response = await nativeFetch(config.endpoint, {
                method: 'POST', mode: 'same-origin', keepalive: true,
                headers: {'X-KVC': '1'},
                body: new URLSearchParams({
                    action: 'kvc_runtime', blocks: events, _ajax_nonce: config.nonce, report: JSON.stringify(batch), lifetimes: JSON.stringify(metadata)
                })
            });
            const result = await response.json();
            if (result.success && result.data.some(id => !document.getElementsByName(id).length && !config.rules[id]?.essential)) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'kvc-open kvc-float kvc-new';
                button.textContent = 'Neue Dienste prüfen · Seite neu laden';
                button.addEventListener('click', () => location.reload());
                if (!document.querySelector('.kvc-new')) document.body?.append(button);
            }
        } catch {
            // Blocking decisions remain local if the reporting endpoint is unavailable.
        }
    }

    function denied(input, frame = false, body = null) {
        let url;
        try {
            url = new URL(input instanceof Request ? input.url : input, document.baseURI);
        } catch {
            return false;
        }
        if (!['http:', 'https:', 'ws:', 'wss:'].includes(url.protocol)) return false;
        const host = url.hostname.replace(/\.$/, '');
        const path = url.pathname;
        const external = host !== location.hostname || url.port !== location.port ||
            (location.protocol === 'https:' && ['http:', 'ws:'].includes(url.protocol));
        const matched = [];
        if (config.paths && url.origin === (config.selfTest ? new URL(document.baseURI).origin : location.origin)) {
            let route = url.searchParams.get('rest_route') || path;
            try { route = decodeURIComponent(route); } catch {}
            route = route.replace(/\/+$/, '');
            let local = Object.entries(config.paths).find(([suffix]) => route.endsWith(suffix))?.[1];
            if (path.endsWith('/admin-ajax.php')) {
                const params = typeof body === 'string' ? new URLSearchParams(body) : body;
                const action = params?.get?.('action') || url.searchParams.get('action');
                if (action && Object.hasOwn(config.actions,action)) local = config.actions[action];
                else if (typeof action === 'string' && /(?:^|_)(?:tracking|analytics|telemetry|pixel|beacon|stats)(?:_|$)/i.test(action))
                    report(host,'','local-ajax');
            }
            if (!local && /\/(?:collect|pixel|beacon|analytics|telemetry|track|tracking|capture|events?|stats)\/?$/i.test(route))
                report(host,'','local-path');
            if (local) {
                report(host, local, 'local');
                if (!config.rules[local]?.allowed) {
                    logBlock('request',local);
                    return true;
                }
                return false;
            }
        }
        const evidence = new Map();
        for (const [id, service] of rules) {
            for (const rule of service.hosts) {
                if (service.essential) {
                    if (host + path === rule && url.protocol === 'https:' && !url.port) return false;
                    continue;
                }
                const [domain, ...segments] = rule.split('/');
                const prefix = '/' + segments.join('/');
                if (host !== domain && !host.endsWith('.' + domain)) continue;
                if (segments.length && path !== prefix && !path.startsWith(prefix.replace(/\/$/, '') + '/')) continue;
                evidence.set(id, rule);
                matched.push(id);
                break;
            }
        }
        let measurement = '';
        if (/\/(matomo|piwik)\.php$/i.test(path) || (!external && /\/(matomo|piwik)\.js$/i.test(path))) {
            measurement = 'matomo';
        }
        if (/^\/(?:debug\/)?(?:mp\/|g\/|j\/)?(?:collect|batch)\/?$/.test(path) &&
            /^G-[a-z0-9]+$/i.test(url.searchParams.get('tid') || url.searchParams.get('measurement_id'))) {
            measurement = 'google-analytics';
        }
        if (host === 'graph.facebook.com' && /^\/(?:v[\d.]+\/)?\d+\/events\/?$/.test(path)) {
            measurement = 'meta-pixel';
        }
        if (host === 'business-api.tiktok.com' && /\/event\/track\/?$/.test(path)) {
            measurement = 'tiktok-pixel';
        }
        if (measurement && !matched.includes(measurement)) matched.push(measurement);
        if (external) {
            const candidate = /\/(?:collect|pixel|beacon|analytics|telemetry|track|tracking|capture|events?|stats)(?:[./]|$)/i.test(path);
            if (!matched.length) report(host, '', candidate ? 'candidate' : 'resource');
            for (const id of matched) {
                if (id === 'kvc-jetpack-stats') {
                    // Only send a fixed event type, never blog IDs, paths or query strings.
                    if (host === 'stats.wp.com' && /^\/e(?:-[0-9]{6})?\.js$/.test(path)) report(host, id, 'stats-script');
                    else if (host === 'pixel.wp.com' && path === '/g.gif' && /^[1-9][0-9]*$/.test(url.searchParams.get('blog') || '') &&
                        /^[0-9]+$/.test(url.searchParams.get('post') || '') && url.searchParams.get('v')) report(host, id, 'stats-view');
                    else report(host, '');
                    continue;
                }
                report(host, id, id === measurement ? 'measurement' : 'resource', evidence.get(id));
            }
            if (frame) report(host, matched[0] || '', 'frame', evidence.get(matched[0]));
        }
        const refused = matched.find(id => !config.rules[id]?.allowed);
        if (!refused && (!external || matched.length)) return false;
        logBlock('request', refused);
        return true;
    }

    const nativeFetch = window.fetch.bind(window);
    // Direct HTTPS frames must explicitly opt in from their own origin.
    // Accept only a live iframe matching one unambiguous consented service.
    const channels = new Map();
    const browserQueue = new Map();
    let browserTimer, handshakes = 0, browserCount = 0;
    function frameService(frame, origin) {
        if (!frame.isConnected || frame.hasAttribute('srcdoc') ||
            (frame.hasAttribute('sandbox') && !frame.sandbox.contains('allow-same-origin'))) return;
        let url;
        try { url = new URL(frame.src); } catch { return; }
        if (url.protocol !== 'https:' || url.port || url.username || url.password || url.origin !== origin ||
            url.origin === location.origin) return;
        const matching = rules.filter(([, rule]) => rule.hosts.some(pattern => {
            const [domain, ...parts] = pattern.split('/');
            const path = '/' + parts.join('/');
            return (url.hostname === domain || url.hostname.endsWith('.' + domain)) &&
                (!parts.length || url.pathname === path || url.pathname.startsWith(path.replace(/\/$/, '') + '/'));
        }));
        if (matching.length !== 1) return;
        const [id, service] = matching[0];
        if (!service.allowed || service.essential || !service.frameNames?.length) return;
        return {id, host: url.hostname, names: service.frameNames};
    }
    function disconnectFrames() {
        for (const port of channels.values()) {
            port.postMessage('stop');
            port.close();
        }
        channels.clear();
        clearTimeout(browserTimer);
        browserQueue.clear();
    }
    async function sendFrameTimes() {
        browserTimer = undefined;
        const batch = [...browserQueue.values()];
        browserQueue.clear();
        if (!batch.length) return;
        try {
            await nativeFetch(config.endpoint, {
                method: 'POST', mode: 'same-origin', headers: {'X-KVC': '1'},
                body: new URLSearchParams({action: 'kvc_runtime', _ajax_nonce: config.nonce,
                    report: '[]', frameTimes: JSON.stringify(batch)})
            });
        } catch { /* Do not retry or affect consent decisions. */ }
    }
    function queueBrowserTime(row) {
        if (browserCount >= 40) return;
        browserCount++;
        browserQueue.set([row.id, row.host, row.name, row.source].join('|'), row);
        if (browserQueue.size >= 12) {
            clearTimeout(browserTimer);
            void sendFrameTimes();
        } else browserTimer ??= setTimeout(sendFrameTimes, 300);
    }

    // Only inspect cookies already visible to this document. The frame's
    // own storage is never accessed. Shared scope does not prove authorship.
    function observeSharedScope() {
        if (!window.cookieStore?.getAll) return;
        const targets = new Map();
        const within = (host, domain) => host === domain || host.endsWith('.' + domain);
        const site = location.hostname;
        let reads = 0;
        async function read(frame, name) {
            const target = targets.get(frame);
            if (!target || !target.names.includes(name) || reads >= 80 || browserCount >= 40 ||
                frame.hasAttribute('credentialless') || frameService(frame, target.origin)?.id !== target.id) return;
            reads++;
            try {
                const cookies = await window.cookieStore.getAll({name});
                if (cookies.length !== 1 || targets.get(frame) !== target ||
                    frameService(frame, target.origin)?.id !== target.id) return;
                const {domain, expires, partitioned, path} = cookies[0];
                if (typeof domain !== 'string' || partitioned || path !== '/') return;
                const scope = domain.toLowerCase().replace(/^\./, '');
                if (!scope.includes('.') || !within(site, scope) || !within(target.host, scope)) return;
                const seconds = expires === null ? -1 : Math.ceil((expires - Date.now()) / 1000);
                if (!Number.isSafeInteger(seconds) || (expires !== null && seconds <= 0)) return;
                queueBrowserTime({id: target.id, host: target.host, name, seconds, scope, source: 'shared'});
            } catch { /* No readable shared scope in this browser. */ }
        }
        function loaded(frame) {
            targets.delete(frame);
            if (targets.size >= 20 || frame.hasAttribute('credentialless')) return;
            let origin;
            try { origin = new URL(frame.src).origin; } catch { return; }
            const target = frameService(frame, origin);
            if (!target) return;
            // Cheap prefilter only. The browser determines the actual cookie scope.
            const suffix = site.split('.').slice(-2).join('.');
            if (!suffix.includes('.') || !within(target.host, suffix)) return;
            targets.set(frame, {...target, origin});
            for (const name of target.names) void read(frame, name);
        }
        document.addEventListener('load', event => {
            if (event.target instanceof HTMLIFrameElement) loaded(event.target);
        }, true);
        window.cookieStore.addEventListener('change', event => {
            for (const frame of targets.keys()) {
                if (!frame.isConnected) targets.delete(frame);
                else for (const {name} of event.changed) void read(frame, name);
            }
        });
        window.addEventListener('pagehide', () => targets.clear());
    }
    if (window === window.top && window.isSecureContext && location.protocol === 'https:' &&
        rules.some(([, rule]) => rule.frameNames?.length)) {
        window.addEventListener('pagehide', disconnectFrames);
        observeSharedScope();
        window.addEventListener('message', event => {
            if (event.data?.type !== 'kvc:ready:1' || !event.origin.startsWith('https://') || !event.source ||
                handshakes >= 32 || channels.has(event.source)) return;
            const frame = [...document.querySelectorAll('iframe')].find(item => item.contentWindow === event.source);
            if (!frame) return;
            const target = frameService(frame, event.origin);
            if (!target) return;
            const {port1, port2} = new MessageChannel();
            handshakes++;
            channels.set(event.source, port1);
            const {id, host, names} = target;
            port1.onmessage = ({data}) => {
                if (data?.type === 'kvc:close:1' && channels.get(event.source) === port1) {
                    channels.delete(event.source);
                    port1.close();
                    return;
                }
                if (browserCount >= 40 || channels.get(event.source) !== port1 || frame.contentWindow !== event.source ||
                    frameService(frame, event.origin)?.id !== id) return;
                const {name, seconds, source} = data || {};
                if (!names.includes(name) || !['initial', 'change'].includes(source) || !Number.isSafeInteger(seconds) ||
                    (seconds !== -1 && (seconds < 1 || seconds > 3155760000))) return;
                queueBrowserTime({id, host, name, source, seconds});
            };
            event.source.postMessage({type: 'kvc:measure:1', names}, event.origin, [port2]);
        });
    }

    // Report attributes only. A successful setter call does not prove persistence.
    const timings = new Map();
    const readbacks = new Set();
    const writes = new Map();
    function normalizedName(name) {
        if (/^aw[0-9]{1,14}$/.test(name)) return 'aw#';
        const prefix = config.cookiePrefixes.find(prefix => name.startsWith(prefix));
        return prefix ? prefix + '*' : name;
    }
    // Read back only the named, consented cookie. A write can be ignored or capped.
    // Avoid reporting a pre-existing, different expiry as a newly measured duration.
    async function readBack(name, seconds, started) {
        if (!config.measure?.includes(normalizedName(name)) || readbacks.size >= 40 ||
            !Number.isSafeInteger(seconds) || seconds === 0 || seconds < -1 || name.length > 80) return;
        const key = normalizedName(name) + ':' + seconds;
        if (readbacks.has(key)) return;
        readbacks.add(key);
        writes.set(name, {seconds, started});
        try {
            const matches = await window.cookieStore.getAll({name});
            if (matches.length !== 1 || matches[0].name !== name) return;
            const expires = matches[0].expires;
            if (expires === null && seconds === -1) observe(name, -1, 'verified');
            if (!Number.isFinite(expires) || seconds <= 0) return;
            const actual = Math.round((expires - started) / 1000);
            if (actual > 0 && Math.abs(actual - seconds) <= 1) observe(name, actual, 'verified');
        } catch { /* No Cookie Store access in this context. */ }
    }
    function observe(name, seconds, source) {
        if (!/^[a-zA-Z0-9_.-]{1,80}$/.test(name) || /^(wp_|wordpress_|wp-|woocommerce_|kvc_choice_)/i.test(name)) return;
        if (!Number.isSafeInteger(seconds) || !seconds || seconds < -1 || seconds > 3155760000) return;
        const masked = normalizedName(name);
        if (masked !== name) name = masked;
        else if (/[a-f0-9]{16,}|\d{8,}|[A-Za-z0-9]{32,}/i.test(name)) return;
        const key = source + ':' + name;
        if (timings.size >= 40 || timings.get(key) === seconds) return;
        timings.set(key, seconds);
        lifetimes.push({name, seconds, source});
        timer ??= setTimeout(flush, 350);
    }
    try {
        const descriptor = Object.getOwnPropertyDescriptor(Document.prototype, 'cookie');
        if (descriptor?.set && !Object.hasOwn(document, 'cookie')) {
            Object.defineProperty(document, 'cookie', {
                ...descriptor,
                set(raw) {
                    const started = Date.now();
                    raw = String(raw);
                    const parts = raw.split(';');
                    const name = parts.shift().split('=', 1)[0].trim();
                    if (!deleting(parts) && cookieBlocked(name)) return;
                    descriptor.set.call(this, raw);
                    let age, expires = -1;
                    for (const part of parts) {
                        const field = part.trim();
                        if (/^max-age\s*=\s*-?\d+$/i.test(field)) age = Math.max(0, Number(field.split('=')[1]));
                        if (/^expires\s*=/i.test(field)) expires = Math.max(0, Math.ceil((Date.parse(field.slice(field.indexOf('=') + 1)) - Date.now()) / 1000));
                    }
                    observe(name, age ?? expires, 'js');
                    void readBack(name, age ?? expires, started);
                }
            });
        }
        // A store change can confirm an earlier expiry caused by a browser cap.
        // On replacement there may be no event, so keep the independent read-back above.
        window.cookieStore?.addEventListener('change', event => {
            for (const {name, expires} of event.changed) {
                const write = writes.get(name);
                if (write && Date.now() - write.started < 2000 && write.seconds > 0 && Number.isFinite(expires)) {
                    const actual = Math.round((expires - write.started) / 1000);
                    if (actual > 0 && actual <= write.seconds + 1) observe(name, actual, 'verified');
                    writes.delete(name);
                }
                if (expires !== undefined) observe(name, expires === null ? -1 : Math.max(0, Math.ceil((expires - Date.now()) / 1000)), 'store');
            }
        });
        if (typeof window.cookieStore?.set === 'function') {
            const nativeSet = window.cookieStore.set;
            window.cookieStore.set = function (...args) {
                const started = Date.now();
                const options = args[0];
                const name = typeof options === 'string' ? options : options?.name;
                const remove = options?.maxAge != null ? options.maxAge <= 0 :
                    options?.expires != null && Number(options.expires) <= started;
                if (!remove && cookieBlocked(String(name))) return Promise.resolve();
                const promise = nativeSet.apply(this, args);
                if (typeof name === 'string' && config.measure?.includes(normalizedName(name))) {
                    const expires = options?.expires;
                    const age = options?.maxAge ?? (expires == null ? -1 : Math.ceil((Number(expires) - started) / 1000));
                    promise.then(() => readBack(name, age, started), () => {});
                }
                return promise;
            };
        }
    } catch { /* Restricted browser context. Network protection remains independent. */ }

    const running = new Set();
    const inFlight = new AbortController();
    window.addEventListener('securitypolicyviolation', event => {
        if (event.disposition !== 'enforce' || !/^https?:/.test(event.blockedURI)) return;
        logBlock('policy');
        denied(event.blockedURI);
    });
    for (const type of ['WebSocket','EventSource','Worker','SharedWorker']) {
        if (typeof window[type] !== 'function') continue;
        window[type] = new Proxy(window[type], {
            construct(Target, args, newTarget) {
                if (denied(args[0])) {
                    logBlock('worker');
                    throw new DOMException('Dienst gesperrt','SecurityError');
                }
                const instance = Reflect.construct(Target, args, newTarget);
                targetsXHR.set(this, String(url));
        if (running.size < 256) running.add(instance);
                instance.addEventListener('close', () => running.delete(instance), {once:true});
                return instance;
            }
        });
    }
    window.addEventListener('kvc:restrict', event => {
        for (const [id, service] of rules) {
            if (!service.essential && !event.detail?.[id]) service.allowed = false;
        }
        disconnectFrames();
        inFlight.abort();
        for (const item of running) {
            try {
                if (item.port) item.port.close();
                else if (item.terminate) item.terminate();
                else if (item.abort) item.abort();
                else item.close();
            } catch {}
        }
        running.clear();
        for (const frame of document.querySelectorAll('iframe[src],embed[src],object[data]')) {
            if (denied(frame.src || frame.data)) frame.remove();
        }
        for (const pair of document.cookie.split(';')) {
            const name = pair.trim().split('=')[0];
            if (cookieBlocked(name)) document.cookie = name + '=; Path=/; Max-Age=0';
        }
    });
    window.fetch = function (resource, options) {
        if (denied(resource, false, options?.body)) return Promise.reject(new TypeError('Küsten Consent: Dienst gesperrt'));
        if (resource === config.endpoint && options?.body instanceof URLSearchParams &&
            options.body.get('action') === 'kvc_record') return nativeFetch(resource, options);
        const signal = options?.signal || resource?.signal;
        const combined = signal && AbortSignal.any ? AbortSignal.any([signal,inFlight.signal]) : signal || inFlight.signal;
        return nativeFetch(resource, {...options, signal:combined});
    };
    const targetsXHR = new WeakMap();
    const send = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.send = function (body) {
        if (body && targetsXHR.has(this) && denied(targetsXHR.get(this),false,body)) {
            running.delete(this);
            throw new DOMException('Dienst gesperrt','SecurityError');
        }
        return send.apply(this, arguments);
    };
    const open = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function (method, url, ...rest) {
        if (denied(url)) throw new DOMException('Dienst gesperrt', 'SecurityError');
        targetsXHR.set(this, String(url));
        if (running.size < 256) running.add(this);
        this.addEventListener('loadend', () => running.delete(this), {once:true});
        return open.call(this, method, url, ...rest);
    };
    if (navigator.sendBeacon) {
        const beacon = navigator.sendBeacon.bind(navigator);
        navigator.sendBeacon = (url, data) => !denied(url,false,data) && beacon(url, data);
    }

    const attributes = {
        SCRIPT:['src'], IFRAME:['src'], IMG:['src','srcset'], SOURCE:['src','srcset'],
        VIDEO:['src','poster'], AUDIO:['src'], TRACK:['src'], EMBED:['src'], OBJECT:['data'],
        LINK:['href','imageSrcset']
    };
    function forbidden(tag, name, value) {
        if (name.toLowerCase().endsWith('srcset')) {
            return String(value).split(',').some(entry => {
                const url = entry.trim().split(/\s+/)[0];
                return url && denied(url);
            });
        }
        return denied(value, tag === 'IFRAME');
    }
    for (const [tag, names] of Object.entries(attributes)) {
        for (const name of names) {
            const prototype = Object.getPrototypeOf(document.createElement(tag));
            const descriptor = Object.getOwnPropertyDescriptor(prototype, name) ||
                Object.getOwnPropertyDescriptor(Object.getPrototypeOf(prototype), name);
            if (!descriptor?.configurable || !descriptor.set) continue;
            Object.defineProperty(prototype, name, {
                ...descriptor,
                set(value) {
                    if (!forbidden(tag, name, value)) descriptor.set.call(this, value);
                }
            });
        }
    }
    const selector = Object.keys(attributes).join(',');
    function inspectNode(node) {
        if (!(node instanceof Node)) return false;
        let changed = false;
        const elements = attributes[node.nodeName] ? [node] : [];
        if (node.querySelectorAll) {
            for (const element of node.querySelectorAll(selector)) elements.push(element);
        }
        for (const el of elements) {
            for (const name of attributes[el.tagName] || []) {
                const value = el.getAttribute(name);
                if (!value || !forbidden(el.tagName, name, value)) continue;
                if (el.tagName === 'SCRIPT') el.type = 'application/x-kuesten-consent';
                el.removeAttribute(name);
                changed = true;
            }
        }
        return changed;
    }
    for (const method of ['appendChild', 'insertBefore', 'replaceChild']) {
        const original = Node.prototype[method];
        Node.prototype[method] = function (node, ...args) {
            inspectNode(node);
            return original.call(this, node, ...args);
        };
    }
    const setAttribute = Element.prototype.setAttribute;
    Element.prototype.setAttribute = function (name, value) {
        const key = attributes[this.tagName]?.find(n => n.toLowerCase() === String(name).toLowerCase());
        if (key && forbidden(this.tagName, key, value)) return;
        return setAttribute.call(this, name, value);
    };
    // Template content is inert. Inspect it before the live parser can start a request.
    const html = Object.getOwnPropertyDescriptor(Element.prototype, 'innerHTML');
    function screened(value) {
        if (typeof value !== 'string' || !/<(?:script|iframe|img|source|video|audio|track|embed|object|link)\b/i.test(value)) return value;
        const template = document.createElement('template');
        html.set.call(template, value);
        return inspectNode(template.content) ? html.get.call(template) : value;
    }
    for (const name of ['innerHTML','outerHTML']) {
        const descriptor = Object.getOwnPropertyDescriptor(Element.prototype, name);
        if (!descriptor?.configurable || !descriptor.set) continue;
        Object.defineProperty(Element.prototype, name, {...descriptor, set(value) {
            descriptor.set.call(this, screened(value));
        }});
    }
    const adjacent = Element.prototype.insertAdjacentHTML;
    Element.prototype.insertAdjacentHTML = function (position, value) {
        return adjacent.call(this, position, screened(value));
    };
    // Detect parser-created frames and later replacements without reading a foreign document.
    const frames = new MutationObserver(records => {
        for (const record of records) {
            if (record.type === 'attributes') {
                if (record.target.matches('iframe[src]')) denied(record.target.src, true);
                continue;
            }
            for (const node of record.addedNodes) {
                if (node.nodeType !== Node.ELEMENT_NODE) continue;
                if (node.matches('iframe[src]')) denied(node.src, true);
                for (const frame of node.querySelectorAll('iframe[src]')) denied(frame.src, true);
            }
        }
    });
    frames.observe(document.documentElement, {subtree: true, childList: true, attributes: true, attributeFilter: ['src']});

    // Look only at resource timing metadata from documents accessible to the administrator.
    if (config.frameAudit) {
        const observed = new WeakSet();
        const submitted = new Set();
        let queued = [];
        let scheduled;

        async function sendFrameHosts() {
            scheduled = null;
            const pairs = queued;
            queued = [];
            try {
                await nativeFetch(config.endpoint, {
                    method: 'POST', mode: 'same-origin', keepalive: true,
                    body: new URLSearchParams({
                        action: 'kvc_local_frames', _ajax_nonce: config.frameAudit,
                        pairs: JSON.stringify(pairs)
                    })
                });
            } catch {
                // A later admin visit can repeat the scan.
            }
        }

        function inspectFrame(frame) {
            const child = frame.contentDocument;
            if (!child || observed.has(child)) return;
            observed.add(child);
            const view = child.defaultView;
            if (view?.PerformanceObserver) {
                const observer = new view.PerformanceObserver(list => {
                    for (const entry of list.getEntries()) {
                        if (submitted.size >= 40) break;
                        const url = new URL(entry.name, child.baseURI);
                        if (!['http:', 'https:'].includes(url.protocol) || url.hostname === location.hostname ||
                            submitted.has(url.hostname)) continue;
                        submitted.add(url.hostname);
                        queued.push(url.hostname);
                        scheduled ??= setTimeout(sendFrameHosts, 400);
                    }
                });
                observer.observe({type: 'resource', buffered: true});
            }
            watchChildren(child);
        }

        function watchChildren(doc) {
            doc.addEventListener('load', event => {
                if (event.target?.tagName === 'IFRAME') inspectFrame(event.target);
            }, true);
            for (const frame of doc.querySelectorAll('iframe')) inspectFrame(frame);
        }
        watchChildren(document);
    }

    // Observe other resource loaders after the fact. These entries are evidence, not a blocking hook.
    if (window.PerformanceObserver) {
        const observer = new PerformanceObserver(list => {
            for (const entry of list.getEntries()) denied(entry.name);
        });
        observer.observe({type: 'resource', buffered: true});
    }
})();
