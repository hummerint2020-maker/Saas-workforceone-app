# Achievements for the new year

## The owner's decisions (2026-12-24)

1. **A season a year.** The badges of 2026 stay on the profile; from 1 January everyone starts from zero and can earn the same badges again, as 2027's.
2. **What does not break the streak:** an official (company) holiday and any approved leave. The day is not counted and does not reset. A late
   Sign In, an absence and a forgotten Sign Out reset it (the owner was told a late Sign In already does; it does not, see below).
3. **Added, each with its own switch, off by default:**
   - *How far to the next badge*, for the employee, in My Profile.
   - *Full month badge*: a month with no lateness and no absence, for example "January 2027".
   - *My 2026*: a card in January for each employee: days present, longest streak, badges earned, shifts taken over for colleagues.
   - Not chosen: a badge for years of service.

### His answers to the open questions (2026-12-24)

- Q1: every part has a switch, off (mockup shown, no objection). Turning the season on starts it on 1 January 2027.
- Q2: business trip and training: not counted, do not reset.
- Q3: a day marked Absent by hand resets.
- **Q4: the corrected streak rules start on 1 January 2027, not with the update.** Days before it keep the old rule.
- Q5: full month: at least 10 worked days; a forgotten Sign Out loses it unless a correction is approved by the 10th.
- Q8: the wording is about helping a colleague ("ساعدت زميلك"), not "swaps you accepted".
- My 2026: the festive card (A). **The first time someone opens the app in the new year a floating button shows, once; tapping it opens My Profile
  at the card, and the button does not show again.** Read as: it shows on the first day they open the app and is gone once tapped or when that day
  is over; the card itself stays in My Profile until 31 January.
- Not asked again, built as recommended: Q6 (leave put in the schedule by a manager counts as leave), Q9 (longest streak is shown), Q10 (a badge
  given by hand counts in the current year).

## Found on 3.31.215 (tried on the test site)

- Each badge is earned once for life (`UNIQUE employee_achievement(employee_id,achievement_id)`).
- 30 full days: streak 30. The same with a company holiday 3 days ago: 3. With approved leave 3 days ago: 3.
- A late Sign In does **not** reset the streak: one day signed in at 13:30 in 30 days still gives 30. A business trip does (3). A day a manager
  marked Absent is passed over (29).
- The admin page counts from today: before today's Sign In, a streak of 30 shows as 0.
- "Earned achievements" on the admin page counts every award twice (both progress columns carry all of an employee's awards).
- The built-in badges' names and descriptions are English only.

---

## Achievements season: design (base 3.31.215, 2026-12-24)

I read the code only and ran nothing. Paths are under `workforce-one/` unless they start with `tests/` or `docs/`. `ta:` = `includes/trait-achievements.php`.

### 0. Findings that change the task

1. **A late Sign In does not reset the streak today.** This contradicts `docs/tasks/achievements-season.md`.
   - The streak treats a day as late only when `event_type==='late_sign_in'` (ta:144,147).
   - The app always stores `sign_in`: `src/Attendance/AttendanceService.php:191` with `AttendanceCommand::SIGN_IN='sign_in'` (`AttendanceCommand.php:12`). Lateness is only worked out afterwards (:208).
   - `late_sign_in` exists only in old rows, or when an administrator types it (`src/Attendance/ManualRecordRules.php:12`).
   - `tests/e2e_attendance_parity.py` scenario 1 even pins the bug. It signs in an hour late, signs out, and expects the badge.
   - So "on-time" badges have been given to late people.
2. **Business Trip always resets the streak.** The type needs no Sign In (`includes/trait-schedule-types.php:16`) and Sign In is refused (`SignInRules.php:48`), but the streak demands an in and an out (ta:141-147). Training Course is skipped, because it is not in that list.
3. **A day marked "Absent" by hand is skipped, not a reset.** It is in neither list (ta:140-141).
4. **The evaluated day is recomputed after the Sign Out is saved** (`AttendanceService.php:209`; the correct `$day` is at :190). For an overnight Sign Out after the shift's end, only the per-minute cache in `attendance_day()` (`includes/trait-attendance.php:40-42`) saves it. If the minute changes mid-request, the day becomes 1 January and the streak becomes 0.
5. **Swaps approved through the workflow never award at approval.** `swap_approved_after()` does not evaluate (`includes/trait-swap.php:409-415`), and ta:240 accepts only status `Accepted`. The badge arrives when someone opens the profile (hourly check, ta:387-391), so a 31 December approval could be noticed in January.
6. **The upgrade can report success when the key change failed.** `$step` reads only `$wpdb->last_error` (`includes/trait-schema.php:431-434`), and every later query clears it. The seed SELECTs at ta:59 run after the dbDelta. The new key therefore needs an explicit check.

### 1. Data model and upgrade

**One new column and one new unique key** on `ews_employee_achievements`:
- `period VARCHAR(7) NOT NULL DEFAULT ''`: `'2027'` for a yearly badge, `'2027-01'` for a full-month badge. The season is the first 4 characters. Having it in release 1 avoids a second key change for the monthly badge.
- `UNIQUE KEY employee_achievement_period(employee_id,achievement_id,period)`. It needs a new name, because dbDelta neither changes nor drops a key.
- The old key `employee_achievement` leaves the CREATE statement.

**Steps in `ensure_achievements_schema()`**, each safe to repeat:
1. dbDelta adds the column, then the key. All rows are `''` and already unique, so it cannot conflict.
2. Backfill with `UPDATE IGNORE … SET period=YEAR(earned_at) … WHERE period=''`. A streak badge earned from 2027-01-01 on whose `metric_value > DAYOFYEAR(earned_at)` goes to the year before, because its streak must have started there. Use a subquery on the definitions, not UPDATE…JOIN.
3. Only when `SHOW INDEX` shows the new key, `ALTER TABLE … DROP INDEX employee_achievement`. This is the pattern of `includes/trait-approvals.php:141-152`; skip it on SQLite as there.
4. Bump `ews_schema_target()` (`trait-schema.php:384`). Add `'ews_employee_achievements'=>['period']` to `SchemaCheck::COLUMNS`, and a small `SchemaCheck` keys check (new key present, old key gone) feeding `$failed` at `trait-schema.php:452`.

| Case | Result |
|---|---|
| Run twice | Nothing to do |
| Fails half way | DDL is not transactional. The next try (10 minutes) continues from the state it finds. Meanwhile the old key only refuses a second season's badge ("Duplicate", ta:104); Sign Out is unaffected |
| Rollback | Old code sees another version and reruns its upgrade. With two seasons of the same badge, adding the old key fails harmlessly and old code works. Without duplicates the old key returns. Old inserts get `''` and are backfilled on the next update |
| Updated before 1 January | Nothing visible from the season until 1 January |
| Updated after 1 January | Correct from the next Sign Out. Badges the old code gave on carried December streaks mostly go to 2026 (step 2, an approximation). A swap badge counts in the year it was given |

**Existing awards** belong to the year they were earned.

**Season switch:** one option, `ews_achievements_season_from` (int, 0 = off).
- Turning it on stores `Season::firstFor($today)`: this year if today is 31 January or earlier, else next year. Turned on in December 2026 or January 2027 it gives 2027. Turned on in June 2028 it waits for 2029, so nobody gets a mid-year burst.
- A day before the first season, or with the switch off, behaves as today: any earlier award blocks, swaps count for life, and there is no 1 January floor.
- `period` is always written.

### 2. Files and functions

**New pure rules in `src/Achievements/`** (all dates and "now" passed in):
- `Season.php`: `firstFor($today)`, `active($day,$from)`, `of($day)`, `range($year)`, `floor($day,$from)`.
- `StreakRules.php`: `day(array $facts, ?callable $isLate): string` returns `COUNT|SKIP|BREAK|OPEN`; `isOpen(…)`; `walkBack(…)`; `longest(…)` (release 2).
- Release 2: `MonthRules.php`, `YearCard.php`, `NextBadge.php`.

**`includes/trait-achievements.php`:**
- `achievement_days_read(array $ids,$start,$end)` replaces the duplicated reads at ta:170-173 and ta:320-326. The per-file table counts then go down, as `tests/check_layers.py` L1 requires.
- `achievement_streaks(array $ids,$through,$floor,$target)` serves both Sign Out and the admin page. `calc_streak_for_employee_from_data()` goes.
- `achievement_swap_counts(array $ids,$from,$to)` replaces ta:214 and ta:295.
- `award_achievement()` gets `$period`. `achievement_awarded()`, ta:198 and ta:226 filter by period only while the season is active for that day.
- `achievement_text($row)`: see §7.

**Other files:**
- `trait-achievements-admin.php` and its template: switch, first-season text, the two fixes. The form posts `season_present`, so a partial post cannot turn it off.
- `src/Attendance/AttendanceService.php:209`: pass `$day`.
- `src/Settings/Options.php`; year headings in `templates/app/my-profile.php`, `templates/app/employee.php` and `templates/admin/employee-profile.php`, only while the season is on.
- `uninstall.php` needs no change: the table is listed, and `ews_%` options and transients are removed.

**Which date counts:**
- **Attendance:** the year of the *attendance day*, not the clock. A 31 December 22:00–06:00 shift signed out on 1 January is evaluated through 31 December and saved as 2026. An offline press uses its own press time already (`trait-attendance.php:133-146`).
- **Swaps:** the day the swap was *completed*: `COALESCE(decided_at,responded_at,created_at)`, site-local. The worked day would give a 2027 badge in December for a swap accepted on 30 December for 3 January.
- **Swap catch-up:** in January the hourly check also evaluates the year before, saved to that year.
- **Manual grants:** the current year. Each grant creates its own definition (ta:248), so the key never blocks it.
- **Deleting an award** frees that year's badge only.

### 3. The streak rule

A day counts only if its weekday is in the company working days (`ews_working_days`), as now. Rows are checked in this order:

| Schedule value / event | Today | New |
|---|---|---|
| Not a working weekday | skip | skip |
| Company holiday (`ews_company_calendar`) | **reset** | skip |
| No row, empty, `Not Set` | skip | skip |
| `Absent` (set by hand) | skip | **reset** (Q3) |
| `Vacation`, `Leave`, any type with rule `leave` | `Vacation`/`Leave` reset; custom types skip | skip |
| `Business Trip`, `Training Course`, rule `business_trip`, no Sign In required | trip resets, course skips | skip (Q2) |
| Type needs no Sign In, or was removed | skip | skip |
| Late first Sign In | **counts** | reset (also today, at once) |
| `Office`, `WFH`, custom types that need Sign In: on time, with a later Sign Out | Office/WFH count, custom skip | count |
| Sign In or Sign Out missing, day over | reset (custom skip) | reset |
| Same, day still open | reset | skip |

- **Late** is the reports' rule: `Lateness::isLate()` with `working_hours($eid,$workDate)`. That gives the shift, grace and Ramadan hours of that day.
- **Open day:** today, or yesterday for an overnight shift until the next shift starts. This fixes "today not signed in yet = 0" on the admin page (ta:305-308).
- **Leave:** any approved leave writes `Vacation` whatever its type (`includes/trait-leave.php:258-262`). A pending leave protects nothing; once approved, the past days become Vacation and the streak heals.
- **Half days** do not exist for employees; only daily workers have them. **Excused lateness** does not exist in the code.
- **Early leave**, approved or not: the day counts.
- **Leave return:** the day goes back to its earlier status and must be worked.
- **Corrections:** live rows only (`tl_live()`). They take effect at the next Sign Out; an approval itself does not award (as today). A December correction approved in January does not award a 2026 streak badge.
- **Auto attendance** events count, but do not trigger evaluation (as today). An employee who never signs out personally is never evaluated.

**1 January:** the walk stops at 1 January while the season is active. Someone with 18 days on 31 December starts at 0. This follows from decision 1; please say it to the owner plainly.

**Window:** now it is `threshold*7/working days + 7` days (ta:167), which skipped days would exhaust.
- New: read the same window, then further windows back only for people whose walk reached its start with no reset and is still below the highest badge.
- The floor is 1 January, or 370 days with the season off.
- Normal cost stays two reads; the worst case is about 5 rounds. The admin page works in groups of 100 employees.
- `shift_prime_people()` keeps shift history to one read per group. Lateness is worked out only for days the walk reaches.

**Doubled total:** `trait-achievements-admin.php:46` adds the same list twice (ta:369,376). Count it once; with the season on, this year's awards only.

### 4. Full month badge (release 2)

- One definition, slug `month-full`, award period `2027-01`. The month name is made at display.
- **Evaluation:** a daily job (added to `Support\Lifecycle::CRON_HOOKS`, scheduled only while the switch is on) looks at the previous month on days 1–10. This covers a last day on leave or holiday, a night shift ending on the 1st (`OPEN` = wait) and corrections (default limit 7 days, `CorrectionSettings.php:20`). Not at Sign Out.
- **Rule:** no `BREAK` day, and at least the minimum worked days (Q5). A month fully on leave gives nothing.
- **No burst:** the first month is stored when the switch is turned on, and earlier months are never evaluated. It sends in groups of about 100 people per run.
- Never taken back automatically; an administrator can delete it.

### 5. Progress and "My 2026" (release 2)

**Progress:** in My Profile, for the person only: next attendance badge and next swap badge, for example "18 of 20 days". About 2–5 reads for one person, only with the switch on.

**My 2026:** calculated when My Profile is opened, 1–31 January, kept 12 hours in a transient. No overnight job. One person's year is at most 366 schedule rows and about 520 events, so 500 employees means at most about 1,000 small calculations a day. Nothing has to be captured on 31 December, so it can ship in January.

| Figure | Source | Reliability |
|---|---|---|
| Days present | time logs, same definition as the reports (Present + Late) | Good. Logs are never auto-deleted; privacy cleanup blanks only GPS and IP (`trait-privacy.php:44-50`) |
| Longest streak | `StreakRules::longest()` | Weaker for old months. Shift history was seeded with the shifts in force at its update (`trait-shift-history.php:66-80`), and Ramadan hours exist only since 3.31.186, so Ramadan 2026 is measured with normal hours unless someone set them |
| Badges | awards with period 2026 | Good, but includes badges given to late people (finding 1) |
| "Shifts taken over" | swaps the person accepted | A swap only exchanges Office and WFH on one day (`SwapRules.php:24-25,45`). Nobody covers a shift, so the wording should be "swaps you accepted" |

- If the company's records start during 2026, show "since [first day]". No card for someone with no 2026 attendance.
- **UI:** mockups first (Arabic and English, light and dark, 320 and 390 px). Use `--wfo-*` variables, logical CSS properties, the generated `-rtl.css` in `app-profile.css`, icons from `Ui\Icons`, and a number beside every bar.

### 6. Switches and releases

| Part | Always on or switch |
|---|---|
| Holiday/leave rule, late fix, open day, `$day` at Sign Out, doubled total, translated names | Bug fixes, always |
| Schema, `period` | Always, invisible |
| Season | `ews_achievements_season_from`, off (Q1) |
| Progress / full month / My 2026 | `ews_achievements_progress`, `ews_achievements_full_month` (+ `_month_from`), `ews_achievements_year_card`; off |

**Release 1 (deliver by 28–29 December, season on by the 31st):** schema, season, streak rule, all fixes, translations. Year headings go in if the mockup is approved in time; otherwise they can wait, since each badge already shows its earned date.

**Release 2 (first half of January):** progress and My 2026. The full month badge can come with it or by 31 January, since its first evaluation is 1 February.

### 7. Translation

Stored names stay English (project rule). `achievement_text()` maps the 8 built-in slugs to literal `__()` strings for name and description, only when the stored name is still the built-in one. Manual badges show as typed. It is used in My Profile, the colleague profile and the notification (ta:113). The wp-admin pages stay English like the rest of them, and the audit line stays English. Build the notification in the receiver's language with `switch_to_locale(get_user_locale($uid))`, as `trait-announcements-send.php:116` does. Regenerate the `.pot`, `.po`, `.mo`, JSON and catalog files.

### 8. Tests, risks, performance

**Unit:**
- `SeasonTest`: `firstFor` on 31 Dec, 31 Jan, 1 Feb.
- `StreakRulesTest`: every table row, overnight 31 Dec/1 Jan, 60 days of leave inside a streak, 1 January floor, open day.
- `SchemaCheck` keys; `AttendanceServiceTest` asserts the evaluated day; `OptionsTest`. Later: `MonthRulesTest`, `YearCardTest`.

**e2e:**
- `e2e_achievements.py`: season off = as before; on = same badge in a new year, once; swap dates; manual grant; delete and earn again; admin before Sign In; total counted once; Arabic names.
- `e2e_schema.py`: start from the old key with data; run twice; stop after the column; a failed DROP is reported; rollback simulation with two seasons.
- `e2e_attendance_parity.py`: scenario 1 must sign in on time, plus a new "late gives no badge" case. This changes intentionally.
- Also `e2e_people`, `e2e_employee_profile`, `e2e_my_profile`, `e2e_swap`, `e2e_timezone`, `e2e_ramadan`, `e2e_offline_mode`, `e2e_leave_return`.
- CI has MySQL 8 only. Run the schema suite once on MariaDB by hand before delivery.

**Golden `expected.json`:**
- `pages`: ideally empty; with switches off, profile pages stay byte-identical with no more queries.
- `actions`: the successful Sign Outs in `signin:*` (at least `signin:out_ok`) and accepted swaps in `swap:*`, reason "streak and swap reads changed, award has a period". Take the exact list from the first run.
- `hooks_added`: empty in release 1; the daily job's hook in release 2.

**Risks:**
- The late fix lowers some people's current streak. No badge is removed.
- The holiday/leave fix can give someone up to 4 attendance badges, with 4 notifications, at their first Sign Out (Q4).
- The season switch may be forgotten. Turning it on until 31 January still starts at 1 January, but badges given meanwhile follow the old rule.
- Changing the company working days changes past streaks, as today.

### 9. Open questions for the owner

1. **Should the yearly season have an on/off switch?** Recommended: yes, off for every site, and you turn it on before 1 January. Other companies on the plugin then see no change.
2. **Business trip or training day in the middle of a streak?** Today a trip resets it, though the person cannot sign in that day. Recommended: like leave, not counted and not reset.
3. **A day a manager marked "Absent" by hand?** Today it is ignored. Recommended: it resets.
4. **When do the corrected streak rules start?** They apply to holidays, leave and lateness. Recommended: with the update. Some people get badges they missed; some late people drop to a lower count but keep their badges. The other choice is 1 January.
5. **Full month badge: how many worked days at least?** Recommended: 10. Does a forgotten Sign Out lose it? Recommended: yes, like the streak, unless a correction is approved by the 10th.
6. **Must leave be an approved request, or is a leave day a manager put in the schedule enough?** Recommended: both, since both are the company's decision.
7. **My 2026: when and where?** Recommended: top of My Profile, 1–31 January, seen only by the employee, no notification.
8. **My 2026: the wording "shifts taken over for colleagues".** Swaps only exchange office and home days. Recommended: "Swaps you accepted for colleagues".
9. **My 2026: longest streak, given that hours for the older months may not be exact?** Recommended: show it with the start date of the records, and leave it out if you know the hours or Ramadan times were different.
10. **A badge HR gives by hand in January for last year's work?** Recommended: it counts in the new year for now; a year choice can be added later.

---

## Release 1 (3.31.216): what differs from the design, and the review

- The corrected rules are by day: a day before 1 January 2027 keeps the old rule (`StreakRules::before()`), whatever the season.
- `ews_achievements_season` is the switch, `ews_achievements_season_from` its first year; turned off and on inside one year the season goes on,
  over a new year or before it started it begins like the first time.
- The MariaDB run of `e2e_schema.py` was done by hand (10.11); CI runs it on MySQL 8.

Read-only review, all findings but one part fixed: the expected Golden actions; one read of the shifts for the admin page and only last night's
shift asked whether it still runs; a season that never started came back in the middle of a later year; turned on in January, a streak badge
given for December's days moves to the year before; the audit row of an award names the award; wp-admin keeps the English names; a year that could
not be filled in is reported; someone with nothing planned in a window is not followed further back. The reviewer compared the old and the new
streak of days before 2027 on 60,000 random histories: no difference.

Not done: the year beside a badge on the wp-admin employee profile (its date is there). Known: a swap badge earned in the first days of January
before the season is turned on, with swaps of December, counts as the new year's. Turning the season on before 1 January avoids both.

### Second review (2026-12-25): a badge waited although it was earned

Both findings were older than 3.31.216 (design, finding 5 and "Auto attendance events count, but do not trigger evaluation"). Fixed in it:

- **Swaps:** an approver's last approval, one approved at once and the administrator's evaluate the colleague's swap badges
  (`achievement_swap_approved()`), after the COMMIT, the lock and the swap's own notices. The counts are the same as before; only the moment changes.
- **Auto Attendance:** the five-minute tick and the bulk Sign Out hand everyone they signed out of a day to `AttendanceSite::dayClosed()`, one call a
  day, after the locks: `achievement_evaluate_people()` reads their days together.
- **Corrections** (`cx_finalize_after()`: HR, a level, an offline press approved by hand) and **a record saved by an administrator**:
  `achievement_day_corrected()`. The day may be days ago and its streak may have ended since, so the streak is read up to its own last counted
  day (`StreakRules::lastCounted()`); a December day corrected in January stops at 31 December when a season starts between them
  (`Season::lastDayWith()`), and its badge is 2026's.
- Still at the next Sign Out: a leave approved for a past day, a holiday added afterwards and a day changed in the schedule. The streak heals, the
  badge comes with the next Sign Out.
- No badge is taken back when a record is removed (as before).

The review of this change (read-only), all fixed: an offline Sign Out that arrives after later days were closed was evaluated only up to its own
day, so a streak ended since lost its badge (it now goes through `achievement_day_corrected()`); an archived employee's corrected record gave a
badge and a notice (none now); a failure while giving a badge can no longer hide a saved decision or stop the others of a batch (an audit row
instead); what many people already have is one read; nothing is read while the feature is off. Known: the first automatic Sign Outs after the
update may give people who never sign out themselves up to four badges each.

---

## Release 2 (3.31.217): the Year in review card and the one-time button

Owner, 2026-12-25: "ضيف Beat Your Best للخطة وابدأ الكارت الاحتفالي". Beat Your Best comes with the progress to the next badge (below).

### Design (base 3.31.216; replaces §5's "My 2026")

- **Rules (pure), `src/Achievements/YearCard.php`:** `endedYear($today)` (the year before, in January only), `next($today)` for the admin page,
  `button($today,$state)` = show | ask | no and `stamp()`, `present()`, `since()`. `StreakRules::longest()`.
- **Figures** are read when My Profile opens in January, about 4 indexed reads for one person; nothing is cached, so a December correction shows at once.
  - Days present = Present + Late of the reports. Helped = swaps the person accepted, completed in the year. Badges = the year's awards.
  - "Since <date>" when the first planned day or event is after 31 January. No day present: no card and no button.
- **Seen:** user meta `ews_year_card` = `2026|2027-01-03|open`, `|done` or `|none` (WordPress has read the user's meta already: no query, right on
  every device). Nothing yet: work out the figures and stamp `open` or `none`. `open` the same day: show. Later: no. `done` is stamped when the
  person's own My Profile renders the card, so a tap, no JavaScript and starting on My Profile are all right. A prefetch writes nothing.
- **The button** is a link to `My Profile#wfo-year`, after `$occasion['over']`, above the phone bar, under the falling snow and the moment
  (z-index 9970); hidden while the offline bar shows, and in print.
- **The card** is first in `.wfo-profile` (`templates/app/achievements-year.php`), colours `--wfo-hero` / `--wfo-hl`; the badges' names for a screen
  reader. A figure of 0 is left out.
- **Switch** `ews_achievements_year_card`, off, on the Achievements page with a `year_card_shown` field and the dates it shows. Turned on in June
  it waits for January. With Achievements off, no card.
- **Off:** no query, no write, the same HTML. Golden: nothing differs.
- **Date in tests:** one filter, `ews_year_card_today`, asked only when the switch is on; set by a test-only mu-plugin.
- No schema change. An error never stops the Dashboard: caught, audited, no button.

### The owner's answers (2026-12-25)

- The longest streak on the card is by the corrected rules, also for 2026: it is the number to beat later. Someone with a badge of 50 days from
  2026 may read a shorter longest streak, because a late day ends it now.
- The button is on the Dashboard only.
- A day off or a holiday that was worked is not in the days present, as in the reports.
- A Preview for the administrator, with their own figures (sample figures when they have no attendance), nothing saved.

### Beat Your Best (planned, with "how far to the next badge")

The person against their own longest streak of the year before ("your best in 2026: 23 days; one more makes a new record"). Not a comparison with
colleagues. Own switch, off. 2026's record must be worked out with the corrected rules, or the target is not fair (a late day counted then, a
holiday ended the streak). Mockup first.

Not taken up: Team Challenges and The Comeback (ideas of the 2026-12-25 review).

### Release 2: the review (2026-12-25, read-only), all fixed

- The closing line and the preview said "this year" about the year that ended: both name the year now.
- Someone whose attendance is switched off got a card, though the reports leave them out: no card, no button.
- A failed read of the plan was taken for "no attendance": nothing is shown and nothing is saved.
- An untrimmed type name in the plan is read as the reports read it. The preview's note is under the card, at full width.
- The e2e puts back everything it changes, and previews with real figures too.
- Different from the design: the first Dashboard of the year costs about 8 reads, once for each person, not 4.

## Release 3: progress, Beat Your Best and drawn badges (mockup, 2026-12-25)

Owner: "ابدأ الموكب", and during it "وعايزين نضيف صور للانجازا جديده" (read as: new pictures for the badges, in place of the emoji).
Mockup: `docs/mockups/achievements-progress/index.html`. Published at https://claude.ai/artifact/NPNLaAQJd8Nozbq5Ca6Nux

- Two looks for the progress: one road with the badges and last year's best on the same line (recommended), or two tiles.
- Ten drawn badges (inline SVG): the eight built-in ones, the full month and a new record. Attendance purple, swaps green, monthly and record
  orange; the frame changes with the level. Badges given by hand keep the emoji the administrator picked; push and WhatsApp texts keep emoji too.

### The owner's answers (2026-12-25)

- The one road (look 1).
- The drawn badges have their own switch, off by default: off, the emoji stay.
- Breaking last year's best gives a badge ("رقم جديد", once a year) and a notice on that day.
- The goal shows only when last year's best was 5 days or more.
- Beat Your Best works only while the yearly season is on; the page says when it is waiting for it.
- Colleagues see the "New best" badge, without the number of days.
- The drawn badges are in the employee app only.

### Design (3.31.218, base 3.31.217; the architect's, shortened)

No schema change. Three switches, off: `ews_achievements_progress` (A), `ews_achievements_beat_best` (B), `ews_achievements_art` (C).

**Last year's best (B).** Only while the yearly season is active for the day, so the running streak is this year's. User meta `ews_best_streak` =
`2026|<employee>|23|<day worked out>`, 0 too. Worked out once: on My Profile, or at a Sign Out whose streak is 6 or more (25 people a read, each
batch saved). Again from 1 February when it was worked out in January, and when a day of the year before is corrected. The Year in review card
and B share `achievement_year_days()`, so the number is the same. A leave, a holiday or a plan changed for last year is noticed on 1 February, and always before the badge is
given: the winner's best is then worked out afresh.

**At a Sign Out,** after the ordinary badges: skip under 6; best under 5: skip; below the highest attendance badge the streak is exact: compare.
From there on `achievement_streaks()` may have stopped early: `Best::possible()` first (the working days since 1 January, free), then whether the
badge is held, then an exact count. A Sign Out under 6 days: no more queries; above it one or two.

**The badge:** slug `new-best`, category `record`, rule `year_best`, icon 🎉; its definition is made when the first one is given. Period = the year,
so the unique key keeps it once a year. Its notice says the days and last year's best. Turned on in the middle of the year: at the next Sign Out of
someone whose running streak is already above; an ended streak gives nothing.

**The road (A):** `includes/trait-achievements-progress.php`, `achievement_progress()`: one read of the person's days from 1 January (exact streak
and this year's longest). Pure `src/Achievements/Road.php`. Steps are the active attendance badges; a badge held this season is lit and not offered
again. Hidden: with attendance off; the swap row without a department and with no swap. B without A: the road with last year's best only.

**The art (C):** pure `src/Achievements/BadgeArt.php` with ten drawings; only when the slug and the stored icon are the built-in ones. In the lists,
the season view, a colleague's profile, the Year in review card and the road. `aria-hidden`, never mirrored, no ids.

**Tests:** RoadTest, BestTest, BadgeArtTest; `e2e_achievements_progress.py` with the test-only filter `ews_achievements_today`.

### The review (2026-12-25, read-only), all fixed

- A night shift of 31 December closed on 1 January left the kept best a day short, so a tie could take the year's one badge: closing a day of
  last year clears it, and a winner's best is worked out afresh before the badge is given.
- A year of days for 500 people in one cron run kept every day's hours in memory: given back after each batch.
- A day reset by an administrator, a record moved from last year and a correction while Achievements is off clear the kept best too.
- "A new streak has started" no longer shows at 0 days; a plan that could not be read hides the road.

## Release 4: the full month badge (3.31.219, base 3.31.218)

Mockup: `docs/mockups/achievements-month/index.html` (https://claude.ai/artifact/8kszEnAHKUixUvUyeanYkX).

### Design (the architect's, 2026-12-25, shortened)

**Data.** Definition `month-full` (category `month`, rule `full_month`, threshold 10, 📅, sort 46), made when the first one is given, like
`new-best`; never category `attendance`, whose thresholds are streaks. The award's `period` is the month (`2027-01`), `metric_value` the worked
days. No schema change. Options: `ews_achievements_full_month` (off), `ews_achievements_full_month_from` (the first month),
`ews_achievements_month_state` (where the daily pass is).

**What a 7-character period breaks:** `achievement_blocking_sql()` and `achievements_not_awarded()` (January would block February),
`award_achievement()` (writes only the year) and `achievement_awarded()` (once for life), the admin page's total (keyed by badge), the wp-admin
employee profile (the same row twelve times, no month), the audit's text, and the icon strips. `Season::group()`, `Season::held()`, the Year
card and the delete link work as they are.

**Evaluation.** An hourly event, one pass a site day from 9:00, on days 1–10, over the active people 100 at a time, under a lock, resumed from a
cursor after 20 seconds. The unique key and one read keep it to one badge. A failed read does not move the cursor.
- A clean month is given on the 1st. A night shift of the last day still running: the next day.
- A day corrected on days 1–10 gives the month at once (`achievement_day_corrected()`), from the 11th on nothing.
- After the 10th one closing pass gives what a site whose cron stood still has missed (until the end of the month), without people who have an
  attendance row made after the 10th.
- A badge given stays, also when a record is changed afterwards; an administrator can delete it.
- Archived people and people whose attendance is off: nothing. Joined in the month: 10 worked days are enough.

**Rule** (`src/Achievements/MonthRules.php`, pure): the days of `StreakRules`: no BREAK, and at least 10 COUNT. A worked day off is not counted.

**Off:** no event, no definition, the same HTML. The switch is read before the date, so Golden does not depend on the day of the month.

**Risks.** Everybody's notice comes on the 1st. Changing holidays, shifts or working days on days 1–10 changes the verdict. An employee may ask
for a correction for 7 days only, so an older forgotten Sign Out is fixed by an administrator.

### The owner's answers (2026-12-25)

- One card a year with its months, not a badge a month. No line about the running month. Turned on by the 10th, the month that has just ended
  counts. No notice about a missing Sign Out in this release.

### What differs from the design

- System health follows the job only while the switch is on (a new row there would show with it off).
- The person's own card shows from the first month on, empty until there is a full one.
- The pass goes on by its saved state, not by an argument; the tests set the hour with the filter `ews_achievements_month_hour`.

### The review (2026-12-25, read-only)

Fixed:
1. A leave, a holiday or a plan changed on the 10th after 9:00 was lost (see the next review for how it is done now).
2. People, or the badge's definition, that could not be read or made ended the day as done: the pass stops there and tries again in an hour.
3. Shifts that could not be read would have measured a late day with today's shift: the same.
4. The empty card said "your first full month" to someone with months of another year: it names the year.
5. The switch is autoloaded and read from there: no query on any page while off, on every WordPress version, and Golden's traces stay the same.
6. Tests that passed for another reason (off, two runs at once) and cases not covered (a run out of time, the lock, the night shift by the real
   clock, the failed reads).

Left as it is: a badge deleted by the 10th while its month is still clean comes back the next day, as every automatic badge does and as the
delete dialog says; written in the changelog.

### Second review (2026-12-25, before the merge), all fixed

1. **A badge that could not be saved was lost** when it happened in the last pass: a pass now counts the badges it could not save, and everybody is
   looked at again an hour later, also after the 10th, up to 24 passes in a row (counted anew for the closing pass).
2. **The last hour of the 10th.** One closing pass from 9:00 on the 11th (or when the jobs run again) judges the month as it was at midnight: a leave
   approved on the 10th at 23:30 counts. What was changed after midnight does not: people with a day of that month saved in the schedule since then
   (`updated_at`), an attendance record saved or corrected since then (noted in `ews_achievements_month_late` until the pass is over), or a shift of
   that month set since then are left out, and a holiday added since then is not seen. An audit row (`achievement_month_left_out`) names
   those whose month is full now but was changed since, also by an edit that changed nothing, so a badge can be given by hand. Not covered:
   settings of the whole company changed for the past (a shift's hours, the grace, the working days, a schedule type's rule).
3. With the season off the card names its year. System health follows the job while the switch is on.
4. A company holiday's `created_at` is now the site's time; it was the database's.
5. The 20 seconds are looked at after each hundred people; they are not a limit on one run.
