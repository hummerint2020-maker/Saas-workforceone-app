/* Employee app → My approvals, overdue first (3.31.203, templates/app/approvals-overdue.php). Reject opens its question inside the card:
   the reason (required where the type needs one), "Keep it" and Reject; it takes the place of the "Are you sure?" dialog. "Approve the
   selected" says how many. Select itself is assets/js/approvals.js. Without this script Reject sends the form at once, as any form. */
(function () {
    'use strict';
    var root = document.querySelector('.wfo-ao[data-apv]');
    if (!root) return;

    function parts(form) {
        return { foot: form.querySelector('.wfo-ao-foot'), panel: form.querySelector('[data-ao-panel]'), why: form.querySelector('[data-ao-why]'), note: form.querySelector('[data-ao-note]'),
            err: form.querySelector('[data-ao-err]'), btn: form.querySelector('[data-ao-reject]') };
    }
    // One note field is sent, never two: the one on screen.
    function open(form) {
        var p = parts(form);
        if (!p.panel) return;
        root.querySelectorAll('[data-ao-panel]:not([hidden])').forEach(function (o) { close(o.closest('form'), false); });
        if (p.why) { p.why.disabled = false; if (p.why.value === '' && p.note) p.why.value = p.note.value; }
        if (p.note) p.note.disabled = true;
        p.panel.hidden = false; p.foot.hidden = true;
        p.btn.setAttribute('aria-expanded', 'true');
        (p.why || p.panel.querySelector('[data-ao-keep]')).focus();
    }
    function close(form, back) {
        var p = parts(form);
        if (!p.panel || p.panel.hidden) return;
        if (p.note) p.note.disabled = false;   // what was written about rejecting stays here: Approve must not send it
        if (p.why) p.why.disabled = true;
        if (p.err) p.err.hidden = true;
        p.panel.hidden = true; p.foot.hidden = false;
        p.btn.setAttribute('aria-expanded', 'false');
        if (back) p.btn.focus();
    }

    // A reload can bring the fields back as they were (Firefox), with every question closed.
    root.querySelectorAll('[data-ao-note]').forEach(function (n) { n.disabled = false; });
    root.querySelectorAll('[data-ao-why]').forEach(function (n) { n.disabled = true; });

    // On the way down (capture), before the app's own dialog and its guard against a second press see the form.
    root.addEventListener('submit', function (e) {
        var form = e.target, btn = e.submitter;
        if (!form.matches('[data-apv-form]') || !btn) return;
        if (btn.hasAttribute('data-ao-reject')) {
            e.preventDefault(); e.stopPropagation();
            open(form);
        } else if (btn.hasAttribute('data-ao-go')) {
            var p = parts(form);
            if (form.hasAttribute('data-ao-need') && p.why && p.why.value.trim() === '') {
                e.preventDefault(); e.stopPropagation();
                p.err.hidden = false; p.why.setAttribute('aria-invalid', 'true'); p.why.focus();
                return;
            }
            form.dataset.ewsConfirmApproved = '1';   // the question was asked in the card
        }
    }, true);
    root.addEventListener('click', function (e) {
        var keep = e.target.closest('[data-ao-keep]');
        if (keep) close(keep.closest('form'), true);
        else if (e.target.closest('[data-apv-select]')) root.querySelectorAll('[data-ao-panel]:not([hidden])').forEach(function (o) { close(o.closest('form'), false); });
    });
    root.addEventListener('keydown', function (e) {
        var panel = e.key === 'Escape' && e.target.closest('[data-ao-panel]');
        if (panel) { e.preventDefault(); close(panel.closest('form'), true); }
    });
    root.addEventListener('input', function (e) {
        if (!e.target.matches('[data-ao-why]') || e.target.value.trim() === '') return;
        e.target.removeAttribute('aria-invalid');
        parts(e.target.closest('form')).err.hidden = true;
    });

    // "Approve 3": the words for each number come from the page (their plural is the language's own).
    var go = root.querySelector('[data-apv-bulk-go]'), labels = [];
    if (go) {
        try { labels = JSON.parse(go.getAttribute('data-ao-labels') || '[]'); } catch (x) { labels = []; }
        var plain = go.textContent;
        var name = function () { go.textContent = labels[root.querySelectorAll('[data-apv-pick]:checked').length - 1] || plain; };
        root.addEventListener('change', function (e) { if (e.target.matches('[data-apv-pick]')) name(); });
        root.addEventListener('click', function (e) {
            if (e.target.closest('[data-apv-select]')) { root.classList.add('is-picking'); name(); var c = root.querySelector('[data-apv-pick]'); if (c) c.focus(); }
            if (e.target.closest('[data-apv-select-done]')) { root.classList.remove('is-picking'); name(); var s = root.querySelector('[data-apv-select]'); if (s) s.focus(); }
        });
    }
    if (location.hash === '#wfo-ao-last') { var h = document.getElementById('wfo-ao-last'); if (h) h.focus({ preventScroll: true }); }
}());
