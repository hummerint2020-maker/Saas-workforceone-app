/* Employee app → Announcements (3.31.205, templates/app/announcement-form.php): the writing form. Options show only what they need, a
   department, a branch or a name is searched, and the people are counted as they are chosen ("Check, then send" counts again on the
   server). The page works without it. */
(function () {
    'use strict';
    function $(s, r) { return (r || document).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
    // Letters as people type them: no accents, no Arabic marks, one alef, one yeh.
    function plain(s) { return String(s).toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f\u064b-\u065f\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه').trim(); }

    function once(form) {
        form.addEventListener('submit', function (e) {
            if (form.dataset.sent) { e.preventDefault(); return; }
            form.dataset.sent = '1';
        });
        window.addEventListener('pageshow', function () { delete form.dataset.sent; });   // back to this page: the form works again
    }

    function files(box) {
        var err = $('[data-an-file-error]', box), max = +box.dataset.max;
        // Together too: a form larger than the server takes arrives empty, and what was typed goes with it.
        function total() { return $$('input[type=file]', box).reduce(function (n, i) { return n + (i.files && i.files[0] ? i.files[0].size : 0); }, 0); }
        $$('[data-an-file]', box).forEach(function (f) {
            var input = $('input[type=file]', f), name = $('[data-an-name]', f), clear = $('[data-an-clear]', f);
            function show() {
                var x = input.files && input.files[0];
                if (x && max && x.size > max) { input.value = ''; x = null; err.textContent = box.dataset.tooBig; err.hidden = false; } else if (x && +box.dataset.total && total() > +box.dataset.total) { input.value = ''; x = null; err.textContent = box.dataset.tooMany; err.hidden = false; } else err.hidden = true;
                name.textContent = x ? x.name : name.dataset.empty;
                clear.hidden = !x;
            }
            input.addEventListener('change', show);
            clear.addEventListener('click', function () { input.value = ''; show(); input.focus(); });
            show();
        });
    }

    function options(form) {
        $$('[data-an-if]', form).forEach(function (row) {
            var of = document.getElementById(row.dataset.anIf), is = row.dataset.anIs;
            function set() { row.hidden = of.type === 'checkbox' ? !of.checked : (is ? of.value !== is : !of.value); row.style.display = row.hidden ? 'none' : ''; $$('input', row).forEach(function (i) { i.disabled = row.hidden; }); }
            of.addEventListener('change', set); of.addEventListener('input', set); set();
        });
    }

    function people(form) {
        var panel = $('.an-panel', form), find = $('[data-an-find]', form), q = $('#an-q', form), hits = $('[data-an-hits]', form), pk = $('[data-an-people]', form),
            count = $('[data-an-count]', form), nobody = $('[data-an-nobody]', form), both = $('[data-an-both]', form), all = null, loading = false;
        if (!panel) return;
        function ids(k) { var o = {}; $$('input[name="' + k + '[]"]:checked', form).forEach(function (i) { o[i.value] = 1; }); return o; }
        function tally() {
            if (!all) return;
            var d = ids('departments'), b = ids('branches'), p = ids('people'), n = 0, none = 0;
            all.forEach(function (x) { if (p[x[0]] || (x[2] && d[x[2]]) || (x[3] && b[x[3]])) { if (x[4]) n++; else none++; } });
            count.textContent = (n === 1 ? count.dataset.one : count.dataset.many).replace('%s', n.toLocaleString()) + (none ? ' · ' + count.dataset.none.replace('%s', none.toLocaleString()) : '');
            count.hidden = false;
            // A named person inside a chosen department or branch: all of it gets it, which is easily missed.
            var over = {}, names = [], named = Object.keys(p).length;
            all.forEach(function (x) { if (!p[x[0]]) return; if (x[2] && d[x[2]]) over['departments' + x[2]] = 1; if (x[3] && b[x[3]]) over['branches' + x[3]] = 1; });
            ['departments', 'branches'].forEach(function (k) { $$('input[name="' + k + '[]"]:checked', form).forEach(function (i) { if (over[k + i.value]) names.push($('span', i.parentNode).textContent); }); });
            both.hidden = !names.length;
            $('p', both).textContent = names.length ? both.dataset.text.replace('%s', function () { return names.join(both.dataset.and); }) : '';
            $('button', both).textContent = named === 1 ? both.dataset.one : both.dataset.many.replace('%s', named.toLocaleString());
        }
        $('button', both).addEventListener('click', function () {
            $$('input[name="departments[]"]:checked,input[name="branches[]"]:checked', form).forEach(function (i) { i.checked = false; });
            tally(); count.tabIndex = -1; count.focus();
        });
        function add(id, name) {
            var had = $('input[value="' + id + '"]', pk);
            if (had) { had.checked = true; return; }
            var l = document.createElement('label'), i = document.createElement('input'), s = document.createElement('span');
            l.className = 'an-person'; i.type = 'checkbox'; i.name = 'people[]'; i.value = id; i.checked = true; s.dir = 'auto'; s.textContent = name;
            l.appendChild(i); l.appendChild(s); pk.appendChild(l); nobody.hidden = true;
        }
        function search() {
            var t = plain(q.value); hits.textContent = ''; hits.hidden = !t;
            $$('.an-ck', panel).forEach(function (c) { c.style.display = t && plain($('span', c).textContent).indexOf(t) < 0 ? 'none' : ''; });
            if (!t || !all) return;
            var n = 0;
            all.some(function (x) {
                if (plain(x[1]).indexOf(t) < 0 || $('input[value="' + x[0] + '"]:checked', pk)) return false;
                var li = document.createElement('li'), b = document.createElement('button');
                b.type = 'button'; b.dir = 'auto'; b.textContent = x[1];
                b.addEventListener('click', function () { add(x[0], x[1]); q.value = ''; search(); tally(); q.focus(); });
                li.appendChild(b); hits.appendChild(li);
                return ++n >= 8;
            });
            hits.hidden = !n;
        }
        function load() {
            if (all || loading || !$('#an-choose', form).checked) return;
            loading = true;
            fetch(form.dataset.pick, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
                if (!j || !j.success) return;
                all = j.data; find.hidden = false; tally(); search();
            }).catch(function () { loading = false; });   // no search and no live count: the lists still work, and the server counts
        }
        form.addEventListener('change', function (e) { if (e.target.name === 'mode') load(); if (e.target.closest('.an-panel')) tally(); });
        q.addEventListener('input', search);
        q.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); var b = $('button', hits); if (b && !hits.hidden) b.click(); }
            if (e.key === 'Escape' && q.value) { q.value = ''; search(); }
        });
        load();
    }

    function init() {
        var root = $('.wfo-an');
        if (!root) return;
        $$('[data-an-form],[data-an-once]', root).forEach(once);
        $$('[data-an-files]', root).forEach(files);
        $$('form', root).forEach(options);
        var form = $('[data-an-form]', root);
        if (form) people(form);
        // Enter in the title goes on (Next), it does not open the preview.
        if (form) $('input[name=title]', form).addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); $('[data-an-main]', form).click(); } });
        var again = $('[data-an-again]', root), save = $('[data-an-save]', root);
        if (again && save) { var word = save.textContent; again.addEventListener('change', function () { save.textContent = again.checked ? save.dataset.again : word; }); }
        var title = $('.has-open #wfo-an-title', root) || $('#wfo-an-title');
        if (title && root.classList.contains('has-open') && window.matchMedia('(max-width:899px)').matches) title.focus({ preventScroll: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
}());
