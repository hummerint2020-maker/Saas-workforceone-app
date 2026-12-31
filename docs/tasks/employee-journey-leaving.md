# Employee journey: the leaving (3.31.224)

**Status:** design by the read-only architect on 3.31.223 (`ed0bc68`), saved before implementation (CLAUDE.md). Not built. Mockup:
`docs/mockups/employee-journey/index.html`. The first days, as built: `docs/tasks/employee-journey.md`.

## The owner's answers
1. HR presses the archiving on the last day; nothing is archived by itself (2026-12-27).
2. The leaving person sees their list only after HR presses "They have been told" (2026-12-27).
3. Until then only HR and the manager know. IT and payroll are asked after it. "They know already" when it is written, for someone who resigned (2026-12-28).
4. The advance left and the leave balance: everyone in the HR group, payroll, and the person once told. Not the manager, not IT.
5. A leaving taken back: whoever was asked for a step gets one message, without a name.
6. When people report to the person: a line for HR with their number and a link. It stops nothing.
7. Someone in HR never handles their own leaving; another in HR, or an administrator, does.
8. A leaving taken back is kept six months, for HR only, then deleted.
9. The screens as a mockup first (`docs/mockups/employee-leaving/index.html`), then the building.
10. The first mockup was too busy, what matters did not stand out, and the style should change (2026-12-28): three designs to choose from, in the same file.
    The one chosen goes for the first days as well, so that the two look alike.
11. The first of the three, "the most important first" (2026-12-28): one panel with the one thing to do now, quiet lines under it, details on a press.

Paths are under `workforce-one/` unless noted. "Self" = the person leaving. "Told" = HR pressed "They have been told".

## 1. Data model and upgrade
**No new column.** Already there:
- `kind` on the list and on the roads, `open_key`, and `shared_at`, which nothing uses yet (WordPressJourneyStore.php:34, 46-55).
- `sys_key` on the steps (:76).

New values only:
- `kind='leave'`, `open_key='leave:<employee>'`, `sys_key='archive'` (HR, offset 0).
- outcomes `stayed` and `back`.
- `anchor` = the planned last day; `shared_at` = told.

**The planned day is never written to `ews_employees.last_working_day`.** Payroll (trait-payroll.php:125,161) and advances (trait-advances.php:298) read that column. Archiving writes it.

**Upgrade.**
- `ensureSchema()` runs only when the switch goes from off to on (trait-journey.php:54). It is not in `upgrade_schema_locked()` (trait-schema.php:441-447).
- A site on the merged 3.31.222 or .223 is complete.
- Interim builds, also labelled 3.31.222, are not. Commit 02b0fc9 has `told_to VARCHAR(40)`. Commit e2f51d1 has `system` and no `told_to`.
- So add `journey_tables_ready()`, following `whatsapp_schema_ready()` (trait-whatsapp.php:288). While on and `ews_journey_made<2`, it runs `ensureSchema()` once under a lock, then writes 2. If it fails it tries again and never turns the feature off. Call it from `journey_schedule()`. `journey_features_save` writes 2 as well.
- After the upgrade nothing opens and nobody is told. The leave list is empty until HR writes it.

## 2. Files and functions

**JourneyRules.php**
- `station()`: add `last`.
- `roles()`: self on a leave road gets `[]` before told, and `['employee']` only after. Never hr, it, payroll or manager.
- `owes()`: new reasons `not_told` and `left`.
- `HELD`: the owners whose steps HR keeps until told. `['employee']`, or `['employee','it','payroll']` (question 2).
- `digest()`: exclude self from HR's "late with others", and count leave steps under a neutral key.
- `lastDayOk()`: a month ago to a year ahead, and not before the hiring date.

**StarterList.php**: `leave()` from the mockup: handover (manager, -3), advance and leave balance (payroll, -1), equipment back (it, 0), experience letter (hr, 0). The archive step is added by itself.

**Store (interface and WordPress)**
- New: `share()`, `archived()`.
- `whose()` (:167) also returns `kind` and `shared_at`.
- `purgeDeclined()` (:233) also takes `stayed`.

**trait-journey.php**
- `journey_anchor` (:131): on a leave road always the road's own day. Today the hiring date wins for anyone linked, and `journey_follow` would write it back.
- `journey_build` (:145): take self out of all three groups, the manager and the substitute.
- `journey_for_me` (:190):
  - `'hr'` must come from the roles, not from `$me['hr']` (:213).
  - Undo works after archiving (:200 needs `here`). A finished leaving can be undone only while the person is archived.
  - A cancelled leaving is HR's only.
- `journey_hr_road` (:544): require `hr` in the road's roles. Otherwise a told HR person could act on their own road.
- `journey_view_allowed` (:86): an untold self does not count.
- `journey_home_page` and `journey_person_page`: take `kind`; `$own` can be two roads.
- `journey_past_page` (:359) reads raw rows, so filter self there. Otherwise an HR person finds their own taken-back leaving.
- `journey_undo_action` (:525): the hard-coded `join:` key becomes the kind's.
- `journey_day_action`: branch by kind.
- List and starter actions: take `kind`.
- New: `journey_leave_action`, `journey_told_action`, `journey_stay_action`, `journey_money()`, `journey_archive_ask()`, `journey_after_status()`.

**trait-journey-tick.php**
- `journey_follow` (:46-48) cancels the road of anyone archived. Keep that for joining and branch for leaving.
- Neutral texts in both messages.

**Elsewhere**
- Hooks.php: three hooks.
- trait-employee-admin.php: `employee_archive()` and `employee_update()`.
- trait-admin-dashboard.php:111: audit filter (see "Where it could leak").
- trait-whatsapp.php:216,228: neutral label and lines.
- trait-notifications.php:55 and templates/admin/features.php:478: descriptions.
- trait-hr-letters.php and its template: preselect an employee by address.
- Templates `journey*.php`, new `journey-leaving.php`, CSS with its RTL file, Arabic and the catalogue, `docs/architecture/modules.json`.
- **Not changed:** the planner, reports, insights and Dashboard absence code. `early()` is already joining only (:169).

## 3. Behaviour by state

| State | What happens |
|---|---|
| Planned | HR chooses the employee and the day. HR and the manager see it; held steps are HR's and say why. A tick box "They know already" (off) opens it as told. |
| Told | One statement sets `shared_at`, `rev+1`, and today as the floor of the held steps. Their new owners are then told by the existing `untold()`. |
| Day passed, not archived | The archive step is late. HR gets the two reminders, then silence. The page keeps saying they are still active. Nothing else changes: the days count as absences, as now. |
| Day moved | Plan only, so no employees permission is needed. Open steps move and are told again. After archiving it is refused: the day is changed in Employees and the road follows. |
| Taken back | "They are staying", only while active. Closed as `stayed`. |
| Archived in Employees directly | The archive step closes, the road takes the real last day, and it stays open for the rest. |
| Reactivated | Archive step done and the person active again: the road ends as `back`. HR writes a new last day if needed. |
| Also joining | Two separate roads. Joining is left alone, because ending it would give the news away. Archiving ends it as today. |
| Archived with open steps | It stays open. The employee's own steps go to HR ("they have left"). It finishes with the last step. |

**If the owner answers "at once":** opening sets `shared_at`, and the button, the tick box and `HELD` have no effect. Nothing else differs.

## 4. Archiving from the road
The form posts to the existing `ews31_employee_archive`, with `journey_id` and `rev`. This is how `employee_save` already takes a road (trait-employee-admin.php:69,81).

1. The permission and nonce are checked as now (:102-103). HR without `ews_manage_employees` gets a sentence, not a button.
2. With a `journey_id`, `journey_archive_ask()` checks: the actor's role on the road is hr, the road is open, the `rev` matches, the person is the same and active, and today is the last day or later. Any failure goes back to the road and archives nothing.
3. The last day comes from the road, not from the post.
4. `EmployeeService::archive()` runs unchanged (EmployeeService.php:171).
5. `journey_after_status($id)` closes the step. `employee_update()` calls it too. It does no query while off.

- **No transaction across the two.** If step 5 fails, the tick repairs it. `archived()` may still fill in who did it when the tick was first.
- **The form says:** it ends their app access, so press it after they sign out; payroll pays up to that day.
- **What archiving leaves alone:** the supervisor link, team managership, substitutes and leave requests. It ends app device sessions, not a WordPress login (trait-api-auth.php:638). Since 3.31.230 that login opens nothing of Workforce One (archived-access.md).

## 5. Advance and leave balance
- **Who:** HR, payroll, and the person once told. Never the manager, the substitute or IT. This matches the mockup's table.
- **Advance:**
  - What is left, from `advance_left_for()` (trait-advances.php:349).
  - Also "approved, not paid yet". `advance_left_for()` leaves it out, and it can no longer be paid after archiving (:400).
  - Hidden while advances are off.
- **Leave balance:** the profile's query (trait-employee-profile.php:57), read only, with its year shown. Do not call `ensure_leave_balance()`; it inserts a row. The plugin calculates no settlement.

## 6. Screens
- **The road:** a third station, "The last day". Always there for HR; for others only when it holds someone they may see.
- **A person** (mockup lines 120-122): the last day, "n of m", "not complete until every step is done", told, change the day, They are staying, the numbers, archive.
- **Form:** "Write a last day" beside "Someone new".
- **Lists and people:** a First days / Last day switch.
- **The leaving person** (mockup phone 4): thanks, their steps, their numbers. Farewell messages stay out, as decided.
- **Letter link:** only after told, because making a letter may tell the employee.

## 7. Where it could leak, and concurrency
- **HR, IT or payroll member leaving:** out of the groups, counts, "others late" and Finished. The `no_hr` check counts HR without them. Writing one's own last day always answers "someone else in HR does this", never `on_road`.
- **After archiving:** `current_employee()` is null, so an administrator would see their own road again. Compare `wp_user_id` as well.
- **Audit log:** EWS Manager can read it by default (trait-permissions.php:53).
  - Use the existing action names, with no name, employee number or "leave", and the step's number instead of its title. The person's page puts the titles back.
  - Hide rows of the reader's own untold road. Otherwise "opened #12" plus "not yours" tells them.
  - Never add a `journey` target label (trait-admin-dashboard.php:74-88).
- **Phone, WhatsApp, Dashboard:** WhatsApp knows only the kind, so one neutral line for both roads. In-app and push keep today's joining text when there are only joining steps. The person's own message never says "last days".
- **Planner and reports:** they ignore the plan. Empty days after a date would show it to everyone.
- **Substitute:** sees the road through the manager's role.
- **Two HR people at once:** the unique key. **Tick against told, moved or taken back:** `rev` and `lockOpen()`.
- **"Back" check:** read `employees()->status()` fresh before closing, so a page built earlier cannot undo a new archiving.
- **Limits:** 500 people on both roads together. Someone with database access sees everything.

## 8. Tests
**Unit:** `roles()` for self in each group, as HR, as manager and as substitute, before and after told; `owes()` with held, left, and HR being only self; `digest()` without self; `lastDayOk()`; station.

**New tests/e2e_journey_leave.py:**
- Every state in section 3.
- For each viewer (HR, HR leaving, manager, substitute, IT, payroll, self, stranger): the road, by address, the Dashboard, the menu, notifications, WhatsApp, Finished, the audit log.
- Archiving:
  - from an old page, too early, twice, without the permission, by someone else;
  - by HR for themselves;
  - with a failed journey write that the tick then repairs;
  - in wp-admin by the button and by Inactive.
- Reactivated; moved after archiving; a day at the weekend; a past day.
- The connection cut during `share()` and while telling.
- Advance: none, being paid back, approved and not paid, feature off. Opening the page creates no balance row.
- Payroll and advances give the same numbers with and without a planned road.
- Upgrade with the switch on from `told_to VARCHAR(40)`, with a joining road under way. Off: no query and no change.

**Rerun:** `e2e_journey`, `e2e_journey_start`, `e2e_employees`, `e2e_advances`, `e2e_hr_letters`, WhatsApp, features, Golden (three hooks and one card text), modules, layers, translations.

## 9. Risks
1. **A forgotten `kind` branch.** Every open-road loop assumes joining. The worst are the anchor, `journey_follow` and the "first days" texts, which would tell the person.
2. **Going back to 3.31.223 with a leaving open:** the old code treats it as joining. Turn the switch off first.
3. HR in the group without `ews_manage_employees` is reminded of an archive step it cannot do.
4. A neutral in-app text can itself hint that someone, unnamed, is leaving.

## 10. Questions for the owner
All answered (top of this file). Kept as asked.

1. **When does the leaving person see their list?** (being asked) Recommended: after "They have been told".
2. **Before that, are IT and payroll asked?** The mockup asks them at once. Recommended: only HR and the manager until told, with the "They know already" box for someone who resigned.
3. **May everyone in the HR group see the advance and leave balance, even without the payroll permission?** Recommended: yes, as in the mockup.
4. **When a leaving is taken back, are those who were asked told to stop?** Joining is silent today. Recommended: yes, one message without a name, because IT may have started closing things.
5. **How long is a taken-back leaving kept?** Recommended: six months, HR only, as for someone who declined.
6. **Is someone in HR kept from handling their own leaving?** Recommended: yes; another HR person or an administrator does it.
7. **If people report to the leaving person, should HR see a line about it?** Archiving does not move them. Recommended: yes, a line with a link that blocks nothing.

## 3.31.224 as built
Files: `includes/trait-journey-leave.php` (new), the journey's traits, rules, store and templates, `templates/app/journey-next.php` (the one thing to do),
`journey-write.php` (someone new, a last day), `journey-money.php`. Tests: `tests/e2e_journey_leave.py`, `tests/unit/JourneyTest.php`.

**What differs from the design, and why**
- The pages are the third mockup's first design, for the first days too: the road drawn with stations is gone, everyone is one line, and "Someone new" has a
  page of its own beside "A last day".
- The leaving needs its list first, as the first days do. The suggested one is one press away, and the form says so.
- In the audit log a row of a leaving holds the step's number or nothing, never a date either.
- No link to HR letters from the page: the mockup had none, and the step in the list says it. Easy to add later.
- The quick buttons of the mockup for the day (in a week, in two weeks) are not there: the page works without a script, and suggests ten working days ahead.
- Someone who is leaving and manages people on the road has the usual page, with their own line in it; the thanks, their steps and numbers are one press away.

**The review (read-only, 2026-12-28): ten findings, all fixed**
1. "Edit their details" of someone new had lost its list of departments, from the new order of the page.
2. "They have been told" was nowhere once the last day had passed or the person was archived, so IT and payroll were never asked. Now it stays on the page, and
   after an archiving it is the one thing asked of HR.
3. The audit log's list of actions offered one that found nothing: that alone would have told someone. When it cannot be known, no row of the journey is shown.
4. The message of a leaving taken back could be lost: now it is kept on the steps until it is sent, by the job when need be. It also goes out when the person is
   made active again in Employees after others were asked (not in the design; the same reason as the owner's answer 5).
5. In "What happened" a step's title could stand where an employee's number was meant.
6. Someone on both roads could not reach the steps of their first days. 7. A step's day was hidden from screen readers. 8. The manager's "do not speak to them
   about it" went away with their last step. 9. A column that could not be changed counted as changed. 10. Five checks proved less than they said.

**Known and left:** whoever may read the audit log can see that a road was opened without its day, so that somebody, unnamed, is leaving.

**A review from outside (relayed by the owner, 2026-12-28): three findings, all confirmed and fixed**
1. Archiving, keeping someone and moving their last day could cross when two in HR pressed at the same moment. Now they are one at a time for one person (a
   lock), read again under it right before the write, and the page's version is taken for good before the archiving. Archiving in Employees itself too, while a
   leaving is open; whoever is second is told that somebody was faster, and nothing is written.
2. When a leaving is taken back, whoever had finished a step of it hears that it may have to be put back, without a name, and finds that step in the app with a
   button for "put back, or nothing to do". HR has all of them until the last is looked at. The same when someone is archived with every step done and is active
   again within a month.
3. From 3.31.222: after a lost connection, "Edit their details" took back its new steps by their titles, so one like them added by hand that day went too. By
   their numbers now.

Those fixes were reviewed as well (read-only): seven findings, all fixed: the case of every step done was missing at first, archiving in Employees took the lock
and looked at nothing under it, the manager of someone who was never told lost the "do not speak to them about it", steps done by the person or by somebody who
is gone were announced to nobody, the page stayed open to whoever had looked at everything, a second guard for a lost lock, and tests that proved too little.
A leaving that ended because the person came back is deleted after six months too, like one that was taken back.
