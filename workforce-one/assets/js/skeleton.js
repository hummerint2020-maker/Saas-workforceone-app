/* Skeleton loading (3.31.168, docs/tasks/skeleton-loading.md). The app's views are whole pages: after a menu tap
   (side menu, bottom bar, More) the old page stays still until the next one arrives. With the switch on, the menu links
   carry data-wfo-skel (src/Ui/Skeleton.php) and, when the next page takes longer than DELAY, .wfo-content shows a grey
   outline of that view instead. The page underneath is only hidden, never removed: Back (bfcache) gets it as it was.
   window.wfoSkeleton.rows() draws the same rows for lists loaded in place (assets/js/attendance-cards.js).
   No text: the only words are the screen reader's "Loading…", read from data-wfo-skel-label.
   3.31.173 (owner: "the skeleton is not the shape of the page"; "it does not show on the iPhone"):
   - The real shape: each page notes where its cards and lines are (sizes and places only, never text) in localStorage,
     one note per view and screen width; the next tap on that view draws those places. A view never opened on this
     device gets the fixed outline (SHAPES) as before.
   - iPhone and iPad (Safari stops drawing once a page starts to leave): the outline is drawn first, and the next page
     is opened after the screen has shown it. Other devices keep the 150 ms wait. */
(function () {
    'use strict';
    var DELAY = 150, GIVE_UP = 15000;
    var timer = 0, giveUp = 0, saved = null;
    // v2 (owner, 2026-11-30): measured inside the content's padding; the v1 notes (measured outside it) are dropped.
    var STORE = 'wfo_skel_v2:', OLD = 'wfo_skel_v1:', MAX_BLOCKS = 90;
    var IOS = /iP(hone|ad|od)/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

    /* ---------- the real shape of a view ---------- */
    function viewKey(href) {
        try {
            var u = new URL(href, window.location.href);
            return u.pathname + '|' + (u.searchParams.get('ews_view') || '') + '|' + (u.searchParams.get('report_type') || '');
        } catch (e) { return ''; }
    }
    function storeKey(href) { return STORE + Math.round(window.innerWidth / 50) + ':' + viewKey(href); }
    function painted(cs) {
        var bg = cs.backgroundColor || '';
        var hasBg = bg && bg !== 'transparent' && !/rgba\(\s*\d+\s*,\s*\d+\s*,\s*\d+\s*,\s*0\s*\)/.test(bg);
        return hasBg || (cs.boxShadow && cs.boxShadow !== 'none') || parseFloat(cs.borderTopWidth) > 0;
    }
    /* The content's inner box (inside its padding: 14px on a phone), where the outline is drawn: measured from there too
       (owner, 2026-11-30: measured from its outer edge, the outline sat 14px to the side). */
    function inner(content) {
        var r = content.getBoundingClientRect(), cs = window.getComputedStyle(content);
        var pl = parseFloat(cs.paddingLeft) || 0, pr = parseFloat(cs.paddingRight) || 0, pt = parseFloat(cs.paddingTop) || 0;
        return { left: r.left + pl, top: r.top + pt, width: Math.max(0, r.width - pl - pr) };
    }
    /* Where the page's cards and lines are, relative to .wfo-content's inner box, down to a screen and a half. */
    function capture(content) {
        var base = inner(content), limit = window.innerHeight * 1.5, out = [];
        function add(k, r, radius) {
            if (out.length >= MAX_BLOCKS || r.width < 4 || r.height < 4) return;
            var y = r.top - base.top, x = r.left - base.left, w = r.width;
            if (y > limit) return;
            // Inside the content's width only (a wide table scrolls inside its own box): never wider than the screen.
            if (x < 0) { w += x; x = 0; }
            if (x + w > base.width) w = base.width - x;
            if (w < 4) return;
            out.push([k, Math.round(x), Math.round(y), Math.round(w), Math.round(r.height), radius]);
        }
        function walk(el, depth) {
            for (var i = 0; i < el.children.length && out.length < MAX_BLOCKS; i++) {
                var c = el.children[i];
                if (c.classList.contains('wfo-skel-root') || c.classList.contains('wfo-skel-sr') || c.classList.contains('screen-reader-text')) continue;
                var cs = window.getComputedStyle(c);
                if (cs.display === 'none' || cs.visibility === 'hidden' || cs.position === 'fixed' || cs.opacity === '0') continue;
                var r = c.getBoundingClientRect();
                if (r.width < 4 || r.height < 4 || r.top - base.top > limit) continue;
                var radius = Math.min(parseFloat(cs.borderTopLeftRadius) || 0, r.height / 2) | 0;
                var tag = c.tagName;
                if (tag === 'IMG' || tag === 'svg' || tag === 'SVG' || tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA' || tag === 'BUTTON' || tag === 'CANVAS') {
                    add('b', r, Math.max(radius, 6)); continue;
                }
                if (painted(cs) && depth < 5) { add('c', r, Math.max(radius, 8)); walk(c, depth + 1); continue; }
                if (c.children.length && depth < 7) { walk(c, depth + 1); continue; }
                // A line of text: as wide as its words, not its box.
                var t = null;
                try { var rg = document.createRange(); rg.selectNodeContents(c); var rr = rg.getBoundingClientRect(); if (rr.width > 0 && rr.height > 0) t = rr; } catch (e) { t = r; }
                if (!t) continue;   // an empty box (a spacer, a chart not drawn yet): nothing to draw
                add('b', t, Math.max(radius, 6));
            }
        }
        walk(content, 0);
        return { w: Math.round(base.width), h: Math.round(Math.min(limit, content.scrollHeight)), b: out };
    }
    function remember() {
        var content = document.querySelector('.wfo-content[data-wfo-skel-label]');
        if (!content || content.classList.contains('is-skel')) return;
        try {
            var key = storeKey(window.location.href), view = ':' + viewKey(window.location.href);
            // One note per view: the note of another width (a resized window) is dropped.
            for (var i = window.localStorage.length - 1; i >= 0; i--) {
                var k = window.localStorage.key(i);
                if (k && k !== key && k.indexOf(STORE) === 0 && k.slice(-view.length) === view) window.localStorage.removeItem(k);
                else if (k && k.indexOf(OLD) === 0) window.localStorage.removeItem(k);
            }
            window.localStorage.setItem(key, JSON.stringify(capture(content)));
        } catch (e) { /* no storage: the fixed outline */ }
    }
    function recalled(href) {
        try {
            var v = JSON.parse(window.localStorage.getItem(storeKey(href)) || 'null');
            return v && v.b && v.b.length ? v : null;
        } catch (e) { return null; }
    }
    function drawShape(root, v, width) {
        var k = v.w ? width / v.w : 1, bottom = 0;
        root.classList.add('wfo-skel-real');
        v.b.forEach(function (b) {
            var d = b[0] === 'c' ? box('wfo-skel-block wfo-skel-box', root) : bone('wfo-skel-block', root);
            d.style.left = Math.round(b[1] * k) + 'px'; d.style.top = b[2] + 'px';
            d.style.width = Math.round(b[3] * k) + 'px'; d.style.height = b[4] + 'px';
            d.style.borderRadius = b[5] + 'px';
            bottom = Math.max(bottom, b[2] + b[4]);
        });
        root.style.height = Math.max(bottom, 120) + 'px';
    }

    function box(cls, parent) {
        var d = document.createElement('div');
        d.className = cls;
        if (parent) parent.appendChild(d);
        return d;
    }
    function bone(cls, parent) { return box('wfo-skel ' + cls, parent); }
    function lines(parent, a, b) {
        var g = box('wfo-skel-grow', parent);
        bone('wfo-skel-line wfo-skel-w' + a, g);
        if (b) bone('wfo-skel-line wfo-skel-w' + b, g);
        return g;
    }
    function chips(root, n) { var c = box('wfo-skel-chips', root); for (var i = 0; i < n; i++) bone('wfo-skel-chip', c); }
    function kpis(root) { var k = box('wfo-skel-kpis', root); for (var i = 0; i < 3; i++) bone('wfo-skel-kpi', k); }

    var SHAPES = {
        list: function (root) {
            chips(root, 3);
            for (var i = 0; i < 5; i++) {
                var r = box('wfo-skel-card wfo-skel-row', root);
                bone('wfo-skel-ico', r); lines(r, i % 2 ? 40 : 60, 80); bone('wfo-skel-pill', r);
            }
        },
        approvals: function (root) {
            kpis(root); chips(root, 3);
            for (var i = 0; i < 3; i++) {
                var c = box('wfo-skel-card', root), r = box('wfo-skel-row', c);
                bone('wfo-skel-av', r); lines(r, 40, 60); bone('wfo-skel-pill', r);
                var b = box('wfo-skel-btns', c); bone('wfo-skel-btn', b); bone('wfo-skel-btn', b);
            }
        },
        table: function (root) {
            chips(root, 2);
            var t = box('wfo-skel-card wfo-skel-table', root);
            for (var i = 0; i < 8; i++) {
                bone('wfo-skel-line wfo-skel-w' + (i ? (i % 2 ? 60 : 80) : 40), t);
                for (var j = 0; j < 6; j++) bone('wfo-skel-cell' + (i ? '' : ' wfo-skel-head'), t);
            }
        },
        generic: function (root) {
            kpis(root);
            for (var i = 0; i < 3; i++) { var c = box('wfo-skel-card', root); lines(c, 40, i % 2 ? 60 : 80); }
        }
    };

    function srText(container, after) {
        var s = document.createElement('span');
        s.className = 'screen-reader-text wfo-skel-sr';
        s.setAttribute('role', 'status');
        s.textContent = (document.querySelector('[data-wfo-skel-label]') || { getAttribute: function () { return ''; } }).getAttribute('data-wfo-skel-label') || '';
        // After the busy region, not in it: some screen readers hold back what changes inside aria-busy.
        if (after && container.parentNode) container.parentNode.insertBefore(s, container.nextSibling); else container.appendChild(s);
    }

    function show(content, shape, href) {
        if (content.querySelector('.wfo-skel-root')) return;
        var root = box('wfo-skel-root');
        root.setAttribute('aria-hidden', 'true');
        var real = href ? recalled(href) : null;
        if (real) drawShape(root, real, inner(content).width); else (SHAPES[shape] || SHAPES.generic)(root);
        content.appendChild(root);
        srText(content, true);
        content.classList.add('is-skel');
        content.setAttribute('aria-busy', 'true');
        window.scrollTo(0, 0);
        if (window.wfoPage) window.wfoPage.toTop();   // tapped in the More menu: the page under it is held in place
    }

    function restore() {
        clearTimeout(timer); clearTimeout(giveUp);
        var content = document.querySelector('.wfo-content.is-skel');
        if (content) {
            content.querySelectorAll('.wfo-skel-root').forEach(function (n) { n.remove(); });
            content.classList.remove('is-skel');
            content.removeAttribute('aria-busy');
        }
        document.querySelectorAll('.wfo-skel-sr').forEach(function (n) { if (!n.closest('.wfo-skel-rows-host')) n.remove(); });
        if (saved) {
            document.querySelectorAll('a[data-wfo-skel].active').forEach(function (a) { a.classList.remove('active'); a.removeAttribute('aria-current'); });
            saved.forEach(function (a) { a.classList.add('active'); if (a.tagName === 'A') a.setAttribute('aria-current', 'page'); });
            saved = null;
        }
    }

    // The tapped item is the active one at once (all its copies: side menu, bottom bar, More).
    function mark(link) {
        var all = document.querySelectorAll('a[data-wfo-skel]');
        saved = Array.prototype.filter.call(document.querySelectorAll('a[data-wfo-skel],[data-wfo-more-open]'), function (a) { return a.classList.contains('active'); });
        document.querySelectorAll('[data-wfo-more-open].active').forEach(function (b) { b.classList.remove('active'); });
        Array.prototype.forEach.call(all, function (a) {
            var on = a.href === link.href;
            a.classList.toggle('active', on);
            if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
        });
    }

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var link = e.target.closest ? e.target.closest('a[data-wfo-skel]') : null;
        if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
        var url;
        try { url = new URL(link.href, window.location.href); } catch (err) { return; }
        if (url.origin !== window.location.origin) return;
        if (url.hash && url.pathname === window.location.pathname && url.search === window.location.search) return;
        var content = document.querySelector('.wfo-content[data-wfo-skel-label]');
        if (!content) return;
        restore();
        mark(link);
        var more = link.closest('dialog');
        if (more && more.open) { if (typeof more.close === 'function') more.close(); else more.removeAttribute('open'); }
        var shape = link.getAttribute('data-wfo-skel');
        // A page that never comes (the tap was refused, a "leave this page?" was answered No): back as it was.
        giveUp = setTimeout(restore, GIVE_UP);
        if (IOS) {
            // Safari on the iPhone stops drawing once the next page is asked for: draw first, then go.
            e.preventDefault();
            show(content, shape, link.href);
            var go = function () { window.location.assign(link.href); };
            if (window.requestAnimationFrame) window.requestAnimationFrame(function () { window.requestAnimationFrame(function () { setTimeout(go, 0); }); });
            else setTimeout(go, 30);
            return;
        }
        timer = setTimeout(function () { show(content, shape, link.href); }, DELAY);
    });

    // The shape of this page, for the next time it is opened (after it has settled; again when the window is resized).
    function later() { setTimeout(remember, 400); }
    if (document.readyState === 'complete') later(); else window.addEventListener('load', later);
    var resized = 0;
    window.addEventListener('resize', function () { clearTimeout(resized); resized = setTimeout(remember, 600); });

    // "Leave this page?" answered Stay (assets/js/attendance-grid.js asks with unsaved cells): the page is not left, so
    // nothing is drawn. Checked after every listener has run; the 0 ms callback comes before the overdue DELAY timer.
    window.addEventListener('beforeunload', function (e) {
        setTimeout(function () {
            if (e.defaultPrevented || (e.returnValue !== undefined && e.returnValue !== '' && e.returnValue !== true)) restore();
        }, 0);
    });

    // Back / Forward from the browser's page cache: the page as it was left.
    window.addEventListener('pageshow', function (e) { if (e.persisted) restore(); });

    window.wfoSkeleton = {
        /* Grey rows (avatar and two lines) in place of a list that is loading; the caller empties the container
           when the rows arrive. */
        rows: function (container, n) {
            container.textContent = '';
            var wrap = box('wfo-skel-rows', container);
            wrap.setAttribute('aria-hidden', 'true');
            for (var i = 0; i < (n || 5); i++) {
                var r = box('wfo-skel-row', wrap);
                bone('wfo-skel-av', r); lines(r, i % 2 ? 40 : 60, 80);
            }
            container.classList.add('wfo-skel-rows-host');
            srText(container);
        }
    };
})();
