/* wp-admin → Feature Configuration, the new layout (3.31.185, docs/tasks/features-page-ui.md): tabs, search, and a Save per card that
   saves that section alone without reloading the page. The server is 3.31.184's section save (format=json). Without this script every
   card is shown and its Save posts that section and comes back to it. */
(function () {
    'use strict';
    var root = document.getElementById('wfo-ftabs');
    if (!root || !window.fetch || !window.FormData) return;
    var T = JSON.parse(root.getAttribute('data-i18n') || '{}');
    var owners = JSON.parse(root.getAttribute('data-owners') || '{}');
    var refreshUrl = root.getAttribute('data-refresh-url');
    var rtl = document.documentElement.dir === 'rtl' || getComputedStyle(root).direction === 'rtl';
    var tabs = [].slice.call(root.querySelectorAll('.fl-tab'));
    var panels = [].slice.call(root.querySelectorAll('.fl-panel'));
    var forms = [].slice.call(root.querySelectorAll('form.fl-card'));
    var dialog = document.getElementById('fl-dialog');
    var server = {};     // section => the card body's HTML as the server last sent it
    var base = {};       // section => its fields as last saved
    var queue = Promise.resolve();
    root.classList.add('is-js');
    root.querySelector('.fl-tools').hidden = false;

    function fmt(s) { var a = arguments, i = 0; return String(s).replace(/%(\d+\$)?s/g, function (m, n) { i++; return a[n ? parseInt(n, 10) : i]; }); }
    function owner(name) {
        var b = String(name).split('[')[0];
        if (owners[b]) return owners[b];
        for (var p in owners) if (p.slice(-1) === '_' && b.indexOf(p) === 0) return owners[p];
        return '';
    }
    function sectionsOf(form) { var k = form.getAttribute('data-section'); return k === 'week_lock' ? ['week_lock', 'schedule_change'] : [k]; }
    function formOf(section) { for (var i = 0; i < forms.length; i++) if (sectionsOf(forms[i]).indexOf(section) >= 0) return forms[i]; return null; }
    function sig(form, section) {
        var out = [];
        [].forEach.call(form.elements, function (el) {
            if (!el.name || el.disabled || owner(el.name) !== section) return;
            if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) return;
            if (el.type === 'password' && el.value === '') return;
            if (el.type === 'submit' || el.type === 'button') return;
            if (el.tagName === 'SELECT' && el.multiple) { [].forEach.call(el.options, function (o) { if (o.selected) out.push(el.name + '=' + o.value); }); return; }
            out.push(el.name + '=' + el.value);
        });
        return out.join('&');
    }
    function dirtyOf(form) { return sectionsOf(form).filter(function (s) { return base[s] !== undefined && sig(form, s) !== base[s]; }); }
    function anyDirty() { return forms.some(function (f) { return dirtyOf(f).length > 0; }); }
    function snapshot(form) { sectionsOf(form).forEach(function (s) { base[s] = sig(form, s); }); }
    function body(form) { return form.querySelector('.fl-body'); }

    // ---------------------------------------------------------------- tabs
    function select(t, focus) {
        tabs.forEach(function (a) {
            var on = a.getAttribute('data-tab') === t;
            a.setAttribute('aria-selected', on ? 'true' : 'false');
            a.setAttribute('tabindex', on ? '0' : '-1');
            if (on && focus) a.focus();
        });
        panels.forEach(function (p) { p.hidden = p.id !== 'fl-panel-' + t; });
        try { history.replaceState(null, '', location.pathname + location.search + '#tab-' + t); } catch (e) { /* file:, old browsers */ }
    }
    function current() { for (var i = 0; i < tabs.length; i++) if (tabs[i].getAttribute('aria-selected') === 'true') return tabs[i].getAttribute('data-tab'); return tabs[0].getAttribute('data-tab'); }
    tabs.forEach(function (a, i) {
        a.addEventListener('click', function (e) { e.preventDefault(); clearSearch(); select(a.getAttribute('data-tab'), false); });
        a.addEventListener('keydown', function (e) {
            var k = e.key, n = tabs.length, j = -1;
            if (k === 'ArrowRight') j = rtl ? i - 1 : i + 1;
            else if (k === 'ArrowLeft') j = rtl ? i + 1 : i - 1;
            else if (k === 'Home') j = 0;
            else if (k === 'End') j = n - 1;
            if (j < 0 && k !== 'ArrowRight' && k !== 'ArrowLeft') return;
            e.preventDefault();
            j = (j + n) % n;
            select(tabs[j].getAttribute('data-tab'), true);
        });
    });
    // A card (by its id, or anything inside it): its tab opened, the card shown and focused.
    function reveal(el, flash) {
        if (!el) return false;
        var card = el.closest ? (el.closest('.fl-card') || el) : el, panel = card.closest('.fl-panel');
        if (!panel) return false;
        clearSearch();
        select(panel.id.replace(/^fl-panel-/, ''), false);
        card.setAttribute('tabindex', '-1');
        card.scrollIntoView({ block: 'start' });
        try { card.focus({ preventScroll: true }); } catch (e) { card.focus(); }
        if (flash) { card.classList.add('is-flash'); setTimeout(function () { card.classList.remove('is-flash'); }, 1600); }
        return true;
    }
    function go(hash, flash) {
        var id = String(hash || '').replace(/^#/, '');
        if (!id) return false;
        // #tab-x opens a tab (the panels' ids differ, so the browser does not jump to them)
        if (id.indexOf('tab-') === 0 && document.getElementById('fl-panel-' + id.slice(4))) { select(id.slice(4), false); return true; }
        var el = document.getElementById(id);
        return el && root.contains(el) ? reveal(el, flash) : false;
    }
    window.addEventListener('hashchange', function () { go(location.hash, true); });
    root.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href^="#"]');
        if (!a || a.classList.contains('fl-tab')) return;
        if (go(a.getAttribute('href'), true)) e.preventDefault();
    });

    // ---------------------------------------------------------------- unsaved changes
    function paint(form) {
        var d = dirtyOf(form).length > 0, st = form.querySelector('.fl-state'), btns = form.querySelectorAll('.fl-card-foot button[name="section"]');
        form.classList.toggle('is-dirty', d);
        if (st && d && !st.classList.contains('is-err')) { st.className = 'fl-state is-dirty'; st.textContent = T.dirty; }
        if (st && !d && st.classList.contains('is-dirty')) { st.className = 'fl-state'; st.textContent = ''; }
        [].forEach.call(btns, function (b) { b.classList.toggle('button-primary', d && (sectionsOf(form).length === 1 || dirtyOf(form).indexOf(b.value) >= 0)); });
        tabs.forEach(function (a) {
            var t = a.getAttribute('data-tab'), on = forms.some(function (f) { return f.getAttribute('data-tab') === t && dirtyOf(f).length > 0; });
            a.querySelector('.fl-unsaved').hidden = !on;
            a.querySelector('.fl-unsaved-sr').hidden = !on;
        });
    }
    root.addEventListener('input', function (e) { var f = e.target.form; if (f && forms.indexOf(f) >= 0) { clearError(e.target); paint(f); } });
    root.addEventListener('change', function (e) { var f = e.target.form; if (f && forms.indexOf(f) >= 0) { clearError(e.target); paint(f); } });
    window.addEventListener('beforeunload', function (e) { if (anyDirty()) { e.preventDefault(); e.returnValue = ''; return ''; } });

    // ---------------------------------------------------------------- saving
    function state(form, cls, text, extra) {
        var st = form.querySelector('.fl-state');
        if (!st) return;
        st.className = 'fl-state' + (cls ? ' ' + cls : '');
        st.textContent = text;
        if (extra) { st.appendChild(document.createTextNode(' ')); st.appendChild(extra); }
    }
    function clearError(el) {
        if (el.getAttribute && el.getAttribute('aria-invalid') === 'true') {
            el.removeAttribute('aria-invalid');
            var m = document.getElementById(el.getAttribute('data-fl-err') || '');
            if (m) m.remove();
            el.removeAttribute('aria-describedby');
        }
    }
    function clearErrors(form) { [].forEach.call(form.querySelectorAll('[aria-invalid="true"]'), clearError); form.classList.remove('is-err'); }
    function markFields(form, fields, message) {
        var first = null;
        (fields || []).forEach(function (f, i) {
            [].forEach.call(form.elements, function (el) {
                if (!el.name || (el.name !== f && el.name.indexOf(f + '[') !== 0)) return;
                el.setAttribute('aria-invalid', 'true');
                if (!first) first = el;
            });
        });
        if (first) {
            var id = 'fl-err-' + Math.random().toString(36).slice(2), m = document.createElement('span');
            m.className = 'fl-field-err'; m.id = id; m.textContent = message;
            (first.closest('label') || first).insertAdjacentElement('afterend', m);
            first.setAttribute('aria-describedby', id);
            first.setAttribute('data-fl-err', id);
            if (first.offsetParent !== null) { first.focus(); return; }
        }
        form.setAttribute('tabindex', '-1');
        form.focus();
    }
    function button(text, fn) { var b = document.createElement('button'); b.type = 'button'; b.className = 'button-link'; b.textContent = text; b.addEventListener('click', fn); return b; }
    function busy(form, on) { [].forEach.call(form.querySelectorAll('.fl-card-foot button'), function (b) { b.disabled = on; b.setAttribute('aria-busy', on ? 'true' : 'false'); }); }

    // One save at a time across the page; a confirmation or a fresh nonce sends it again inside the same turn.
    function save(form, section) {
        if (form.getAttribute('aria-busy') === 'true') return;   // already saving (Enter pressed twice)
        form.flOpener = document.activeElement;                  // focus goes back here after a confirmation
        form.setAttribute('aria-busy', 'true');
        busy(form, true);
        state(form, '', T.saving);
        queue = queue.then(function () { return post(form, section, false, false); })
            .catch(function () { busy(form, false); state(form, 'is-err', T.network); })   // never left stuck
            .then(function () { form.removeAttribute('aria-busy'); });
    }
    function post(form, section, confirmed, retried) {
        var fd = new FormData(form);
        fd.set('section', section);
        fd.set('format', 'json');
        if (confirmed) fd.set('confirm_dependents', '1');
        form.flSent = sig(form, section);   // a field changed while the request is on its way stays "not saved"
        busy(form, true);
        // getAttribute: the form's field named "action" hides form.action.
        return fetch(form.getAttribute('action'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, j: j }; }, function () { return { status: r.status, j: null }; }); })
            .then(function (res) { return answer(form, section, res, confirmed, retried); }, function () { busy(form, false); state(form, 'is-err', T.network); });
    }
    function answer(form, section, res, confirmed, retried) {
        var j = res.j;
        busy(form, false);
        if (!j || typeof j !== 'object' || !('ok' in j)) {
            return fetchPage().then(function (doc) { state(form, 'is-err', doc ? T.network : T.signedout); });
        }
        clearErrors(form);
        if (j.ok) {
            var d = new Date(), hm = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
            [].forEach.call(form.querySelectorAll('input[type="password"]'), function (p) { p.value = ''; });
            setRev(j.rev || {}, section);
            base[section] = form.flSent;
            state(form, 'is-saved', fmt(T.saved, hm));
            paint(form);
            return refresh(j.refresh || [section]);
        }
        if (j.error === 'section_confirm' || j.error === 'uninstall_confirm') {   // the latter: "Delete all data" switched on
            return ask(j, form.flOpener).then(function (ok) { if (ok) return post(form, section, true, retried); state(form, 'is-dirty', T.dirty); paint(form); });
        }
        if (j.error === 'nonce' && !retried) {
            return fetchPage().then(function (doc) { if (!doc) { state(form, 'is-err', T.signedout); return; } setNonce(doc); return post(form, section, confirmed, true); });
        }
        form.classList.add('is-err');
        if (j.error === 'section_stale') {
            state(form, 'is-err', j.message, button(T.load, function () {
                var go2 = function () { refresh([section], true); };
                if (dirtyOf(form).length) ask({ title: T.load, message: T.load_warn, closed: [], ok: T.load }, document.activeElement).then(function (ok) { if (ok) go2(); });
                else go2();
            }));
            return;
        }
        if (j.error === 'section_missing') { state(form, 'is-err', j.message, button(T.reload, function () { location.reload(); })); return; }
        state(form, 'is-err', j.message || T.nothing);
        if (res.status === 422) markFields(form, j.fields, j.message || T.nothing);
    }
    function setRev(revs, saved) {
        Object.keys(revs).forEach(function (k) {
            var i = root.querySelector('input[name="rev[' + k + ']"]'), f = i && i.form;
            // The saved section's own is always new; another card's only while it has nothing unsaved (else its 409 must stay).
            if (i && (k === saved || !f || dirtyOf(f).indexOf(k) < 0)) i.value = revs[k];
        });
    }
    function setNonce(doc) {
        var n = doc.querySelector('form.fl-card input[name="_wpnonce"]');
        if (n) [].forEach.call(root.querySelectorAll('form.fl-card input[name="_wpnonce"]'), function (i) { i.value = n.value; });
    }
    function fetchPage() {
        return fetch(refreshUrl, { credentials: 'same-origin', headers: { Accept: 'text/html' } }).then(function (r) { return r.text(); }).then(function (html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            if (!doc.getElementById('wfo-ftabs')) { alertAll(T.signedout); return null; }
            return doc;
        }, function () { return null; });
    }
    function alertAll(text) { forms.forEach(function (f) { if (dirtyOf(f).length) state(f, 'is-err', text); }); }
    // After a save: the summary, the tab counts, the fingerprints and every card that has no unsaved change are read again, so what
    // went off with the save (offline mode, change requests) and what the server corrected show without a reload.
    function refresh(sections, force) {
        return fetchPage().then(function (doc) {
            if (!doc) return;
            var sum = doc.getElementById('fl-sum'), mine = document.getElementById('fl-sum');
            if (sum && mine) mine.innerHTML = sum.innerHTML;
            tabs.forEach(function (a) {
                var b = doc.getElementById(a.id);
                if (!b) return;
                a.querySelector('.fl-count').textContent = b.querySelector('.fl-count').textContent;
                var dot = a.querySelector('.fl-dot'), nd = b.querySelector('.fl-dot');
                if (dot && !nd) dot.remove();
                if (!dot && nd) a.insertBefore(nd.cloneNode(true), a.querySelector('.fl-unsaved'));
            });
            setNonce(doc);
            forms.forEach(function (f) {
                var k = f.getAttribute('data-section'), nf = doc.querySelector('form.fl-card[data-section="' + k + '"]');
                if (!nf) return;
                f.setAttribute('data-on', nf.getAttribute('data-on'));
                var forced = !!force && sectionsOf(f).some(function (s) { return sections.indexOf(s) >= 0; });
                [].forEach.call(nf.querySelectorAll('input[name^="rev["]'), function (r) { var i = f.querySelector('input[name="' + r.name + '"]'); if (i && (forced || !dirtyOf(f).length)) i.value = r.value; });
                if (dirtyOf(f).length && !forced) return;
                var html = nf.querySelector('.fl-body').innerHTML;
                if (html === server[k] && !forced) return;
                server[k] = html;
                swap(f, html);
                if (forced) { clearErrors(f); state(f, '', ''); }
            });
        });
    }
    function swap(form, html) {
        var b = body(form);
        b.innerHTML = html;
        [].forEach.call(b.querySelectorAll('script'), function (old) { var s = document.createElement('script'); s.textContent = old.textContent; old.parentNode.replaceChild(s, old); });
        prep(form);
        snapshot(form);
        paint(form);
        b.dispatchEvent(new CustomEvent('wfo:card', { bubbles: true }));
    }
    function prep(form) { [].forEach.call(form.querySelectorAll('input[type="password"]'), function (p) { p.setAttribute('autocomplete', 'new-password'); }); }

    forms.forEach(function (form) {
        server[form.getAttribute('data-section')] = body(form).innerHTML;
        prep(form);
        snapshot(form);
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var sub = e.submitter && e.submitter.name === 'section' ? e.submitter.value : form.getAttribute('data-section');
            save(form, sub);
        });
        // Enter in a card with two sections saves the one whose field is being edited.
        if (sectionsOf(form).length > 1) form.addEventListener('keydown', function (e) {
            var t = e.target;
            if (e.key !== 'Enter' || t.tagName !== 'INPUT' || t.type === 'checkbox' || t.type === 'radio') return;
            var s = owner(t.name);
            if (sectionsOf(form).indexOf(s) < 0) return;
            e.preventDefault();
            if (form.querySelector('.fl-card-foot button[value="' + s + '"]')) save(form, s);
        });
    });

    // ---------------------------------------------------------------- the confirmation, inside the page
    function ask(j, from) {
        return new Promise(function (resolve) {
            var opener = from || document.activeElement;
            dialog.querySelector('#fl-dialog-title').textContent = j.title || T.confirm_title;
            dialog.querySelector('.fl-dialog-msg').textContent = j.message || '';
            var ul = dialog.querySelector('.fl-dialog-list');
            ul.innerHTML = '';
            (j.closed || []).forEach(function (c) { var li = document.createElement('li'); li.textContent = c.text; ul.appendChild(li); });
            ul.hidden = !ul.children.length;
            var ok = dialog.querySelector('button[value="ok"]'), no = dialog.querySelector('button[value="cancel"]');
            ok.textContent = j.ok || T.turn_off;
            function done(v) {
                ok.removeEventListener('click', yes); no.removeEventListener('click', nope); dialog.removeEventListener('cancel', esc);
                if (dialog.close) dialog.close(); else dialog.removeAttribute('open');
                if (opener && opener.focus) opener.focus();
                resolve(v);
            }
            function yes() { done(true); }
            function nope() { done(false); }
            function esc(e) { e.preventDefault(); done(false); }
            ok.addEventListener('click', yes); no.addEventListener('click', nope); dialog.addEventListener('cancel', esc);
            if (dialog.showModal) dialog.showModal(); else dialog.setAttribute('open', '');
            no.focus();
        });
    }

    // ---------------------------------------------------------------- search
    var q = document.getElementById('fl-q'), results = document.getElementById('fl-results'), list = document.getElementById('fl-result-list');
    var tablist = root.querySelector('.fl-tabs');
    function norm(s) {
        return String(s || '').toLowerCase()
            .replace(/[ً-ٰٟـ]/g, '')
            .replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه').replace(/ؤ/g, 'و').replace(/ئ/g, 'ي')
            .replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 0x660); })
            .replace(/\s+/g, ' ');
    }
    var cards = [].slice.call(root.querySelectorAll('.fl-card'));
    function index(card) {
        var title = card.querySelector('.wfo-feature-title');
        return { card: card, title: norm(title ? title.textContent : card.getAttribute('data-label')), kw: norm(card.getAttribute('data-search') + ' ' + card.getAttribute('data-label')), text: norm(body(card) ? body(card).textContent : card.textContent) };
    }
    function tabName(t) { var a = document.getElementById('fl-tab-' + t); return a ? a.firstChild.textContent.trim() : t; }
    function clearSearch() {
        if (!q || q.value === '') return;
        q.value = '';
        results.hidden = true; list.hidden = true; list.innerHTML = '';
        tablist.hidden = false;
        select(current(), false);
    }
    function search() {
        var words = norm(q.value).trim().split(' ').filter(Boolean);
        if (!words.length) { clearSearch(); return; }
        var hits = cards.map(index).map(function (x) {
            var score = 0;
            for (var i = 0; i < words.length; i++) {
                var w = words[i];
                if (x.title.indexOf(w) >= 0) score += 3; else if (x.kw.indexOf(w) >= 0) score += 2; else if (x.text.indexOf(w) >= 0) score += 1; else return null;
            }
            return { x: x, score: score };
        }).filter(Boolean).sort(function (a, b) { return b.score - a.score; });
        panels.forEach(function (p) { p.hidden = true; });
        list.innerHTML = '';
        var seen = {};
        hits.forEach(function (h) {
            var c = h.x.card, t = c.getAttribute('data-tab'), on = c.getAttribute('data-on');
            seen[t] = 1;
            var row = document.createElement('button');
            row.type = 'button';
            row.className = 'fl-row';
            var b = document.createElement('b'); b.textContent = (c.querySelector('.wfo-feature-title') || {}).textContent || c.getAttribute('data-label');
            var w = document.createElement('span'); w.className = 'fl-where'; w.textContent = tabName(t);
            row.appendChild(b); row.appendChild(w);
            if (on !== '') { var p = document.createElement('span'); p.className = 'fl-pill' + (on === '1' ? ' is-on' : ''); p.textContent = on === '1' ? T.on : T.off; row.appendChild(p); }
            row.addEventListener('click', function () { reveal(c, true); });
            list.appendChild(row);
        });
        results.textContent = hits.length ? fmt(T.results, String(hits.length), String(Object.keys(seen).length)) : T.none;
        results.hidden = false;
        list.hidden = !hits.length;
    }
    if (q) {
        q.addEventListener('input', search);
        q.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.preventDefault(); clearSearch(); } });
    }

    // ---------------------------------------------------------------- start
    var params = new URLSearchParams(location.search), first = tabs[0].getAttribute('data-tab'), shown = false;
    var sec = params.get('section') || params.get('features_confirm');
    if (sec) { var f = formOf(sec); if (f) shown = reveal(f, false); }
    if (!shown && (params.get('wa_tested') !== null || params.get('wa_people') !== null || /^wa_/.test(params.get('features_error') || ''))) shown = go('#wfo-wa', false);
    if (!shown && location.hash) shown = go(location.hash, false);
    if (!shown) select(first, false);
    // Read once: a reload must not show them again (nor write the WhatsApp people row again).
    ['features_saved', 'features_error', 'features_confirm', 'section', 'wa_tested', 'wa_people'].forEach(function (p) { params.delete(p); });
    try { var qs = params.toString(); history.replaceState(null, '', location.pathname + (qs ? '?' + qs : '') + '#tab-' + current()); } catch (e) { /* ignore */ }
    [].forEach.call(root.querySelectorAll('.fl-nojs-note'), function (n) { n.remove(); });
})();
