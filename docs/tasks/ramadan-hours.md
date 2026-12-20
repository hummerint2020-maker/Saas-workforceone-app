# Ramadan working hours (owner, 2026-12-12)

## The owner's decisions (cards, 2026-12-12) — binding
- **How the hours are set:** each shift gets its own Ramadan times (for example 9–5 becomes 9–3). A shift without Ramadan times keeps
  its normal times during Ramadan.
- **The dates:** computed by the plugin from the Hijri calendar and shown to the administrator, who can move the first or last day
  (a sighting a day apart) before it starts.
- **Who:** everyone, with named people excepted (for example those not fasting, or particular shifts' people).
- **Work after the Ramadan end time** (for example until 5 when Ramadan ends at 3): counted as on any day, by today's overtime rules
  against the Ramadan times: approved overtime counts, otherwise it shows as unapproved extra time.
- Project rules (CLAUDE.md): new features are switchable and off by default, and nothing changes for the company until the switch is on;
  HTML mockups before any new UI.

## Design (read-only architect, 2026-12-12; release 3.31.186)

### 0. Facts
- **One resolver already exists.** Every rule reads a day's times through `working_hours($eid,$date)` (trait-work-time.php:142-169):
  lateness, grace, the Sign In window, overtime, `attendance_day()`, reports (DayMetrics) and payroll. Only shift *names* are read
  elsewhere.
- **HijriDate** (Umm al-Qura through ICU when intl is present, tabular otherwise) gives these dates:
  - 1448: 2027-02-08 to 2027-03-08 (Umm al-Qura); tabular 02-08 to 03-09.
  - 1449: 2028-01-28 to 02-25.
  - The two calendars can disagree by a day, so the dates are frozen once stored.
- **Money trap:** `payroll_day_minutes()` (trait-payroll.php:102-108) takes one day's shift length for the whole month: the last day,
  or today. February 2027 ends on a Ramadan day, so the month's minute value would rise by about a third. Fixed by using the base
  (normal) times.
- **Golden:** pages must add no queries. The switch and the data are therefore read from autoloaded options (`wp_load_alloptions`), and
  the save path reads nothing unless `ramadan_present` is posted.

### 1. Data (no schema change, no table, no cron)
Four autoloaded options, all in Options.php:
- `ews_feature_ramadan`: the switch, default off.
- `ews_ramadan`, with:
  - `years`, keyed by Hijri year: the computed first/last day and calendar (frozen), the first/last day after the admin's moves, the
    `on` ranges, and who saved it and when;
  - `except`: employee id ⇒ dated ranges.
- `ews_ramadan_times`: shift id (0 = company hours) ⇒ dated versions `{from,start,end}`; an empty start means none from that day.
- `ews_ramadan_checked`: internal.

Rules:
- **Which days count:** a day is Ramadan when some year has first ≤ D ≤ last and an `on` range covers D. The work date decides.
- **Switch on:** applies from `first` if Ramadan has not started yet, otherwise from tomorrow.
- **Switch off:** a year in progress ends today; ranges that start in the future are removed; past years stay. Reports of a past Ramadan
  never change.
- **Daily freeze:** `ramadan_daily()` on init (priority 32). It returns at once while off. While on, once a day, it stores the next
  year's dates under `ews_with_lock('ramadan')`.
- **Upgrade:** nothing to migrate. **Uninstall:** the existing `ews_%` cleanup covers all four options.

### 2. Resolver
- **Pure rules:** a new class `src/Schedule/RamadanRules.php`: `isRamadanDay`, `excepted`, `timesOn`, `apply` (replaces start/end,
  sets overnight, keeps `base_*`), `moveCheck`, `switchOn`/`switchOff`, `exceptionsUpdate`/`timesUpdate`, `validTimes`.
- **Trait:** `includes/trait-ramadan.php`: `ramadan_state` (static, from alloptions), `ramadan_apply`.
- **Where it applies:** `working_hours` calls it after the shift branch (before `normal_until`) and after the company branch. The array
  gains `ramadan` and `base_*` only when Ramadan applies; while off it is byte-identical. Grace and cutoff minutes stay the shift's.
- **Edits count from today** (a same-day edit replaces today's), never from a past day. Exceptions are dated the same way.
- **Moving the dates:** allowed only when every day whose status changes is after today, and the length stays 29 or 30. The last day
  stays movable until the earlier candidate day begins (the sighting on the evening of the 29th).
- **Shift changes:** an employee moving shift mid-Ramadan gets the new shift's Ramadan times (`shift_id_on`). A shift's normal times
  changing mid-Ramadan leaves its Ramadan times as they are. A removed shift keeps its past days.
- **Days with nothing to apply:** company holidays win; leave days are not expected; off days follow `offDayOvertime`.
- **Times crossing midnight:** two boundary nights need care, in `attendance_day()` (trait-attendance.php:43-50) and
  `sign_in_window_bounds()` (trait-work-time.php:186-189). A new pure `ShiftDay::resolveAcross` handles them, used only when exactly one
  of yesterday/today is a Ramadan day for that person; with equal hours it gives the same answer as `resolve` (unit test).

### 3. Effects
**Through the resolver, no other code:**
- lateness, absent-after, early leave, overtime (owner rule), expected minutes;
- corrections, manual records, payroll's late/early/overtime days, the smart nudge;
- the app API's times.

**Code needed:**
- `payroll_day_minutes` uses `base_*` (Q3);
- the shift history panel shows `base_*`;
- the offline screen's week reads each day's hours (gated);
- `ScheduleDays` adds `ramadan: true` (and the OpenAPI field);
- the chips;
- the two boundary nights.

**Unchanged:** auto attendance rules (fixed times, Q11), the Sign Out reminder time (Q12), office minimum, planner, week lock, leave,
daily workers.

### 4. UI (mockups first: docs/mockups/ramadan-hours/)
1. **Feature Configuration card** `ramadan`, Schedules tab, between Week lock and Daily Workers:
   - the switch;
   - "Ramadan 1448: 8 Feb – 8 Mar 2027 · 29 days · calculated (Umm al-Qura)", and the status (starts in N days / day X / ended);
   - first and last day as selects limited to ±1, each locked once it can no longer change;
   - "Everyone, except:" a people picker;
   - a read-only list of shifts with their Ramadan times, linking to Schedule Configuration, with a badge if none has them;
   - a one-line explainer.
2. **Schedule Configuration:** "Ramadan start / end" columns on Shifts and on Working Hours, shown only while it is on.
3. **A "Ramadan hours" chip** on the app Sign In page, on My profile and on the admin Employee Profile.

### 5. Files and tests
**Files:**
- New: `RamadanRules.php`, `HijriDate::ramadan()` and `::ramadanYear()`, `trait-ramadan.php`.
- Changed:
  - work-time (`working_hours`, window gated), attendance (`attendance_day` gated), `ShiftDay::resolveAcross`, payroll
    (`day_minutes`);
  - shift-history:394, offline-screen (gated), schedule-config handlers and template, `ConfigRules::ramadanTimes`;
  - the FeatureSections section `ramadan` (fields, ERROR_FIELDS, SEARCH; audited), FeatureSettings messages, trait-features (data,
    states, save, rev special case);
  - Options, settings overview, ScheduleDays, OpenAPI, modules.json, the .po, the changelog, Golden.

**Unit tests:**
- Hijri dates for 1447–1449 on both calendars; `ramadanYear`.
- The day rule, exceptions, `timesOn`, `apply`, `moveCheck`, `switchOn`/`switchOff`, the updates.
- `resolveAcross` ≡ `resolve` when the hours are equal; `ConfigRules`.

**e2e** (`tests/e2e_ramadan.py`):
- Off: nothing changes.
- With 9–17 and Ramadan 9–15:
  - lateness;
  - early leave;
  - overtime approved or not, and its pay at the base minute value.
- People and shifts:
  - an excepted person;
  - a shift without Ramadan times;
  - company hours.
- Payroll:
  - a month ending on a Ramadan day;
  - a closed month that stays the same after edits and switch-off.
- Moving the dates; switching off mid-Ramadan.
- The API flag; night times; the chip.

**Golden:** only the Feature Configuration pages change.

**Risks:**
- The boundary nights (gated and unit-tested).
- A lost update between a card save and the daily freeze (the lock and a re-read).
- Calendar drift (frozen dates).
- A downgrade recounts past Ramadan days (payslips stay).
- **The deadline: 8 Feb 2027.**

### 6. Open questions → §10

## 10. Owner's answers (cards, 2026-12-12) — binding
- **Q3, payroll minute value:** from the **normal** shift all year (deductions and overtime pay do not get costlier in Ramadan).
- **Q4, dates nobody reviewed:** the calculated dates apply on their own. **Seven days before**, Settings managers get an in-app
  notification "Review the Ramadan dates", and the card shows an attention badge.
- **Q11, auto attendance rules:** unchanged. While Ramadan is on, their page shows "Ramadan hours are on: review the rules' times".
- **Q13, telling employees: both.**
  - The "Ramadan hours" chip next to the times on the Sign In page, My profile and the Employee Profile.
  - **And a notification the day before** to every employee it applies to (in the app, and on WhatsApp when it is on):
    "From tomorrow, Ramadan hours: 9:00–15:00", with their own times.
  - The same the day before normal hours come back.
  - People excepted, and people whose shift has no Ramadan times, are not told.
- **Q17, overtime pay:** confirmed. Two approved hours after the Ramadan end are paid at the normal minute value × the existing
  overtime rate. Without an approved request they show as unapproved extra time, unpaid.
- **Q7, edits during Ramadan:** **from today only**; past days stay as they were computed.
- **Q2, breaks:** as configured (allowed, and their allowance is taken off the day's hours as on any day).
- **Q6, exceptions:** by name, with a helper "add a department's people". Exceptions carry over to next year until removed.
- **The other questions keep the design's recommendations:**
  - Q1: each shift's grace and cutoff minutes, from the Ramadan start.
  - Q5: moves of ±1 day.
  - Q8: switching on or off during Ramadan counts from tomorrow; today stays as it started.
  - Q9: company working hours get Ramadan times too.
  - Q10: times crossing midnight are allowed, with the boundary-night handling.
  - Q12: the Sign Out reminder time is unchanged.
  - Q14: no special last-ten-days or Eid hours; Eid is added by hand as General Leave.
  - Q16: WFH days get Ramadan hours like Office days.
  - Q18: weekly caps are out of scope.
  - Q19: the card goes in the Schedules tab.
