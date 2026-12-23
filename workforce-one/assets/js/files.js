/* Files on an iPhone or iPad (3.31.210): a file opened from the installed app replaces the app with the phone's own viewer, which has no way
   back, so the app had to be closed. Here the file is fetched, and the phone's share sheet offers it (Open in Excel, Save to Files, send it)
   over the page, which stays where it was. Every address whose action is in Support\Download::FILES is covered, wherever its link is; nothing
   is written on the link itself. Loaded only on these devices (enqueue_files_script()). */
(function () {
    'use strict';
    var C = window.ewsFiles, nav = window.navigator;
    if (!C || window.ewsFilesReady) return;
    // An iPad says it is a Mac; a Mac has no touch screen.
    if (!(/iPad|iPhone|iPod/.test(nav.userAgent || '') || (/Mac/.test(nav.platform || '') && nav.maxTouchPoints > 1))) return;
    window.ewsFilesReady = true;
    var busy = false;

    function known(url) { return url.origin === location.origin && /\/admin-post\.php$/.test(url.pathname); }
    function listed(action) { return C.actions.indexOf(action) >= 0; }
    function canShare(file) { try { return !!(nav.share && nav.canShare && nav.canShare({ files: [file] })); } catch (e) { return false; } }

    function nameOf(r) {
        var d = r.headers.get('Content-Disposition') || '', m = d.match(/filename\*=UTF-8''([^;]+)/i);
        if (m) { try { return decodeURIComponent(m[1]); } catch (e) { /* the plain name below */ } }
        m = d.match(/filename="?([^";]+)"?/i);
        return m ? m[1].trim() : 'file';
    }

    /* The box over the page: what is happening, and always a way out of it. */
    function box() {
        var back = document.createElement('div'), card = document.createElement('div'), text = document.createElement('p'), row = document.createElement('div'),
            open = document.createElement('button'), close = document.createElement('button'), was = document.activeElement, gone = false, onClose = null;
        back.className = 'ews-file-box';
        back.style.cssText = 'position:fixed;inset:0;z-index:100001;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(10,14,32,.55)';
        card.style.cssText = 'box-sizing:border-box;width:100%;max-width:340px;padding:20px;border-radius:18px;background:var(--wfo-surface,#fff);color:var(--wfo-ink,#13193a);font:600 15px/1.5 inherit;font-family:inherit;text-align:center';
        text.style.cssText = 'margin:0 0 14px;font-size:15px;overflow-wrap:anywhere';
        row.style.cssText = 'display:grid;gap:8px';
        [open, close].forEach(function (b) { b.type = 'button'; b.style.cssText = 'box-sizing:border-box;width:100%;min-height:46px;margin:0;padding:8px 16px;border-radius:14px;font:inherit;font-size:15px;cursor:pointer'; });
        open.style.cssText += ';border:0;background:var(--wfo-pri,#2271b1);color:var(--wfo-on-pri,#fff)';
        close.style.cssText += ';border:1px solid var(--wfo-line,#dcdcec);background:transparent;color:inherit';
        card.setAttribute('role', 'dialog'); card.setAttribute('aria-modal', 'true'); card.setAttribute('aria-label', C.text.wait); text.setAttribute('role', 'status');
        open.hidden = true; open.style.display = 'none'; open.textContent = C.text.open; close.textContent = C.text.close; text.textContent = C.text.wait;
        row.appendChild(open); row.appendChild(close); card.appendChild(text); card.appendChild(row); back.appendChild(card); (document.querySelector('.wfo-app') || document.body).appendChild(back); close.focus();
        function end() { if (gone) return; gone = true; busy = false; back.remove(); document.removeEventListener('keydown', key); if (was && was.focus) was.focus(); if (onClose) onClose(); }
        function key(e) { if (e.key === 'Escape') end(); if (e.key === 'Tab') { e.preventDefault(); (document.activeElement === close && !open.hidden ? open : close).focus(); } }
        document.addEventListener('keydown', key); close.addEventListener('click', end);
        return {
            end: end, closed: function () { return gone; }, onClose: function (f) { onClose = f; },
            say: function (t) { text.textContent = t; },
            ready: function (name, go) { text.textContent = name; open.hidden = false; open.style.display = ''; open.onclick = go; open.focus(); }
        };
    }

    /* @param {string} url @param {FormData|null} body a form that answers with a file @param {boolean} popup whether the address can be opened by itself */
    function get(url, body, popup) {
        if (busy) return;
        busy = true;
        var b = box(), ctl = window.AbortController ? new AbortController() : null;
        b.onClose(function () { if (ctl) ctl.abort(); });
        fetch(url, { method: body ? 'POST' : 'GET', body: body || undefined, credentials: 'same-origin', cache: 'no-store', signal: ctl ? ctl.signal : undefined }).then(function (r) {
            if (!r.ok) throw new Error('http');
            var type = (r.headers.get('Content-Type') || '').split(';')[0].trim();
            // A page instead of a file: a message ("nothing to export"), or the login. It is one of ours, with its own way back.
            if (type === 'text/html') { if (!b.closed()) location.href = r.url; return null; }
            return r.blob().then(function (x) { return new File([x], nameOf(r), { type: type || 'application/octet-stream' }); });
        }).then(function (file) {
            if (!file || b.closed()) return;
            // A phone too old to share files: its own window, which has a Done button.
            if (!canShare(file)) {
                if (!popup) { b.say(C.text.fail); return; }
                b.ready(file.name, function () { window.open(url, '_blank'); b.end(); });
                return;
            }
            function share() { return nav.share({ files: [file] }).then(b.end); }
            share().catch(function (e) {
                if (e && e.name === 'AbortError') { b.end(); return; }   // they closed the share sheet
                // The phone wants a fresh press when the file took a while: one button, with the file ready behind it.
                b.ready(file.name, function () { share().catch(function (x) { if (x && x.name === 'AbortError') b.end(); else b.say(C.text.fail); }); });
            });
        }).catch(function () { if (!b.closed()) b.say(C.text.fail); });
    }

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button || !e.target.closest) return;
        var a = e.target.closest('a[href]'), u;
        if (!a || a.hasAttribute('data-wfo-photo')) return;
        try { u = new URL(a.href, location.href); } catch (x) { return; }
        if (!known(u) || !listed(u.searchParams.get('action'))) return;
        e.preventDefault();
        get(u.href, null, true);
    });
    document.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return;
        var f = e.target, d, u;
        try { u = new URL(f.getAttribute('action') || location.href, location.href); d = new FormData(f); } catch (x) { return; }
        if (!known(u) || !listed(d.get('action') || u.searchParams.get('action'))) return;
        e.preventDefault();
        if ((f.method || '').toLowerCase() === 'post') get(u.href, d, false);
        else { d.forEach(function (v, k) { u.searchParams.set(k, v); }); get(u.href, null, true); }
    });
}());
