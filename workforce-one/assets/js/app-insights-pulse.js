/* Employee app: Attendance Insights, the Pulse look (3.31.195, templates/app/insights-pulse.php).
   - Any element with data-pulse-list="<key>" opens the sheet with the people of that list (ids in the page's JSON,
     #wfo-pulse-data); a name opens the person's profile when the viewer may open profiles.
   - Today only (data-live="1"): the ↻ button refreshes the day (at most once every 15 s), and so does coming back to
     the app after more than 5 minutes away. There is no timer: nothing is asked while nobody looks.
   - The team select sends its form. */
(function () {
    'use strict';
    var root = document.querySelector('[data-pulse]');
    var island = document.getElementById('wfo-pulse-data');
    if (!root || !island) return;
    var data;
    try { data = JSON.parse(island.textContent || '{}'); } catch (e) { return; }
    var T = data.text || {};
    var sheet = document.getElementById('wfo-pulse-sheet');
    var PAGE = 100, AWAY = 5 * 60 * 1000, GAP = 15 * 1000;

    function fmt(s, v) { return String(s || '').replace('%d', v).replace('%s', v); }

    // dayOnly: a week cell of another day: the focus day's plan, Sign In and lateness do not belong there.
    function personRow(id, dayOnly) {
        var p = (data.people || {})[id];
        if (!p) return null;
        var li = document.createElement('li');
        var box = document.createElement(data.profile ? 'a' : 'div');
        box.className = 'wfo-pulse-person';
        if (data.profile) box.href = data.profile + (data.profile.indexOf('?') < 0 ? '?' : '&') + 'employee_id=' + encodeURIComponent(id);
        var av = document.createElement('span'); av.className = 'wfo-pulse-av'; av.setAttribute('aria-hidden', 'true'); av.textContent = p.i || '·';
        var main = document.createElement('span'); main.className = 'wfo-pulse-pmain';
        var name = document.createElement('b'); name.textContent = p.n;
        var sub = document.createElement('small');
        var bits = [];
        if (p.s) bits.push(p.s);
        if (!dayOnly) {
            if (p.p && T.plan && T.plan[p.p]) bits.push(T.plan[p.p]);
            if (p.in) bits.push(fmt(T['in'], p.in) + (p.nd ? ' (' + T.next_day + ')' : ''));
            else if (p.st) bits.push(fmt(T.starts, p.st));
        }
        sub.textContent = bits.join(' · ');
        main.appendChild(name); main.appendChild(sub);
        box.appendChild(av); box.appendChild(main);
        if (p.l && !dayOnly) { var late = document.createElement('span'); late.className = 'wfo-pulse-late'; late.textContent = fmt(T.late, p.l); box.appendChild(late); }
        li.appendChild(box);
        return li;
    }

    function fill(list, ids, from, dayOnly) {
        var end = Math.min(ids.length, from + PAGE);
        for (var i = from; i < end; i++) { var row = personRow(ids[i], dayOnly); if (row) list.appendChild(row); }
        if (end < ids.length) {
            var li = document.createElement('li'); li.className = 'wfo-pulse-moreli';
            var b = document.createElement('button'); b.type = 'button'; b.className = 'wfo-pulse-more'; b.textContent = T.more + ' (' + (ids.length - end) + ')';
            b.addEventListener('click', function () { li.remove(); fill(list, ids, end, dayOnly); });
            li.appendChild(b); list.appendChild(li);
        }
    }

    function openList(opener) {
        if (!sheet) return;
        var key = opener.getAttribute('data-pulse-list');
        var ids = (data.lists || {})[key] || [];
        sheet.querySelector('[data-pulse-sheet-title]').textContent = opener.getAttribute('data-pulse-title') || '';
        sheet.querySelector('[data-pulse-sheet-count]').textContent = '· ' + ids.length;
        var list = sheet.querySelector('[data-pulse-sheet-list]');
        list.textContent = '';
        if (!ids.length) { var e = document.createElement('li'); e.className = 'wfo-pulse-nobody'; e.textContent = T.none; list.appendChild(e); }
        else fill(list, ids, 0, key.indexOf('cell:') === 0 && key.indexOf('cell:' + root.getAttribute('data-day') + ':') !== 0);
        // A ring part is not focusable: focus goes back to its status button when the sheet closes.
        var back = opener;
        if (opener.namespaceURI === 'http://www.w3.org/2000/svg') back = root.querySelector('button[data-pulse-list="' + key + '"]') || root.querySelector('[data-pulse-refresh]') || opener;
        if (window.wfoSheet) window.wfoSheet.open(sheet, back);
        else if (sheet.showModal) sheet.showModal();
    }

    root.addEventListener('click', function (e) {
        var t = e.target.closest ? e.target.closest('[data-pulse-list]') : null;
        if (t && root.contains(t) && !t.disabled) { e.preventDefault(); openList(t); return; }
        var r = e.target.closest ? e.target.closest('[data-pulse-refresh]') : null;
        if (r) { e.preventDefault(); refresh(true); }
    });

    root.querySelectorAll('[data-pulse-autosubmit]').forEach(function (f) {
        f.addEventListener('change', function () { if (f.form) f.form.submit(); });
    });

    // ---------------------------------------------------------------- refresh (today only)
    var live = root.getAttribute('data-live') === '1';
    var lastFetch = Date.now(), lastAsked = 0, busy = null, turn = 0;   // lastFetch: the numbers' age; lastAsked: the button's 15 s

    function say(msg) {
        var sub = root.querySelector('.wfo-pulse-day .wfo-pulse-sub');
        if (sub) sub.textContent = msg;
    }

    function refresh(fromButton) {
        if (!live) return;
        var now = Date.now();
        if (busy) return;
        if (fromButton && now - lastAsked < GAP) return;
        if (fromButton) lastAsked = now;
        var mine = ++turn;
        var ctl = window.AbortController ? new AbortController() : null;
        busy = ctl || true;
        var btn = root.querySelector('[data-pulse-refresh]');
        if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }
        var url = root.getAttribute('data-url') + '&_wpnonce=' + encodeURIComponent(root.getAttribute('data-nonce')) +
            '&day=' + encodeURIComponent(root.getAttribute('data-day')) + '&team=' + encodeURIComponent(root.getAttribute('data-team') || 'all');
        var timer = setTimeout(function () { if (ctl) ctl.abort(); }, 20000);
        fetch(url, { credentials: 'same-origin', cache: 'no-store', signal: ctl ? ctl.signal : undefined })
            .then(function (res) { return res.json().catch(function () { return null; }); })
            .then(function (j) {
                if (mine !== turn) return;
                if (!j || !j.success) {
                    var why = j && j.data && j.data.reason;
                    say(why === 'nonce' ? T.reload : (why === 'off' || why === 'access') ? T.off : why === 'day' ? T.new_day : T.error);
                    if (why === 'day' || why === 'nonce' || why === 'off' || why === 'access') live = false;
                    return;
                }
                lastFetch = Date.now();
                var d = j.data;
                var old = root.querySelector('[data-pulse-today]');
                if (old && d.html) {
                    var tmp = document.createElement('div'); tmp.innerHTML = d.html;
                    var fresh = tmp.querySelector('[data-pulse-today]');
                    if (fresh) {
                        var hadFocus = old.contains(document.activeElement);
                        old.replaceWith(fresh);
                        var nb = fresh.querySelector('[data-pulse-refresh]');
                        if (nb && (fromButton || hadFocus)) nb.focus({ preventScroll: true });
                        // An open sheet goes back to the same number in the new part when it closes.
                        if (sheet && sheet.open && sheet._wfoOpener && !document.contains(sheet._wfoOpener)) {
                            var k = sheet._wfoOpener.getAttribute && sheet._wfoOpener.getAttribute('data-pulse-list');
                            sheet._wfoOpener = (k && root.querySelector('button[data-pulse-list="' + k + '"]')) || nb || null;
                        }
                    }
                }
                var said = root.querySelector('[data-pulse-said]');
                var sub = root.querySelector('.wfo-pulse-day .wfo-pulse-sub');
                if (said && sub) said.textContent = sub.textContent;
                var lists = data.lists || {};
                Object.keys(lists).forEach(function (k) { if (k.indexOf('st:') === 0 || k.indexOf('bar:') === 0) delete lists[k]; });
                Object.keys(d.lists || {}).forEach(function (k) { lists[k] = d.lists[k]; });
                data.lists = lists;
                var people = data.people || {};
                Object.keys(d.people || {}).forEach(function (k) { people[k] = d.people[k]; });
                data.people = people;
            })
            .catch(function () { if (mine === turn) say(T.error); })
            .then(function () {
                clearTimeout(timer);
                if (mine !== turn) return;
                busy = null;
                var b = root.querySelector('[data-pulse-refresh]');
                if (b) { b.removeAttribute('aria-busy'); b.disabled = !live; }   // a refresh that can no longer work stays off, with its message
            });
    }

    function back() {
        if (live && document.visibilityState === 'visible' && Date.now() - lastFetch > AWAY) refresh(false);
    }
    document.addEventListener('visibilitychange', back);
    window.addEventListener('pageshow', function (e) { if (e.persisted) back(); });
    window.wfoPulse = { refresh: refresh, _set: function (t) { lastFetch = t; } };   // for tests
})();
