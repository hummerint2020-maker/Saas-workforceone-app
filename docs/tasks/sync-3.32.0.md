# The main version's updates in the SaaS version (3.32.0)

Owner, 2026-12-25: bring the updates made to the main version (WFplugin) into the SaaS version. One way: nothing changes in WFplugin.

## What comes in

WFplugin `main` at 3.31.218 (368f8c3f): 22 releases, merged with their history (3.31.218 was merged there while this was being tested, so it came in a second merge). The two repositories share the commit 4012f343.
Both then used 3.31.197 to 3.31.202 for different releases, so this one is 3.32.0, above both. In CHANGELOG.md and readme.txt this repository's
own ones are marked "(SaaS)". Later releases here are 3.32.x.

Left out: WFplugin PR #108 (3.31.219, the full month badge), not merged there.

## Conflicts (17 files) and what was kept

| Where | Kept |
|---|---|
| version, readme, CHANGELOG, trait list, feature list, golden `expected.json`, CI step names, translations | both sides; the catalogue rebuilt |
| `Support/Lifecycle.php` | both sides' jobs |
| AI on reports: understanding the question (`ReportQueries`, `PickRepair`, `ModelLadder`, the chat sheet, card and buttons) | WFplugin's, with this repository's "general attendance" example and its reading of the current month |
| AI on reports: the answer (`ReportFacts`, answer plus points, the number check per point, 4,096 tokens, the date rule) | this repository's, extended to WFplugin's new measures and its "who is first" headline |
| Gemini's temperature | 0 for the first call (choosing the report), where WFplugin measured it; Google's own for the words on Gemini 3 and later |
| A question with no measure in the pick | WFplugin's: asked once more, never guessed |
| A button after an answer | no AI call (WFplugin's), so the plugin's own sentences under it, with no "withheld" notice |

## The subscription modes

`Policy` denies by default, so every new action starts paused in limited mode. Decided for the new ones:

| | Limited | Suspended |
|---|---|---|
| open an announcement's file, confirm reading | yes | no |
| download who has read it | yes | yes (an export) |
| write, edit, send, pause, withdraw, remind | no | no |
| the job that finishes one already being sent | runs | no |
| the job for planned ones, new employees and reminders | no | no |

`tests/fixtures/limited-paused-actions.txt` lists every registered action that limited mode pauses; the unit test fails when an action is
added and not decided on. The compact attendance page, the hidden row of days, "waiting first" and "overdue first" are the company's own
choices (`FeatureLocks::LOCAL_ONLY`), never locked by a plan.

Announcements read the switch from the loaded options, so they also ask for the plan's lock (as WhatsApp does): a plan can turn them off.
Drafts untouched for a week are deleted by the nightly cleanup; not while the subscription pauses writing, nor in the week after.

## Found in the review and fixed

A read-only review compared the merge with both parents. Fixed, each with a test where a unit or e2e test can hold it:

1. A commitment ranking said "shared by 5" (the rows shown) when 12 had the same rate, and named others than its card. Both now name the same first ones.
2. The plan's lock did not reach Announcements (above).
3. "Is Ali not committed?" at 100%: the sentence said there was nothing about Ali. One person is no longer treated as a ranking.
4. "Nobody below 100%" was said for a department question with no departments.
5. Drafts deleted while the subscription paused writing (above).

New companies get the plugin from the agent's release tag, so they stay on 3.31.202 until a release is tagged after this merge.

## The database

This repository's own releases made no table change, so `ews_schema_target()` goes from 3.31.169 to WFplugin's 3.31.216 by WFplugin's own
steps, on a new site and on an upgrade. The announcement tables are made when the feature is first turned on; the files go in the private
folder (`WFO_PRIVATE_DIR` when set).

## Changes a site sees without turning anything on

- Achievements, where they are on: from 1 January 2027 a new yearly season, and leave or a holiday no longer ends a streak while a late
  sign-in does (the owner's decision in WFplugin 3.31.204).
- Fixes: windows on an iPhone, downloaded files on an iPhone, the attendance page, buttons that show the press, faster System health.

## Open for the owner

1. Is Announcements part of every plan, or only of the larger ones? HQ's plan screen does not list it yet, so today every company may turn it on.
2. Two repositories with the same plugin drift again with each release. New features in one of them only, or this same merge after each release.

# 3.32.1: the main version's 3.31.219 and 3.31.220

Owner, 2026-12-26: carry on with the updates. WFplugin `main` at 9a9e902f, the two releases that were open when 3.32.0 was made. Nothing newer
was open there. Merged the same way, with their history; the subscription work kept.

| | Limited | Suspended | A plan can turn it off |
|---|---|---|---|
| Full month badge: the job that gives it | runs, as a Sign Out gives the other badges | no | with Achievements |
| Office days report: open it, download its Excel file | yes | no: the app is closed (the file's action itself is an allowed export) | the site obeys it (`office_days`); HQ's plan screen does not list it yet |
| Office days report: turn it on, give the permission | no | no | |

- `office_days_on()` reads the loaded options, so it asks for the plan's lock itself, as Announcements does.
- "No plan" had two Arabic meanings, one from each side: no package on the Subscription page, no schedule in the report. The Subscription page's
  text now has a context, so each keeps its own.
- No table change. Conflicts: version, readme, CHANGELOG, trait list, job list, golden `expected.json` (this release's own list), translations.

The full month badge and a subscription that is not paid:

- Limited on days 1 to 10 of a month: a clean month still gets its badge. Corrections are paused in limited mode, so a day that needed one is not
  corrected in time, and the month closes on the 11th without it.
- Suspended on days 1 to 10 and back later in that month: the badge comes late. Suspended for the whole month after: that badge is not given.
- A working day while suspended has no Sign In, so nobody planned that day has a full month. Streaks are the same.

## Found in the review of 3.32.1

Fixed: the Features page wrote "enabled" to the Audit Log when the plan's lock arrived between opening the page and saving it (office days and
Announcements). The three lines above and the two about HQ were made clearer.

**Not fixed here, older than this merge:** on a hosted company site the Company Admin's changes on Roles & Permissions are not applied. The page says
"saved" and shows the ticks (`ews_role_permissions`), but `tools/lockdown/wfo-lockdown.php` keeps `{prefix}user_roles` for the operator only, so
the roles keep what they had, until the operator's own command line applies them. A permission given to one person by name works. It needs its own
release: let the Company Admin write that option only when nothing but `ews_*` permissions on the plugin's own roles changes, with a test on a
hosted site.

**Agent test:** two checks of `tests/e2e_agent.py` failed on slow runners (once after #19, once here): the test killed the agent before it had
saved the pid of what it started. They now wait for the pid. For the site script the agent handles a kill in that instant ("nopid"). For
`check_site.py` it does not: the next cycle could start a second check beside the first and report the site's checks as failed. The site itself is
not affected. Older than this merge, a few milliseconds wide, not fixed here.

## Open for the owner (3.32.1)

1. Office days joins question 1 above: every plan, or only the larger ones.
2. The full month badge: should a company that was limited on days 1 to 10 get some days to correct the month after it pays?

# 3.32.3: the main version's 3.31.221 to 3.31.223

Owner, 2026-12-26: carry on with the updates. WFplugin `main` at ed0bc689 (2026-12-27): saved results in the office days report (3.31.221), the
employee journey (3.31.222, off by default) and what the owner found while trying it (3.31.223: Reject asks first, a form that keeps what was typed).
Merged the same way, on top of 3.32.2 (Roles & Permissions on hosted sites, PR #21). **#21 is merged first**; this one holds its commits too.

| | Limited | Suspended | A plan can turn it off |
|---|---|---|---|
| Office days: open a saved result, its Excel file | yes | no: the app is closed (the file's action itself is an allowed export) | with the report (`office_days`) |
| Office days: save or delete a result | no | no | |
| Employee journey: read the page, the card on the Dashboard | yes | no | the site obeys it (`journey`); HQ's plan screen does not list it yet |
| Employee journey: put someone on the road, tick, undo, remind, the lists, who is who | no | no | |
| Employee journey: the job (tells and reminds) | no: nobody could tick what it asks for | no | |
| A day planned before someone's first day is no absence | yes | | stays, as when the switch is turned off |

- `journey_on()` reads the loaded options, so it asks for the plan's lock itself, as Announcements and the office days report do. With the lock the
  Features page writes nothing for either.
- **Add to Employees from the road** goes through the plan's seats. The merge had no conflict there and was wrong: the new employee's number was lost
  inside the seat's lock, so the person was added and the road stayed open. It comes back now, and a unit test holds it.
- The app's Add form has no account choice, so someone added from the road gets no invitation; it is sent from the Employees list, as for anyone.
- Five tables: two when the office days report is on (on the next request where it was on already), three when the journey is turned on. No change to
  `ews_schema_target()`.
- Conflicts: version, readme, CHANGELOG, trait list, job list, `employee_save()` (both sides' steps), golden `expected.json`, translations.

## Found in the review of 3.32.3

A read-only review compared the merge with both parents and found nothing lost. Fixed, in tests only: the licensing suite now leaves nothing of the
office days report behind, and the hosted-site suite checks that the roles had none of its permissions before the switch.

Known, small, not changed here:

- After weeks in limited mode the journey's open steps are late on the first morning back: one message a person, HR told at once, and no second
  reminder. Nobody could tick them meanwhile.
- With the plan's lock on (as with the switch off, also in the main version) the first day of someone already added cannot be moved to another day
  ahead, and the days that are no absence follow the old one.
- After a pause longer than a month, "This is them" refuses someone whose hiring date is more than 31 days back. "Add to Employees" from their road
  works, and so does clearing the date first.

## Open for the owner (3.32.3)

1. The employee journey joins the question of 3.32.0 and 3.32.1: every plan, or only the larger ones.
2. After a pause, should the journey's days start again from the day the subscription is back, so that nothing is late that morning?

# 3.32.4: the main version's 3.31.224

Owner, 2026-12-28: update the SaaS version first, before the fixes of the trial. WFplugin `main` at 9c02f341 (its PR #113): the employee journey's
leaving and its simpler pages (docs/tasks/employee-journey-leaving.md), in the same switch as the first days, off by default. Merged the same way.

| | Limited | Suspended | A plan can turn it off |
|---|---|---|---|
| Read the road of a leaving, the advance and the balance on it | yes, by those who see it otherwise | no | with the journey (`journey`) |
| Write a last day, "They have been told", "They are staying", "It is put back" | no | no | |
| Archive from the road | no, as archiving in Employees | no | |
| The job: tells, reminds, follows an archiving done elsewhere | no; it catches up on the first run after the pause | no | |
| Delete a leaving that was taken back, after six months | yes, with the daily clean-up | yes | also with the lock on |
| Hide the rows of one's own leaving in the Audit Log | yes | | also with the lock on |

- The archiving of the road is a new way to archive someone, and it did not know this version's employee accounts: a pending invitation link would have
  gone on working. It stops now, as from Employees, and `tests/e2e_employee_accounts.py` holds it.
- Made active again in Employees, the seat of the plan is taken first. With a full plan nobody is made active and the leaving stays as it is
  (`tests/e2e_licensing_enforce.py`).
- No new table or column. A site that has the journey on runs its table check once, in any mode; with the plan's lock on, when it is lifted.
- Conflicts: version, readme, CHANGELOG, trait list, `journey_features_save()` (the plan's lock and the new tables version), golden `expected.json`,
  translations.
- The main version also corrected `tests/e2e_leave_return.py` (its commit 88a8d8b5): the test's own days no longer cross from one year into the next. It
  comes with this merge as it is. The plugin did not change for it.

## Found in the review of 3.32.4

A read-only review compared the merge with both parents and found nothing lost, and no hole in money, permissions or the modes. Fixed, in tests and
here only: the accounts suite puts the journey back also when it stops midway, the full plan with a leaving has a check, and the line about the table
check above names the plan's lock.

Known, not changed here:

- **Older than this merge (3.31.200):** someone made inactive in Employees, with their WordPress user cleared or changed in the same save, keeps a
  pending invitation link that works. So does someone whose teams could not be saved after they were made inactive. The link only sets the password
  of a user with no active employee. A small fix for a later release.
- The Company Admin of a hosted site counts as an administrator, so as HR for the journey: they see a leaving before the person is told, the advance
  and the balance, as an administrator does in the main version. Never their own leaving.

## Open for the owner (3.32.4)

1. Someone whose last day falls in limited mode stays active until the subscription is paid, and can still open the app: archiving is paused, as it
   has been since the subscription modes were built. Should archiving alone be allowed in limited mode?

# 3.32.6: the main version's 3.31.225

Owner, 2026-12-28: update the SaaS version. WFplugin `main` at cea3ceaa (its PR #114): signing in before the shift starts
(docs/tasks/early-sign-in.md), off until it is set. It answers the second problem of the trial with three companies. It comes after 3.32.5,
planning the schedule in limited mode, which does not depend on it.

| | Limited | Suspended | A plan can turn it off |
|---|---|---|---|
| Sign In opens as many minutes before the start as the shift, or the company hours, say | yes, as Sign In does | no | no: it belongs to the shift |
| Sign In opens with approved overtime before the shift | yes, for overtime that was approved | no | with Overtime Requests (`overtime`); the stored choice stays |
| Change the minutes, or the switch on the Overtime card | no, as every setting | no | |
| The time before the start is not counted, in reports, exports, Payroll and My profile | yes | exports only | |

- One new column, `ews_shift_versions.sign_in_early_minutes` (0), and `ews_schema_target()` becomes 3.31.225. The update runs as every one before it, in
  any mode; until it has run, 0 is read and nothing is lost.
- Conflicts: version, readme, CHANGELOG, golden `expected.json`, translations. No conflict in the code of either side.
- PR #24 (3.32.5, planning the schedule in limited mode) was merged first and this one brought up to date with it: the version, readme, CHANGELOG,
  golden list and translations conflicted, no code did. In limited mode a manager plans the day and the employee signs in before its shift.
- Tests: `tests/e2e_licensing_enforce.py` signs in before the shift in limited mode, and checks the paused settings and the plan without overtime.

## Found in the review of 3.32.6

A read-only review compared the merge with both parents and found nothing lost and no hole in the modes, the hours or the pay. Fixed: a test put its
options back while the plan still locked one of them.

Known, not changed here: when a plan without Overtime Requests arrives, overtime that was worked before the start of a shift that opens early is no
longer counted in the hours of past days either (Overtime itself already reads 0 there). Closed payslips stay. The main version does the same when
the switch is turned off by hand.

## Open for the owner (3.32.6)

1. New companies start with 0 minutes, so they meet the trial's problem until somebody sets it. Should a new company site start with some minutes, such as
   15?

# 3.32.8: the main version's 3.31.226 and 3.31.227

Owner, 2026-12-30: move them to the SaaS version. WFplugin at 2a5c2768 (its PRs #115 and #116): leave limits and closed days
(docs/tasks/leave-limit.md), off by default, and a leave saved whole or not at all (docs/tasks/leave-atomic.md), always on. It comes after 3.32.7,
adding employees from a file. Not in here: 3.31.228 (a month is closed on complete figures only), merged in WFplugin on the same evening.

| | Limited | Suspended | A plan can turn it off |
|---|---|---|---|
| Read the limits and closed days; "Away on these days" on a request that waits | yes, by those who see it otherwise | no | with leave limits (`leave_limits`) |
| Add, change or delete a limit or closed days, make its table again | no | no | |
| The chosen days on the leave form | no: a new leave is paused, so the form asks nothing | no | |
| Ask for, decide, withdraw, cancel or record a leave | no, as before | no | |
| A leave is kept whole or not at all | wherever a leave can be saved | | no: it is how a leave is saved |

- `leave_limits_on()` reads the options WordPress has loaded, past the filter that forces a locked feature off, so it asks for the plan's lock itself, as
  announcements, the office days report and the journey do. Saving Features while it is locked keeps the stored choice. HQ's list of plan features does not
  have it yet, so no plan sends this today.
- One silent conflict, not marked by git: both versions had the text "Full", in Arabic "كامل" for the subscription's mode here and "مكتمل" for a day there.
  The mode has its own entry now (context `subscription`).
- No upgrade: `ews_schema_target()` stays 3.31.225. The table of the limits is made when the feature is turned on.
- Conflicts: version, readme, CHANGELOG, the list of tests, the list of traits, golden `expected.json` (what both releases change), translations. No other
  conflict in the code of either side.
- Tests: `tests/e2e_licensing_enforce.py` (the plan's lock, limited mode), `tests/unit/LicensingPolicyTest.php`; the main version's own suites run here too,
  with its job on WordPress 6.2 and PHP 7.4.

## Found in the review of 3.32.8

A read-only review compared the merge with both parents and found nothing lost, and no hole in the modes, the plan's lock, money, permissions or in how a
leave is saved with the licence code around it. Fixed, in a test only: the new licensing check opened a page that does not exist, so it could not see the
leave form; it also cleans up now when it stops while the plan has the feature locked.

Missed by the merge and by the review, found by the first run of the tests: the third conflict of the main file is the list of traits, and the new one
(`EWS_Leave_Limits_Trait`) had been left out of it, so every page of leave stopped with an error. It is in, and `tests/unit/TraitListTest.php` fails within
seconds when a trait file is not loaded or not used.

# 3.32.9: the main version's 3.31.228 to 3.31.232

Owner, 2027-01-01 (Cairo time): move the five to the SaaS version. WFplugin `main` at a9ae0a1f (its PRs #117, #139, #140, #141, #142): docs/tasks/payroll-close-reads.md,
archived-access.md, money-atomic.md, own-records.md. All always on, no switch and no plan feature.

| | Limited | Suspended and being prepared |
|---|---|---|
| Close or reopen a payroll month, an advance, a bonus, the payroll rules | no, as before | no |
| Download a payroll month | yes; refused when its records cannot be read completely (3.31.228) | suspended: only from a page opened before; if refused, the reason is in the Audit Log only, as the payroll page is closed |
| An update leaves the leave types alone (3.31.229) | yes | yes |
| Archive, make inactive, make active again | no, as before | no |
| The account of somebody who left opens nothing (3.31.230); the daily job marks who was missed | yes | yes: the closed page comes first |
| A press kept offline for an earlier month waits for that month to finish closing (3.31.231) | yes | no presses |
| Own attendance, own automatic rule, own direct leave refused (3.31.232) | nobody's can be changed by hand there | |

- **The Company Admin of a hosted site** has `manage_options` (every permission of Administrator but the denied ones), so all five see them as a WordPress administrator:
  archived, they keep their access (`employee_access_kept`); their own record may be changed and is marked "(their own record)"; Auto Attendance shows them the whole
  company. That is what the main version does for the owner of a site. `tests/e2e_lockdown_roles.py` holds the first.
- **Invitations:** the hole noted in 3.32.4 (made inactive and unlinked in one save, the invitation link still sets a password) opens nothing now, as the user is marked:
  `tests/e2e_employee_accounts.py`.
- **Seats:** made active again with a full plan is refused before anything is written, so the account stays closed.
- Conflicts: version, readme, CHANGELOG, golden `expected.json` (what the five change), translations, `EmployeeServiceTest`, and three places in the code, where both sides
  are kept: a closed subscription's page before "Your access has ended" (`app_forced_view()`); Reset Day asks for one's own record, then for the subscription; two
  new methods beside each other in `ManualRecordService`.
- No upgrade: `ews_schema_target()` stays 3.31.225.
- **One more read per notification** once somebody who left is marked (is the person it goes to still here?), as in the main version. Golden compares this release with one
  from before the marks, so both of its sides start with nobody marked (`tests/golden/snapshot.php`), as in 3.31.230's own comparison; the marks themselves are held by
  `tests/e2e_archived_access.py`.

## Open for the owner (3.32.9)

1. A Company Admin who leaves and is archived keeps everything until somebody changes their role in WordPress → Users. Should archiving close them too, as long as another
   Company Admin is left?
