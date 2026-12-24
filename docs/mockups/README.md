# Mockups

Static HTML mockups (Step 1 of the task briefs in `docs/tasks/`), reviewed by the owner before any
code is written. Open `index.html` in a browser from a checkout: the screens load the plugin's real
stylesheets, fonts and icons from `workforce-one/assets/`.

- `attendance-corrections/`: `docs/tasks/attendance-corrections.md`
- `daily-workers/`: `docs/tasks/daily-workers.md`
- `office-minimum/`: `docs/tasks/office-minimum.md` (its Attendance screens start from snapshots of the real page in `_kit/snap/`)
- `hr-letter/`: `docs/tasks/hr-letter.md` (logical properties: the `-rtl` copy is identical)
- `employee-fields/`: `docs/tasks/hr-letter.md` §16 HL2 (logical properties: the `-rtl` copy is identical)
- `approval-reasons/`: `docs/tasks/admin-fallback-reason.md` and `docs/tasks/legacy-approval-cards.md` (logical properties: the `-rtl` copy is identical)
- `occasions/`: `docs/tasks/occasions.md` (`occasions.css` is written by `_kit/screens_occasions.py`; logical properties: the `-rtl` copy is identical)
- `leave-type/`: `docs/tasks/leave-type-attendance.md` (`leave-type.css` uses logical properties, so its `-rtl` copy is identical)
- `hub-reports/`: `docs/tasks/hub-reports.md` (`hub-reports.css` uses logical properties, so its `-rtl` copy is identical)
- `schedule-planner/`: `docs/tasks/schedule-planner.md` (its Attendance screens start from the real page's snapshots in `_kit/snap/`; `schedule-planner.css` uses logical properties, so its `-rtl` copy is identical)
- `ai-reports/`: `docs/tasks/ai-reports.md` (`ai-reports.css` uses logical properties, so its `-rtl` copy is identical)
- `ai-answers/`: `docs/tasks/ai-answers.md` (`ai-answers.css` is written by `_kit/screens_aianswers.py`; logical properties, identical `-rtl` copy)
- `whatsapp/`: `docs/tasks/whatsapp.md` §12–13 (`whatsapp.css` uses logical properties, so its `-rtl` copy is identical)
- `leave-attachments/`: `docs/tasks/leave-attachments.md` (`leave-files.css` uses logical properties, so its `-rtl` copy is identical)
- `attendance-insights/`: the Attendance Insights page, new look for computer and phone (UI/UX review, 2026-12-16); `index.html` is standalone
- `week-lock/`: `docs/tasks/week-lock.md` (same Attendance snapshots; `week-lock.css` uses logical properties, so its `-rtl` copy is identical)
- `subscription-enforce/`: `docs/tasks/licensing-enforce.md` §8 (`enforce.css`, logical properties, identical `-rtl` copy)
- `employee-accounts/`: `docs/tasks/employee-accounts.md` (phase 9.4; `accounts.css`, logical properties, identical `-rtl` copy)
- `subscription/`: `docs/tasks/licensing-observe.md` §5 (`subscription.css` uses logical properties, so its `-rtl` copy is identical)

Every screen is written twice, `<screen>.ar.html` (RTL) and `<screen>.en.html`, by
`_kit/build.py`. Edit the screens in `_kit/screens_*.py` and rebuild; don't edit the HTML by hand:

    python3 docs/mockups/_kit/build.py
    npx -y rtlcss@4 docs/mockups/daily-workers/daily-workers.css docs/mockups/daily-workers/daily-workers-rtl.css
    npx -y rtlcss@4 docs/mockups/attendance-corrections/corrections.css docs/mockups/attendance-corrections/corrections-rtl.css
    npx -y rtlcss@4 docs/mockups/office-minimum/office-minimum.css docs/mockups/office-minimum/office-minimum-rtl.css

Each feature's `.css` is the stylesheet Step 2 would ship for the new components. `_kit/mock.css`
holds mockup-only pieces (a stand-in WordPress toolbar, the phone lock screen for push).
`_kit/wp-admin-*.css` is WordPress's own admin CSS (GPL), copied so wp-admin screens look real.
