/*
 * The leave form (My requests → New request, and the Leave page): the chosen days against the leave limits (3.31.226). The server answers with the days'
 * states ready to show and whether they stop the request; it decides again on Send, so without this script, or offline, the form works as it always did.
 */
(function () {
    'use strict';

    function init() {
        var box = document.querySelector('[data-ll]');
        var type = document.getElementById('ews-vac-type');
        var start = document.getElementById('ews-vac-start');
        var end = document.getElementById('ews-vac-end');
        var count = document.getElementById('ews-vac-days');
        if (!box || !type || !start || !end || !window.fetch || !window.FormData) return;
        var form = box.closest('form');
        var send = form ? form.querySelector('button[type="submit"]') : null;
        var asked = 0, timer = 0;

        function show(html, stop) {
            box.innerHTML = html;
            box.hidden = html === '';
            box.classList.remove('is-busy');
            if (count) count.hidden = html !== '';
            if (send) send.disabled = !!stop;
        }

        function ask() {
            var mine = ++asked;   // an answer to older dates is dropped
            clearTimeout(timer);
            if (send) send.disabled = false;
            if (!type.value || !start.value || !end.value || end.value < start.value) { show('', false); return; }
            box.classList.add('is-busy');
            timer = setTimeout(function () {
                var body = new FormData();
                body.append('action', 'ews_leave_days');
                body.append('nonce', box.getAttribute('data-nonce'));
                body.append('type', type.value);
                body.append('start', start.value);
                body.append('end', end.value);
                fetch(box.getAttribute('data-url'), { method: 'POST', credentials: 'same-origin', body: body })
                    .then(function (r) { if (!r.ok) throw new Error('' + r.status); return r.json(); })
                    .then(function (d) { if (mine === asked) show(typeof d.html === 'string' ? d.html : '', d.stop === true); })
                    .catch(function () { if (mine === asked) show('', false); });
            }, 250);
        }

        box.addEventListener('click', function (e) {
            var b = e.target.closest ? e.target.closest('[data-ll-take]') : null;
            if (!b) return;
            // The first day last: leave.js sets the earliest last day from it.
            end.min = '';
            end.value = b.getAttribute('data-end');
            start.value = b.getAttribute('data-start');
            start.dispatchEvent(new Event('change', { bubbles: true }));
            end.dispatchEvent(new Event('change', { bubbles: true }));
            start.focus();
        });
        [type, start, end].forEach(function (el) { el.addEventListener('change', ask); });
        ask();   // a browser that kept the typed dates after Back
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
