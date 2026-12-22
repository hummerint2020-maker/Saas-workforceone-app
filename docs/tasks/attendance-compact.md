# Attendance page: the compact layout (owner, 2026-12-22)

The owner looked at five new designs for the manager's Attendance page and kept the page as it is ("لا ده الحالي افضل بكتير"), then approved
a tidier arrangement of the same page with all of its features on ("اعمل الترتيب ده في الإضافة").
Mockup: `docs/mockups/attendance-compact/` (before / after of the real page; next week and a final week, laptop and phone; `mock.js` holds the
CSS and DOM changes used for the pictures).

## Decisions (owner)
1. The same look and every feature stays; only the space above the table shrinks.
2. The cards: one row on a laptop (as many columns as cards), three to a row on a phone, without the arrow and the leave types' line there.
3. "Set…" and "Branch…" side by side. On a laptop the office and managers' counters show once, in the table's header, side by side.
4. The office minimum warning is one line with the short days; "Details" opens what it shows today (Teams, Managers).
5. "Plan the week" is one line and its button; the long explanation goes.
6. Days that have not come yet show the plan only: no "Awaiting sign in", no "0 recorded · 0 absent". Today keeps them.
7. On a phone the texts are not cut; the intro, the "Schedule Controls" title and the colour legend go. On a laptop the legend and the line
   under "Schedule Controls" go.
8. A switch in Features, off by default (the project's convention); off = the page as before.

## Design (as built)
- **Data:** one option, `ews_feature_attendance_compact` (bool, absent = off). No schema, no migration, nothing to undo on uninstall beyond
  the plugin's option list.
- **Switch:** `Options.php`, `FeatureSections.php` (section `attendance_compact`, Attendance tab), `trait-features.php` (written and audited
  only when switched), the card in `templates/admin/features.php`.
- **Page:** `attendance_compact_enabled()` passes `$compact` to the template, which adds the class `wfo-att-compact` and leaves out what a day
  to come does not need. The office minimum banner becomes a `<details>`; its sheets stay outside it. Everything else is
  `app-attendance-compact.css`, loaded after `app-attendance.css` only while the switch is on; every layout rule is under the class.
- **Off:** the page's HTML is byte for byte the same (compared with the previous branch: two weeks, with and without the managers' minimum).
- **Not touched:** saving, the week lock, change requests, the planner's draft section, the counters' script.

## Differences from the mockup
- On a phone the final week's explanation stays, in small text: it says whether a change is recorded or goes to HR.
- "Details" has an arrow that turns when it is open.
- The fields keep 16px letters on a phone (smaller letters make an iPhone zoom in when a field is touched), so a day's box is a little wider.
- Between 901 and 1279 pixels six cards take two rows of three, and five up to 1100 pixels: on one line their words broke.
- Six or seven working days, or a small screen: "Set…" and "Branch…" go one above the other, so the days stay on one line.
- On a tablet (701 to 900 pixels) the page has an empty 260px above the search; the compact layout does not. Off, it is as it was.

## Review (2026-12-22, read-only)
Fixed: five cards ran over their edge between 901 and 1100px; six or seven days took two or three lines; a Features browser test listed the
tab's cards by hand; the new test now saves the switch through the real form (value, Audit Log, a save without the card keeps it).
Not fixed: the new test does not clear a company holiday left by another suite (each suite cleans its own).

## Hide the row of days (3.31.199; owner, 2026-12-22: "ضيف أوبشن إخفاء صف الأيام بس")
- `ews_feature_attendance_hide_days`, a switch of its own in Features (Attendance tab), off by default, with either layout.
- Hides "Set…", "Branch…" and the days' boxes. The search, the filters and the department choice stay.
- On a phone there is no table header, so with the office minimum on the boxes stay with their counters only, the whole week in one short row (3.31.200).
- Hides controls, not a permission: a day is still changed from the list, one person at a time.
- Review (read-only, 2026-12-22): fixed: a label for a field that is not there, the switch's description promised too much, the test now checks the Audit Log, a save without the card, and the page with no office minimum.
