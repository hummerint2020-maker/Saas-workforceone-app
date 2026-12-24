/* AI on reports: the chat sheet in the Report Center (3.31.172; the sheet: 3.31.213, docs/tasks/ai-ask-sheet.md §1, §5;
   templates/app/report-ask.php). A question, a button after an answer, a name choice and "Clear the conversation" are sent without
   reloading. The server sends the whole box back (already escaped); only the parts marked data-ai-part are taken from it, so the sheet
   stays open and the field, with a phone's keyboard, is not touched. Without this script everything is a form and the page reloads. */
(function () {
    'use strict';
    var busy = false, pushed = false, HASH = '#wfo-ai-sheet';
    var box, sheet, log, input, field;

    function $(q, r) { return (r || box).querySelector(q); }
    function touch() { return !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches); }
    function status(text) { var s = $('[data-ai-status]'); if (s) s.textContent = text || ''; }

    /* ---- open and close, with the phone's Back button */
    function open(opener, ready) {
        if (!sheet.open) {
            window.wfoSheet.open(sheet, opener);
            if (location.hash !== HASH) { history.pushState({ wfoAi: 1 }, '', HASH); pushed = true; }
        }
        if (ready) { var d = $('[data-ai-ready]'); if (d) { d.open = true; d.scrollIntoView({ block: 'start' }); } } else last();
    }
    function closed() {
        fit(true);
        if (pushed) { pushed = false; if (location.hash === HASH) history.back(); }
        else if (location.hash === HASH) history.replaceState(history.state, '', location.pathname + location.search);
    }

    /* ---- the latest question at the top of what is seen */
    function last() {
        var q = log.querySelectorAll('.wfo-ai-me'), m = q[q.length - 1];
        if (m) log.scrollTop += m.getBoundingClientRect().top - log.getBoundingClientRect().top - 14;
    }

    /* ---- a phone's keyboard covers the page without making it smaller: the sheet follows the part that is seen */
    var tick = 0;
    function fit(off) {
        var v = window.visualViewport, st = sheet.style;
        if (off === true || !v || !sheet.open || v.scale > 1.01 || window.innerWidth > 700) { st.removeProperty('--wfo-ai-h'); st.removeProperty('--wfo-ai-b'); return; }
        var under = Math.max(0, Math.round(window.innerHeight - v.height - v.offsetTop)), typing = under > 80;
        field.parentNode.classList.toggle('is-typing', typing);
        if (!typing) { st.removeProperty('--wfo-ai-h'); st.removeProperty('--wfo-ai-b'); return; }
        st.setProperty('--wfo-ai-h', Math.round(v.height - 12) + 'px');
        st.setProperty('--wfo-ai-b', under + 'px');
    }
    function seen() { if (!tick) tick = requestAnimationFrame(function () { tick = 0; fit(); }); }

    /* ---- what the server sent back */
    function take(html) {
        var wrap = document.createElement('div');
        wrap.innerHTML = html || '';
        var fresh = wrap.querySelector('[data-ai-ask]');
        if (!fresh) return false;
        fresh.querySelectorAll('[data-ai-part]').forEach(function (p) {
            var now = $('[data-ai-part="' + p.getAttribute('data-ai-part') + '"]');
            if (!now) return;
            now.innerHTML = p.innerHTML;
            if (p.hasAttribute('data-left')) now.setAttribute('data-left', p.getAttribute('data-left'));
        });
        var nonce = fresh.querySelector('#wfo-ai-quick [name=_wpnonce]');
        if (nonce) box.querySelectorAll('[name=_wpnonce]').forEach(function (n) { n.value = nonce.value; });
        limit();
        return true;
    }
    function limit() {
        var none = +$('[data-ai-part=count]').getAttribute('data-left') < 1;
        input.disabled = none;
        $('.wfo-ai-go', field).disabled = none;
        box.querySelectorAll('[data-ai-example]').forEach(function (b) { b.disabled = none; });
    }
    function say(text) {
        var m = document.createElement('div');
        m.className = 'ews-notice wfo-ai-msg is-error';
        m.setAttribute('role', 'alert');
        m.textContent = text;
        $('[data-ai-part=msg]').replaceChildren(m);
    }
    function read() {
        var a = log.querySelectorAll('[data-ai-answer]'), x = a[a.length - 1];
        if (!x) return;
        var f = x.querySelector('[data-ai-fig]'), t = x.querySelector('.wfo-ai-text, .wfo-ai-label');
        status([f ? f.innerText : '', t ? t.innerText : ''].join('. ').replace(/\s+/g, ' '));
        return x;
    }

    /** Sends a form. words: what is shown as the question (none: nothing is added). typed: put back in the field when it is refused. */
    function send(form, extra, words, typed) {
        if (busy) return;
        busy = true;
        var body = new FormData(form), wait = null, me = null, had = document.activeElement;
        body.append('ajax', '1');
        if (extra) body.set(extra.name, extra.value);
        $('[data-ai-part=msg]').replaceChildren();
        box.setAttribute('aria-busy', 'true');
        if (words) {
            me = document.createElement('p');
            me.className = 'wfo-ai-me';
            me.dir = 'auto';
            me.textContent = words;
            wait = $('[data-ai-wait]').content.firstElementChild.cloneNode(true);
            var think = extra && extra.name === 'follow' ? '' : field.getAttribute('data-thinking');
            wait.querySelector('[data-ai-wait-text]').textContent = think;
            wait.querySelector('.wfo-ai-label').hidden = !think;
            var end = $('[data-ai-ready]');
            log.insertBefore(me, end);
            log.insertBefore(wait, end);
            var intro = $('.wfo-ai-intro');
            if (intro) intro.hidden = true;
            if (end) end.open = false;
            last();
            status(think);
        }
        input.readOnly = true;
        function undo() {
            if (me) me.remove();
            if (wait) wait.remove();
            var intro = $('.wfo-ai-intro');
            if (intro) intro.hidden = false;
            if (typed) input.value = typed;
            status('');
        }
        fetch(form.getAttribute('action'), { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!take(j.html)) { undo(); say((j.message && j.message.text) || field.getAttribute('data-failed')); return; }
                if (typed && !j.ok) input.value = typed;
                last();
                var x = null;
                if (j.ok) x = read(); else status('');
                // The button pressed is no longer there (answered, refused, cleared): the last answer, or the conversation, has the focus.
                if (had && !document.contains(had)) (x || log).focus({ preventScroll: true });
            })
            .catch(function () { undo(); say(field.getAttribute('data-failed')); })
            .then(function () { busy = false; input.readOnly = false; box.removeAttribute('aria-busy'); });
    }

    function init() {
        box = document.querySelector('[data-ai-ask]');
        if (!box || !window.fetch || !window.FormData || !window.wfoSheet || !window.HTMLDialogElement) return;
        sheet = $('.wfo-ai-sheet');
        log = $('[data-ai-chat]');
        field = $('[data-ai-form]');
        input = $('input[name=text]', field);
        box.classList.add('is-js');

        box.addEventListener('click', function (e) {
            var o = e.target.closest('[data-ai-open]');
            if (o) { e.preventDefault(); open(o, o.getAttribute('data-ai-open') === 'ready'); return; }
            var b = e.target.closest('[data-ai-send]');
            if (!b) return;
            e.preventDefault();
            if (busy || b.disabled) return;
            if (!sheet.open) open(b);
            send($('#wfo-ai-quick'), { name: b.name, value: b.value }, b.textContent.trim(), '');
        });
        box.addEventListener('keydown', function (e) {   // a link that acts as a button answers Space too
            if (e.key === ' ' && e.target.matches('a[data-ai-open]')) { e.preventDefault(); e.target.click(); }
        });
        box.addEventListener('submit', function (e) {
            var f = e.target;
            if (f === field) {
                e.preventDefault();
                var text = input.value.trim();
                if (busy || !text) return;
                if (touch()) input.blur();
                send(field, { name: 'text', value: text }, text, text);
                input.value = '';
            } else if (f.hasAttribute('data-ai-choice')) {
                e.preventDefault();
                send(f, null, f.querySelector('button').textContent.trim(), '');
            } else if (f.hasAttribute('data-ai-reset')) {
                e.preventDefault();
                if (!busy && window.confirm(f.getAttribute('data-confirm'))) send(f, null, '', '');
            }
        });
        sheet.addEventListener('close', closed);
        window.addEventListener('popstate', function () { if (sheet.open && location.hash !== HASH) { pushed = false; window.wfoSheet.close(sheet); } });
        if (window.visualViewport) { window.visualViewport.addEventListener('resize', seen); window.visualViewport.addEventListener('scroll', seen); }
        if (location.hash === HASH) open(null);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
