/* Employee app → My requests, waiting first (3.31.202, templates/app/requests-waiting.php): "Keep it" closes the question about
   withdrawing and goes back to its button; "New request" shows only its "+" while the page goes down. The page works without it. */
(function () {
    'use strict';
    function init() {
        var root = document.querySelector('.wfo-rw');
        if (!root) return;
        root.querySelectorAll('[data-rw-keep]').forEach(function (b) {
            var box = b.closest('details'), sum = box.querySelector('summary');
            b.hidden = false;
            box.classList.add('has-keep');   // its own button closes it, so the first one can go
            b.addEventListener('click', function () { box.open = false; sum.focus(); });
            box.addEventListener('toggle', function () { if (box.open) b.focus(); });
        });
        // A link to History ("Show older", a filter): the keyboard goes on from there.
        if (location.hash === '#wfo-rw-history') { var h = document.getElementById('wfo-rw-history'); if (h) h.focus({ preventScroll: true }); }
        var fab = root.querySelector('[data-rw-fab]'), last = window.scrollY, wait = false;
        if (!fab) return;
        fab.setAttribute('aria-label', fab.textContent.trim());
        window.addEventListener('scroll', function () {
            if (wait || (window.wfoPage && window.wfoPage.held())) return;   // a sheet is open: the page did not move
            wait = true;
            window.requestAnimationFrame(function () {
                var y = Math.max(0, window.scrollY);
                if (y < 40 || y < last - 6) fab.classList.remove('is-min'); else if (y > last + 6) fab.classList.add('is-min');
                if (Math.abs(y - last) > 6 || y < 40) last = y;
                wait = false;
            });
        }, { passive: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
}());
