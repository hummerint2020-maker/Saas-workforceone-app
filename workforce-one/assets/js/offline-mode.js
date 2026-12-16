/**
 * Offline mode of the installed app (3.31.183, docs/tasks/offline-mode.md). Loaded by templates/pwa/footer.php only while the switch
 * is on, with window.WFO_OFFLINE (settings and words). It:
 *  - keeps this phone's own key (ECDSA P-256, never leaves the phone) and a time signed by the server (the anchor);
 *  - keeps a Sign In / Out pressed offline, signed and encrypted on the phone, and asks the service worker to send it when back online;
 *  - on a saved page (window.WFO_OFFLINE_COPY, set by the service worker) shows the "last updated" bar and turns off what needs internet;
 *  - asks before Log out loses a press not sent yet, and removes the saved pages on Log out;
 *  - adds "This phone" to My Profile, with "Don't keep my pages on this phone" (owner Q7).
 */
(function () {
    'use strict';
    var C = window.WFO_OFFLINE;
    if (!C || !C.user) return;
    var T = C.t || {};
    var COPY = Number(window.WFO_OFFLINE_COPY) || 0;
    var MAX = 20;
    var supported = !!(window.indexedDB && window.crypto && crypto.subtle && window.TextEncoder);
    // Only the installed app holds a key (review 3.31.183: a desktop browser registering would replace the phone's key).
    var installed = window.navigator.standalone === true || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches);
    // This page's id: the server's (it signed the anchor in the page) unless this is a saved copy, which never reuses it.
    var doc = !COPY && C.doc ? String(C.doc) : uuid();
    var anchorAt = null; // {perf, wall} when this page received its anchor
    // When the server last answered (performance.now()): the page itself, unless it is a saved copy.
    var lastOk = COPY ? -1e12 : 0;
    if (installed) { try { document.cookie = 'wfo_app=1; path=/; max-age=31536000; samesite=lax'; } catch (e) {} }

    function uuid() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        var b = new Uint8Array(16); crypto.getRandomValues(b); b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
        var h = Array.prototype.map.call(b, function (x) { return (x + 256).toString(16).slice(1); }).join('');
        return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
    }
    function fmt(s) { var a = Array.prototype.slice.call(arguments, 1), i = 0; return String(s).replace(/%(\d)\$s|%[sd]/g, function (m, n) { return String(n ? a[n - 1] : a[i++]); }); }
    function hm(ms) { try { return new Date(ms).toLocaleTimeString(C.locale || undefined, { hour: '2-digit', minute: '2-digit' }); } catch (e) { return new Date(ms).toTimeString().slice(0, 5); } }
    function when(ms) { try { return new Date(ms).toLocaleString(C.locale || undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); } catch (e) { return new Date(ms).toString(); } }
    function b64(buf) { var s = '', b = new Uint8Array(buf); for (var i = 0; i < b.length; i++) s += String.fromCharCode(b[i]); return btoa(s); }
    function ls(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) {} return null; }

    /* ---------------------------------------------------------------- the phone's database (the service worker reads it too) */
    // One connection for the page (performance review: it was opened again for every read).
    var dbp = null;
    function idb() {
        if (dbp) return dbp;
        dbp = new Promise(function (ok, no) {
            var r = indexedDB.open('wfo-offline', 1);
            // The phone's storage can stop answering until the browser restarts (3.31.192): give up after 5 s instead of waiting.
            var dead = false, t = setTimeout(function () { dead = true; dbp = null; no(new Error('idb')); }, 5000);
            r.onupgradeneeded = function () { var d = r.result; ['keys', 'anchor', 'queue', 'session'].forEach(function (n) { if (!d.objectStoreNames.contains(n)) d.createObjectStore(n); }); };
            // An answer after giving up closes that connection and leaves a newer one alone (review 3.31.192, 3).
            r.onsuccess = function () { clearTimeout(t); var d = r.result; if (dead) { d.close(); return; } d.onversionchange = function () { d.close(); dbp = null; }; ok(d); };
            r.onerror = function () { clearTimeout(t); if (dead) return; dbp = null; no(r.error); };
        });
        return dbp;
    }
    function req(r) { return new Promise(function (ok, no) { r.onsuccess = function () { ok(r.result); }; r.onerror = function () { no(r.error); }; }); }
    function st(n, m) { return idb().then(function (d) { return d.transaction(n, m || 'readonly').objectStore(n); }); }
    function get(n, k) { return st(n).then(function (o) { return req(o.get(k)); }); }
    function put(n, k, v) { return st(n, 'readwrite').then(function (o) { return req(o.put(v, k)); }); }
    function del(n, k) { return st(n, 'readwrite').then(function (o) { return req(o.delete(k)); }); }
    function clear(n) { return st(n, 'readwrite').then(function (o) { return req(o.clear()); }); }
    function queue() { return st('queue').then(function (o) { return req(o.getAll()); }).catch(function () { return []; }); }

    function sw(msg) {
        if (!('serviceWorker' in navigator)) return Promise.resolve(false);
        return navigator.serviceWorker.ready.then(function (reg) { if (reg.active) reg.active.postMessage(msg); return reg; }).catch(function () { return false; });
    }
    function post(action, data) {
        var b = new URLSearchParams(); b.set('action', action); b.set('_wpnonce', C.nonce);
        Object.keys(data).forEach(function (k) { b.set(k, data[k] == null ? '' : String(data[k])); });
        return fetch(C.url, { method: 'POST', credentials: 'same-origin', body: b }).then(function (r) { return r.json().then(function (j) { j._status = r.status; return j; }); });
    }

    /* ---------------------------------------------------------------- key and anchor (online only) */
    function register() {
        var pair, aes;
        return crypto.subtle.generateKey({ name: 'ECDSA', namedCurve: 'P-256' }, false, ['sign']).then(function (p) {
            pair = p;
            return crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
        }).then(function (k) {
            aes = k;
            return crypto.subtle.exportKey('spki', pair.publicKey);
        }).then(function (spki) {
            var dev = uuid();
            return post('ews_offline_device', { device_uuid: dev, public_key: b64(spki), doc: doc }).then(function (j) {
                if (!j.ok || !j.device_id) throw new Error(j.error || 'device');
                return put('keys', 'k', { sign: pair.privateKey, aes: aes, device_uuid: dev, device_id: j.device_id, user: C.user }).then(function () {
                    if (navigator.storage && navigator.storage.persist) navigator.storage.persist().catch(function () {});
                    return keepAnchor(j.anchor);
                });
            });
        });
    }
    // perfIn / perfOut: this page's clock when the anchor was made, as late (a Sign In counts from it) and as early (a Sign Out) as it
    // can be: for an anchor in the page, the request's start and the answer's first byte; for one fetched, its arrival.
    function keepAnchor(a, perfIn, perfOut, wall) {
        if (!a || !a.sig) return Promise.resolve();
        var now = performance.now();
        anchorAt = { perf: perfIn == null ? now : perfIn, out: perfOut == null ? now : perfOut, wall: wall == null ? Date.now() : wall, at: now };
        lastOk = now;
        return put('anchor', 'a', { a: a, doc: doc, perf: anchorAt.perf, out: anchorAt.out, wall: anchorAt.wall });
    }
    // The anchor the server put in the page: no request of its own (performance review). Fetched when the page has none for this phone.
    function anchorNow() {
        return get('keys', 'k').then(function (k) {
            var nav = performance.getEntriesByType ? performance.getEntriesByType('navigation')[0] : null, a = C.anchor;
            if (!k || !k.device_id || k.user !== C.user || !a || a.device_id !== k.device_id || a.doc !== doc || !nav || !(nav.requestStart > 0) || !(nav.responseStart >= nav.requestStart)) return refreshAnchor();
            var origin = performance.timeOrigin || (Date.now() - performance.now());
            return keepAnchor(a, nav.requestStart, nav.responseStart, origin + nav.requestStart);
        }).catch(function () { return refreshAnchor(); });
    }
    function refreshAnchor(retry) {
        return get('keys', 'k').then(function (k) {
            if (!k || !k.device_id || k.user !== C.user) return register();
            return post('ews_offline_anchor', { device_id: k.device_id, doc: doc, perf: Math.round(performance.now()) }).then(function (j) {
                if (j.ok) return keepAnchor(j.anchor);
                // Another phone took over, or this one was revoked: set it up again, once, but never while presses signed by this
                // key are still waiting (the server still takes them; a new key could not read them).
                if (j.error === 'device' && !retry) return queue().then(function (q) { if (q.length) return; return del('keys', 'k').then(function () { return refreshAnchor(true); }); });
            });
        }).catch(function () {});
    }

    /* ---------------------------------------------------------------- a press kept offline */
    function freshFix(f) {
        var v = function (c) { var i = f.querySelector('input.' + c); return i && i.value !== '' ? Number(i.value) : null; };
        var have = { lat: v('ews-lat'), lng: v('ews-lng'), acc: v('ews-accuracy'), ts: v('ews-location-timestamp') };
        if (have.lat !== null && have.ts && Date.now() - have.ts < 60000) return Promise.resolve(have);
        if (!navigator.geolocation) return Promise.resolve(have);
        return new Promise(function (ok) {
            navigator.geolocation.getCurrentPosition(function (p) { ok({ lat: p.coords.latitude, lng: p.coords.longitude, acc: p.coords.accuracy, ts: p.timestamp || Date.now() }); },
                function () { ok(have); }, { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 });
        });
    }
    function keep(f, face, tok) {
        var type = (f.querySelector('input[name="event_type"]') || {}).value === 'sign_out' ? 'sign_out' : 'sign_in';
        var pressMs = Date.now(), pressPerf = performance.now();
        var end = function (text, kind) { release(f, tok); sheet(text, kind); };
        return Promise.all([get('keys', 'k'), get('anchor', 'a'), queue(), freshFix(f)]).then(function (r) {
            if (stale(f, tok)) return;   // a newer press of this button took over (review 3.31.193, 2)
            var k = r[0], a = r[1], q = r[2], loc = r[3];
            if (!k || !k.sign || !a || k.user !== C.user) { end(T.no_device, 'no'); return; }
            if (q.length >= MAX) { end(T.full, 'no'); return; }
            var same = a.doc === doc && anchorAt;
            var p = {
                uuid: uuid(), type: type, anchor: a.a, anchor_phone_ms: Math.round(a.wall), press_doc: doc,
                mono_ms: same ? Math.round(pressPerf - (type === 'sign_out' && a.out != null ? a.out : a.perf)) : 0, wall_ms: Math.round(pressMs - a.wall), phone_press_ms: pressMs,
                lat: loc.lat, lng: loc.lng, acc: loc.acc, loc_ts: loc.ts, face: face ? { d: face } : null
            };
            var raw = JSON.stringify(p), data = new TextEncoder().encode(raw), iv = crypto.getRandomValues(new Uint8Array(12));
            return crypto.subtle.sign({ name: 'ECDSA', hash: 'SHA-256' }, k.sign, data).then(function (sig) {
                return crypto.subtle.encrypt({ name: 'AES-GCM', iv: iv }, k.aes, data).then(function (ct) {
                    return put('queue', p.uuid, { uuid: p.uuid, type: type, at: pressMs, iv: iv, ct: ct, sig: b64(sig) });
                });
            }).then(function () {
                var ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
                release(f, tok);
                sheet(fmt(T.saved, type === 'sign_out' ? T.sign_out : T.sign_in, hm(pressMs)) + (ios ? ' ' + T.saved_ios : ''), 'mgr');
                sw({ type: 'noop' }).then(function (reg) { if (reg && reg.sync) reg.sync.register('wfo-presses').catch(function () {}); });
                return paint();
            });
        }).catch(function () { end(T.no_device, 'no'); });
    }

    // Is the server there? The offline screen's own check (3.31.182), with a short limit.
    function reachable(ms) {
        if (!navigator.onLine) return Promise.resolve(false);
        var ctl = window.AbortController ? new AbortController() : null, t = setTimeout(function () { if (ctl) ctl.abort(); }, ms);
        return fetch(C.ping + (C.ping.indexOf('?') < 0 ? '?' : '&') + 't=' + Date.now(), { cache: 'no-store', credentials: 'omit', signal: ctl ? ctl.signal : undefined })
            .then(function (r) { clearTimeout(t); return r.ok; }).catch(function () { clearTimeout(t); return false; });
    }
    function isTimeForm(f) { var a = f && f.querySelector && f.querySelector('input[name="action"]'); return !!(a && a.value === 'ews31_time_event'); }
    function faceNeeded(f) { var m = document.querySelector('.ews-face-module[data-face-required="1"]'); return !!(m && f.classList.contains('ews-face-signin-form')); }
    // Every face file is on the phone (an empty cache is made even when fetching them failed).
    function faceKept() {
        var files = C.face_files || [];
        if (!window.caches || !files.length) return Promise.resolve(false);
        return Promise.all(files.map(function (u) { return caches.match(u, { ignoreSearch: true }); })).then(function (r) { return r.every(Boolean); }).catch(function () { return false; });
    }

    var passing = false, kept = 0;
    // The button shows it is working while offline mode decides (owner, 3.31.193): the same spinner as a press being sent.
    function say(f, text) { if (window.ewsSignStatus) window.ewsSignStatus(f, text || null); }
    // Each press of a button has its own token: only that press's chain ends the wait, and a chain whose token is gone (the 45 s cap,
    // then a new press) stops without sending or keeping anything (review 3.31.193, 1-2).
    function busy(f, on) {
        var mark = '';
        if (!on) say(f, null);
        if (on) { mark = String(Date.now()) + Math.random(); f.dataset.wfoBusy = mark; setTimeout(function () { if (f.dataset.wfoBusy === mark) busy(f, false); }, 45000); }   // never a spinner for ever
        else delete f.dataset.wfoBusy;
        Array.prototype.forEach.call(f.querySelectorAll('button:not([type]),button[type=submit]'), function (b) {
            b.disabled = !!on; b.classList.toggle('ews-submit-loading', !!on);
            if (on) { b.setAttribute('aria-busy', 'true'); if (!b.querySelector('.ews-btn-spinner')) { var sp = document.createElement('span'); sp.className = 'ews-btn-spinner'; sp.setAttribute('aria-hidden', 'true'); b.insertBefore(sp, b.firstChild); } }
            else { b.removeAttribute('aria-busy'); var x = b.querySelector('.ews-btn-spinner'); if (x) x.remove(); }
        });
        return mark;
    }
    function stale(f, tok) { return !!tok && f.dataset.wfoBusy !== tok; }
    function release(f, tok) { if (!tok || f.dataset.wfoBusy === tok) busy(f, false); }
    // Presses kept on the phone go first (owner, 3.31.193): a new press waits until they are sent (at most 10 s), so the server
    // never gets a Sign Out before the Sign In it follows.
    // Presses the server cannot take yet (it is busy, refuses this phone, or the phone cannot read them) stay kept: after one wait
    // that moved nothing, presses go straight on for 5 minutes instead of waiting 10 s each time (review 3.31.193, 3).
    var keptStuckUntil = 0;
    function waitKept(ms) {
        flush();
        var end = Date.now() + ms, from = kept;
        return new Promise(function (ok) {
            (function tick() { queue().then(function (q) { kept = q.length; if (!q.length) ok(); else if (Date.now() >= end) { if (q.length >= from) keptStuckUntil = Date.now() + 300000; ok(); } else setTimeout(tick, 500); }); })();
        });
    }
    function keptFirst() { return kept > 0 && Date.now() >= keptStuckUntil; }
    // Sent again with its submit event, so the face check and the location gate run (f.submit() fires none: Safari before 16).
    // Never from inside the press it replaces: a form being sent ignores a second send (3.31.193).
    function again(f, tok) {
        if (stale(f, tok)) return;
        busy(f, false);   // a disabled button cannot be pressed again (Safari before 16 sends by a click)
        passing = true;
        try { if (f.requestSubmit) f.requestSubmit(); else { var b = f.querySelector('button:not([type=button])'); if (b) b.click(); else f.submit(); } } finally { passing = false; }
    }
    function offlineGo(f, tok) {
        if (stale(f, tok)) return;
        if (!supported) { release(f, tok); sheet(T.no_device, 'no'); return; }
        if (!faceNeeded(f)) { keep(f, null, tok); return; }
        // Face Sign In: the camera check runs on the phone (assets/js/workforce-one.js hands the face here); no models kept → the manager decides.
        faceKept().then(function (yes) { if (!yes) { keep(f, null, tok); return; } if (stale(f, tok)) return; f.setAttribute('data-wfo-offline', '1'); again(f, tok); });
    }
    window.wfoOfflineFace = function (f, descriptor) { keep(f, descriptor); };
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (passing || !installed || !isTimeForm(f)) return;
        f.removeAttribute('data-wfo-offline');
        // The server answered this page less than 15 s ago: the press goes on as it is, with no extra check (performance review).
        // It used to be stopped and sent again from inside this same press, which browsers ignore: nothing was sent, kept or said
        // (3.31.193, found by the owner). Sent again later (after the check below), it goes through.
        if (f.dataset.wfoBusy) { e.preventDefault(); e.stopImmediatePropagation(); return; }   // a second tap while deciding
        if (!COPY && navigator.onLine && performance.now() - lastOk < 15000 && !keptFirst()) return;
        e.preventDefault(); e.stopImmediatePropagation();
        var tok = busy(f, true);
        if (COPY) { offlineGo(f, tok); return; }
        var first = navigator.onLine && keptFirst();
        say(f, first ? T.kept_first : T.checking);
        (first ? waitKept(10000) : Promise.resolve()).then(function () { if (first && !stale(f, tok)) say(f, T.checking); return reachable(3000); }).then(function (ok) { if (ok) again(f, tok); else offlineGo(f, tok); });
    }, true);

    /* ---------------------------------------------------------------- what the employee sees */
    // The offline mark: a chip floating above the tab bar (owner's choice C, docs/mockups/offline-mode/look-c).
    var css = '.wfo-om-bar{position:fixed;left:0;right:0;bottom:calc(96px + env(safe-area-inset-bottom,0px));margin:0 auto;width:max-content;max-width:calc(100% - 32px);box-sizing:border-box;'
        + 'display:flex;align-items:center;gap:8px;padding:9px 14px;border-radius:999px;background:rgba(19,35,91,.94);color:#fff;font-size:13px;line-height:1.4;'
        + 'box-shadow:0 10px 24px rgba(19,35,91,.28);z-index:9990;pointer-events:none;font-family:var(--wfo-font,Alexandria,system-ui,-apple-system,Arial,sans-serif)}'
        + '.wfo-om-bar b{font-weight:700}.wfo-om-bar span{opacity:.75}.wfo-om-bar svg{flex:none}'
        + '.wfo-om-bar.is-back{background:#1E6B3A}'
        + '@media (min-width:900px){.wfo-om-bar{bottom:24px}}'
        + '.wfo-om-chip{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:var(--wfo-warn-soft,#FFF4D6);color:var(--wfo-warn,#7A5200);font-size:12px;font-weight:600;margin:8px auto;}'
        + '.wfo-om-needs{display:block;font-size:12px;color:var(--wfo-muted-2,#7A7F92);margin-block-start:6px}'
        + '.wfo-om-off{opacity:.45;pointer-events:none;filter:grayscale(1)}'
        + '.wfo-om-toast{position:fixed;left:12px;right:12px;top:max(12px,env(safe-area-inset-top));z-index:2147483646;max-width:520px;margin:0 auto;display:block;padding:12px 14px;border-radius:16px;font:14px/1.6 system-ui,-apple-system,Arial,sans-serif;border:1px solid;box-shadow:0 10px 26px rgba(16,24,40,.18)}'
        + '.wfo-om-toast.is-ok{background:var(--wfo-ok-soft,#E9F7EE);border-color:var(--wfo-ok-line,#BFE6CC);color:var(--wfo-ok,#1E6B3A)}.wfo-om-toast.is-mgr{background:var(--wfo-warn-soft,#FFF7E6);border-color:var(--wfo-warn-line,#F4D9A0);color:var(--wfo-warn,#7A5200)}.wfo-om-toast.is-no{background:var(--wfo-bad-soft,#FDECEC);border-color:var(--wfo-bad-line,#F3C2C2);color:var(--wfo-bad,#8A1F1F)}'
        + '.wfo-om-dialog{position:fixed;inset:0;background:rgba(19,35,91,.35);display:flex;align-items:center;justify-content:center;padding:20px;z-index:2147483647}'
        + '.wfo-om-dialog-card{background:var(--wfo-surface,#fff);border-radius:20px;padding:22px;max-width:360px;width:100%;box-shadow:0 20px 50px rgba(19,35,91,.25);font:14px/1.6 system-ui,-apple-system,Arial,sans-serif}'
        + '.wfo-om-dialog-card h3{margin:0 0 8px;color:var(--wfo-ink-2,#13235B)}.wfo-om-dialog-card p{margin:0 0 16px;color:var(--wfo-muted-2,#4A4F63)}'
        + '.wfo-om-actions{display:flex;gap:10px;justify-content:flex-end}.wfo-om-btn{border:0;border-radius:12px;padding:10px 16px;font:inherit;font-weight:600;cursor:pointer}'
        + '.wfo-om-btn.is-soft{background:var(--wfo-surface-2,#F1F2F6);color:var(--wfo-ink-2,#3D4256)}.wfo-om-btn.is-danger{background:var(--wfo-bad-soft,#FDECEC);color:var(--wfo-bad,#B42318)}'
        + '.wfo-om-card{background:var(--wfo-surface,#fff);border-radius:20px;padding:18px;border:1px solid var(--wfo-line-2,#E8E9F0);margin:14px auto;max-width:760px;box-sizing:border-box}'
        + '.wfo-om-card h2{font-size:16px;margin:0 0 6px;color:var(--wfo-ink-2,#13235B)}.wfo-om-card p{margin:0 0 6px;color:var(--wfo-muted-2,#5A5F73);font-size:13px;line-height:1.7}'
        + '.wfo-om-card label{display:flex;gap:10px;align-items:flex-start;margin-top:10px;font-size:13px;color:var(--wfo-ink-2,#13235B)}.wfo-om-card small{display:block;color:var(--wfo-muted-2,#7A7F92)}';
    function style() { if (document.getElementById('wfo-om-css')) return; var s = document.createElement('style'); s.id = 'wfo-om-css'; s.textContent = css; document.head.appendChild(s); }
    function main() { return document.querySelector('.wfo-main') || document.querySelector('main') || document.querySelector('.wfo-app') || document.body; }
    function sheet(text, kind) {
        style();
        var old = document.getElementById('wfo-om-toast'); if (old) old.remove();
        var t = document.createElement('div'); t.id = 'wfo-om-toast'; t.className = 'wfo-om-toast is-' + (kind || 'ok'); t.setAttribute('role', 'status'); t.textContent = text;
        t.addEventListener('click', function () { t.remove(); });
        document.body.appendChild(t); setTimeout(function () { if (t.parentNode) t.remove(); }, 9000);
    }
    function paint() {
        return queue().then(function (q) {
            kept = q.length;
            var chip = document.getElementById('wfo-om-chip'), actions = document.querySelector('.ews-time-actions');
            if (actions) {
                if (!q.length) { if (chip) chip.remove(); }
                else {
                    if (!chip) { style(); chip = document.createElement('div'); chip.id = 'wfo-om-chip'; chip.className = 'wfo-om-chip'; actions.parentNode.insertBefore(chip, actions.nextSibling); }
                    chip.textContent = fmt(T.waiting, q.length);
                    // The last press kept: the next one is the other button (as the server would show it).
                    q.sort(function (a, b) { return a.at - b.at; });
                    var last = q[q.length - 1].type, forms = actions.querySelectorAll('form');
                    Array.prototype.forEach.call(forms, function (f) {
                        var t = (f.querySelector('input[name="event_type"]') || {}).value, b = f.querySelector('button');
                        if (t !== 'sign_in' && t !== 'sign_out') return;
                        f.hidden = last === 'sign_in' ? t !== 'sign_out' : t !== 'sign_in';
                        if (!f.hidden && b && !f.dataset.wfoBusy && f.dataset.ewsSubmitting !== '1') b.disabled = false;   // never while that press is still deciding   // the page's own state is older than the press (the server decides)
                    });
                }
            }
            return q;
        });
    }
    function results(list) {
        (list || []).forEach(function (r) {
            if (!r || !r.message || r.outcome === 'duplicate' || r.outcome === 'in_progress') return;
            sheet(r.message, r.outcome === 'auto' ? 'ok' : (r.outcome === 'manager' || r.outcome === 'waiting' ? 'mgr' : 'no'));
        });
        paint();
    }
    function flush() { if (navigator.onLine && !COPY) sw({ type: 'wfo-flush' }); }

    // A saved page (opened offline): the bar, and nothing that sends except Sign In / Out.
    var ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>';
    function barText(bar, text) {
        // "Offline · last updated …": the first part in bold, as in the mockup.
        var i = text.indexOf(' · '), b = document.createElement('b'), rest = document.createElement('span');
        b.textContent = i > 0 ? text.slice(0, i) : text; rest.textContent = i > 0 ? text.slice(i) : '';
        bar.innerHTML = ICON; bar.appendChild(b); bar.appendChild(rest);
    }
    function readOnly() {
        style();
        var bar = document.createElement('div'); bar.id = 'wfo-om-bar'; bar.className = 'wfo-om-bar'; bar.setAttribute('role', 'status');
        var at = Number(C.rendered) || COPY;
        // Today: the time only, so the chip stays short; another day: the date too.
        barText(bar, fmt(T.bar, new Date(at).toDateString() === new Date().toDateString() ? hm(at) : when(at)));
        (document.querySelector('.wfo-app') || document.body).appendChild(bar);   // inside the app: its font and colours
        Array.prototype.forEach.call(document.querySelectorAll('form'), function (f) {
            if (isTimeForm(f)) { if (installed && !document.getElementById('ews-location-gate')) { var b = f.querySelector('button'); if (b && !f.hidden) b.disabled = false; } return; }
            f.classList.add('wfo-om-off'); f.setAttribute('aria-disabled', 'true');
            Array.prototype.forEach.call(f.querySelectorAll('button,input[type=submit]'), function (b) { b.disabled = true; });
            if (!f.querySelector('.wfo-om-needs')) { var n = document.createElement('span'); n.className = 'wfo-om-needs'; n.textContent = T.needs; f.appendChild(n); }
        });
        Array.prototype.forEach.call(document.querySelectorAll('[data-wfo-sends]'), function (b) { b.disabled = true; b.classList.add('wfo-om-off'); });
        window.addEventListener('online', function () {
            bar.classList.add('is-back'); barText(bar, T.back);
            reachable(4000).then(function (ok) { if (ok) location.reload(); });
        });
    }

    /* ---------------------------------------------------------------- Log out */
    function dialog(n) {
        return new Promise(function (ok) {
            style();
            var d = document.createElement('div'); d.className = 'wfo-om-dialog'; d.setAttribute('role', 'dialog'); d.setAttribute('aria-modal', 'true');
            var c = document.createElement('div'); c.className = 'wfo-om-dialog-card';
            var h = document.createElement('h3'); h.textContent = T.logout_title;
            var p = document.createElement('p'); p.textContent = fmt(T.logout_body, n);
            var a = document.createElement('div'); a.className = 'wfo-om-actions';
            var stay = document.createElement('button'); stay.type = 'button'; stay.className = 'wfo-om-btn is-soft'; stay.textContent = T.stay;
            var go = document.createElement('button'); go.type = 'button'; go.className = 'wfo-om-btn is-danger'; go.textContent = T.logout_anyway;
            stay.onclick = function () { d.remove(); ok(false); }; go.onclick = function () { d.remove(); ok(true); };
            a.appendChild(stay); a.appendChild(go); c.appendChild(h); c.appendChild(p); c.appendChild(a); d.appendChild(c); document.body.appendChild(d); stay.focus();
        });
    }
    function forget() {
        sw({ type: 'wfo-purge' });
        // Only this phone's key stops (the person's other sessions are not touched).
        var revoked = get('keys', 'k').then(function (k) {
            if (!k || !k.device_id || !navigator.onLine) return;
            return Promise.race([post('ews_offline_device_revoke', { device_id: k.device_id }), new Promise(function (ok) { setTimeout(ok, 2000); })]);
        }).catch(function () {});
        return revoked.then(function () {
        return Promise.all(['queue', 'anchor', 'session', 'keys'].map(function (n) { return clear(n).catch(function () {}); }));
        });
    }
    document.addEventListener('click', function (e) {
        var a = e.target && e.target.closest ? e.target.closest('a[href*="action=logout"]') : null;
        if (!a || e.defaultPrevented) return;
        e.preventDefault();
        var href = a.href;
        queue().then(function (q) {
            if (!q.length) return true;
            flush();
            return new Promise(function (ok) { setTimeout(ok, 3000); }).then(queue).then(function (left) { return left.length ? dialog(left.length) : true; });
        }).then(function (go) { if (go) forget().then(function () { location.href = href; }); });
    }, true);

    /* ---------------------------------------------------------------- My Profile → This phone */
    function card() {
        if (C.view !== 'profile') return;
        style();
        Promise.all([supported ? get('keys', 'k').catch(function () { return null; }) : null, queue(),
            navigator.storage && navigator.storage.persisted ? navigator.storage.persisted().catch(function () { return false; }) : false]).then(function (r) {
            var k = r[0], q = r[1], kept = r[2], box = document.createElement('section'); box.className = 'wfo-om-card'; box.id = 'wfo-om-device';
            var h = document.createElement('h2'); h.textContent = T.card_title; box.appendChild(h);
            var line = function (t) { var p = document.createElement('p'); p.textContent = t; box.appendChild(p); };
            line(!supported || !installed ? T.card_unsupported : (k && k.device_id && k.user === C.user ? T.card_on : T.card_off));
            line(fmt(T.card_queue, q.length));
            line(T.card_storage + ': ' + (kept ? T.yes : T.no));
            var lab = document.createElement('label'), cb = document.createElement('input'), txt = document.createElement('span'), help = document.createElement('small');
            cb.type = 'checkbox'; cb.checked = ls('wfoNoPages:' + C.user) === '1';
            txt.textContent = T.card_nopages; help.textContent = T.card_nopages_help; txt.appendChild(help);
            cb.addEventListener('change', function () { ls('wfoNoPages:' + C.user, cb.checked ? '1' : null); session(); });
            lab.appendChild(cb); lab.appendChild(txt); box.appendChild(lab);
            main().appendChild(box);
        });
    }

    /* ---------------------------------------------------------------- start */
    function session() { return sw({ type: 'wfo-session', user: C.user, nopages: ls('wfoNoPages:' + C.user) === '1' }); }
    function start() {
        if ('serviceWorker' in navigator) navigator.serviceWorker.addEventListener('message', function (e) { if (e.data && e.data.type === 'wfo-results') results(e.data.results); });
        if (COPY) readOnly();
        card();
        if (!supported) return;
        // Another person on this phone: what the last one kept is removed, never sent (the server would refuse it too).
        get('session', 's').catch(function () { return null; }).then(function (s) {
            var other = s && s.user && s.user !== C.user;
            return (other ? forget() : Promise.resolve()).then(function () { return put('session', 's', { user: C.user }); });
        }).then(function () {
            if (!COPY) session();
            paint();
            if (COPY || !navigator.onLine) return;
            if (!installed) { flush(); return; }
            anchorNow().then(flush);
            // A page left open: a new anchor every 30 minutes, or when it comes back to the front after 5 (performance review: was 5).
            setInterval(function () { if (navigator.onLine) refreshAnchor(); }, 1800000);
            setInterval(flush, 60000);
            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState !== 'visible' || !navigator.onLine) return;
                (anchorAt && performance.now() - anchorAt.at < 300000 ? Promise.resolve() : refreshAnchor()).then(flush);
            });
        }).catch(function () {});
        window.addEventListener('online', function () { if (!COPY) (installed ? refreshAnchor() : Promise.resolve()).then(flush); });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
