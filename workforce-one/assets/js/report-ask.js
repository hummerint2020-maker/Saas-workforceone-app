/* AI on reports: "Ask about the reports" in the Report Center (3.31.172, templates/app/report-ask.php).
   A question and "Clear the conversation" are sent without reloading the page; the box comes back from the server (already escaped)
   and replaces the old one. Without this script the forms post and the page reloads with the same result. */
(function () {
    'use strict';
    var busy = false;

    function box() { return document.querySelector('[data-ai-ask]'); }

    function status(text) {
        var s = document.querySelector('[data-ai-status]');
        if (!s) return;
        s.textContent = text || '';
        s.hidden = !text;
    }

    function say(text) {
        var b = box();
        if (!b || !text) return;
        var m = b.querySelector('.wfo-ai-msg');
        if (!m) { m = document.createElement('div'); b.insertBefore(m, b.querySelector('.wfo-ai-chat') || b.querySelector('.wfo-ai-chips')); }
        m.className = 'ews-notice wfo-ai-msg is-error';
        m.setAttribute('role', 'alert');
        m.textContent = text;
    }

    function replace(html) {
        var wrap = document.createElement('div');
        wrap.innerHTML = html || '';
        var fresh = wrap.querySelector('[data-ai-ask]');
        var now = box();
        if (!fresh || !now) return false;
        now.parentNode.replaceChild(fresh, now);
        bind();
        var chat = fresh.querySelector('[data-ai-chat]');
        if (chat) chat.scrollTop = chat.scrollHeight;
        return true;
    }

    function send(form, keep) {
        var body = new FormData(form);
        body.append('ajax', '1');
        return fetch(form.getAttribute('action'), { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json().catch(function () { return null; }); })
            .then(function (j) {
                if (!j) throw new Error('');
                var text = keep;
                if (!replace(j.html) && j.message && j.message.text) say(j.message.text);
                if (!j.ok && text) { var i = document.querySelector('[data-ai-form] input[name=text]'); if (i) i.value = text; }
                return j;
            });
    }

    function bind() {
        var b = box();
        if (!b || b.dataset.bound || !window.fetch || !window.FormData) return;
        b.dataset.bound = '1';
        var form = b.querySelector('[data-ai-form]');
        var input = form ? form.querySelector('input[name=text]') : null;
        b.querySelectorAll('[data-ai-example]').forEach(function (chip) {
            chip.addEventListener('click', function () { if (input && !input.disabled) { input.value = chip.textContent; input.focus(); } });
        });
        if (form) form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (busy || !input) return;
            var text = input.value.trim();
            if (!text) return;
            busy = true;
            var button = form.querySelector('button[type=submit]');
            if (button) button.disabled = true;
            input.readOnly = true;
            b.setAttribute('aria-busy', 'true');
            status(form.getAttribute('data-thinking'));
            send(form, text).catch(function () {
                status('');
                if (button) button.disabled = false;
                input.readOnly = false;
                b.removeAttribute('aria-busy');
                say(form.getAttribute('data-failed'));
            }).then(function () { busy = false; });
        });
        // 3.31.190: "Which one?" — a name button sends only its index; the server takes the person from its own copy.
        b.querySelectorAll('[data-ai-choice]').forEach(function (f) {
            f.addEventListener('submit', function (e) {
                e.preventDefault();
                if (busy) return;
                busy = true;
                b.querySelectorAll('[data-ai-choice] button').forEach(function (x) { x.disabled = true; });
                b.setAttribute('aria-busy', 'true');
                status(form ? form.getAttribute('data-thinking') : '');
                send(f, '').catch(function () { status(''); b.removeAttribute('aria-busy'); say(form ? form.getAttribute('data-failed') : ''); }).then(function () { busy = false; });
            });
        });
        var reset = b.querySelector('[data-ai-reset]');
        if (reset) reset.addEventListener('submit', function (e) {
            e.preventDefault();
            if (busy) return;
            if (!window.confirm(reset.getAttribute('data-confirm'))) return;
            busy = true;
            send(reset, '').catch(function () { say(form ? form.getAttribute('data-failed') : ''); }).then(function () { busy = false; });
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind); else bind();
})();
