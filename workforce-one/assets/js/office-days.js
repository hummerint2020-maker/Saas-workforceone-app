/* Reports → Office days (3.31.220): a period's button fills the form instead of loading the page, and a result no longer of these choices says so.
   Without it the page works the same through its links and its form. */
(function () {
    'use strict';
    var page = document.querySelector('.wfo-od');
    var tab = page && page.querySelector('.ews-report-tab.active');
    if (tab && tab.scrollIntoView) tab.scrollIntoView({block: 'nearest', inline: 'nearest'});   // the last of the row: out of sight on a narrow screen
    var form = page && page.querySelector('.wfo-od-form');
    if (!form) return;
    var note = page.querySelector('[data-od-changed]');
    var result = page.querySelector('[data-od-result]');
    var save = page.querySelector('.wfo-od-save');
    var read = function () {
        return Array.prototype.map.call(form.querySelectorAll('input:not([type=hidden]),select'), function (f) { return f.type === 'checkbox' ? f.checked : f.value; }).join('|');
    };
    var first = read();
    var check = function () {
        var old = !!result && read() !== first;
        if (note) note.hidden = !old;
        if (result) result.classList.toggle('is-old', old);
        if (save) save.hidden = old;   // what would be saved is the result on the page, not the choices above it
    };
    form.addEventListener('input', check);
    form.addEventListener('change', check);
    window.addEventListener('pageshow', check);
    form.addEventListener('click', function (e) {
        var a = e.target.closest('[data-od-from]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        form.elements.od_from.value = a.getAttribute('data-od-from');
        form.elements.od_to.value = a.getAttribute('data-od-to');
        check();
    });
})();
