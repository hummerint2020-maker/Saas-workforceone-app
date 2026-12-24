/* Employee app manager Attendance grid (templates/app/attendance.php).
   Every day is a button (td.ews-att-day > .wfo-attg-chip); one picker (#wfo-attg-picker) serves them
   all: next to the day on a computer, a sheet from the bottom on a phone (700px and narrower, the
   width the grid turns into cards). Only changed days are sent, each with the value it had when the
   page loaded, so a stale page cannot overwrite another manager's newer work (the server reports it
   as a conflict). "By the schedule" branches (3.31.72): a day that takes a branch shows it under its
   status; the picker offers that employee's branches; "Branch…" above a day sets it for everyone
   shown who has that branch. Change requests to HR (3.31.169): on a final week (form[data-ews-sc]) the same changes are listed in
   a sheet (#wfo-sc-sheet) with a reason, and sent to HR instead of saved; a day already waiting for HR cannot be picked. */
(function () {
    'use strict';

    function init() {
        var form = document.getElementById('ews-grid-form');
        if (!form) return;
        var cells = Array.prototype.slice.call(form.querySelectorAll('td.ews-att-day[data-employee]:not([data-held]):not([data-sc-open]):not([data-sp])'));   // a planner draft's day (data-sp, 3.31.170) is saved by the planner, not here
        var picker = document.getElementById('wfo-attg-picker');
        var scrim = form.querySelector('.wfo-attg-scrim');
        var title = document.getElementById('wfo-attg-picker-title');
        var count = form.querySelector('.wfo-attg-count');
        var undo = form.querySelector('.wfo-attg-undo');
        var notSet = picker ? (picker.querySelector('[data-value=""]') || {}).textContent || '' : '';
        var phone = window.matchMedia ? window.matchMedia('(max-width: 700px)') : { matches: false };
        var current = null;
        var submitting = false;

        var branchStatuses = [];
        try { branchStatuses = JSON.parse(form.getAttribute('data-ews-branch-statuses') || '[]'); } catch (err) { branchStatuses = []; }
        var branchMode = form.hasAttribute('data-ews-branch-statuses');
        var branchBox = picker ? picker.querySelector('[data-ews-branches]') : null;

        cells.forEach(function (td) {
            td.dataset.value = td.getAttribute('data-planned') || '';
            td.dataset.original = td.dataset.value;
            if (branchMode) td.dataset.originalBranch = td.getAttribute('data-branch') || '';
        });

        function takesBranch(value) { return branchMode && branchStatuses.indexOf(value) !== -1; }
        function cellBranches(td) { return (td.getAttribute('data-branches') || '').split(',').filter(Boolean); }
        function isChanged(td) { return td.dataset.value !== td.dataset.original || (branchMode && (td.getAttribute('data-branch') || '') !== td.dataset.originalBranch); }

        function setBranch(td, id) {
            td.setAttribute('data-branch', id || '');
            var label = td.querySelector('.wfo-attg-branch');
            if (label) {
                var btn = id && branchBox ? branchBox.querySelector('[data-branch="' + id + '"]') : null;
                label.textContent = btn ? btn.textContent : (td.getAttribute('data-main-name') || '');
                label.classList.toggle('is-main', !id);
                label.hidden = !takesBranch(td.dataset.value);
            }
            td.classList.toggle('is-changed', isChanged(td));
        }

        // Week picker: open the chosen week straight away.
        document.querySelectorAll('[data-ews-autosubmit]').forEach(function (input) {
            input.addEventListener('change', function () { if (input.form) input.form.submit(); });
        });

        function planClass(value) { return 'ews-plan-' + (value || 'not-set').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); }

        function changedCells() { return cells.filter(isChanged); }

        function updateCount() {
            if (!count) return;
            var n = changedCells().length;
            count.textContent = n === 0 ? count.getAttribute('data-none') : (n === 1 ? count.getAttribute('data-one') : (count.getAttribute('data-many') || '%d').replace('%d', n));
            form.classList.toggle('has-changes', n > 0);
            if (undo) undo.hidden = n === 0;
        }

        function setValue(td, value) {
            var before = td.dataset.value;
            td.dataset.value = value;
            td.setAttribute('data-planned', value);
            Array.prototype.slice.call(td.classList).forEach(function (c) { if (c.indexOf('ews-plan-') === 0) td.classList.remove(c); });
            td.classList.add(planClass(value));
            var b = td.querySelector('.wfo-attg-chip b');
            if (b) b.textContent = value || notSet;
            if (branchMode) {
                if (!takesBranch(value)) td.setAttribute('data-branch', '');
                setBranch(td, td.getAttribute('data-branch') || '');
            } else td.classList.toggle('is-changed', value !== td.dataset.original);
            if (td.hasAttribute('data-sp')) td.dispatchEvent(new CustomEvent('ews:cellset', { bubbles: true, detail: { value: value, before: before } }));
        }

        function closePicker(focusBack) {
            if (!picker || picker.hidden) return;
            picker.hidden = true;
            if (scrim) scrim.hidden = true;
            picker.classList.remove('is-sheet');
            var chip = current && current.querySelector('.wfo-attg-chip');
            if (chip) chip.setAttribute('aria-expanded', 'false');
            if (focusBack && chip) chip.focus({ preventScroll: true });
            current = null;
        }

        function openPicker(td) {
            if (!picker) return;
            if (current === td && !picker.hidden) { closePicker(true); return; }
            closePicker(false);
            current = td;
            var chip = td.querySelector('.wfo-attg-chip');
            if (title && chip) title.textContent = chip.getAttribute('data-title') || '';
            picker.querySelectorAll('[role=option]').forEach(function (o) {
                o.setAttribute('aria-selected', o.getAttribute('data-value') === td.dataset.value ? 'true' : 'false');
            });
            if (branchBox) {
                var mine = cellBranches(td), now = td.getAttribute('data-branch') || '';
                branchBox.hidden = !takesBranch(td.dataset.value);
                branchBox.querySelectorAll('[data-branch]').forEach(function (btn) {
                    var id = btn.getAttribute('data-branch');
                    btn.hidden = id !== '' && mine.indexOf(id) === -1;
                    btn.setAttribute('aria-pressed', id === now ? 'true' : 'false');
                });
            }
            picker.hidden = false;
            if (chip) chip.setAttribute('aria-expanded', 'true');
            if (phone.matches) {
                picker.classList.add('is-sheet');
                picker.style.top = picker.style.left = '';
                if (scrim) scrim.hidden = false;
            } else {
                var r = chip.getBoundingClientRect();
                var w = picker.offsetWidth, h = picker.offsetHeight;
                var left = Math.min(Math.max(8, r.left + r.width / 2 - w / 2), window.innerWidth - w - 8);
                var top = r.bottom + 6;
                if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - 6);
                picker.style.left = left + 'px';
                picker.style.top = top + 'px';
            }
            var sel = picker.querySelector('[aria-selected=true]') || picker.querySelector('[role=option]');
            if (sel) sel.focus({ preventScroll: true });
        }

        form.addEventListener('click', function (e) {
            var chip = e.target.closest('.wfo-attg-chip');
            if (chip) { openPicker(chip.closest('td')); return; }
        });
        if (picker) {
            picker.addEventListener('click', function (e) {
                if (e.target.closest('.wfo-attg-picker-close')) { closePicker(true); return; }
                var branchBtn = e.target.closest('[data-branch]');
                if (branchBtn && current) { setBranch(current, branchBtn.getAttribute('data-branch')); updateCount(); closePicker(true); return; }
                var opt = e.target.closest('[role=option]');
                if (!opt || !current) return;
                var td = current;
                setValue(td, opt.getAttribute('data-value') || '');
                updateCount();
                // A day that takes a branch keeps the picker open on its branches (when there is a choice).
                if (branchBox && takesBranch(td.dataset.value) && cellBranches(td).length > 1) { closePicker(false); openPicker(td); return; }
                closePicker(true);
            });
            picker.addEventListener('keydown', function (e) {
                var opts = Array.prototype.slice.call(picker.querySelectorAll('[role=option]'));
                var i = opts.indexOf(document.activeElement);
                if (e.key === 'Escape') { e.preventDefault(); closePicker(true); }
                else if (e.key === 'ArrowDown' || e.key === 'ArrowRight') { e.preventDefault(); (opts[i + 1] || opts[0]).focus(); }
                else if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') { e.preventDefault(); (opts[i - 1] || opts[opts.length - 1]).focus(); }
            });
        }
        if (scrim) scrim.addEventListener('click', function () { closePicker(true); });
        document.addEventListener('click', function (e) {
            if (!picker || picker.hidden || picker.classList.contains('is-sheet')) return;
            if (!e.target.closest('#wfo-attg-picker') && !e.target.closest('.wfo-attg-chip')) closePicker(false);
        });
        // On a phone it is a sheet, and the browser's own bar coming back is a resize too.
        window.addEventListener('resize', function () { if (picker && !(picker.classList.contains('is-sheet') && phone.matches)) closePicker(false); });
        window.addEventListener('scroll', function () { if (picker && !picker.classList.contains('is-sheet')) closePicker(false); }, { passive: true });

        // "Set…" and "Branch…" change the people on the screen only: a row the search or the team filter hides is left alone (3.31.197).
        function shown(td) { return td.parentNode.style.display !== 'none'; }

        // "Set…" above a day column fills that day for every employee shown.
        document.querySelectorAll('[data-ews-fill-day]').forEach(function (select) {
            select.addEventListener('change', function () {
                var day = select.getAttribute('data-ews-fill-day');
                if (select.value !== '') {
                    cells.forEach(function (td) { if (td.getAttribute('data-day') === day && shown(td)) setValue(td, select.value); });
                    updateCount();
                }
                select.value = '';
            });
        });

        // "Branch…" above a day: that branch for everyone shown who has it and works there that day.
        document.querySelectorAll('[data-ews-fill-branch]').forEach(function (select) {
            select.addEventListener('change', function () {
                var day = select.getAttribute('data-ews-fill-branch'), id = select.value;
                if (id !== '') {
                    cells.forEach(function (td) {
                        if (td.getAttribute('data-day') !== day || !shown(td) || !takesBranch(td.dataset.value)) return;
                        if (id === 'main') setBranch(td, '');
                        else if (cellBranches(td).indexOf(id) !== -1) setBranch(td, id);
                    });
                    updateCount();
                }
                select.value = '';
            });
        });

        // The days' names stay at the top of the screen while you scroll (3.31.197): only when the whole table fits, because a table
        // that scrolls sideways inside its card keeps its header in the card.
        var wrap = form.querySelector('.ews-att-table-wrap'), table = wrap && wrap.querySelector('table');
        if (table && window.ResizeObserver) {
            var fit = function () { wrap.classList.toggle('is-fit', table.offsetWidth <= wrap.clientWidth); };
            var seen = new ResizeObserver(fit);
            seen.observe(wrap); seen.observe(table);   // a long status or branch name can make the table wider
            fit();
        }

        // Undo: every day back to what it was when the page opened.
        if (undo) undo.addEventListener('click', function () {
            cells.forEach(function (td) {
                if (!isChanged(td)) return;
                if (branchMode) td.setAttribute('data-branch', td.dataset.originalBranch);
                setValue(td, td.dataset.original);
            });
            updateCount();
        });

        // Search and team filter.
        var search = document.getElementById('ews-att-search');
        var teamFilter = document.getElementById('ews-att-team');
        function filterAttendance() {
            var q = (search ? search.value : '').trim().toLowerCase();
            var team = teamFilter ? teamFilter.value.trim().toLowerCase() : 'all';
            document.querySelectorAll('.ews-att-employee-row').forEach(function (row) {
                var name = row.getAttribute('data-employee-name') || '';
                var teams = (row.getAttribute('data-team') || '').split('|');
                row.style.display = (!q || name.indexOf(q) !== -1) && (team === 'all' || teams.indexOf(team) !== -1) ? '' : 'none';
            });
        }
        // A long list (3.31.71) is searched and filtered on the server: Enter or a team change sends the form.
        var server = search && search.closest('[data-ews-server-list]');
        if (server) {
            // Unsaved changes still get the browser's leave-page warning (beforeunload below).
            if (teamFilter) teamFilter.addEventListener('change', function () { server.submit(); });
        } else {
            if (search) search.addEventListener('input', filterAttendance);
            if (teamFilter) teamFilter.addEventListener('change', filterAttendance);
        }

        form.addEventListener('submit', function () {
            submitting = true;
            var marker = form.querySelector('input[name="attendance_client"]');
            if (marker) marker.value = phone.matches ? 'mobile' : 'desktop';
            var payload = form.querySelector('#ews-att-changes-json');
            if (payload) payload.value = JSON.stringify(changedCells().map(function (td) {
                var c = {
                    employee: parseInt(td.getAttribute('data-employee') || '0', 10),
                    day: parseInt(td.getAttribute('data-day') || '-1', 10),
                    status: td.dataset.value,
                    original: td.dataset.original === '' ? null : td.dataset.original
                };
                if (branchMode) c.branch = td.getAttribute('data-branch') || '';
                return c;
            }));
        });

        // Change requests to HR: "Send to HR…" lists the changes in the sheet; its button sends the form.
        var scSheet = form.hasAttribute('data-ews-sc') ? document.getElementById('wfo-sc-sheet') : null;
        var scOpen = form.querySelector('button[data-sc-send-open]');
        if (scSheet && scOpen) scOpen.addEventListener('click', function () {
            var list = scSheet.querySelector('[data-sc-list]');
            var arrow = scSheet.querySelector('template[data-sc-arrow]');
            var changed = changedCells();
            var max = parseInt(form.getAttribute('data-sc-max') || '0', 10);
            list.textContent = '';
            changed.forEach(function (td) {
                var chip = td.querySelector('.wfo-attg-chip');
                var parts = (chip ? chip.getAttribute('data-title') || '' : '').split(' · ');
                var li = document.createElement('li');
                var b = document.createElement('b'); b.textContent = parts[0] || ''; li.appendChild(b);
                var day = document.createElement('span'); day.textContent = parts.slice(1).join(' · '); li.appendChild(day);
                var ch = document.createElement('span'); ch.className = 'wfo-sc-change';
                ch.appendChild(document.createTextNode(td.dataset.original || notSet));
                var em = document.createElement('em');
                if (arrow) em.appendChild(arrow.content.cloneNode(true));
                ch.appendChild(em);
                ch.appendChild(document.createTextNode(td.dataset.value || notSet));
                li.appendChild(ch);
                list.appendChild(li);
            });
            var tooMany = max > 0 && changed.length > max;
            var warn = scSheet.querySelector('[data-sc-too-many]');
            if (warn) warn.hidden = !tooMany;
            var send = scSheet.querySelector('[data-sc-send]');
            if (send) send.disabled = tooMany || changed.length === 0;
            if (window.wfoSheet) window.wfoSheet.open(scSheet, scOpen);
        });

        // Leaving with changes that are not saved: ask first.
        window.addEventListener('beforeunload', function (e) {
            if (submitting || changedCells().length === 0) return;
            e.preventDefault();
            e.returnValue = count ? count.getAttribute('data-leave') || '' : '';
        });

        updateCount();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
