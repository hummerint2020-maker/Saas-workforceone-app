# Attendance Insights: the "Pulse" look (owner, 2026-12-16)

**Mockup:** `docs/mockups/attendance-insights/direction-a.html`, chosen out of four looks:
- the first new look, `index.html`;
- three directions, `direction-a/b/c.html`.

**Status:** owner's decisions recorded. The architect's design comes next.

## Owner's decisions
1. **Direction A, "Pulse".** It has three parts:
   - a ring for today with the statuses beside it;
   - a "When people arrived" chart;
   - the week as a heat map.
2. **Scope: the employee app page only** (`?ews_view=attendance-insights`). The wp-admin Attendance Insights page stays as it is.
3. **The ring's total is everyone expected to sign in:** Office and WFH, that is, any day whose type needs a sign-in. Leave, trips and days off stay outside it, as today (`expected_focus`).
4. **Arrival chart:**
   - one bar every **30 minutes**, Office and WFH together;
   - on time in green and late in orange, judged by each person's own shift (`sign_in_classification`);
   - a striped bar for who is still expected.
5. **Refresh:** the owner asked what is best for performance and architecture. Recommended, and shown in the mockup:
   - **no timer**;
   - a ↻ Refresh button;
   - today updates by itself when the viewer comes back to the tab or the app after more than 5 minutes away;
   - only today's numbers are fetched (the ring and the chart), not the week.
6. **Statuses are clickable** (owner asked). Everything that shows a number opens the people behind it:
   - each status;
   - each part of the ring;
   - each chart bar (the striped one lists who is still expected);
   - each week cell.

   It opens as a side panel on a computer and a bottom sheet on a phone; each name opens that employee's day; only people the viewer may see, as today.

## From the two UI/UX reviews (kept in every look)
**Dates and colour**
- One date control: the day with ‹ ›, its week under it, and Today.
- One colour per meaning on the whole page.

**Zeros**
- Zeros are faded, or listed in one "none" line.

**Week view**
- On a computer, the week has category colours and a weekly total, hides empty rows, and notes the days off.
- On a phone, the week is a list of days with coloured bars and no sideways scroll, and the date bar stays at the top.

**Drill-down**
- Every number opens the people behind it: a panel on a computer, a sheet from the bottom on a phone.

## Conventions
- New look behind a Features switch, off by default.
- English first; Arabic (right to left) must work.

---

# Architect's design (read-only Opus, 2026-12-16; target 3.31.195)

## 1. How the page works today
`attendance_insights_content()` (`includes/trait-attendance-insights.php`) does this, in order:
1. Checks `can('ews_view_reports')`.
2. Reads `focus_date` and `team` from GET, and builds the week with `week_dates_configured($focus)`.
3. Sets the scope: admins (`manage_options`) get department 0; everyone else gets `current_department_id()`.
4. Loads the teams with `insights_teams($department)`: 2 queries.
5. Builds the people list: `department_scoped_employees($this->emps())`, then `insights_employees()`.
6. Runs `insights_compute()`:
   - `insights_load()`: 2 queries (schedule and time_logs for the whole range);
   - `shift_prime_people()` and `company_leave_dates()`;
   - then `insights_day()` for each employee and each day.

**Cost.** The caches cover `working_hours`, the shifts and `schedule_type_config`, so there is **no N+1**: about 10–14 queries for any headcount (`tests/e2e_speed.py` checks this).

**Names.** The app page keeps the names in `data-names` JSON on each button and shows them as a plain drawer: no ids and no links. The app page has no metrics or attention list.

**Golden.** It already covers `/app/?ews_view=attendance-insights`.

**Two current behaviours that matter for Pulse:**
- `insights_day()['missing_sign_out']` is true all day for anyone who signed in today. Pulse uses `CardLists::missingOut(..., $shiftEnd)`, as Attendance cards does.
- On a future day, `Insights::actual()` gives `Pending` for everyone expected.

## 2. Data
**No new SQL.** `insights_day()` gains one key, `in_at`; callers read named keys, so the wp-admin output stays the same.

**New private `insights_pulse_focus()`.** For each employee it returns:
- `id`, `name`, `sub` (first team, else `domain_name`), `initials`;
- `plan`, `actual`, `expected`;
- `in` (H:i), `next_day`;
- `late_min` (`Lateness::minutesLate` against `working_hours`);
- `missing_out` (`CardLists::missingOut`).

No pictures: a picture per person risks N+1 queries.

**New pure class `src/Attendance/Pulse.php`** (no WordPress calls), with these functions:
- `ring()`: total = expected (decision 3); parts Present, Late, Pending, Absent; `outside` for expected people with another actual.
- `minuteOf()`: minutes from `work_date 00:00`, as a UTC DateTimeImmutable; an overnight sign-in gives 1440 or more and a "+1" label.
- `bucketStart()`, `arrivals()` (30 min; empty bars kept; past 24 bars the ends fold into "before" / "after"), `label()`.
- `heat()` (levels 0–4, zero rows, totals), `daysOff()`, `foldZeros()`.

**What goes where:**
- Chart bars = ring people who are Present or Late.
- Striped bar = Pending.
- Heat cells = `drill[$d]['plan'][$cat]`.

## 3. Refresh endpoint
admin-post `ews_insights_today` (GET), following the `ews_att_cards` pattern. It lives in the new `includes/trait-insights-pulse.php`.

**Checks, in order:**
1. `nocache_headers`;
2. off → 404 `off`;
3. not logged in, or the nonce `ews_insights_today` fails → 403 `nonce`;
4. no `ews_view_reports` → 403 `access`.

**Scope.** Today's scope lines move into `insights_app_scope($team)`, shared by the page and the endpoint, so the two cannot drift.

**Day.** Always the server's today. If the client's `day` differs → 409 `day`, and the page says a new day has started.

**What it reads.** Only today, through `insights_load($ids,$today,$today)`.

**Response.** `{day, updated, html, lists, people}`, where `html` is the same today partial the page uses. No server cache (constant cost, about 8 queries); the endpoint is added to e2e_speed.

**JS (`assets/js/app-insights-pulse.js`):**
- It only works when the root has `data-live="1"`, which is set only on today.
- The ↻ button is locked while a request is in flight, using one AbortController.
- On `visibilitychange` (and on `pageshow` when persisted), it refreshes after more than 5 minutes away. **No setInterval.**
- Errors:
  - `nonce`: "Reload the page";
  - `off` / `access`: "Not available";
  - anything else: a retry message, keeping the old numbers.
- "Updated HH:MM" sits in an `aria-live` region.

## 4. Templates, CSS, JS
**Off stays identical.** `attendance_insights_content()` returns `insights_pulse_content()` only while the switch is on. The old template, CSS and JS are untouched, and the old CSS is enqueued only while the switch is off.

**New files:**
- `templates/app/insights-pulse.php`;
- `templates/app/insights-pulse-today.php`, the partial shared with the endpoint;
- `assets/css/app-insights-pulse.css` and its rtlcss twin;
- `assets/js/app-insights-pulse.js`.

The page also carries a data island, `<script type="application/json">`, holding ids only: about 60 KB at 500 people.

**Date control.** Plain links: ‹ day ›, the week's day chips, Today and the team select. It works without JS, and it is one sticky row on a phone.

**Zeros and the week.**
- `foldZeros` and the "none" line.
- Heat rows that are zero all week are hidden, with a note.
- `daysOff()` gives the days-off note.
- Desktop: the week is a `<table>` heat map with a total column.
- Phone: a `<details>` for each day, showing a stacked bar and the total; no sideways scroll.

**Drill-down.** A `<dialog class="wfo-pulse-sheet">`: a side panel from 701 px wide, a bottom sheet below that (from `.wfo-ac-sheet` and sheet.js).
- Every number is a `<button data-pulse-list=…>`.
- Esc, the ✕ and a tap outside close it, and focus returns to the number that opened it.
- A list longer than 100 names gets "Show more".

**Accessibility:**
- The ring SVG is `aria-hidden`; the status list next to it is its text.
- Chart bars are buttons with an aria-label such as "08:30–09:00: 5 on time, 1 late".
- Heat cells are buttons too.
- `prefers-reduced-motion` is respected, and logical properties carry RTL.

**Colours.** Dark-mode tokens only:

| Meaning | Token |
|---|---|
| On time | `--wfo-ok` |
| Late | `--wfo-warn` |
| Absent | `--wfo-bad` |
| Leave | `--wfo-violet` |
| Heat levels | `--wfo-pri` at set opacities |

`tokenize_colors.py` must find 0 bare colours.

**Skeleton.** The loading outline is unchanged (generic).

## 5. Features switch
- **Option:** `ews_feature_insights_pulse`, off by default, in Options.php.
- **FeatureSections:** `insights_pulse` on the App tab, `PAGE_HIDDEN` `insights_pulse_present`, and an Arabic search entry.
- **trait-features.php:** `insights_pulse_enabled()`, the states, and the save block with audit `insights_pulse_feature_update`.
- **features.php:** the card.
- **Golden:**
  - the Features pages, plus a new pages.json entry for the insights page with the switch on;
  - `hooks_added: admin_post_ews_insights_today`;
  - the insights app and wp-admin pages identical while off.

## 6. Edge cases
**Nobody to show**
- No employees, or a manager with no department: an empty state.
- Nobody expected: "Nobody is expected to sign in", with no ring and no chart.
- A holiday: total 0, with the holiday's title.

**Days**
- A past day: no Pending, no striped bar, no ↻.
- A future day: Q4.
- The focus day is a day off: today the week shown is the previous working week (Q8).

**Times**
- Overnight shifts: a "+1" label.
- Very early or very late sign-ins: folded into end bars.

**Who sees whom**
- The team filter and department scope come from the shared `insights_app_scope`.
- 500 employees: a constant number of queries, about 60 KB of data, and "Show more".

**While the page stays open**
- Midnight passes: 409 `day`.
- The nonce expires: "Reload".

## 7. Tests
- **Unit:** `tests/unit/PulseTest.php`, covering:
  - the ring, holidays and the outside group;
  - `minuteOf` (negative, +1 day, 09:59 and 10:00);
  - `arrivals` (empty bars, folding);
  - `heat`, `daysOff` and `foldZeros`.
- **e2e:** `tests/e2e_app_insights_pulse.py`:
  - off: no Pulse markup, and the endpoint answers 404;
  - on: the numbers equal the old page's for the same day, bar membership is right, and someone working from home who is late by their own shift shows orange;
  - the endpoint refuses a bad nonce, refuses a user without permission, keeps to the department, and answers 409 on another day;
  - e2e_speed.
- **Browser:** `tests/insights_pulse_browser.js`:
  - every clickable number opens the right list, and Esc returns focus;
  - a refresh only after more than 5 minutes away, and never on a past day;
  - at 375 px, no sideways scroll and a sticky bar;
  - right to left, and dark.
- **Golden**, plus the existing e2e_insights and e2e_app_insights.

## 8. Risks and effort
- **Risks:**
  - The `insights_app_scope` refactor must not change the old page; Golden checks it.
  - The ring total and its parts can disagree when a business trip needs a sign-in (Q6).
  - Missing sign-out has a new meaning (Q5).
  - The data island's size on very large sites.
  - `<dialog>` on an iPhone app.
- **Effort:** about 3–4 days.

## 9. Open questions for the owner
1. "Each name opens that employee's day": there is no such view for managers. Link to the employee's profile (it needs `ews_view_people` and Profiles), make a new view, or plain text without the permission?
2. Should the week heat map show planned only, or planned against actual?
3. Should sign-ins on days that need no sign-in count in the chart? The proposal: chart = ring people.
4. What should a past day say, and what should a future day show?
5. Should Missing sign-out count only after the shift's end, and should it stay clickable?
6. People expected to sign in but in no ring status (business trip): an "Other" slice in the ring, or out of the total?
7. Is the "Export" button in scope?
8. When the focus day is a day off: show that day's own week, or the working week before it?
9. Should Refresh have a minimum gap, or is the in-flight lock enough?

## Owner's answers to §9 (2026-12-16)
1. **Name link.** A name opens the employee's profile in the app. It shows as plain text for a viewer without the People permission (or with Profiles off).
2. **Week heat map.** Planned only.
3. **Chart.** Only ring people, so the chart and the ring always agree.
4. **Past and future days.**
   - A past day shows the final picture: "N of M signed in", with Absent instead of Not yet, no striped bar and no ↻.
   - A future day shows only the planned numbers, with no ring and no chart.
5. **Missing sign-out.** It counts only after the shift's end (`CardLists::missingOut`), and it is a clickable status.
6. **Expected people in no ring status** (for example a business trip that needs a sign-in). They get an "Other" slice with its own clickable line, so the total stays `expected_focus`.
7. **Export.** Not in this release.
8. **The focus day is a day off.** Show that day's own week, with a note such as "Fri is a day off".
9. **Refresh gap.** Not asked; a technical detail decided in implementation. The in-flight lock stays, plus a minimum of 15 s between two refreshes from the button.
