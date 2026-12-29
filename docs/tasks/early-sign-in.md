# Signing in before the shift (3.31.225)

## The owner's answers (2026-12-28)
Until 3.31.224 the Sign In button opens at the minute the shift starts (`sign_in_window_bounds()`), so whoever arrives at 8:45 for 9:00 waits.

1. **How early:** a number of minutes on each shift, beside its grace period (30 for the morning, 15 for the night). Zero, the default, is as today.
2. **What the time before the shift counts for:** nothing. Signed in at 8:40 for a shift of 9:00, the hours worked start at 9:00. The real time of the
   Sign In stays visible. No overtime without an approved request.
3. **Who:** everybody on that shift. No permission.
4. **Approved overtime before the shift** (7:00 to 9:00): the button opens at its start, on that day, and the time counts as the overtime that was
   approved. Today such overtime can never be worked, because nobody can sign in before the shift.

**After the design (2026-12-28):** the mockup is approved. Q1: a switch in the Overtime card, off by default. Q2: overtime that does not reach the shift does
not open the button, as before. Q3: overtime worked before the shift is in Net Hours, as the one after it is. Q4: the same field on the company Working Hours,
for whoever has no shift. Q5: no shift starts around midnight, so the button never opens before 00:00.

## Design (read-only architect, 2026-12-28; release 3.31.225)

Paths are under `workforce-one/`. Line numbers are those of 3.31.224. The code was read, nothing was run. The mockup is `docs/mockups/early-sign-in/`.

### 0. Facts from the code
- **One resolver.** Every rule reads a day's hours from `working_hours($eid,$date)` (`includes/trait-work-time.php:142`). A value added there with history reaches the Sign In window, the reports, payroll, corrections, offline and the API.
- **One report engine.** Hours worked come from `report_days_batch()` (`includes/trait-reports.php:323`) and `DayMetrics::compute()` (`src/Reports/DayMetrics.php:35`). Gross is last Sign Out minus first Sign In; nothing starts at the shift start today. Only two other places use the raw Sign In: My profile (`trait-my-profile.php:32`) and the ring on the Sign In page (`Ui/ClockFace.php:46`).
- **Payroll does not pay hours.** `PayCalculator` uses late, early leave, absence, leave and `ot_actual`. Net minutes only feed the "days worked" count (`PayCalculator.php:90`).
- **Overtime before the shift is already understood.** `DayMetrics::overtime()` line 120 counts it from the first Sign In. Only the button (`sign_in_window_open()`, `trait-work-time.php:211`) prevents it.
- **Net already contains overtime worked after the shift.** The Timesheet shows Net and Overtime Worked side by side, and Overtime is a part of Net.
- **One Sign In and one Sign Out a day** (`SignInRules`). There are no split shifts.
- **An overtime request starts and ends on the same date** (`Overtime/RequestRules.php:20`).

### 1. The rules
1. **Opening.** Sign In opens at `start − minutes`, never before 00:00 of the shift's own day (Q5). With the overtime switch on (Q1), it opens earlier through approved overtime that runs without a gap up to that moment (Q2).
2. **Counting.** Only on a day whose shift version has **minutes > 0**: gross = (Sign Out − max(Sign In, shift start)) + approved overtime before the start that was really attended.
   - Applies to every record of that day, whoever wrote it: app, offline, correction, administrator, auto rule.
   - A day with 0 minutes uses today's formula, unchanged. An overtime run that touches the start gives the same number with either formula, so rule 1 needs no report change on a 0-minute shift.
   - Company holidays and days off have no shift: unchanged.
3. **Why per dated day and not per record.** A mark on the time log would count an early Sign In differently from its own correction. The dated value leaves every past day alone, because history keeps 0 there.

### 2. Data and upgrade
- **Shift:** new key `sign_in_early_minutes` (0–180) in the option `ews_shifts`.
- **History:** new column `ews_shift_versions.sign_in_early_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0`. It must have history like the grace; otherwise setting it today recounts the past.
- **Schema:** add it to `dbDelta` in `ensure_shift_history_schema()` (`trait-shift-history.php:49`); add `'ews_shift_versions' => ['sign_in_early_minutes']` to `SchemaCheck::COLUMNS`; bump `ews_schema_target()` to 3.31.225 (`trait-schema.php:387`). Existing rows get 0.
- **Company hours (Q4):** store the number as one more key inside `ews_working_hours`, only when > 0. A separate option would add a query to pages, which Golden refuses.
- **A site whose upgrade could not run:**
  - Reads use `?? 0`.
  - `shift_version_insert()` deletes the old row before it inserts and does not check the result (line 95). An unknown column would therefore lose the version. So write the column only when the value is > 0, or when `settle` changes it from > 0.
  - Before any write, a save with a value > 0 checks that the column exists, tries the schema step once, and otherwise refuses with "Nothing was saved: the database update has not finished".
- **Rollback of the plugin:** the old code ignores the column. Early records count from their real time again in reports and open payroll months ("days worked" only). Closed payslips stay. The first save of the shifts drops the option key; the history rows stay.

### 3. Files and functions
**New `src/Attendance/EarlySignIn.php`** (pure):
- `minutes($v)`: 0–180.
- `place($date,$start,$end,$windows)`: the overnight mapping now inside `DayMetrics::overtime()` lines 109–117, moved unchanged. The button and the reports then agree on which side of the shift a window lies.
- `opens($start,$minutes,$windows)`: rule 1.
- `workedSeconds($in,$out,$start,$windows)`: rule 2. Add seconds first, then divide.
- `breakMinutes($sessions,…)`: only the part of a break inside counted time.

**Shift value**
- `Schedule/ConfigRules.php:81`: the key, for existing rows and the new one.
- `Schedule/ShiftPeriods.php:105` `timesChanged()`: compare as `(int)(… ?? 0)`. Otherwise '' against '0' makes a new version on every save.
- `trait-shift-history.php`: 89 (company), 95–98 (insert), 114–115 (settle), 134 (read), 160 (saved shift), 404 (label, only when > 0).
- `trait-work-time.php`: 62, **67 and 106 (the two `array_flip` lists)**, 160, 169–174, 228–232. If 106 is missed, past days take today's number and old reports change.
- `trait-schedule-config.php`: 70, 119, and the column check before 130 and 76.

**Window**
- `trait-work-time.php:183` `sign_in_window_bounds()`: keep `start` as the shift start, add `opens`. Read overtime only when `now < start` and the switch is on, once per employee and day in a request.
- `:215` `sign_in_window_open()`: compare with `opens`.
- `Attendance/AttendanceService.php:242`: use `$bounds['opens'] ?? $bounds['start']` for "not yet".
- `Api/AttendanceToday.php:37`: `opens_at` from `opens`. No contract change.
- `templates/app/time.php:100`: the same comparison.
- `trait-attendance.php:222`: the message.
- `trait-attendance.php:37` `attendance_day()`: in both branches, when yesterday's night shift is still open and today's Sign In is already open, set `$open=false`. `ShiftDay` itself does not change.

**Counting**
- `DayMetrics::compute()`: optional facts `count_from_start`, `windows`, `breaks`; extra key `counted_from` only when it applied.
- `DayMetrics::overtime()`: optional last argument to stop overtime before the shift at the Sign Out. Today 7:00–8:00 worked of 7:00–9:00 counts 2 hours, because line 120 ignores the Sign Out.
- `compute()`, `early_minutes`: cap at the shift length when the Sign Out is before the start.
- Both caps apply only on a day with minutes > 0 or with the overtime switch on.
- `trait-reports.php:343–388`: keep the break sessions of days with minutes > 0 and pass the new facts. `report_off_day()` is unchanged.
- `trait-work-time.php:29`: the same overtime argument.

**Overtime switch (Q1)**
- Autoloaded option `ews_overtime_opens_sign_in`, read through `wp_load_alloptions` as Ramadan does.
- `Options.php`, `FeatureSections.php:267` (field, option, search words), `trait-features.php:497` and `:574` (audit), `templates/admin/features.php:790`. It works only while Overtime Requests is on.

### 4. Every figure worked out from the first Sign In
None starts at the shift start today.

| Where | Change |
|---|---|
| Daily Log, page and CSV/Excel (`trait-reports.php:608–610`) | through `compute()` |
| Timesheet page and export, balance, worked days (`Timesheet.php:38–39`, `trait-reports.php:577`) | through `compute()` |
| Attendance Summary, previous period, exports (`EmployeeSummary.php:100`) | through `compute()` |
| "Daily Details" sheet (`trait-reports.php:542`) | through `compute()` |
| AI reports `worked_minutes` (`ReportQueries.php:196`, `trait-ai-reports.php:184`) | through `compute()` |
| Payroll, payslip and "My pay": days worked (`PayCalculator.php:90`) | through `compute()` |
| Payroll: early leave and overtime pay | the two caps in §3 |
| Overtime report, Overtime Today card (`OvertimeReport.php`, `trait-dashboard-view.php:81`) | already counted from the window; the Sign Out cap only |
| My profile, "Total Hours" (`trait-my-profile.php:32`) | **own formula**: use `workedSeconds()` when minutes > 0 on a working day; read overtime only if the Sign In was early |
| Sign In page ring (`trait-frontend.php:719`) | pass `max(signed in, start)` when minutes > 0 |
| Avg First Sign In, Pulse bars, Sign In / Out Report and its CSV, "Today's Record" | none: they show the real time (owner, 2) |

**Checked, and no hours are computed there:** week views, insights and cards (times and late minutes only), mobile API (publishes no durations), office days and office minimum (count days), daily workers (marks by the foreman), achievements and the year card (on time or late), correction pages. The only live timer on the Sign In page is the break timer.

### 5. Off by default
- 0 minutes and the switch off: `opens` equals `start`, `compute()` takes today's path, and there is no extra query.
- Past days keep 0 in the history. Only HR choosing a past day in "New times count from" recounts them, as it does for the grace; the help text there already says so.
- **Point 4** would change behaviour on every site with Overtime on, including who is paid overtime. CLAUDE.md asks for a switch, off by default. I recommend one (Q1).

### 6. Edge cases
- **Overnight shift (22:00–06:00, 15 minutes):** at 21:45 the event belongs to that evening.
- **Yesterday's night shift still open:** until the button opens, the page offers yesterday's Sign Out; from then on, the new shift. This is what happens at 22:00 today, moved earlier by the minutes. A forgotten Sign Out then needs a correction, as now.
- **Shift near midnight (00:15 with 30):** opens at 00:00. Opening at 23:45 would need work on `attendance_day()`, lateness (`Lateness::dayOf()` would call 23:45 "Late"), manual records and corrections (both refuse a Sign In on the previous date), averages, and the API's `carried_over`.
- **Ramadan:** the minutes are the shift's own and are measured from the Ramadan start. On the boundary nights `sign_in_window_bounds()` already picks the right day.
- **Breaks before the shift:** still allowed, and still use up one of the day's breaks. The uncounted part is not taken off the hours.
- **Sign Out before the start:** allowed, as now. The day is closed with 0 hours and a full early leave; a correction fixes it.
- **Shift changed after an early Sign In:** the day is counted with the shift in force at the end. If that shift has 0 minutes, it counts from the real Sign In, as today.
- **Overtime cannot be withdrawn or rejected once approved** (both need Pending: `trait-overtime.php:55`, `:442`). If a row is removed in the database, that time stops being overtime.
- **Overtime with no Sign Out:** the part before the shift is still counted, as today; payroll lists the day for review.
- **Overtime for a night shift:** 20:00–22:00 opens the button. 06:00–08:00 belongs to the next morning and does not.
- **Several windows:** 6:00–7:30 and 7:30–9:00 open at 6:00. A gap stops the run.
- **Overtime on a holiday, a day off or a type without Sign In:** still cannot be signed in from the app, as now. Not part of this release.
- **Schedule published late:** the button appears once the day has a type that needs Sign In.
- **Face, location, QR, branch:** the same checks at any time.
- **Offline press:** decided by the window at the press time, with the overtime approved when it arrives. `attendance_site_at()` already does this.
- **Reminder** (`trait-frontend.php:506`): still only after the shift start; nobody is reminded early.
- **Auto rules** have their own times and ignore the window. An early automatic Sign In is counted from the start when minutes > 0.
- **Cutoff, absent after, lateness, streaks:** unchanged. An early Sign In is On Time.

### 7. What people see
- **Shift table:** column "Opens Before (min)" next to Grace (as in the mockup), 0–180. Help: "Sign In opens this many minutes before the start, not before midnight. That time is not counted; the hours start at the shift start. 0 = at the start." The "Times with dates" line shows it when > 0.
- **Overtime card:** "Open Sign In at the start of approved overtime before the shift".
- **Too early:** "Sign In is not available yet. It opens at 8:30 AM. Your working hours start at 9:00 AM."
- **Open before the start:** "Sign In is available now, until 1:00 PM. Working hours start at 9:00 AM; your time counts from then." With overtime: "Your approved overtime counts from 7:00 AM."
- **After an early Sign In:** "On Time recorded at 08:41 AM. Your time counts from 9:00 AM."
- **Daily Log:** the real Sign In, with "counted from 09:00" under it on such days only. No new export column.
- **Definitions sheet, AI help and the Daily Log subtitle:** one extra sentence, only on a site that uses the feature.

### 8. Tests
- **Unit, new `EarlySignInTest`:** opening, midnight cap, runs and gaps, `place()` against today's results, `workedSeconds()` for overnight, overtime and Sign Out before the start, breaks.
- **Unit, extend:** `DayMetricsTest` and `DayMetricsOvernightOvertimeTest` (every old case unchanged without the new facts), `ShiftPeriodsTest` (missing key equals 0), `ScheduleConfigRulesTest`, `AttendanceServiceTest`, `ApiDocumentsTest`, `SchemaCheckTest`, `OptionsTest`, `FeatureSectionsTest`.
- **New `tests/e2e_early_sign_in.py`** (add to `ci.yml` and `tests/README.md`):
  - all at 0: identical figures;
  - 8:41 for 9:00: On Time, the real time shown, net from 9:00 in Daily Log, Timesheet, Summary, exports and My profile;
  - an administrator's early record from before the change stays as it was, and one after it counts from 9:00;
  - minutes set from a later day, and back to 0;
  - overtime 7:00–9:00 with the switch off and on, and its pay; pending overtime; a gap; left at 8:00;
  - a night shift with yesterday open; a Ramadan night; company hours; offline press; API `opens_at`;
  - the column missing: refused, nothing lost; a closed payroll month.
- **Extend:** `e2e_shift_history`, `e2e_schedule_config`, `e2e_features`, `e2e_features_sections`.
- **Rerun:** attendance, attendance_parity, overtime, reports, reports_more, export_batches, payroll, payroll_close, money_safety, my_profile, dashboard_view, corrections, corrections_balance, auto_attendance, ramadan, offline_mode, api_app, insights, app_insights_pulse, attendance_cards, achievements, time_report, smart_nudges_reads, query_batching, schema, timezone, ai_reports, journey.
- **Golden `expected.json`:** release 3.31.225, empty last release's entries, then list the `ews31-schedule-config` page and the `ews31-features` variants. Sign In page, profile, reports and action traces must not differ. No new hooks.
- **Also:** phpstan, phpcs, `check_modules`, `check_layers`, `check_openapi`, `check_translations`, `check_message_catalog`.
- **Translations:** the app strings of §7 in `.pot`, `.po`, `.mo`, `.l10n.php` and the catalog. The wp-admin shift table is English only, as now.
- **Versioned files:** `employee-schedule-manager.php` (lines 5 and 16), `readme.txt`, `CHANGELOG.md`, `ews_schema_target()`, `expected.json`.

### 9. Risks, worst first
1. **Old figures move.** A place that forgets the dated value (line 106, or `timesChanged()`) rewrites past days. Guard: the "all at 0" and "old record" tests, and Golden.
2. **Overtime pay is reachable for the first time.** Without the Sign Out cap, someone who leaves at 8:00 is paid until 9:00.
3. **A shift version is lost** when the column is missing (delete, then a failed insert).
4. **Page and reports disagree** on a night shift's overtime. Guard: one `place()` for both.
5. **Yesterday's Sign Out** is no longer offered from the opening time.
6. **Turning the overtime switch off again** removes the two caps in months still open. This touches only days with a Sign Out before the shift start.
7. **Already there, not part of this:** on a day that needs a location, `assets/js/time.js:48` enables the Sign In button once the position is found, even before it opens (the server refuses). A page left open does not open the button by itself.

### 10. Open questions for the owner
- **Q1. Overtime opening the button: a switch, off by default?** Recommended: yes, one line in the Overtime card. You would turn it on after the update.
- **Q2. Approved overtime that does not reach the shift (5:00–6:00 for 9:00)?** Recommended: the button does not open for it, as now. A person signs in and out once a day, so they could not leave at 6:00 and come back at 9:00. Opening it anyway means the hours from 6:00 to 9:00 must be left out by a rule with its own start date.
- **Q3. Approved overtime before the shift: inside "Net Hours" too?** Recommended: yes, as overtime after the shift is today: 7:00 to 17:00 shows 10 hours, of which 2 are overtime. Payroll pays the 2 hours once either way.
- **Q4. People without a shift (company working hours): the same field?** Recommended: yes, on the Working Hours card, 0 by default. Otherwise they can never sign in early.
- **Q5. Does any shift start at midnight or just after?** Recommended for this release: the button never opens before 00:00, so a 00:00 shift gets no early time. If you have such shifts, it needs a separate, larger change.

## 3.31.225 as built
Files: `src/Attendance/EarlySignIn.php` (new, the rules), `includes/trait-work-time.php` (the window, who counts from when), `trait-shift-history.php`, `trait-schedule-config.php`,
`trait-reports.php`, `src/Reports/DayMetrics.php`, `templates/app/time.php`, `assets/js/time.js`. Tests: `tests/e2e_early_sign_in.py`, `tests/early_sign_in_browser.js`,
`tests/unit/EarlySignInTest.php`.

**What differs from the design, and why**
- The page left open is read again when Sign In opens. The design left that out; with "It opens at 8:30" on the page, people wait there.
- A form of the shifts from before the update keeps the minutes of the day it saves from; the design did not say what happens to it.
- The AI answers get no extra sentence about early Sign In: their figures come from the same engine.
- The night page moves on from yesterday's shift early only when tonight has something to sign in to.

**The review (read-only, 2026-12-28): eight findings, all fixed**
1. With the location asked, the button stayed closed on a copy of the page kept for offline use, and when the internet was gone at the moment it opens: a press
   that worked in 3.31.224 did not. 2. The page said "your time counts from 9:00" when approved overtime inside "Opens Before" was counted and paid, and named
   overtime that was over. It now says what the reports count. 3. The page gave up opening by itself after one moment without internet. 4. A forgotten Sign Out of
   a night shift could not be made on a day off, in the minutes before the shift's hour. 5. The page could read itself again while the camera was open.
   6. A shifts form from before the update, saved from a later day, took today's minutes. 7. The API's `opens_at` changed when the shift started. 8. The capacity
   Excel asked for the shifts without need, and one empty line was new in the page of everybody.

**Not covered by a test here:** a Ramadan night with early minutes (read through in the review), a payroll amount end to end (the overtime minutes and the net hours it is made
from are tested), a press sent later through the whole offline road (its decision for a past moment is).
