# Changelog

## 3.32.9
### The main version's 3.31.228 to 3.31.232 (owner, 2027-01-01: move the five to the SaaS version; docs/tasks/sync-3.32.0.md)
Always on, all five. Their entries are below.
- **Look at this after the update:** an employee archived earlier, or made inactive, no longer opens anything with their old login. Someone who left on paper and still
  works with the company needs to be made active again.
- **On a site we host, the Company Admin counts as the administrator.** They keep their access when they are archived, and may correct their own attendance or record
  their own leave; the Audit Log says so. Everybody else in the company: neither.
- **In limited mode** archiving, advances, payroll, corrections and leave wait, as before, and a payroll month's Excel file still downloads. Accounts of people who
  left are closed in every mode.
- An invitation link that outlived its employee (made inactive and unlinked in one save) opens nothing any more: known since 3.31.200 (SaaS).

## 3.32.8
### The main version's 3.31.226 and 3.31.227 (owner, 2026-12-30: move them to the SaaS version; docs/tasks/sync-3.32.0.md)
Leave limits and closed days (off by default), and a leave saved whole or not at all (always on). Their entries are below.
- In limited mode the limits and closed days open to read. Changing them, and every new leave, decision or HR record, wait until the subscription is paid,
  as before; the leave form does not ask about the chosen days meanwhile.
- The site obeys a plan that turns leave limits off (`leave_limits`); the stored choice and the rules stay. HQ's plan screen does not list it yet.
- The Subscription page's "Full" (the mode) has its own Arabic word: the new "Full" of a day means something else.

## 3.32.7
### Adding employees from a file (owner, 2026-12-29; docs/tasks/employee-import.md)
The third problem of the trial with three companies: a new company added its people one by one. Off by default; `tools/new_company.sh` turns it on for a
new company. Features, on the Organization Chart card.
- Employees has "Add employees from a file": a template (text columns, lists of the company's departments, shifts and managers), the upload, and a preview of
  who will be added, who is in the company already, and each row that cannot be added with its reason. Nothing is saved before Add.
- Headers in English or Arabic, in any order. A manager may be another row of the file. The same file uploaded again skips who is in the company already.
- The plan: a file with more new people than the plan has room for adds nobody, and says how many rows to take out. The seats are counted again at every part.
- Emails: none, unless the person adding picks "Make their accounts and email N invitations now" (with employee accounts on, and the right to create
  users). They go in parts with a count and a Stop button; after three failures in a row the rest wait.
- The work goes in parts of some seconds. A part that was cut off goes on where it stopped.
- Two tabs: a file that is still being read never takes the place of one that began meanwhile. If the site cannot save how far the work is, nobody more is
  added or emailed.
- Limited, blocked and setup: paused, as adding one employee is.
- Fixed in every upload: a CSV file saved by Excel on Arabic Windows stopped the page with an error (PHP's mbstring does not know Windows-1256).
- An Excel file with a cell far below or far to the right no longer fills the memory.
- Off: the Employees page and adding one employee are as before.

## 3.32.6
### The main version's 3.31.225: signing in before the shift starts (owner, 2026-12-28: update the SaaS version; docs/tasks/sync-3.32.0.md)
Off until it is set: every shift starts at 0, and then nothing changes. Its entry is below.
- In limited mode it works as Sign In does: the button opens as many minutes before the start as the shift says, or with approved overtime. Changing
  the minutes, or the switch on the Overtime card, waits until the subscription is paid, as every setting does.
- A plan without Overtime Requests: approved overtime opens nothing, and the stored choice stays.

## 3.32.5
### The schedule can be planned in limited mode (owner, 2026-12-29; docs/tasks/limited-schedule.md)
Sign in was kept open in limited mode and saving the schedule was not, so attendance stopped after the last planned day: "Today is not a working day
for you", and no manager could plan another.
- The Attendance page saves again: the grid, the import from a file, and the planner's draft (Plan, change a day, Refresh, Discard, Apply).
- Only planning gets in: a day from today on, and never a leave. A past day, a day set to a leave or "Absent", and a day that is a leave now are left
  as they are, and the page says how many and why.
- Everything else waits as before: employees, leave, requests, payroll, settings, shifts, the planner's Gemini box. Suspended is unchanged.
- After midnight in an overnight shift, the shift's day can be planned while it is empty: Sign In still asks for it.
- The bar and the Subscription page say that planning the schedule keeps working.
- Off, observing or in full mode: nothing changes.

## 3.32.4
### The main version's 3.31.224 (owner, 2026-12-28: update the SaaS version first; docs/tasks/sync-3.32.0.md)
The employee journey's leaving, and its simpler pages. Off by default, in the same switch as the first days. Its entry is below.
- In limited mode the Journey page stays open to read. Writing a last day, "They have been told", "They are staying", archiving and every step wait
  until the subscription is paid, as every change to an employee does.
- Archived from the road: a pending invitation link of theirs stops working, as when they are archived in Employees.

## 3.32.3
### The main version's 3.31.221 to 3.31.223 (owner, 2026-12-26: carry on with the updates; docs/tasks/sync-3.32.0.md)
Three releases of WFplugin: saved results in the office days report, the employee journey (off by default), and Reject asks first on My approvals.
Their entries are below. They come after 3.32.2, which is in here too.
- In limited mode what is saved stays open to read (a saved result and its Excel file, the Journey page). Saving or deleting a result, and every
  step, list or reminder of the journey, wait until the subscription is paid. Someone whose first day has not come is still not counted absent.
- The site obeys a plan that turns the employee journey off (`journey`); HQ's plan screen does not list it yet.
- "Add to Employees" from the road takes a seat of the plan, as any new employee does; with a full plan nothing is added and the road stays as it is.

## 3.32.2
### Roles & Permissions on hosted company sites (owner, 2026-12-26; docs/tasks/hosted-role-permissions.md)
The Company Admin's changes said "saved" and never took effect. WordPress keeps every role in one option, and the lockdown of a hosted site refused
any change to it without telling the page.
- The lockdown lets the company change the Workforce One permissions (`ews_*`) of the Workforce One roles, and nothing else in that option: not
  Administrator, not Company Admin, not WordPress's own roles or permissions, whichever page the request comes from.
- The lockdown compares option names as the database does. A forged request with the name in other letters got past every locked setting. The hidden
  "All Settings" page is closed to the company, and a permission the lockdown denies is denied to everyone but an Administrator (an Editor made by the
  company had `unfiltered_html`).
- The page reads the roles back after saving. What a site refused is named, not shown as saved, and is in the Audit Log. Boxes the roles do not follow
  yet are named too. The roles are written once, not once per permission.
- `tools/update_company.sh` installs the lockdown before the plugin, puts it back with the plugin if the update fails, and gives the roles what they
  should have after the update (also what a Company Admin "saved" before this release).
- Sites that are not hosted by us: nothing changes, apart from the message when a save is refused.

## 3.32.1
### The main version's 3.31.219 and 3.31.220 (owner, 2026-12-26; docs/tasks/sync-3.32.0.md)
Two features of WFplugin, both off by default: the full month badge and the office days report. Their entries are below.
- Office days: opens in limited mode and its Excel file downloads. The site obeys a plan that turns it off, as with Announcements; HQ's plan
  screen does not list either yet.
- The full month badge is given in limited mode too, as the other badges are: attendance goes on. Not while suspended.

## 3.32.0
### The main version's updates (3.31.197 to 3.31.218) in the SaaS version (owner, 2026-12-25; docs/tasks/sync-3.32.0.md)
Every release of WFplugin since 19 December, with the subscription work kept. The two repositories used 3.31.197 to 3.31.202 for different
releases: below, those of this repository are marked "(SaaS)", the others are WFplugin's. From here on this repository numbers its releases
3.32.x, so a number means one thing.
- Kept from both: licences, limited and suspended modes, the Subscription page, employee accounts and invitations, the break alert, the
  provisioning tools; and every main-version feature below, off until switched on where it was off.
- Announcements follow the subscription. In limited mode people open a file and confirm reading, a list downloads, and what is already going out
  finishes; writing, editing, planned ones and reminders wait. Suspended: nothing.
- AI on reports, one version out of two: the question is understood the main version's way (measures, the second try, the chat sheet, the
  buttons, how it was read); the answer is written this version's way (the plugin's own sentences are sent with the numbers, the answer first,
  then up to three points, each checked). When the AI's words cannot be used, the plugin's sentences are shown. They now also cover the
  commitment, the hours worked and who is first in a ranking.
- A test lists every action the plugin registers and whether limited mode allows it, so a new one is decided on, not forgotten.
- The switches of the new attendance layout, "waiting first" and "overdue first" are the company's own choice, never a plan's.
- The database: no table change of this version's own, so a site on 3.31.202 (SaaS) takes the main version's steps to 3.31.216 as they are.
## 3.31.202 (SaaS)
### AI on reports: a date's numbers count only as a date (`docs/tasks/ai-answers.md`)
Part of the existing AI switches; with them off nothing changes. The plugin's tables and figures are the same.
- The check on the AI's words allowed every part of the dates sent, so a wrong figure equal to the report's day, month or year passed:
  "late 17 times" on a report for 17 December. Now a date is taken out of the text first (`src/Ai/WrittenDates.php`: "17 December",
  "1–10 ديسمبر", "December 17th", "17/12", "يوم ١٧", "2026-12-17"), and every number left must be a figure that was sent.
- The same for the main sentence, the points under it (beside a name: only the period's dates and that person's own) and the weekly
  summary. A date that was not sent is still refused.
- As before: the counting numbers 0 to 10 are always allowed in a sentence that is not a point beside a name.
- No new data is sent, and no extra request is made.

## 3.31.201 (SaaS)
### AI on reports: answers that say what stands out (design `docs/tasks/ai-answers.md`, mockups `docs/mockups/ai-answers/`)
Part of the existing AI switches; with them off nothing changes. The answers repeated the table: the AI may not calculate, and it was
sent nothing to compare the number with.
- The plugin now works out what stands out and writes it as short sentences (`src/Ai/ReportFacts.php`, Arabic and English): who leads
  and by how much, the share of the first three, the department with most of them, the lowest and highest department and day, the
  change from before. The AI gets them with the numbers and answers with one direct sentence and up to three points.
- A question about attendance totals for a week or a month is set against the same days before, without being asked (rates only, for a
  group of 3 people or more). New in what is sent to the provider: those earlier rates, the lowest and highest department's rates and
  the lowest day's rate, the number of people in scope, and the question before a follow-up. No new data about a person.
- Each point is checked on its own: a wrong number leaves out that point, not the whole explanation; a number beside a person's name
  must be that person's own. The main sentence is checked exactly as before.
- When the AI's words cannot be used (a wrong number, Google or Groq did not answer), the plugin's own sentences are shown.
- Gemini: room for the model's thinking in the answer's limit (it could be cut before it wrote), and Google's own temperature for
  Gemini 3 and later, as Google asks. The weekly summary gets the same, and the facts of its week.
- A right pick is no longer refused for its form: `attendance_rate` for the daily trend, a number written as text, this month
  written as 1 to 31.
- The tables of these answers: someone with no day to attend (on leave all period) is no longer 0% in a list by rate; "who sent no
  requests?" lists the people who sent none (it was always empty); a list under a limit ("below 80%") starts from the lowest; a
  day-by-day answer is shown whole ("the 3 worst days" showed the first three).
- Tests: `tests/unit/AiAnswersTest.php`, `tests/ai_eval/answers.php` (13 questions over a made-up company; `--dry` in CI), `tests/e2e_ai_prompts.py`.

## 3.31.200 (SaaS)
### Employee accounts by invitation (HQ PLAN.md 9.4; design `docs/tasks/employee-accounts.md` §2a, mockups `docs/mockups/employee-accounts/`)
A new switch in Feature Configuration → Organization Chart, off by default. Off: adding employees is exactly as before (link an
existing user), and the new admin-post action answers "Access denied".
- On, for people who may create users (the company admin; an EWS Manager cannot): the Add form makes the account too. **Send an
  invitation by email** (the default): a new WordPress user (role EWS Employee) and the plugin's own email, in the site's language,
  with a WordPress "set your password" link that works 24 hours. **Set a password now** (at least 12 characters; never stored by us,
  logged or shown again), **Link an existing user** (as before) or **No account yet**.
- The user and the employee are made inside the plan's seat (licensing, phase 5) and under one lock: a full plan makes no user, and a
  row that cannot be saved takes the new user away again. The email goes after the lock.
- An email that already belongs to a user: linked only with the tick (their password and role are not changed); refused when that user
  is another employee's, or an Administrator (on a hosted site, the support account).
- The list shows each account (No account, Linked, Invitation sent, Link expired, Accepted) with Send / Resend invitation: a new link
  makes the old one useless; at least a minute between sends and 5 a day; never after the password is set. Archiving an employee makes a
  pending link useless. Limited mode refuses it like every other change.
- Audit Log: `employee_invite_sent`, `employee_invite_failed`, `employee_invite_accepted`, `employee_account_created`, and the switch.
- Tests: `tests/unit/AccountRulesTest.php`, `tests/unit/EmployeeServiceTest.php` (accounts), `tests/e2e_employee_accounts.py`.

## 3.31.199 (SaaS)
### Long-break alerts reach the company admin (HQ PLAN.md 9.4; design `docs/tasks/employee-accounts.md` §2b, mockup `docs/mockups/employee-accounts/`)
A new switch in Feature Configuration → Break Management, off by default. Off: the alert goes to the managers' roles and every
Administrator, exactly as before.
- On: the company admin (`wfo_company_admin`) gets the alert too, through the same channels (in the app, Web Push, WhatsApp if on).
- On a site we host (the lockdown mu-plugin is loaded), the Administrators are left out: there the only Administrator is the
  operator's support account, which until now received the names of every customer's staff.
- Turning it on or off is written to the Audit Log. Limited mode still sends the alert.
- On a hosted site only the operator can change it (the lockdown mu-plugin keeps the option), `new_company.sh` turns it on for
  new companies and `update_company.sh` for the existing ones. It is never a plan feature (`FeatureLocks::LOCAL_ONLY`).
- Tests: `tests/unit/BreakRecipientsTest.php`, `tests/e2e_break_escalation.py`.

## 3.31.198 (SaaS)
### Licensing, phase 5: the site applies the subscription's mode, limits and features (HQ PLAN.md phase 5; design `docs/tasks/licensing-enforce.md`, mockups `docs/mockups/subscription-enforce/`)
Off unless `WFO_HQ_URL` **and** `WFO_HQ_ENFORCE` are set in wp-config.php. With `WFO_HQ_URL` alone the site only observes, as in 3.31.197
(HQ is told "mode applied: none"). Without `WFO_HQ_URL` nothing is registered: the site is exactly as before.
- The mode applied now is worked out on every request from the stored licence, verified again each time (an edited payload counts for
  nothing): HQ's mode, or its next mode once `next_at` has passed (no call to HQ needed). A full licence past its `exp` (HQ unreachable for
  7 days) gives **limited**, never suspended: an HQ outage never stops attendance. A licence that cannot be verified gives limited.
  A new company (`WFO_HQ_START_MODE=setup`) shows "being prepared" until its first licence; an existing one with no licence yet stays full
  for 7 days. With no trusted signing key nothing is enforced.
- **Limited**: sign in/out, breaks, presence and daily-worker attendance, viewing, exports and the user's own account keep working; every
  other plugin action (saves, decisions, imports, new requests including leave) is refused (deny by default, `src/Licensing/Policy.php`).
  REST: reads work, writes answer 403 `SUBSCRIPTION_LIMITED`. Scheduled jobs that serve attendance run; the others wait (`CronPolicy`).
- **Suspended** and **being prepared**: the app and the kiosk show a full page; plugin pages lead admins to Settings → Subscription, where
  "Ask HQ now" and the exports stay. REST answers 403 `SUBSCRIPTION_BLOCKED` except `/meta` and logout.
- The plan's limits on active employees and daily workers: adding or reactivating above them is refused; the count and the write happen under
  one lock, so two admins adding the last seat at the same moment: only one passes. Existing employees above a limit stay.
- A feature the plan does not include reads as off; the admin's own choice is kept and comes back when the plan allows it.
- A check every hour while the site is not in full mode, one at the moment the mode changes by itself, and an Audit Log row when it changes.
- Tests: `tests/unit/LicensingEffectiveModeTest.php`, `tests/unit/LicensingPolicyTest.php`, `tests/unit/EmployeeServiceTest.php` (seats),
  `tests/e2e_licensing_enforce.py`.

## 3.31.197 (SaaS)
### Licensing, phase 4: check in with Workforce One HQ, observe only (HQ PLAN.md phase 4; design `docs/tasks/licensing-observe.md`, mockup `docs/mockups/subscription/`)
Off unless `WFO_HQ_URL` is set in wp-config.php. Without it nothing is registered, scheduled, stored or sent: the site is exactly as before.
**Nothing is enforced in this version**, whatever HQ answers.
- wp-config.php: `WFO_HQ_URL` (the switch, https only), the licence key as `WFO_HQ_LICENSE_KEY` or a file in `WFO_HQ_LICENSE_KEY_FILE`
  (recommended inside the private folder); `WFO_HQ_TRUSTED_KEYS` replaces the shipped signing keys (tests, or dropping a leaked key).
  The key is never stored, logged or shown (only its first 8 characters, as HQ shows them).
- Every 12 hours (WordPress's twicedaily, first run within the hour at a random minute) the site posts one check to
  `/wp-json/wfo-hq/v1/license/check`: its host, a fresh nonce, the plugin version, active employees and daily workers, and
  "mode applied: none". HQ's signed answer is verified exactly as HQ's `tools/verify-licence.php` does (Ed25519, strict base64url,
  site, nonce, iat ≤ now + 10 min, exp) and kept in `ews_license_state`; a refusal is recorded in its own words and never replaces
  the last good licence. After a first network or HQ failure in a row it tries once more (30 minutes or HQ's Retry-After, at most 6 hours).
- Settings → Subscription (only when on; `ews_manage_settings`): the status, the "nothing is enforced" band, the last good licence
  (mode, subscription status, plan, next step, valid until), the plan's limits against this site's counts and the features that
  differ from this site's switches (all marked "not enforced yet"), the last check and what was sent, and technical details. The
  "Ask HQ now" button (nonce, once a minute, never while HQ's Retry-After holds) makes one check and comes back with its result.
  Arabic translation included.
- The signing key HQ uses must be pasted into `src/Licensing/TrustedKeys.php`; until then HQ still records every check and the
  site shows the answer as not verified.
- Tests: `tests/unit/LicensingTokenTest.php` (including a licence made by HQ's own code, `tests/fixtures/licence-v1-vector.json`),
  `tests/unit/LicensingClientTest.php`, `tests/unit/LicensingViewTest.php`, `tests/e2e_licensing.py` (the page and the button too) with a fake HQ (`tests/e2e_licensing_mu.php`).

## 3.31.232
### Nobody changes their own attendance or records their own leave (#119; R91, R65, R49; docs/tasks/own-records.md)
Always on.
- **Sign In / Out Report:** a manager, a supervisor or an EWS Administrator can no longer add, edit or reset their own day, take a colleague's record, or give theirs to a
  colleague. Until now they could, and payroll counted it. Their own rows say "Your own record". The rest of their department is as before.
- **Automatic attendance rules:** nobody gives themselves one, or edits, stops or deletes their own. A rule that somebody made for themselves before this version keeps
  running: look once at wp-admin → Auto Attendance.
- **Auto Attendance is the department's:** its rules, its employees and "Auto Sign Out All Signed-In", which signed out the whole company until now. The person's own Sign In
  is left open: they sign out from the app.
- **Look at this before updating:** somebody with Manage Auto Attendance and no department (HR with the role EWS Administrator, for example) no longer sees anyone on that
  page. It says so. Add them to a department, or let a WordPress administrator do it. The Sign In / Out Report has worked this way since 3.31.90.
- **HR's direct correction and "Record an approved leave"** are refused for oneself. Ask from the app, or somebody else in HR.
- **A WordPress administrator** may still do all of this for themselves. The Audit Log marks it: "(their own record)".

### Internal
- `src/Platform/OwnRecord.php`; `time_report_refusal()`; `ManualRecordSite::mayManage()` is now `refusal()`; `AutoAttendanceService::bulkSignOut()` takes the employees it
  is for; `AutoRuleQuery::listWithNames()` takes a department. No table changes.

## 3.31.231
### Advances and payroll saved whole; a reopened month takes back what it carried (owner, 2026-12-31; docs/tasks/money-atomic.md)
Always on.
- **Every save of money is all of it or nothing**, as leave since 3.31.227: asking for an advance, a decision, a withdrawal, recording it as paid, closing a month and reopening one. When the database connection is lost on the way, WordPress connects again and goes on outside the transaction; until now half of it could stay: an advance Approved with no approval, instalments of an advance that was still waiting to be paid (paid again, and both sets taken from the salary), a month open while its instalments were marked as taken.
- **A save that is one statement** (a bonus, a salary, a moved instalment, and removing them) is never sent a second time by itself, is looked up when its answer was lost, and is no longer called saved when the database refused it.
- **Reopening a month (owner, 31 December 2026):** what its attendance corrections carried to a later month is removed from there, as the reopened month has the corrected day in its own figures. If one of those months is closed, nothing is reopened and the page names it. What was typed by hand stays, and the page and the Audit Log say what to look at.
- A read that the database refuses is no longer an answer in Advances ("already decided", "no open advance"), and closed payroll months that could not be read no longer count as open: a schedule change or a return from leave then says "could not be saved" and changes nothing.
- An offline press of an earlier month waits for that month to finish closing; if it closed, the manager gets it.
- **A table that is gone:** when one of the tables behind pay is missing from the database (a backup restored in part), no month is closed, reopened or exported, no advance is asked for, and the Audit Log names the table. Until now it looked like "nothing recorded". If an update makes such a table again, empty, administrators are told and Payroll says it above the months it concerns.
- **The payroll rules** are saved together or not at all, and a month that was waiting to close uses the new ones.
- **The limit of moves of an advance's instalments** counts every move (one instalment moved again and again counted once), and holds also when two people press at the same moment. The same button pressed twice moves it once.
- "Move to the end" of an instalment, pressed on the Payroll page, says there whether it moved.
- The Audit Log no longer has the amount that an approved correction carried. Corrections no longer says "carried to NOT CARRIED".
- Nothing to run after the update, no new table, no switch.

## 3.31.230
### An archived employee's account opens nothing (#118; docs/tasks/archived-access.md)
Always on.
- **Archived or made Inactive**, an employee's WordPress user opens nothing of Workforce One any more, from their next click: no wp-admin page, no action, no export.
  Until now only the mobile app was closed; a manager who had left kept the whole of their role in wp-admin and in the app in a browser. The app now says "Your access
  has ended" and offers Log out.
- **Access given by name** ends too: the Finance user's Advances page, and deciding a request that waits for them. While the HR or Finance user of Approval Workflows
  is archived, new requests go to the next level or to the administrators, and whoever may pay (or manages HR letters) is told instead, as when none is chosen.
- **People archived before this version** are closed too, as the first pages are opened after the update.
- **Made active again**, or linked to a new employee record, the role they had works again. The role itself is never taken from the user.
- **Unlinking the WordPress user** of someone inactive does not open it again.
- **Someone who left but still works with you** and needs their old login: make them active again. Or, with no employee record: clear the WordPress user on the archived
  record, then in WordPress → Users give them a role other than the one they have (or "No role", save, and the same role again).
- **Never archived with an open account.** The account is closed first; when the database refuses that, the employee is not archived and HR is told.
- **Notifications** are no longer sent to someone who left: not in the app, not to their phone, not by WhatsApp, also when they go to everyone with a permission.
- **The Audit Log** has a line of its own with the role: "access ended: EWS Manager", "access back: EWS Manager".
- **Left alone:** a WordPress administrator (the Audit Log says "access kept"), a manager who never had an employee record, and what WordPress itself and other plugins
  let the person do.

### Internal
- `src/People/AccountAccess.php`; `account_closed()`, `access_mark()`, `closed_account_caps()` (`user_has_cap`) and `closed_account_gate()` in
  `includes/trait-permissions.php`. A mark beside the user's roles (the capability `ews_access_ended`), read with them. Nothing more is read while nobody on the
  site is marked. No table changes; the people
  archived before are marked once (`ews_access_marked`), and checked daily.

## 3.31.229
### An update leaves the leave types alone (owner, 2026-12-30; issue #120)
Always on.
- **Leave types are the administrator's.** Each update that touched the database added a new, active "Annual Leave" with 21 days when no type had exactly that name (a
  company that had renamed it to Arabic got a second one, and everybody 21 days more), and turned "Deduct balance" of "General Leave" off again. Now an update adds no
  type and changes none.
- **A new install** still starts with Annual Leave: active, 21 days, deducted. So does a site with no leave type at all.
- **What earlier updates changed is not put back,** because the plugin cannot know which of it was meant. Look once at wp-admin → Leaves → Leave Types: an "Annual Leave"
  beside your own (untick Active; it is not added again), and "Deduct balance" of "General Leave".
- **After ticking "Deduct balance" again,** check the balances of that type: a leave approved while it was off was not counted as used, days of a request sent before an
  update and decided after it may still show as pending, and cancelling a leave approved while it was off can give back days that were never taken.

### Internal
- `ensure_leave_schema()`: the first type is added only to an empty table, and not when the table could not be read. No upgrade.

## 3.31.228
### A month is closed on complete figures only (owner, 2026-12-30; docs/tasks/payroll-close-reads.md)
Always on. Nothing changes when the database answers.
- **Closing a month** is refused when some of its records could not be read: sign-ins, schedule, leave, salaries, bonuses, instalments or the payroll rules. Until now such a
  read looked like "nobody signed in", and the month closed with wrong payslips and no warning. Now nothing is closed, the page says to try again, and the Audit Log has
  the database's answer (`payroll_unread`).
- **The page of a month** says so above its figures and does not offer to close it. **The Excel export** is refused.
- **A bonus or a deduction** added or removed while the month is being closed waits for it, and is told that the month is closed. Until now it said "added" and was on no
  payslip. One that the database refuses is no longer called saved.
- **An attendance correction** approved while its month is being closed was in no payslip and was not carried. Now it is in one or the other. No wrong difference is carried to
  the next month when the pay could not be read, and a note that says NOT CARRIED says why. One that was withdrawn or rejected while its approval waited stays so.
- **Settings** that could not be read are no longer taken for never saved, with their defaults used, in the whole plugin (WordPress 6.4+).
- **An advance instalment** that a payslip has just taken can no longer be moved to a later month.

### Internal
- `src/Platform/Data/CompleteRead.php`. The payroll lock is also taken by adjustments, the carry of a correction and moving an instalment. No upgrade.

## 3.31.227
### A leave is saved whole or not at all (owner, 2026-12-29; docs/tasks/leave-atomic.md)
Always on: it is not a feature but the way a leave is saved, with leave limits on or off. Nothing changes on a normal day.
- **The request, its reserved days, its approval and its files are kept together or not at all**, also when the database connection is lost while they are
  being saved. Until now WordPress connected again by itself and went on, so days could stay reserved without a request, or an approval without a leave, and the
  person was told that it was sent. Now they read that it could not be saved, and can send it again.
- **The same for every change of a leave:** HR's record, each decision (the app, wp-admin, WhatsApp), withdrawing, cancelling, back at work, a day put back, company
  holidays given back, adding or removing a file.
- **Something that could not be read is not taken for an answer:** a request was saved without its approval levels, or a leave was charged to another year's balance,
  when the connection was lost just before saving.
- The Audit Log says it once a day (`connection_lost`), so a site where it keeps happening can ask its host. When nobody can know whether a save was done (the
  answer to it was lost), it is written every time, with the number of the request (`connection_lost_uncertain`).
- Two rare cases stay: when the save was done and only the database's answer to it was lost, a decision reads "not saved" (the Audit Log says to look); and while
  the database stays down, people see WordPress's own error page.
- Not covered: a site whose database class connects in its own way (HyperDB, LudicrousDB). There it stays as it was.

### Internal
- `src/Platform/WholeSave.php`, `SaveBroken.php`, `Data/WordPressWholeSave.php`: no reconnecting inside the transaction; no extra SQL. `LeaveReturnService` and
  `HolidayRefundService` take it instead of `Transaction`. No upgrade.

## 3.31.226
### Leave limits and closed days (owner, 2026-12-29; docs/tasks/leave-limit.md)
Off by default (Features → Requests & approvals → Leave limits and closed days). Off, nothing changes. On, it does nothing until a limit or closed days are
added in wp-admin → Leaves → Limits and closed days.
- **The most people away on one day**, for a department or the whole company: a number, or a share of the people (rounded down, at least one). All year, or
  between two dates, every year if wanted; for all planned leave, or for some types.
- **A full day** stops the request, or only warns the approver, as each limit says. A leave takes its place when it is sent, and gives it back when it is
  refused, withdrawn or cancelled. Sick and other unplanned leave takes a place too, and is never stopped. Two people asking for the last place in the same
  second: one gets it.
- **The employee** sees the chosen days, which one is full, and the nearest free days, before sending. Never who is away, nor how many.
- **The approver** sees who is away on those days and a count for each, with this leave in it. It replaces "Others in the department away" on that card. A
  leave already sent can always be approved.
- **Closed days**, with a reason people see and the leave types still allowed.
- **HR** can record a leave over a limit or on closed days, after a warning; the Audit Log keeps it, and says when it was their own.

### Internal
- `src/Leave/LimitRules.php`, `LimitBoard.php`, `LimitService.php`; table `ews_leave_limits`, made when the feature is turned on (no upgrade); option
  `ews_feature_leave_limits` (autoloaded).

## 3.31.225
### Signing in before the shift starts (owner, 2026-12-28; docs/tasks/early-sign-in.md)
Off until it is set: every shift starts at 0, and then nothing changes.
- **"Opens Before", on each shift** and on the company Working Hours (Schedule Configuration): how many minutes before the start the Sign In button opens, up
  to 180, never before midnight. It has a date like the other times of a shift: the days before keep counting as they did.
- **The time before the start is not counted** as hours worked, in the reports, the exports, Payroll and My profile, whoever recorded the Sign In. The real
  Sign In time is kept and shown; the Daily Log writes "counted from 09:00" under it. Early is On Time.
- **The Sign In page** says when it opens, from when the time counts, and opens by itself when it was left open.
- **Approved overtime before the shift** (new switch in Features → Overtime Requests, off by default): that day Sign In opens at its start, and the time counts
  as that overtime, in reports and in Payroll. Until now it could only be worked when an administrator recorded the Sign In. Overtime that does not reach the
  shift opens nothing. With this on, or on a shift that opens early, overtime before the shift ends with the Sign Out.
- A night shift of yesterday without a Sign Out: the page moves on to tonight's shift when its Sign In opens, no longer at its start.

### Internal
- `src/Attendance/EarlySignIn.php`; column `ews_shift_versions.sign_in_early_minutes`; option `ews_overtime_opens_sign_in` (autoloaded). The API's `sign_in_window.opens_at`
  is the moment the button opens.

## 3.31.224
### Employee journey: the leaving (owner, 2026-12-28; docs/tasks/employee-journey-leaving.md)
Part of the same switch (Features → People → Employee journey, off by default). With it on already, nothing opens by itself and the first thing to do is to
write the list of a leaving (Lists and people → Last day; a suggested one is there).
- **HR writes a last day** and the steps of the leaving open, counted in working days from it. It is a plan of the road only: attendance, pay and the
  account stay as they are.
- **Until HR presses "They have been told", only HR and their manager know.** The steps of IT, payroll and the person wait with HR. "Do they know?" can
  be answered yes from the start, for someone who resigned.
- **HR presses the archiving**, on the last day or later, and is asked once more. It is the archiving of Employees, with its permission. Nobody is archived
  by itself: when the day has passed, HR sees it in red.
- **The advance and the leave balance** are shown to HR, payroll, and the person once told; not to the manager or IT. Nothing is calculated or paid out.
- **Nobody handles their own leaving**, also in HR or as an administrator. Before they are told they find it nowhere: not by address, not in the audit log.
- **They are staying after all:** whoever was asked for a step gets one message, without a name. The same when they are made active again in Employees. Whoever had finished one
  hears that it may have to be put back, and marks it when it is; HR sees all of these.
- **Two people in HR at the same moment:** archiving, keeping someone and moving their last day go one after the other, each looking again before it writes. Kept six months for HR, then deleted.
- HR is told when people have the one leaving as their manager. Archived or made active again in Employees directly: the road follows.
- No message says who is leaving, nor that someone is.
### Simpler pages, for the first days too
- **The one thing to do now** is on top, large, with its button. Everyone on the road is one line each; the steps open on a press.
- "Someone new" and "A last day" have a page of their own.
### Fixed
- **"Edit their details" of someone new:** when the connection was lost while saving, a step like one of the new department's, added by hand the same day, could
  be deleted (3.31.222).
### Internal
- `includes/trait-journey-leave.php`, four admin-post actions (`ews_journey_leave`, `_told`, `_stay`, `_review`), no new table or column. A site that had the journey
  on before runs its table check once.

## 3.31.223
### Found by the owner while trying 3.31.222 (2026-12-27)
- **My approvals: Reject asks first** for a leave (on the Leave page too), and for a correction, a letter, an advance or a schedule change: they were rejected at the first press
  (overtime, early leave, a swap and a leave's cancellation asked already). Two new boxes under Features → Confirmation Dialogs, both ticked. The dialog
  is in the reader's language.
- **Employee journey, someone new:** when something has to be corrected, the form opens again with everything that was typed. A manager typed by their
  whole name is found without being chosen from the list, when nobody else has that name.
- **Employee journey, "Edit their details":** the name, job title, department and manager of someone who is not in Employees yet. A new manager is told
  of their steps; a new department adds its own, and those there already stay.

## 3.31.222
### Employee journey: the first days (owner, 2026-12-26; docs/tasks/employee-journey.md)
New switch, off by default (Features → People): **Employee journey**. Off, nothing changes: no menu, no tables, no job.
- **One list, written once**, with more steps for a department: what, who does it (HR, their manager, IT, payroll, the new colleague) and how many
  working days before or after the first day. A suggested list to start from.
- **HR puts someone on the road** with their first day. Every step gets its day by itself, without days off and holidays; a first day that moves takes
  every open step with it. Someone who has not started counts nowhere in attendance, leave or payroll until HR adds them to Employees, which opens the
  usual form filled in; only for them may the hiring date be ahead of today. The days before it are not theirs: no absence, and "Plan the week"
  leaves them empty.
- **Everyone sees what is asked of them**, on the new Journey page and on the Dashboard. HR sees everyone, a manager their own people, IT and payroll
  their own steps, the new colleague theirs.
- **HR, IT and payroll** are each a department, people chosen by name, or both; any one of them finishes a step. With nobody there, HR has it.
- **Reminders** from 9:00 on working days, one message a day a person: on the day, once more two working days later with HR told, then silence. No
  message names anyone.
- Someone who declines is taken off the road, and deleted after six months.

### Internal
- Three tables, `ews_journey_list`, `ews_journeys` and `ews_journey_steps`, made when it is turned on. `src/Journey/`, `includes/trait-journey.php`,
  `includes/trait-journey-tick.php`, `templates/app/journey*.php`. Job: `ews_journey_tick`, every five minutes, only while on.

## 3.31.221
### Office days report: saved results (owner, 2026-12-26; docs/tasks/office-days.md)
Part of the office days report's switch (Features → Reports & AI); off, nothing changes.
- **Save result**, after a Run: kept under a name with who saved it and when, the period and the rule, exactly as it was that day. It is opened again
  from the list under the form, goes to Excel, and is deleted by whoever saved it or by someone with the whole-company permission.
- Whoever may see the whole company sees all of them. "Their own team" sees those saved by them or by another manager with someone under them in it,
  and only their own people in it.
- If something changed between Run and Save, nothing is saved: the new numbers are shown first. At most 50 a person.

### Internal
- Two tables, `ews_office_day_results` and `ews_office_day_result_people`, made when the report is turned on, or on the next request where it is on
  already. `src/Reports/Data/OfficeDaysStore.php`, `includes/trait-office-days-saved.php`.

## 3.31.220
### Office days report (owner, 2026-12-25 and 26; docs/tasks/office-days.md)
New switch, off by default (Features → Reports & AI): **Office days report**, a tab of the app's Reports.
- So many days in the office a week. A day missing, or late past the grace, is owed as an extra office day, to be made up within some weeks; the
  first late day of a month is not counted. The numbers (2 days, 4 weeks) are chosen before each run, and so are the period and the team.
- **Run:** who owes days, since when, how long they have left and why, those past their time first; each person's weeks and days on a tap; Excel
  with a sheet of people and a sheet of days. Nothing runs by itself, nothing is saved and nobody is told.
- Leave, holidays, trips and training lower the days asked for, a week nobody planned is left out, and a person with their own number of office days
  (Schedule planner) is measured by it.
- **Who sees it:** two permissions on Roles & Permissions, their own team or the whole company, by role or for one person by name. At first the
  administrators only. Someone with only this permission sees this report and no other.
- It says so when a location does not refuse a Sign In from outside.

### Internal
- `src/Reports/OfficeDays.php`, `includes/trait-office-days.php`, `templates/app/report-office-days.php`. "Give ... to one person" on the Roles page
  is shared with the announcements (`src/Support/PersonGrants.php`, `templates/admin/role-grants.php`). No schema change.

## 3.31.219
### Achievements: the full month badge (owner, 2026-12-24 and 25; docs/tasks/achievements-season.md)
New switch, off by default: **Full month badge** (Achievements).
- For a calendar month with no late day, no absence, no missing Sign In or Sign Out, and at least 10 worked days. Holidays, approved leave, business
  trips and days with nothing planned do not lose it. The first month is January 2027.
- **When:** from 9:00 on the 1st of the next month, with a notice. Until the end of the 10th a corrected day still
  counts; after that the month is closed.
  Turned on by the 10th, the month that has just ended still counts.
- **In My Profile:** one card a year with its twelve months, the full ones filled. A colleague sees only the full ones. Each month counts as a
  badge. In wp-admin, the employee's profile names the month of each one.
- A badge that was given stays when a record is changed later; an administrator can delete it. Deleted by the 10th while the month is still
  clean, it is given again the next day, as the delete dialog says.

### Internal
- `src/Achievements/MonthRules.php`, `includes/trait-achievements-month.php`, `templates/app/achievements-month.php`; hourly job
  `ews_achievements_month_tick`, only while the switch is on. The award's `period` is the month (`2027-01`). No schema change.

## 3.31.218
### Achievements: how far, beat your best, drawn badges (owner, 2026-12-24 and 25; docs/tasks/achievements-season.md)
Three new switches on the Achievements page, each off by default and working alone:
- **Show progress to the next badge:** in the person's own My Profile, the running streak on a road with the attendance badges, the days left to
  the next one, and the swaps left to the next swap badge.
- **Beat your best:** a flag on that road at the person's own longest streak of the year before, from 5 days up. The day the running one passes it:
  the badge "New best", once a year, and a notice. Never a comparison with colleagues; they see the badge without the number. Works while the
  Yearly season is on. The number is the one on the Year in review card.
- **Drawn badges:** pictures for the built-in badges in the employee app, the same on every phone. A badge given by hand, and one whose emoji was
  changed, keep the emoji.

### Internal
- `src/Achievements/{Road,Best,BadgeArt}.php`, `includes/trait-achievements-progress.php`; user meta `ews_best_streak`; the badge's definition
  (`new-best`) is made when the first one is given. No schema change.

## 3.31.217
### Year in review (owner, 2026-12-24 and 25; docs/tasks/achievements-season.md)
- New switch, off by default: **Year in review** (Achievements). From 1 to 31 January a card at the top of My Profile, for the person only: days
  present in the year that ended, the longest streak, how often they helped a colleague, and the badges.
- **A button on the Dashboard, once:** on the first day the person opens it in the new year. It leads to the card, and is gone once the card was
  seen or that day is over, on every device.
- Days present are those of the reports (no day off, no holiday). The longest streak is by the rules of 2027, also for 2026. A figure of 0 is left
  out; someone with no attendance in the year gets neither the card nor the button; someone who started later reads "Since <date>".
- The administrator can preview it before January with their own figures, from the same page; nothing is saved.

### Internal
- `src/Achievements/YearCard.php`, `includes/trait-achievements-year.php`, `StreakRules::longest()`; user meta `ews_year_card`. No schema change.

## 3.31.216
### Achievements for the new year (owner, 2026-12-24; docs/tasks/achievements-season.md)
- New switch, off by default: **Yearly season** (Achievements). Every badge can be earned again each year, counted from 1 January; the badges of
  earlier years stay on the profile, folded under their year. Turned on now, the first season is 2027.
- **From 1 January 2027, for every site,** a streak of on-time days passes over a company holiday, any leave, a business trip and training (they used
  to end it), and is ended by a late Sign In (it was not, although the badges say on time) and by a day marked Absent. Days before keep the old
  rule, and no badge is taken back. A streak is also followed across a long leave.
- The admin page no longer shows a streak as 0 before today's Sign In, and "Earned achievements" counts each badge once, not twice.
- The built-in badges and their notification are read in the person's language.
- A Sign Out late in the night always closes the streak of its own shift's day.
- **Badges no longer wait** for the person's next Sign Out or visit to the profile: an automatic Sign Out (a rule or the bulk one), an approved
  attendance correction and a record saved by an administrator give the attendance badge at once, and the final approval of a swap (an approver
  or an administrator) gives the swap badge. A corrected past day, or an offline Sign Out that arrived late, gives the badge of the streak it completes, even one that ended since. The
  first automatic Sign Out after the update may give someone who never signs out themselves several badges together.

### Internal
- `ews_employee_achievements.period` (the award's year) and the key `employee_achievement_period`, which replaces `employee_achievement`; the update
  checks both. Rules: `src/Achievements/{Season,StreakRules,Builtin}.php`. One read of the days for a Sign Out and for the admin page.

## 3.31.215
### What System health found (owner's screenshot, 2026-12-24; docs/tasks/health-findings-2026-12.md)
Less work, shorter waits:
- My requests with Leave return on: the newest change of every leave in the list is one read (`LeaveReturnStore::currentChanges()`), not one a
  leave; the same for the cancellations in Leave and in the Requests list. A decision still reads its own.
- Sending an announcement: who has read it in the meantime is one read for the batch of 50, not one a person.
- A question in AI on reports that Google does not answer: one call is waited for 25 s, not 45, then another model is asked, which also writes the
  words. The whole question has one budget of 60 s from the start of the request (`src/Ai/ModelLadder.php`): every call, pause and the list of
  models is inside it, and nothing starts with less than 5 s left. The time a question really took is in the Audit Log. When only the words are
  late, the table is still shown. A usual answer takes as long as before. The schedule planner's question and the weekly summary are not in this
  budget.

Counted another way (nothing is faster for that):
- A file sent through `Support\Download`: the time is until it is ready and starts to leave (preparation); sending it to the reader is a row
  of its own, "(sending the file)". Times from before this release are not compared with these. The loads and failures of those days still
  count in the failure rate. The WhatsApp log and the Attendance sample still count both together.
- Actions that wait for an AI are held to the limit of heavy operations (20 s), not to a page's (2 s).
- "The same query N times" counts reads only. Slow queries and many queries in one load still count every query, writes too.
- Five actions have names on the screen.

Open: Sign In / Out over 2 s on the owner's site. Nothing was changed there; the cause is not known.

## 3.31.214
### Windows on an iPhone: the page behind no longer moves (owner, 2026-12-24, trying 3.31.213; docs/tasks/ai-ask-sheet.md)
- With the keyboard up, a scroll in an open window moved the page behind it, and the window's head with its close button went off the screen.
  Fixed in one place for every window of the app (`assets/js/workforce-one.js`, `app-shell.css`): the page is held while a window is open and
  put back where it was; a finger moves only what scrolls; the window stays in the part of the screen that is seen.
- The page no longer shows between a sheet and the keyboard.
- The AI box: its outlines take the company's colour; the small print is hidden while the keyboard is up, to leave room for the conversation.
- Touch screens only; on a computer only the AI box's outlines change.

## 3.31.213
### AI on reports as a chat sheet (owner's choice B, 2026-12-24; docs/tasks/ai-ask-sheet.md, docs/mockups/ai-ask)
- In the Reports page: one bar and one row of ready questions. They open a sheet: from the bottom on a phone, at the side on a computer. It
  opens at the last answer, the field stays at the bottom, and a phone's Back button closes it.
- An answer shows the figure or the name first (`src/Ai/AnswerCard.php`, from the stored result), then the sentence, a few bars or lines, and
  how the question was read. The full table is closed under "All the figures", with the measure asked for first.
- Buttons after the last answer (`src/Ai/AskButtons.php`): the period before, compared, who, by department... The plugin computes them: no AI
  and no daily question (owner). The page sends only the button's key, checked against what that answer offers.
- A ready question or a suggestion is asked at once. All of them are in Egyptian Arabic; the overtime one shows only while overtime is on.
- Arabic-Indic digits in the card, the table and the dates on an Arabic page. "What is sent?" opens the full sentence.
- Fixed: requests grouped by kind showed the kind's code.
- Without JavaScript the sheet shows in the page and everything is a form.

## 3.31.212
### AI on reports: more questions about attendance (owner, 2026-12-23: "who is the most committed, or the most not committed")
- Commitment: days on time out of the days they had to come. Late and absent days both lower it; leave does not count. The punctuality
  rate leaves absence out, so someone absent half the month could come first. With the same rate, more days decide.
- "Not committed" is the lowest first, whatever the AI picked. "Committed to the times" (بالمواعيد) stays the punctuality rate.
- Time worked: who worked the most hours, and totals by department.
- "Who came" (مين حضر) counts everyone who came; it used to leave out who came late. "Never absent" leaves out someone on leave the whole time.
- The explanation of a long list no longer goes missing: the model's thinking used up the room for its words.
- A ranking names who comes next with their figures, shows everyone equal in the last place, and "which department" shows them all.
- Four more ready questions in the box. The two measures show only when asked about; the other tables keep their columns.

## 3.31.211
### AI on reports understands the question (owner, 2026-12-23: "its answers are bad"; docs/tasks/ai-understanding.md)
- The cause: the lighter models left fields out of what they picked, and a missing measure was read as the attendance rate, so another
  question was answered. The fields that decide the answer are now required, a missing measure is never guessed, and the instruction is
  shorter and in steps, with the measures beside each query.
- New `src/Ai/PickRepair.php`: small slips are put right by fixed rules before the strict check (a measure of the neighbouring report, a
  department by its Arabic or English name, one day by date or weekday for every report, "this week" picked as last week, a period past
  today). What cannot be put right is asked once more, in the same question. A weekday that is also today is asked about, once.
- "Who was late the most" and "which department" name who is first, with everyone who is equal, instead of a count of rows. Leave by
  department or team is computed (it used to be one total).
- **Comparisons give other numbers than before:** a week is compared with the same days of the week before, a whole month with the whole
  month before, and this month so far with the same days of last month.
- Under each answer: how the question was read (measure, condition, order, period, compared with), and a note when the period was cut to today.
- A period over 3 months says so. The Audit Log keeps the fixed values of a pick that was refused.
- Evaluation: a busy provider is asked again and counted apart; 36 more questions, with requests and the schedule.

## 3.31.210
### Files on an iPhone (owner, 2026-12-23: "I export, open it in Excel, and cannot get back to the app")
- Every file the plugin makes (Excel, CSV, PDF, a task's attachment) opens in the phone's share sheet over the page: open it in Excel, save it, send
  it, and the page is still there. Only the reports did that before, link by link, so each new export came without it. Now it goes by the
  file's action, wherever its button is, in the app and in the admin pages. When the file takes a while, a box shows it and gives a button.
- Reports: a slow Excel file no longer replaces the app either.
- `tests/check_file_exports.py` fails when a new export is not on the list.

## 3.31.209
### Announcements, from the owner's first use (2026-12-23)
- A department (or branch) and people in it chosen together went to the whole department, which was easy to miss. The form says so now, beside
  a button "Only these 2 people", and "Check, then send" says it again. A department with people from other departments works as before.
- The writer's profile picture is shown beside their name, not only their initials.

## 3.31.208
### Announcements: managing anyone's (owner, 2026-12-23)
- A new permission on Roles & Permissions, "Announcements: change times, pause or cancel anyone's", for a role or one person. Administrators have
  it from the start. Whoever has it changes when a planned one is sent, "Confirm by" and "Show until", pauses one that was sent and shows it
  again, or cancels it, whoever wrote it. It does not let them write, change a text, remind or export.
- A paused one leaves everyone's list and keeps who read and confirmed it. Shown again, it returns as it was and nobody is notified twice;
  whoever its notification had not reached yet gets it then. Its writer can correct the text while it is paused.
- The writer is told when someone else withdraws, pauses, shows again or changes the times of theirs.
- The second tab is "Sent" for whoever sees everyone's announcements, not "Sent by you".

## 3.31.207
### A press is felt (owner, 2026-12-23: "any button I press does not make me feel I pressed it")
- The whole employee app: a button, a menu item or a link gets a little smaller and darker while the finger is on it, on iPhone too. A link
  that opens another page stays marked until that page is there, so a slow connection does not look like a missed tap. With "reduce motion" on,
  only the dimming.
- Buttons that send a form in Announcements, Leave, Schedule and Attendance showed nothing after a press: they show the spinner now, as the others.

## 3.31.206
### Announcements: tried by hand on a test site (owner, 2026-12-22)
- A tall photo (a poster) is shown whole, not cut. Opening an announcement from the list also clears its notification in the bell.
- Who has not read it: people without an app account are counted apart. Numbers like 4 / 10 read the right way in Arabic.
- "Remind them" works from an hour after sending. A draft can be deleted.
- On a phone a date is under its words, not in a narrow column beside them. Two files too large together are refused before sending, so
  nothing typed is lost.

## 3.31.205
### Announcements (owner, 2026-12-22; `docs/tasks/announcements.md`, mockup `docs/mockups/announcements`)
- Features → "Announcements" (`ews_feature_announcements`), **off by default**; off, nothing is read, no table exists and every page is as
  before. Turning it on makes five tables (`ews_announcements*`) and the folder `workforce-one-announcements`.
- Who writes: two permissions on Roles & Permissions, "Announcements: to anyone" and "to their own team" (everyone under them in the
  organization chart), by role or for one named person whatever their role is. They never open wp-admin. By default EWS Administrator has both
  and EWS Manager the second; an untick is kept, also while the feature is off.
- Writing: everyone, or departments, branches and people together (each person once); a photo and a PDF; important or not, Confirm by, a time to
  send, Show until, new employees too; a draft is kept, a preview, then "Check, then send" with who has no app account and how many get WhatsApp.
- Reading: a page in the menu, the unread ones marked; an important one waits on the Dashboard until "I have read and understood it".
- After sending: who has read it by department and by name, "Remind them" (once in 20 hours), an export; changing the text, with "Ask everyone
  to confirm again" (the earlier confirmations stay in the record); withdrawing. One reminder the day before Confirm by; nobody is reminded
  while on leave.
- Sending: the announcement and everyone it is for are saved at once; the notifications go in batches of 50, each saved with its claim, so a
  stop midway sends nobody twice and forgets nobody. WhatsApp for important ones only, with a neutral line.
- The checks of an uploaded file moved from leave attachments to `src/Support/UploadRules.php` and `trait-private-files.php` (no change there).
- Tests: `tests/unit/AnnouncementsTest.php`, `tests/e2e_announcements.py`, `tests/announcements_browser.js`; performance with 3,000
  employees: `tests/load/announcements.py`.

## 3.31.204
### My approvals, overdue first: photos (owner, 2026-12-22, a screenshot)
- A tall photo came out of its square and covered the request under it. A photo of any shape now fills the square and no more, on the cards
  and in the last decisions. A new version, so a phone that kept the 3.31.203 styles loads these.

## 3.31.203
### My approvals: overdue first (owner, 2026-12-22; `docs/tasks/approvals-overdue-first.md`, mockup `docs/mockups/approvals-overdue-first`)
- Features → "My approvals: overdue first" (`ews_feature_approvals_overdue_first`), **off by default**; off, nothing changes. It has effect
  only while My approvals and My requests is on.
- On: Overdue, "Asked of you" (a colleague's swap), Waiting; each card shows what its decision needs (the days or the amount, the balance
  after, others away, the office minimum, the reason, files); the levels, the full office note and the days of a schedule change are in
  Details. The kinds show how many wait of each; on a computer they are a column beside the requests.
- Reject asks inside the card, with "Keep it"; the reason is required for the types set so, and for corrections (their handler always did).
- "Your last decisions": the last 5 requests the person decided, approved or rejected, with who has the request now; "Show older" for this
  month and the one before, 20 a page. A substitute's decisions for the person are there with the substitute's name. Automatic decisions,
  leaves HR recorded and corrections the system closed are not. The employee's reason, balance, files and salary are never shown there.
- A person who decides without levels (HR) keeps the page while they decided something in the last two months.
- Rules: `src/Approvals/LastDecisions.php`, `src/Approvals/Data/DecisionQuery.php`. Tests: `tests/unit/LastDecisionsTest.php`,
  `tests/e2e_approvals_overdue.py`, `tests/approvals_overdue_browser.js`.

## 3.31.202
### My requests: waiting first (owner, 2026-12-22; `docs/tasks/requests-waiting-first.md`, mockup `docs/mockups/requests-waiting-first`)
- Features → "My requests: waiting first" (`ews_feature_requests_waiting_first`), **off by default**; off, the page's HTML is the same as
  before. It has effect only while My approvals and My requests is on.
- On: "Waiting for a decision" on top, each request with whom it is, since when, which step, and "Late" by the same rule as My approvals;
  "Ready for you" with an HR letter to download or collect, for 14 days; then the history of this month and the one before, by month, and
  "Show older" for all of it, 40 a page. A request opens in place to its levels, notes, files and what can be done with it. "New request"
  floats at the bottom and shows only its "+" while the page goes down. The balances are one row on a phone, a column on a computer.
- A request that still waits is on top however old it is (the page as it was shows the newest 40 only).
- Withdraw, Change the leave and their rules are the same forms: they moved to `templates/app/request-action.php`, used by both layouts.
- Rules: `src/Requests/WaitingFirst.php`. Tests: `tests/unit/WaitingFirstTest.php`, `tests/e2e_requests_waiting.py`, `tests/requests_waiting_browser.js`.

## 3.31.201
### Attendance: an arrow on the page's lists (owner, 2026-12-22: "ايوه ضيف السهم")
- An iPhone shows no arrow on a list that has a border of its own, so "All teams" looked like a text field. The Team and Branch filters,
  "Set…", "Branch…" and the department choice now draw their own arrow, the same on every device, light and dark, with either layout.

## 3.31.200
### Attendance on a phone, the row of days hidden: narrower counters (owner, 2026-12-22, a screenshot: "عريض جدا")
- The days that keep only their counters were as wide as days with "Set…" and "Branch…", so two showed and the rest needed a slide. Now the
  whole week is in one row, the managers' counter under the office's. It slides only when seven days or large numbers do not fit.

## 3.31.199
### Attendance (manager grid): the row of days can be hidden (owner, 2026-12-22: "ضيف أوبشن إخفاء صف الأيام بس")
- Features → "Attendance page: hide the row of days" (`ews_feature_attendance_hide_days`), **off by default**; off, the page's HTML is the same.
- On: "Set…" and "Branch…" above the days go. The search, the team and branch filters and the department choice stay; a person's day is
  changed from the list as before. On a phone, which has no table header, the office minimum counters stay above the list.
- It hides the controls only: it is not a permission. Works with the compact layout on or off. Test: in `tests/attendance_compact_browser.js`.

## 3.31.198
### Attendance (manager grid): the compact layout (owner, 2026-12-22; `docs/tasks/attendance-compact.md`, mockup `docs/mockups/attendance-compact`)
- Features → "Attendance page: compact layout" (`ews_feature_attendance_compact`), **off by default**; off, the page's HTML is the same as before.
- On: the cards in one row (three to a row on a phone, a tablet, and a small laptop when they do not fit), "Set…" and "Branch…" side by side, the
  office minimum warning on one line with the short days ("Details" opens the same list), "Plan the week" on one line, the counters side by
  side in the days' names. Days that have not come yet show their plan only (leave, holidays and "Not scheduled" keep their word). On a
  phone words wrap instead of being cut. With all of the page's features on, the first employee starts about 550px higher on a laptop and
  900px higher on a phone.
- Nothing is removed and no rule changes: saving, the week lock, change requests, the planner and the counters are the same code.
- New stylesheet `assets/css/app-attendance-compact.css` (loaded only while the switch is on). Test: `tests/attendance_compact_browser.js`.

## 3.31.197
### Attendance (manager grid): two fixes from the page's UI review (owner, 2026-12-22: "صلّح الخطأين الأول")
- **"Set…" and "Branch…" above a day changed people the team filter or the search had hidden**, and Save saved them. They now change
  only the people on the screen. With no filter they change everyone, as before. (A long list is filtered on the server and was not affected.)
- **The save bar and the days' names did not stay on the screen**: the app's frame and the table's card hid what overflows, so nothing
  could stick. Now the save bar stays at the bottom of the screen once there is a change (with no change it is at the end of the list),
  above the tab bar on a phone (the "Add to Home Screen" banner steps aside while there are changes, it sat in the same place); on a computer the days' names stay at the top. A table wider than its card scrolls sideways as before,
  and its header stays in the card.
- Test: `tests/attendance_grid_browser.js`.

## 3.31.196
### Occasions: Christmas (owner, 2026-12-19; mockup `docs/mockups/occasions/christmas-moment`, `dash-christmas`)
- A new card in Features → Occasions, before the New Year: "Christmas" (عيد الميلاد المجيد). One card for Dec 25 and Jan 7 (Coptic
  Christmas): the administrator switches it on and off, with the optional last day, like the other occasions. Nothing starts by itself.
- Its colours: red, green and gold on a deep pine; its motifs: a snowflake, a tree and a bauble.
- The Dashboard card says "Merry Christmas" (عيد ميلاد مجيد), from the team. The words can be changed in the occasion's texts.
- Its moment (once a day for each employee, about 6 seconds; owner asked for all four improvements):
  - a night sky with twinkling stars and snow in three layers (small and slow far away, bigger and softly blurred close up), drifting
    side to side; snow settles on the ground under the tree;
  - the tree builds itself: the trunk, then three tiers dropping in from the bottom up, then the garland draws itself;
  - its lights come on one by one; a shooting star flies in, lands on top and gives off slow rotating rays;
  - three wrapped gifts pop up under the tree, the ending burst is snowflakes, then "MERRY CHRISTMAS".
  It never takes a tap; with reduced motion it is the final picture, still (no shooting-star trail). The snow stays white in dark mode.
- The art comes from the mockup through `docs/mockups/_kit/export_occasions.py` (then `tests/tools/tokenize_colors.py` for dark mode).

## 3.31.195
### Attendance Insights in the app: the "Pulse" look (owner, 2026-12-16; design `docs/tasks/attendance-insights-pulse.md`, mockup `docs/mockups/attendance-insights/direction-a.html`)
Off by default (Features → App → Attendance Insights: new look). While it is off the page is exactly as before. It covers the
employee app only; the wp-admin page does not change (owner).

**One date bar**
- The day with ‹ ›, its week under it, Today, and the team.
- On a phone it is one row that stays at the top while scrolling.

**The day: a ring**
- The ring counts everyone expected to sign in (owner), by status: On time, Late, Not signed in yet, Absent, and Other.
  Other is someone expected who has no ring status, for example a business trip that needs a sign-in (owner).
- Beside the ring: On leave, and "No sign-out after the shift" (counted only once the person's shift has ended, owner).
- Statuses at 0 go into one "None: …" line.
- A past day shows the final picture. A future day shows only the planned number (owner).

**When people arrived**
- One bar every 30 minutes (owner): on time in green, late in orange, judged by each person's own shift.
- A striped bar for who is still expected.
- Only people in the ring are counted, so the chart and the ring always agree (owner).

**This week**
- Planned people per category and day, as a heat map with a weekly total (owner: planned only).
- Rows at 0 all week are hidden, and the days off are noted.
- On a phone the week is a list of days with coloured bars, with no sideways scroll.

**Every number opens the people behind it** (owner)
- A status, a part of the ring, a bar, or a week cell.
- It opens a side panel on a computer and a sheet from the bottom on a phone.
- The people are listed by Sign In time; the late by minutes late.
- A name opens the employee's profile for viewers who may open profiles (owner).

**Refresh** (owner asked what is best)
- There is no timer.
- Today refreshes with the Refresh button (at most once every 15 seconds) and when the app is opened again after more than 5
  minutes away.
- A refresh reads only today, with the page's own permission and department scope
  (`admin-post.php?action=ews_insights_today`). Past and future days never refresh.

**Built for both themes:** the page uses the dark-mode colour tokens, and right to left works.

**Not in this release (owner):** Export.

**Tests:**
- `tests/unit/PulseTest.php`;
- `tests/e2e_app_insights_pulse.py` (26 checks: off, numbers and lists, past and future days, team, department, refresh nonce,
  permission and day);
- `tests/insights_pulse_browser.js` (25 checks: clicks and focus, refresh rules, phone, right to left, dark);
- the existing Attendance Insights tests pass unchanged.

## 3.31.194
### Dark mode for the employee app (owner, 2026-12-14; design `docs/tasks/dark-mode.md`, mockup `docs/mockups/dark-mode/`)
Off by default (Features → App → Dark mode). While it is off the app looks exactly as before; one exception the owner chose is
listed below.

- **Who sees what.** The app follows the phone's light/dark setting. Each employee can choose Light, Dark or Same as phone in My
  Profile → Appearance; the choice shows at once and is kept on the account. The login follows the phone. Turned off, the
  employees' choices are kept for when it is turned on again.
- **Colours from Appearance, not the code.** wp-admin → Appearance has a Dark mode section: page background, cards, text, grey
  text, lines, main colour, header colours and highlight. Empty means automatic: each ready theme has its own dark colours, and a
  custom brand gets dark colours worked out from its own. The brand colour stays the button colour with white text (owner); as
  text on dark cards it is lightened until it reads. A colour that leaves text hard to read (under 4.5 : 1) is not saved
  (owner), as for the light colours. "Reset dark colours" returns all to automatic. A small dark preview shows the result.
- **How.** Every colour written in the app's stylesheets is now a theme token with the old colour as its fallback
  (`var(--wfo-<role>,<old colour>)`); the tokens are only defined by the dark colours, so the light look cannot change.
  `tests/dark_mode_browser.js --base <old plugin>` proves it: the computed colours of every element on every app view (employee
  and admin, computer and phone, left to right and right to left) are the same as before.
- **Also dark:** windows and messages added outside the app (offline-mode messages, dialogs), the phone's status bar (the dark
  header colour, owner), and the installed app's offline page, which follows the choice saved on the phone.
- **The default purple follows the brand (owner).** About 50 places in the stylesheets wrote the default purple instead of the
  brand colour; they now use the brand colour. Only sites with their own brand colour see a difference, with dark mode on or off.
- **The offline page (owner).** It used to turn dark by itself on a dark phone; now it stays light while dark mode is off, and
  follows the employee's choice while it is on.
- Not included (owner): the kiosk, wp-admin, the presence screen and the mobile API.

## 3.31.193
### Offline mode: a Sign In pressed online that went nowhere (owner, 2026-12-13)
Found by the owner (with a second review) after 3.31.192: the main cause of "I press Sign In and nothing happens" on sites with
offline mode on. Nothing changes on the server or in what is recorded.

- **The cause.** On the installed app, offline mode holds every Sign In / Sign Out press to decide: send it now, or keep it on the
  phone. When the server had answered the page less than 15 seconds before (right after opening the app, or after the half-hourly
  refresh), it decided "send now", but it stopped the press and sent it again from inside that same press. A browser ignores a
  second send of a form while the first is still being handled, so nothing was sent, nothing was kept and nothing was said; and
  because the press was stopped before the 3.31.192 lock ran, no spinner and no 25-second message either. Pressing again after
  15 seconds took the other path and worked, which is why it looked random and why turning offline mode off "fixed" it.
  Introduced in 3.31.183's performance pass (offline mode, 2026-12-10).
- **Now** a press in that case goes on as it is, with the lock, the spinner and the 25-second message of 3.31.192. The other path
  (check the server first, then send or keep) is unchanged: it sends again after the check, which works.
- **The button shows it is working** (owner) while offline mode decides: the same spinner as a press being sent, from the press
  until it is sent, kept on the phone or answered (at most 45 seconds). Each press has its own token: the answer for a kept press
  never ends another press's wait, and an older press that lost its turn stops without sending or keeping anything.
- **A line under the buttons says what is happening** (owner; mockup `docs/mockups/signin-status/`): "Recording your Sign
  In…" (or Sign Out) while it is sent; with offline mode, "Checking the connection…" and "Sending the presses saved on this
  phone first…"; after 8 seconds, in amber, "The connection is slow. Still trying, please don't close the app." At 25 seconds the
  3.31.192 message replaces it and the button works again. Arabic included.
- **Face Sign In and QR Sign In too** (owner): after the face check the camera closes and the button shows it is sending, with
  the line (it was sent by script, which no lock saw); if no answer comes in 25 seconds, the next press checks the face again
  (each face check is used once). QR Sign In shows the spinner and the line inside the QR window.
- **Presses kept on the phone go first** (owner): a press made online while some are still kept waits until they are sent (at
  most 10 seconds), so the server gets the kept Sign In before the Sign Out that follows it (unless sending it takes longer). A
  queue that does not move (the server busy or refusing this phone) stops making presses wait for 5 minutes.
- **Tests:** `tests/signin_stuck_browser.js` presses Sign In on the installed app with offline mode on, right after the page opens:
  not recorded on 3.31.192, recorded now. `tests/offline_mode_browser.js`: back online with a kept Sign In, Sign Out pressed at
  once shows the spinner and reaches the server after the kept Sign In.

## 3.31.192
### Sign In buttons that did nothing until the phone restarted (owner, 2026-12-13)
Many employees on iPhone and Android pressed Sign In and nothing happened; a phone restart fixed it. Nothing changes in what is
recorded, counted or checked on the server: only how long the phone waits before giving the buttons back.

- **The cause.** Pressing locks the form (so a second tap cannot send it twice) until the next page opens. The lock greys out
  buttons marked `type=submit`; the Sign In / Sign Out buttons carry no type, so a press showed nothing at all, and while the
  request waited (a weak or switching network, a busy server, a connection the phone kept open) every later press was ignored
  without a word. On the installed app there is no reload, so only a restart opened the page again.
- **Now** those buttons show the spinner and are greyed out while the press is sent (pageshow still clears them).
- **The press with no answer.** 25 seconds after the press, if the page is still there, the buttons work again and a message says to check the connection and press again ("if it was already recorded,
  the page will say so": the server already refuses a second Sign In or Sign Out). Coming back to the app after 25 seconds checks too
  (timers sleep in the background).
- **The location screen.** A phone whose location service is stuck answers neither "allowed" nor "failed", whatever the timeout
  asked; the screen waited forever. After 20 seconds it now shows the timeout message and Try again (not while the browser's
  own "Allow location?" question is still open). A late answer from an earlier request never locks the buttons again.
- **Offline mode** (when on): the phone's storage can stop answering until the browser restarts; opening it now gives up after
  5 seconds, and the press gets the existing "this phone is not ready" message instead of nothing.

## 3.31.191
### AI on reports: better instructions (owner, 2026-12-12; docs/tasks/ai-prompts.md, mockups docs/mockups/ai-prompts/)
Part of the existing AI switches (owner): a site with the AI off sees no change; one with it on gets all of this.

- **Answers in Egyptian Arabic with Arabic-Indic digits** (English answers stay English); **the first sentence gives the main
  number**; a zero result is one plain sentence ("محدش اتأخر النهارده").
- **Dates and durations are written by the plugin** ("١–١٢ ديسمبر ٢٠٢٦", "ساعتين و١٥ دقيقة") and the AI copies them: it never
  writes a date or converts minutes. The results table shows lateness and early leave in words too ("Time late": "2 h 15 min").
- **Ramadan:** a period with Ramadan working days (with Ramadan times entered) says so in the answer, and the plugin writes a note under the table (shown even
  when the AI's words are withheld). The weekly summary mentions the week's Ramadan days.
- **Franco-Arabic** ("meen et2akhar ennaharda?") is answered in Arabic: the AI decides the language, the letters only when it does not.
- **Examples of Egyptian questions** in the instruction, each a query the plugin accepts.
- **One clarifying question** when a question can be read two ways ("which Thursday?"); never two in a row; never a name.
- **Several people with the same name:** buttons with their names and departments, from the person's own scope only, at most 5
  (more: "write the full name"). The names are never sent to the AI; the choice is checked on the server and is not counted as a
  question.
- **A question the reports cannot answer** gets a close question they can, which fills the question box when tapped.
- **A question with no period** is answered for this month (or the earlier question's period).
- **The weekly summary** starts with the biggest change from the week before (attendance rate ±2 points, or absence/lateness by
  max(2, 20%)), then absence, then lateness; "no notable change" in one sentence when nothing moved.
- **The AI's own text is checked** before it is shown: at most 150 characters, one line, no link or address, no number the plugin
  did not send, in the answer's language, never a person's full name the question did not already have (the same rule for
  everyone, so it never tells who exists outside the person's scope). The Audit Log keeps the question,
  never the clarifying question or the suggestion.
- **An evaluation set** of 50 synthetic questions (Egyptian, standard Arabic, Franco-Arabic, English, typos): `tests/ai_eval/`.
  CI checks that it builds; a real run is the manual "AI evaluation" workflow, with a separate key the owner adds as a repository
  secret (AI_EVAL_GEMINI_KEY / AI_EVAL_GROQ_KEY). A run is PASS or FAIL only against a recorded baseline; the first run records
  it ("save_baseline: yes") and says "partial".

## 3.31.190
### Plugin Check, batch 4: the remaining errors and a readme.txt (owner, 2026-12-12)
**Nothing changes in what the plugin shows, counts or saves.** Plugin Check 2.2.0 on WordPress 7.2: 114 errors and 3,004
warnings on 3.31.189, 2 errors and 1,688 warnings now. The 2 left are the license (Proprietary, in the header and the readme),
kept until the owner decides.

- **`date()` → `gmdate()`** (22 places): WordPress runs PHP in UTC, so the output is the same; the plugin keeps local time as
  if it were UTC, so `wp_date()` would shift it.
- **`@unlink()` → `wp_delete_file()`** (9 places): the same `@unlink()` behind WordPress's `wp_delete_file` filter. The unit
  tests' bootstrap has a stand-in, as `src/` runs there without WordPress.
- **Kiosk and offline-mode scripts**: the kiosk's stylesheets go through `wp_register_style()` + `wp_print_styles()`, and its two
  scripts and the offline-mode script through `wp_print_script_tag()`; the same files, versions, order and `defer`. The tags are
  now WordPress's own markup (an `id` on the stylesheets) and pass through its `style_loader_*` / `wp_script_attributes` filters.
- **Translators comments** on the 21 texts with placeholders that had none (the System messages catalog is rebuilt with them).
- **Streams and Web Push keep their PHP functions**, each line with a `phpcs:ignore` and the reason: CSV downloads written to
  `php://temp` / `php://output`, uploaded CSVs read with `fgetcsv()`, the exports' temporary files, and Web Push, whose cURL
  connection is pinned to the checked address and sends 20 at a time (the WordPress HTTP API offers neither). The uninstaller's
  `rmdir()` of the plugin's own emptied folders, and the System health page's translation of the navigation's default labels
  (in the .po), say why the same way.
- **Templates** say once at the top that their variables are local to `render_template()` / `print_template()` (1,317
  warnings that were not globals). `templates/app/page-fullscreen.php` is left out: WordPress includes it itself.
- **readme.txt** added (requirements, description, installation, changelog). `Tested up to: 7.2`.

## 3.31.189
### Plugin Check, batch 3: escaping when printing, table names through `%i`, nonce checks in helpers (owner, 2026-12-12; Plugin Check report items 5, 6, 7, 9, 11, 14)
**Nothing changes in what the plugin shows, counts or saves** (Golden compares every page and write with 3.31.188; the only
difference in the SQL text is the backticks `%i` puts round table names, which Golden ignores).

- **Requires WordPress 6.2** (was 6.0): `%i`, the placeholder for table and column names, came in 6.2. WordPress refuses to
  activate or update the plugin on an older version.
- **Escaping when printing** (600 places): templates print themselves instead of echoing a whole rendered string, and values
  are escaped where they are echoed (`esc_html`, `esc_attr`, `esc_url`). The few prints of HTML the plugin built and escaped
  itself carry a `phpcs:ignore` naming where. Nothing is run through `wp_kses` on each print.
- **SQL:** about 280 statements pass the table name through `%i` instead of putting it in the text. The rest (schema upkeep,
  `IN` lists with one placeholder per value, fixed fragments) carry a `phpcs:ignore` with the reason. A CI step fails if any
  `prepare()` gets a different number of values than placeholders.
- **Nonces:** helpers that read the request after the caller checked the nonce say so; read-only screens say why no nonce is
  needed. The lines in report item 4 were handled in 3.31.188.
- **Exceptions:** the ten thrown messages are caught by the plugin or are programmer errors, never shown as HTML; each carries a
  `phpcs:ignore` saying so.
## 3.31.188
### Plugin Check, batch 1: input and the Time page's notes (owner, 2026-12-12)
No change to what anyone sees or saves, apart from the first point.

- **The Time page's notes** ("Sign In recorded", "You are outside your work location", break notes) are now signed in the link
  that shows them (`ews_note_sig`). A link someone makes up with their own text shows nothing; the plugin's own redirects show the
  same notes as before. The template no longer reads the address itself.
- **Request values are unslashed and sanitized where they are read** (`wp_unslash` + `sanitize_key` / `sanitize_text_field` /
  `absint` / `map_deep`), across the admin and app handlers. Values that go on to the plugin's own validators, passwords, uploads
  and JSON keep their exact text and say why on the line.
  The no-JavaScript Attendance grid now unslashes its notes, so an apostrophe is saved as `'` rather than `\'`.
- Swap requests: the `LIKE 'WAITING%'` query is prepared with `esc_like()`; the SQL sent is the same.
- `ews_feature_tasks` is added with autoload off; `src/Platform/Services.php` exits when loaded directly; System Health's hourly slot uses
  `wp_rand()` (its sampling roll keeps `mt_rand()`: it runs before WordPress defines `wp_rand()`).
- Plugin Check: the batch-1 findings go from 189 to 0 (InputNotSanitized 109, MissingUnslash 55, InputNotValidated 5, LIKE 1,
  add_option 1, strip_tags 10, parse_url 5, mt_rand 2, direct file access 1). The pure `src/` classes keep `strip_tags()` and
  `parse_url()`, since they run without WordPress in the unit tests, and say so on the line.

## 3.31.187
### Plugin Check, batch 2: dates, PDF text without mbstring, a diagnostic log (owner, 2026-12-12; Plugin Check report items 12, 13, 20)
**Nothing changes in what the plugin shows, counts or saves** (Golden compares every page and write with 3.31.186).

- **`date()` → `gmdate()`** (154 calls in 47 files). WordPress always runs PHP in UTC (it sets it before any plugin loads), so the
  two give exactly the same result. The plugin's times are the site's local time stored the same way
  everywhere (`current_time('timestamp')`, local dates), so `wp_date()` and `time()` were not used: they would move times by the
  site's offset (2 or 3 hours in Egypt). Daylight saving and Ramadan hours behave as before.
- **PDF text without mbstring:** `mb_ord`, `mb_chr` and `mb_convert_encoding` in the PDF code have a fallback written in PHP
  (`src/Pdf/Utf8.php`), used only when mbstring is missing; unit tests check it gives exactly what mbstring gives.
- **System health:** its one diagnostic `error_log` line is written only when `WP_DEBUG` is on.

## 3.31.186
### Ramadan working hours (owner, 2026-12-12; docs/tasks/ramadan-hours.md, mockups docs/mockups/ramadan-hours/)
**Off by default.** While it is off nothing changes: no query, no column, no chip, and every day counts as before.

- **Feature Configuration → Schedules → Ramadan working hours:** the switch, the year's days and who is excepted.
  - **The days** are calculated (the card does not say how; owner, 2026-12-12). The first and
    the last day can each move by a day either side of the calculation, for the sighting; Ramadan is 29 or 30 days.
  - **Every change counts from today** (the switch from tomorrow, or from the first day when Ramadan is ahead): a past day, and a
    closed payroll month, never change. A day that has begun cannot move.
  - **Everyone has Ramadan hours except the people named**, with "Also except a department's people" to add a department at once.
    People stay excepted next year until removed.
  - Next year's days are kept as calculated once that year comes; seven days before, Settings managers get a notification to review
    them.
- **Schedule Configuration:** while it is on, Shifts gets "Ramadan start" / "Ramadan end" for each shift, and Working Hours the same
  for the company hours (employees without a Default Shift). Empty = the normal times. Times crossing midnight are allowed. A pair
  half filled saves nothing.
- **On a Ramadan day** the shift's Ramadan times are the day's times everywhere (Sign In window, lateness, early leave, overtime
  after them, reports, the app and the API: the shift gets `ramadan: true`). Grace and the Sign In cutoff count from the Ramadan
  start; breaks are as configured. **The pay minute value stays the normal shift's** (owner), so overtime is the normal minute value ×
  the overtime rate. The night between the last normal day and the first Ramadan day (and back) is resolved across the two days.
- **Employees are told** the day before, with their own times (in the app, and on WhatsApp when it is on), and the day before normal
  hours come back; only the people it applies to. A change for tomorrow made after that (a sighting a day apart, the switch during
  Ramadan) is told at once, and a notice already sent is corrected for the same people; nobody is told the same twice. The offline
  screen's week shows each day's own times. "Ramadan hours" shows beside the day's times on the Sign In page, in My profile and
  on the Employee Profile.
- **Auto Attendance:** its rules keep their fixed times (owner); a note on the page says so while Ramadan hours are on.
- Audit Log: one row for each change of the card, and one for each change of Ramadan times.

## 3.31.185
### Feature Configuration: the new layout — tabs, search, a Save per section (owner, 2026-12-11; docs/tasks/features-page-ui.md, mockups docs/mockups/features-tabs/)
**Off by default.** While it is off the page is the same as before, with one line added at its top: "A new layout of this page is
ready… [Switch to it]". The new layout has "Back to the classic layout"; the switch is for the whole site and is written to the Audit Log.

- **Tabs:** Attendance, Requests & approvals, Schedules, The app, People & messages, Reports & AI, each showing how many of its
  features are on. A link to a card (for example #ews-advances) opens its tab.
- **Search:** finds a feature in Arabic or English, across all tabs. A result opens its tab at the card.
- **A summary on top:** "N / 33 features on", plus chips for what needs attention: WhatsApp not connected, offline mode stopped, AI
  without a working key, an occasion that ended, and the other warnings the page already shows.
- **A Save on each card:** it saves that section only, without reloading the page. The summary and the other cards follow:
  - turning off Corrections also shows offline mode off;
  - a card with changes not saved is marked, and its tab too;
  - leaving the page with such changes asks first.
- **A wrong value** is marked in red on its field, and nothing in that card is saved (owner). An off feature with a wrong field is
  refused in its own card only.
- **What goes off with a section is confirmed inside the page** (no browser box): offline mode with Corrections or the Offline Screen,
  and waiting change requests to HR with My approvals or the week lock. The question is asked only once the values are right.
- **Someone else saved the same section since the page was opened:** the save is refused, nothing is overwritten (owner), and
  "Load the saved values" shows theirs.
- **A Settings manager who is not a site administrator** sees the site administrator's cards as view-only.
- **"Delete all data when the plugin is deleted"** (owner, 2026-12-11), on both layouts:
  - only a site administrator can change it (a Settings manager sees whether it is on; their save leaves it as it is);
  - a red warning says what it deletes;
  - switching it on is confirmed: on the classic page with a second box "I understand…", on the new one in the page's dialog.
    Without it nothing is saved;
  - every change has its own Audit Log row.
  On the new layout it has its own card; on the classic page it stays inside Privacy.
- **Without JavaScript** every card is shown and its Save comes back to it.
- **Arabic:** the new page's words and every save message are translated (about 15 older cards are still in English: a later release).
- **Fixed (owner, 2026-12-11), on both layouts:** a card's link to a page that is not there for this person is left out. Daily
  Workers' "Settings" answered "not found" while it was off; so did Attendance Corrections' and HR letters' links.
- **Tests:** tests/e2e_features_tabs.py (it follows every link on the page), tests/features_tabs_browser.js, and Golden's Feature Configuration save trace
  (tests/golden/actions_features.php).

## 3.31.184
### Feature Configuration: each section can be saved on its own (owner, 2026-12-10/11; docs/tasks/features-page.md, docs/tasks/features-safety.md)
First of two releases. **Nothing on the page changes yet**: it still saves everything at once, exactly as before. This release
prepares the server for the new page (3.31.185: tabs, search, a Save per section, a summary).

- **A register of the page's 36 sections** (`src/Settings/FeatureSections.php`): for each, its fields, who may save it, and the
  settings it writes. A test checks that every field on the page and every setting the save writes belongs to exactly one section.
- **Saving one section** (a post that names it) reads only that section's fields and checks and saves only that section. Before,
  ten groups of settings (tasks, overtime, face, breaks, early leave, presence, recognition, splash, confirmations, privacy) had no
  guard and were reset by any save that did not carry them.
- **Refused without writing anything:**
  - a section post missing some of its fields (an older page);
  - a section the user may not change (site administrator only: offline mode, WhatsApp, AI, leave attachments, the schedule
    planner; the week-lock permission: week lock and change requests);
  - a wrong value, which is now reported with its section.
  A wrong value in one section no longer stops another section from saving.
- **What depends on a section is confirmed first** (owner):
  - Turning off Attendance Corrections or the Offline Screen while offline mode is on also turns offline mode off, with its
    switch-off, after a confirmation. It is refused for someone who may not change offline mode.
  - Turning off My approvals or the week lock while change requests are on is confirmed too, naming the requests that will be closed.
- **Sign In evidence:** the Refused Sign In Attempts card and Face Verification's photo each save only their own part of the
  setting.
- **Audit Log:** a section save writes one row per setting that changed, before → after (never a key's value). Settings that already
  had their own row keep it.
- The page's full save keeps its single "feature_update" row, as before.

## 3.31.183
### Offline mode for the installed app (owner, 2026-12-10; docs/tasks/offline-mode.md, mockups docs/mockups/offline-mode/)
**Off by default**, with its own switch on Feature Configuration → "Installed App: Offline Mode". It needs the Offline Screen and
Attendance Corrections on. While it is off nothing changes: the service worker is the same byte for byte, the app page loads no new
script, no table is made and the Sign In / Out page works as before.

- **Saved pages:** while online, the app keeps a copy of Dashboard, Sign In / Out, Schedule, My requests, Leave, My Profile and
  Notifications on the phone, for the person signed in only (never My Pay, approvals or wp-admin). Offline they open read-only with
  "Offline · last updated …"; buttons that need the internet are turned off. Another person on the phone, or Log out, removes them.
  My Profile → "This phone" has "Don't keep my pages on this phone" (owner Q7).
- **Sign In / Out offline:** the press is kept on the phone, signed by the phone's own key and encrypted, with the GPS fix and (with
  Face Sign In) the face, matched on the server. It is sent when the internet is back (in the background on Android; when the app
  is opened on iPhone). The employee sees "saved on this phone … not recorded yet", then the outcome.
- **The server decides:** automatic when the time is proven (a time signed by the server plus the phone's own elapsed time on the
  page left open; a press after the app was opened again offline always goes to the manager, owner after the review), the location is sound (Sign In inside when enforced,
  Sign Out as online, owner Q5), the face matches, it arrives within the longest delay (12 h by default), within 2 hours of the
  phone's last connection (Q2), and the employee is under the monthly number (8 by default, counted by work day, Q15).
  Otherwise it goes to the manager as an attendance correction marked "Offline" with the checks, not counted in the employee's
  monthly corrections (Q3), and always decided by a person: with the correction workflow on "No approval" it waits for HR (owner). The online rules refuse it with the same words (a day off, a leave). A Sign Out that arrives before its
  Sign In waits for it; with no Sign In within the delay it is refused (Q6). Each press is answered once, whatever the retries.
- **Reports:** the time report, the CSV and the correction cards show Source "Offline".
- **One phone per employee** (Q4), in the app added to the Home Screen: a new phone replaces the old one, and presses the old one
  kept before still arrive. Log out revokes that phone's key, a new password every phone's; Log out with a press not sent asks
  first ("Stay" / "Log out anyway"). Presses are kept like refused Sign In attempts (their days, or 90).
- While it is on, the 3.31.92 "attempt sent later" note is not used (the press itself is sent instead).
- **Performance** (review before release): the server's time comes inside the app page, so opening a page costs no extra request;
  a Sign In right after the page opened skips the "is the server there?" check; a page left open asks for a new time every 30
  minutes instead of 5; the cleanup runs once a day on an indexed column; the correction cards read their offline presses at once.
- **Turned off after being on** (owner, cards): nothing recorded changes and the tables are kept.
  - Before saving, Features shows what it leaves: the Sign Outs waiting for their Sign In and the phones set up.
  - Waiting Sign Outs become Sign In attempts (evidence for the manager, not attendance), and the employee is told.
  - A press still on a phone that arrives later is checked and kept the same way, as an attempt.
  - Phones remove the pages and face files offline mode kept, after sending the presses they still hold. This is the only change
    to the service worker while off, and only on a site where it was on before.
  - The cleanup of old presses goes on while off.
  - Turning the Offline Screen or Attendance Corrections off turns offline mode off too; it stays off until turned on again.

## 3.31.182
### The offline screen comes back as soon as the internet does (owner, 2026-12-10)
Reported: on some phones, after the internet came back, the installed app kept showing "not responding" for a minute or two, and it
looked as if the server was down. The server was answering; the phone was waiting on a dead connection.

- The offline screen asks the server "are you back?" every 5 seconds. One question sent on a connection that died when the network
  dropped could wait for a minute or two, and no new question was sent while it waited, not even when the phone said it was back online.
- Now each question has a time limit (4 s, then 8, then 15 while the server stays slow), and "back online" from the phone (or Try
  again) starts a new one at once. A working but busy server still brings the page back.
- The question is answered as soon as the plugin loads, before the rest of WordPress (it waited for every daily job and the front
  page), and it is sent without the login cookie.
- Once the page is opening, no new question restarts it (a slow page load is never cancelled every 5 seconds).
- An app page opened online also keeps the offline page on the phone, when an update could not fetch it.
- Only the offline screen changes (it is on only where Features → Installed App turns it on). A Sign In sent while the
  network is weak still has no time limit, as before: the server may already have recorded it.

## 3.31.181
### WhatsApp: hidden numbers link by the code alone (owner, 2026-12-09; docs/tasks/whatsapp-lid.md, mockups docs/mockups/whatsapp/lid-*)
**Off by default**, with its own switch under WhatsApp on Feature Configuration. While it is off nothing changes: a message from a
WhatsApp that hides its number ("…@lid") is ignored as before, and no column is added.

- **Why:** some WhatsApp accounts send messages with a hidden id instead of the phone number, so "START code" from them could never
  match the number typed on My Profile (open question N11 of W1).
- **On:** "START code" from a hidden id links the person whose code it is, by the code alone (owner O3: no extra step).
  - The code must belong to exactly one person waiting, and still be valid. New codes are unique while this is on.
  - Wrong codes: 5 an hour per hidden id, and 20 an hour from all hidden ids together; then linking by code pauses for the hour.
    Linking from a number goes on.
  - One person per WhatsApp: a hidden id already linked to someone else is refused (owner O10).
- **After linking:** messages still go to the number the person typed. Their replies, STOP, HELP and W2 leave approvals are read from
  the hidden id. A decision is accepted only from the hidden id; STOP also from the typed number (owner O2).
  - My Profile says the WhatsApp was linked by the code and the number was not checked; the Features list marks them "by code".
  - The confirmation goes to the typed number; the Audit Log says "by the code alone".
- **Switched off later (owner O1):** they keep their notifications; their replies are no longer read, so their open prompts close
  and approving from WhatsApp goes off for them. Switching on again restores it.
- **A new number** on My Profile forgets the hidden id; they send START again (owner O4).
- W2: the "how to reply" hint is counted per sender, so a hidden id gets it once an hour like a number.
- Not in this release: checking how the real gateway reports our sends to a hidden-id chat (owner O8, after release with the probe).

## 3.31.180
### Performance: a lighter Sign In and a lighter Smart Nudges run (owner, 2026-12-08; measured by the load test, docs/tasks/load-test.md)
Nothing changes in what anyone sees or receives; the same reads return the same rows, with fewer and faster queries.

- **Sign In:** the last device location (read on every Sign In and Sign Out) skipped to the person's own rows. With a year of
  history for 500 people, MySQL walked the whole attendance table by time to find one person: 302 ms of a 331 ms Sign In.
  The query now tells MySQL not to use the time index (`IGNORE INDEX (event_at)`), and two rows in the same second keep the
  newest; no table change (every install has that index: it is in every create and upgrade path).
- **Smart Nudges:** the run read each person's phones, user row and "already sent" list one by one (about 2,000 queries for
  500 people). Now:
  - everyone's phones in one query, and everyone's user rows with their settings in one more;
  - the "already sent" list is written only when it changed (it added an empty list for each person who had nothing sent).

## 3.31.179
### WhatsApp W2: approving leave requests by swipe-reply (owner, 2026-12-06; docs/tasks/whatsapp-w2.md, mockups docs/mockups/whatsapp/w2-*)
**Off by default**, with its own switch under WhatsApp notifications. Each manager also turns it on for themselves on My Profile.
While it is off nothing changes: no table, no prompt, and "1" or "2" sent on WhatsApp is any other message, as in 3.31.178.

- **Who gets a prompt:** the approver named on a leave level, or the substitute deciding "for" a manager. Never an administrators'
  level, never the manager while away, and never their own request.
- **Which requests:** leave of up to 3 days (a setting), at most 20 decisions a day per manager (a setting). Requests already
  waiting when a manager turns it on stay in the app. Leave cancellations stay in the app (their own release later).
- **The message:** the employee, the leave type, the days and dates, and the level. It adds a short line when a file is attached,
  the office minimum would not be met, or others in the department are away ("open the app to see"). It never includes the reason.
  It waits for quiet hours, is valid 24 hours (a setting), and is not counted in the daily message limits.
- **One message, not two:** the prompt replaces the short "a request is waiting for you" line about the same request. It is never
  sent again.
- **The answer:** the manager swipes the message and sends 1 to approve, or 2 and the reason to reject. Tested on the owner's site:
  the gateway gives the message a reply answers. A "1" sent without a swipe never decides anything; it gets a short how-to.
  - The decision is made as the manager, through the same function as My approvals, with the level the message was for. Every
    check applies: the level, the requester rule, the balance.
  - The first decision wins, in the app or on WhatsApp.
  - A reply sent before the message expired counts even when it is read late.
- **Safety:**
  - Each decision gives the manager an in-app notice. The Audit Log shows "· from WhatsApp" on the leave's own rows and adds a
    `whatsapp_decision` row.
  - A number change, STOP, turning WhatsApp off, or an administrator turning a person off closes their open messages.
- **WhatsApp log:** approval messages show what the manager replied.
- **Feature Configuration:** the approvals block shows the limits, the risk, and how many managers turned it on. The WhatsApp card
  warns when replies were not read for 10 minutes, which means a server cron is needed.
- **Before W2 was built:** a "Check swipe-reply" link on the WhatsApp card (administrators, one hour, no text kept).

## 3.31.178
### WhatsApp notifications, W1 (owner, 2026-12-05; docs/tasks/whatsapp.md §12–13, mockups docs/mockups/whatsapp/)
Notifications can also go to WhatsApp, from the company's number through Unlimited Messaging (Free plan; replies are read every
minute, no webhook). **Off by default.** While off, nothing changes: no table, no request to the gateway, no card on My Profile and
no column in Notification Settings. The switch is read from the options WordPress already loads, so it costs no query. The only
change while off is the new card on Feature Configuration.

Approving requests by reply is not part of this release. It comes next, one release per approval type: leave, corrections, swaps.

- **Feature Configuration → WhatsApp notifications** (site administrators):
  - the Unlimited Messaging API key, stored sealed and never shown again;
  - "Test connection", which finds the linked WhatsApp number;
  - the number's state, when replies were last read, and how many messages went today;
  - a note about adding a server cron so replies are read within a minute;
  - sending limits against bans: 8 a person a day and 4 an hour; 200 a site a day and 4 a minute; 50 a day for the first 14 days;
    a random 4–12 seconds between messages;
  - quiet hours from 22:00 to 07:00;
  - the link in the message, on by default;
  - how long notifications wait while the number is disconnected: 12 hours, then one summary per person;
  - the linked people. Their full numbers are shown only on request, and each showing is written to the Audit Log.
- **Notification Settings:** a WhatsApp column, shown only while it is on. On by default: leave, correction, swap, schedule and
  approval needed.
- **My Profile → WhatsApp notifications:**
  1. The employee types their number and agrees.
  2. They send "START code" from that number; a button opens WhatsApp with the message ready.
  3. They choose which kinds come on WhatsApp, can send themselves a test, and can turn it off. Their number is then forgotten.

  Numbers are confirmed again every 180 days. One person per number.
- **Messages:**
  - A neutral line, the person's first name, and the link (with `ews_nid`). Never a notification's own text, except a schedule
    change, which is sent as it is (owner, after testing).
  - Several waiting notifications go as one summary.
  - Sending STOP turns WhatsApp off for that person.
  - Messages from unknown numbers, groups and hidden numbers get no answer. Only a count is kept.
- **Reliability:**
  - Every received message is handled once.
  - A failed send is tried again.
  - A send whose answer was lost is looked up among the sent messages, so it is never sent twice.
  - A refused key or account stops all sending for a few minutes.
  - Three undeliverable messages pause a person and tell them in the app.
  - When the number disconnects, administrators are told in the app.
- **WhatsApp log** (owner, after testing; docs/tasks/whatsapp-log.md, mockups docs/mockups/whatsapp/log*.html):
  - **The page:** its own admin page for settings managers, only while WhatsApp is on, and loaded only when opened.
    - Cards for today and the last 7 days: sent, delivered or read, waiting, failed and not sent, each with its reasons.
    - Filters by outcome, employee, kind and period.
    - The list pages by id, with no full count.
  - **"Why didn't Mona get it?":**
    - whether she would get each kind now;
    - her notifications of the last 7 days, with their title (never their text) and what happened on WhatsApp;
    - her number masked, shown in full to site administrators on request and audited.
  - **CSV:** numbers for site administrators only; every export is audited.
  - **Alert:** when 5 messages fail in a day (a setting; 0 turns it off), one in-app notification to site administrators. Never on
    WhatsApp.
  - **Performance:**
    - notify() writes nothing more;
    - a notification that is not sent (not linked, kind off, the person's choice, re-confirm, paused, stopped) is counted in one
      statement per request, by day, reason and kind, never as a row;
    - the reason a message waits or fails is stored in the update that already happens;
    - every list and summary has its index.
  - **Delivered and read** are now followed for 24 hours.
  - **Kept 30 days**, and the cleanup also runs while WhatsApp is off.
  - **Upgrade:** a site on an earlier 3.31.178 test build gets the new column and table from the minute job, once.
- **Kept:** a log of who was sent what kind of message and when, for 30 days. The text itself is cleared a day after sending.
  Received messages' text is never stored.

## 3.31.177
### Approval decisions in their own functions (no behaviour change; docs/tasks/whatsapp.md, W0)
Groundwork for answering requests from WhatsApp: the decision on a leave request, a leave cancellation, a swap (the approver's
decision and the colleague's answer) now runs in its own function that returns a result, and the page handlers only read the form
and turn the result into the same redirect or message as before. Nothing changes for anyone: same checks in the same order, same
notifications, Audit Log entries and messages.
- `leave_decide()`, `leave_cancel_decide()`, `swap_approver_decide()`, `swap_peer_answer()`; corrections already had `cx_decide()`. Each checks the decision itself, so a caller outside the form cannot pass
  anything else.

## 3.31.176
### AI on reports: Groq as a second provider, and better reading of questions (owner's build 3.31.175.3; docs/tasks/ai-groq.md)
- **Groq** (Feature Configuration → AI on reports → "Report questions provider"). Gemini stays the default. Choosing Groq needs a
  Groq API key (`gsk_…`), stored sealed and never shown again; it goes in the Authorization header only. The questions then go to
  Groq's `openai/gpt-oss-120b` with the same two steps: pick one of the plugin's queries, then explain the plugin's numbers, checked
  number by number as before. The weekly summary and the schedule planner stay on Gemini. Groq's own messages for a refused key,
  its limit, a busy service or an unreadable answer; the Audit Log keeps Groq's reason. Each provider has its own conversation.
- **Better reading of questions, for both providers (owner: fixes to part 1, for everyone):**
  - a month named in the question ("in October") sets the period;
  - plain Arabic questions are answered as lists of people: who was absent, who was never absent, who came on time (on every
    attended day, or every working day), who forgot to sign out, who was late (with "more than / at least / exactly N times");
  - "the first 5", "top 10" shows that many; any other list is shown whole, up to 200 rows. The explanation still gets 20 rows,
    with how many are shown;
  - the instructions to the AI say what present, absent and late count (employee-days) and how to rank.
- An earlier answer is shown again only while the person's scope and the switches are those it was computed with.
- The final-week changes are read in full (500 rows at a time); the overdue requests are read in full for the asker's scope.

## 3.31.175
### AI on reports, part 2: requests and the attendance schedule (owner, 2026-12-01; docs/tasks/ai-reports-2.md, mockups docs/mockups/ai-reports-2/)
The questions in the Report Center can now be about requests and the attendance schedule. As before, the plugin computes the numbers
from its own data, Gemini only explains them, and the plugin's own table is always shown. Two sub-switches inside the "AI on reports"
card, **Requests** and **Schedule**, both off by default: with them off nothing changes (the questions, what is sent to Google and
the box are as in 3.31.172), apart from the two new checkboxes and lines on Feature Configuration. Managers ask too (through "Ask AI
about reports"), about their own department only.
- **Requests** (time and attendance only: leave, leave cancellation as its own kind, early leave, overtime, attendance correction,
  shift swap, schedule change; a kind whose feature is off is not offered):
  - counts and status over a period, compared with an earlier one or grouped by kind, department or team (the Requests Hub's own
    counts);
  - who has requests, with a threshold ("more than 3 overtime requests this month");
  - which requests are overdue now and with whom, longest waiting first. Overdue is what My approvals counts. A substitute shows as
    "A for B"; a level with nobody, as Administrators. A request with no approval path (every early leave, the older ones) is never
    overdue: it is counted as "waiting with no deadline" (owner).
- **Schedule** (the past, this week and next week; anything later is refused):
  - who is in the office, at home, on leave, off or not set on a day ("on Sunday" is the next Sunday, or the week named), with the
    office share, then the names;
  - planned days per person over a period ("fewer than 3 office days next week"); days not planned yet count as "Not set";
  - the plan against attendance: planned office days attended or absent, and days someone came when not planned: on an off,
    not-set or leave day, a non-working day, or a home day signed in at a branch (owner). The place is read in the plugin only;
  - while the week lock is on, every change made to a week after it became final, by an approved request or by an edit,
    administrators included (owner), with from → to, who and when.
- **Recorded from now on, only while the Schedule sub-switch is on:** a final day's branch change on the Attendance grid, and the
  from → to of the days an approved leave writes into a final week.
- **Never sent to Google**: request reasons and notes, amounts and overtime hours, leave types, sign-in places and times, ids.
- **On a phone** a list answer shows one card per row.
- **Fix:** "Clear the conversation" showed dark text on purple; it is white again.

## 3.31.174
### Leave attachments (owner, 2026-11-30; docs/tasks/leave-attachments.md, mockups docs/mockups/leave-attachments/)
A photo or PDF with a leave request (a medical report for sick leave), seen by the approvers before they decide. Off by default:
with it off nothing changes, apart from the new "Leave attachments" card on Feature Configuration.
- **Per leave type** (the Leaves page, while on): no files, optional, or required. No type takes files until the administrator
  chooses.
- **Asking for leave** (New request and the Leave page). Two buttons: "Take a photo" opens the camera; "Choose a file" opens the
  gallery, Files or Drive.
  - A photo or a PDF, up to 3 files, 10 MB each.
  - A photo is made smaller on the phone before sending.
  - A required type cannot be sent without a file.
- **My requests**. While the request waits, the employee adds or removes files. After a level has approved, they can add but not
  remove. Once it is decided the files are locked. The last file of a required type cannot be removed.
- **The approver** sees the files on My approvals (and the Leave page) above Approve and Reject. Nothing is loaded with the page
  (owner): a photo is a "Show" button that opens it over the page; a PDF opens in the browser. If a type was made required after the request was sent, the card says "No file attached" and it can still be
  decided. The Requests Hub has links to the files; its report and export show a count only.
- **Who may open a file**:
  - the employee;
  - everyone on the request's approval path (any level, whoever decided, the substitutes);
  - site administrators;
  - the new permission "See leave attachments" (HR; given to EWS Administrator).

  A leave decided without approval levels: administrators and that permission only. Opening a file is in the Audit Log, once a day
  per person and file.
- **Kept safe**:
  - Private files with random names, served only after the check, never cached.
  - The kind is read from the file's own bytes; SVG, WebP and anything else is refused.
  - A photo is saved again without its EXIF (the place it was taken) and opens in a sandbox.
  - It cannot be turned on while the server lets private files be opened by a direct link (the existing warning).
- **Deleted after 12 months** (3, 6, 12, 24 or 36) from the leave's last day, by the daily privacy cleanup, also when the feature
  is later switched off. Files of requests still waiting are never deleted. The request stays, with a note that its files were
  deleted.
- **HR's tab** (owner, after testing): Leaves → "Leave attachments" lists every leave that has files, waiting and decided, with links
  to them; files deleted by the cleanup show as deleted. Filters: employee and month. Only "See leave attachments" and site
  administrators see it, and only while the feature is on; HR who may not open the Leaves page has it as a menu tab of its own.
- The Nginx rule in the private files warning now also covers HR letters and leave attachments.
- **Lists look like lists** (owner, testing): the lists of the New request sheets (Leave Type, the substitute, …) show a chevron;
  phones drew no arrow on them, so they looked like text boxes.
- **The page behind stays still** (owner, testing): while a sheet (New request, a form) or the More menu is open, the page behind it no
  longer scrolls, and a scroll that reaches the end of the sheet stops there.
- **Swipe down to close** (owner, testing): on a phone, the More menu and the form sheets close when pulled down from their top
  edge (the handle); a scroll anywhere else in the sheet still scrolls it. A short pull goes back.
- **A new build always reaches the phone** (owner, testing): the plugin's files are addressed (and the installed app's offline cache
  named) with the version and the build's date, so a build that keeps the version number (a test zip, a hotfix) replaces the old
  scripts in browsers and in the installed app. Swipe-down did not work on the phone because the app still used the old script.
- **Skeleton loading in its place** (owner, testing): on a phone the page's real shape was drawn 14px to the side (it was measured
  from the content's outer edge and drawn inside its padding). Both now use the inner box; the shapes noted before are dropped and
  noted again (`wfo_skel_v2:`).
- Tests: tests/e2e_leave_files.py and tests/unit/LeaveFilesTest.php.

## 3.31.173
### The splash screen and skeleton loading on phones (owner, 2026-11-30)
- **The splash screen shows once each time the app is opened**, not on every page. The owner had turned it off because it
  loaded with each page. The first page notes it in sessionStorage, and the next pages of the same app window hide it before
  it paints. Nothing changes while the splash is off.
- **Skeleton loading** (only with its switch on):
  - **The real shape of the page.** Each view keeps the sizes and places of its cards and lines (never text) in the
    device's localStorage, one note per view and screen width. The next tap on that view draws that shape instead of the
    fixed outline. A view never opened on this device gets the fixed outline as before.
  - **iPhone and iPad.** Safari stops drawing once the next page is asked for, so the outline never showed there. It is
    now drawn first, and the next page opens once the screen has shown it. Other devices keep the 150 ms wait (no flash on
    a fast page).

## 3.31.172
### AI on reports (owner, 2026-11-29; docs/tasks/ai-reports.md)
Two features, each off by default and behind its own permission. With both off nothing changes, apart from the new "Google Gemini"
card and "AI on reports" section on Feature Configuration.
- **Ask about the reports** (Report Center). A person with "Ask AI about reports" (administrators and managers by default) asks
  in their own words about attendance and leave. The flow:
  - Gemini picks one of the plugin's queries;
  - the plugin computes the numbers from its own reports over the person's Reports scope (a manager: their own department);
  - Gemini explains them in a short paragraph.

  Details:
  - The plugin's own table is always shown under the words, with "Open in Reports".
  - If the paragraph has a number that was not sent, it is withheld and only the table is shown.
  - The last 5 questions are kept, with "Clear the conversation", and a question goes without reloading the page.
  - Limits: 20 questions a person a day and 200 for the site, both changeable.
- **Last week in brief** (Dashboard). An hourly tick, scheduled only while it is on, writes the summaries on the first working day
  at the chosen hour (07:00 by default), about the week before:
  - the company's;
  - one for each department of 3 people or more.

  Totals only are sent: no names. With "See the AI weekly summary" (administrators by default), an administrator sees the company's
  and a manager their own department's. Administrators can "Write again" once a day.
- **What is sent to Google** is listed on Feature Configuration:
  - the question and the last 5 of the conversation;
  - department and team names;
  - the names and numbers of the employees in an answer.

  Never sent: emails, phones, national IDs, logins, pay, leave reasons, or Sign In times and places.
- **One "Google Gemini" card** holds the key for the schedule planner and the reports. The saved key keeps working. The planner's
  Gemini code now goes through a shared client (src/Ai/Gemini.php, includes/trait-ai.php), with the same behaviour.
- **Roles & Permissions** shows the two new permissions while either feature is on.

## 3.31.171
### Schedule planner: Gemini without reloading the page (owner, 2026-11-29)
Only with the Gemini assistant on (off by default); nothing else changes.
- A question to Gemini and "Undo these changes" no longer reload the Attendance page: a waiting line shows while Gemini thinks,
  then its answer appears under the draft, the days it changed are updated on the grid (and in the office minimum's numbers), and
  a refusal leaves the question in the box. Apply, Plan again, Discard and Refresh still reload the page (owner's choice).
- The grid can be changed while Gemini thinks: its answer goes in except on the days changed meanwhile, which stay as set (the
  message says how many).
- The conversation shows the last 5 questions and answers, each with its own Undo, and **Clear the conversation** removes them
  (the days Gemini changed stay in the draft; the Audit Log records it).
- Without JavaScript the forms work as before.

### Schedule planner: "Plan again" gives a real alternative (owner, 2026-11-29)
Only with the planner on (off by default). The first plan is the same as before.
- "Plan again" used to change only ties, so with past weeks behind it the draft came back almost (or exactly) the same. It now
  gives another arrangement: the office minimums, each person's office days, leave and the days a person prefers stay as they
  are; fair rotation counts less on a re-plan. If the result is still the draft already shown, other tries are made (up to 5).

## 3.31.170
### Schedule planner (docs/tasks/schedule-planner.md, mockups docs/mockups/schedule-planner/)
Owner's request (2026-11-28): "an AI that makes the schedule, but free". A new switch (wp-admin → Features → **Schedule planner**),
**off by default**: off, nothing shows, nothing is read and every planner action refuses.
- **Plan the week** (Attendance page, WordPress administrators only): a planner built into the plugin (it runs on the site, free,
  no data leaves it) fills only the **empty** days of a week with Office or WFH. In this order: the office minimum (the company's,
  each department's with its own settings, the managers'), each person's office days (a company default, 3; an administrator can
  give someone their own number on their profile; leave, trips, holidays and a pending leave request reduce it in proportion),
  the days each employee prefers (My Profile in the app), then a fair rotation over the last 8 weeks. To reach a minimum a person
  gets at most one day over their number; what it still cannot meet is listed under the draft.
- **A draft first:** the proposed days show with a dashed outline on the grid and in the minimum's numbers; nothing is saved.
  Any proposed day can be changed on the grid (any schedule type). **Apply the draft** saves it all or nothing: a day someone set
  meanwhile refuses everything (Refresh the draft drops it). Then the Audit Log has one row per day in the grid's format and a
  summary, and each employee gets **one** message with their week. Plan again, Discard. Past days, today, leave, holidays, pending
  leave requests and final weeks (Week lock) are never planned.
- **Gemini assistant (optional, its own switch, off):** with the company's own Gemini API key (Google AI Studio, stored
  encrypted, never shown again), a box under the draft takes a change in plain words ("Put Emp3 in the office on Monday"). Only the
  planned week is sent (names, departments, who is a manager, the draft's days with leave sent only as "fixed", the rules, the
  sentence): never past weeks, attendance, contact details or pay. When Google no longer offers the model in use to the key,
  the planner asks Google which models the key may use, keeps the best "flash" one and asks again (Google's own reason is kept in
  the Audit Log). Keys in Google's newer format ("AQ.…") are accepted. Gemini may also answer a question with a short written
  answer (plain text, 600 characters at most, shown as text, "it can be wrong"); an answer never changes the draft. It waits 45 s,
  asks newer models for light thinking, and when Google is busy or slow tries once more, then another model the key may use.
  It prefers a "flash-lite" model (the free tier allows about 500 requests a day against 20 for "flash"), and when one model
  reaches its free limit it moves to another the key may use, kept for next time. Only day changes that are allowed go in the draft; one that breaks
  a rule goes in with a warning; Undo. The free tier's daily limit, a refused key and an unreachable Google each have a clear message.
- New: the table `ews_planner_people` (made when the planner is first turned on; dropped on uninstall), the options
  `ews_feature_schedule_planner`, `ews_schedule_planner`, `ews_feature_planner_gemini`, `ews_planner_gemini_key`, `ews_planner_drafts`.
- Tests: unit `SchedulePlannerTest`; e2e `tests/e2e_schedule_planner.py` (with a fake Google, nothing leaves the test site).
  Golden: the org gate's next time (3.31.167) is now normalised in the trace (it is seconds apart between the two runs).

## 3.31.169
### Schedule change requests to HR (docs/tasks/schedule-change-request.md, mockups docs/mockups/schedule-change/)
Owner's decisions (2026-10-22, confirmed 2026-11-25 "ابدا"): release 2 of the week lock (built as 3.31.165, released as 3.31.169 after System messages 3.31.166, Performance 3.31.167 and Skeleton loading 3.31.168). A new switch (wp-admin → Features →
Week lock → **Change requests to HR**), **off by default**: off, the final week is read-only exactly as in 3.31.121. It works only
while the week lock and My approvals are on.
- **On the Attendance grid**, a manager without "Edit a locked week" can change days of a final week and send them to HR with a
  reason (at least 10 characters by default), at most 25 days per request, past days up to 14 days back. Days that cannot be asked
  (a leave type unless "Allow leave types" is on, a company holiday, a leave day, an unchanged day, a closed payroll month, a day
  already waiting, someone the manager does not manage) are listed in the pop-up with the reason; the others are sent.
- The days waiting for HR show "Requested" on the grid. HR (Approval Workflows → Schedule Change, one level, HR, set on the first
  request) approves or rejects the whole request on **My approvals** or the **Requests** page; rejecting needs a reason.
- **Approved:** the days still as they were when asked are applied, audited as a change of a final week, and each employee is told
  once. A day changed since is skipped (the request is "partly applied", My requests says which and why), or, with the setting
  "refuse", approving changes nothing until it is back.
- The "days back" limit (14) is checked again when HR decides (owner, 2026-11-26): a day that is further back by then is not
  applied, the card warns HR before, and My requests says why.
- The manager sees each request in **My requests** and can withdraw it while it waits. A waiting request closes by itself after 14
  days (setting) or when its payroll month is closed; switching the feature, the week lock or My approvals off closes the waiting
  requests. The manager is told each time.
- **The final-week banner** ("This week is final…") has a configurable title and text in Arabic and English on the Week lock
  card; `{since}` is the lock time; an empty field keeps the default text. One text covers both the locked banner and the
  request-mode banner.
- Not in this release (R2b): sending final-week CSV import rows to HR, the Requests Hub Reports tab, the draft conversion of the
  read-only grid and the office-minimum line on the send sheet. No change to the mobile app.
- New tables `ews_schedule_change_requests` and `ews_schedule_change_days` (schema 3.31.169); layered slice `schedule.change`
  (`ScheduleChangeService`, `ScheduleChangeRules`, `ScheduleChangeSettings`, `WordPressScheduleChangeStore`, `ScheduleChangePorts`).
- Tests: `tests/unit/ScheduleChangeServiceTest.php`, `tests/e2e_schedule_change_store.php`, `tests/e2e_schedule_change.py`.

## 3.31.168
### Skeleton loading (docs/tasks/skeleton-loading.md, mockup /mnt/project-files/skeleton-loading/), off by default
- **A grey outline of the next screen while it loads.** A new switch (wp-admin → Features → **Skeleton loading**). On: after a tap on the app's menu (side menu, bottom bar, More), the tapped item is active at once and, if the next screen takes longer than 150 ms, its outline shows in place of the old screen: request cards for My requests and the other request lists, the counters and cards for My approvals, a table for Schedule and Attendance, a general outline for the rest. Back returns the page as it was. The Attendance cards show grey rows while their list loads instead of "Loading…". The shimmer stops for people who ask for reduced motion; a screen reader hears "Loading…".
- Off (the default) nothing changes: no attribute, script or style is added. Turning it on or off is in the Audit Log.
- UI only: no database change.
- Tests: unit test for which outline a view gets; a browser test (off, on with a slow page, a fast page, a phone in Arabic, reduced motion).

## 3.31.167
### Performance from the production System health (owner's request, 2026-11-22)
The production System health showed no errors and no failed jobs, only reads repeated in a loop. Nothing changes in what anyone
sees or how anything works; fewer queries:
- **Smart Nudges job** (every five minutes): the Sign In reminder read each employee's shift, today's schedule row, "attendance
  enabled" and today's Sign Ins one by one (about four queries a person, ~100 a run for 25 people). They are now read for everyone
  at once (three queries). A night shift's day other than today is still read as before. The reminders are the same
  (tests/e2e_smart_nudges_reads.py compares them person by person).
- **My approvals, My requests, Leave** (the "I'll be away" substitutes list): "does this colleague manage anyone?" was asked once
  per colleague (25-29 queries a page); now one read for all of them, with the same rule.
- **Every request of the site**: the hourly check for transfers due read a transient (one query on every page, API call and
  public page); its next time is now an autoloaded option, read with the other options at no cost.
  The first request after the update checks once more (harmless: a move is claimed before it is applied, never twice).
## 3.31.166
### System messages: edit the texts the system shows (docs/tasks/system-messages.md, mockup /mnt/project-files/system-messages/)
Owner's request (2026-11-25): "make the messages of the system editable". A new switch (wp-admin → Features → **System
messages**), **off by default**: off, nothing is added to WordPress, the page is hidden and every text is the shipped one (saved
edits are kept for when it is turned on again).
- **The page** (wp-admin → Settings → **System messages**): every text of the plugin (3,033), in Arabic and in English, with
  filters by kind (notifications, notices, errors, buttons and labels), part of the system, a search and "Edited only". Edit a text,
  see a live preview, "Back to default" for one text, a part of the system or a whole language. Every save and reset is in the Audit Log.
- **Safe edits:** the values of the original (names, dates, numbers) must all stay, each at least once, and none added; the
  formatting tags must stay as they are; a lone % or a backslash is refused; each kind has a length limit; a save over a text someone
  else changed meanwhile is refused.
- **Who:** a new permission **Manage system messages**, given to administrators and the EWS Administrator role, and grantable in Roles.
- Edits apply to new notifications and pages; notifications already sent keep their words. Texts with a number (one day, 2 days)
  cannot be edited yet. A saved text whose original an update changed is listed under **Needs review**.
- **Translated notifications (also while the switch is off):** about 40 notifications that were sent in English to everyone
  (overtime, swaps, leave, early leave, presence, breaks, payroll, face reset, recognition, polls, schedule changes, holiday days
  given back) now go through the translations and are sent in Arabic on an Arabic site; the English words are unchanged, except
  the early leave titles, which now read "Early Leave Approved/Rejected" (before: "Early Leave Approve").
- Tooling: `tools/build_message_catalog.php` builds the list of texts from the code (`languages/workforce-one-catalog.php`);
  `tools/po_compile.py` compiles the .po exactly as WP-CLI does; `tests/check_message_catalog.py` keeps both in step (CI).
- Tests: unit tests for the rules, the catalog, saving and the filter; e2e `tests/e2e_system_messages.py`.

## 3.31.164
### Leave return moved into layers (docs/tasks/leave-return-layers.md): no visible change
Owner's choice (2026-11-24, "ابدا ب 1"): the planned move-only release for the 3.31.161 leave-return code. Nothing changes for anyone:
the same pages, messages, queries in the same order, locks, transactions, audit rows and notifications, with the switch on or off.
- **The Leave module's second layered slice (`leave.return`):** `LeaveReturnService` (the return, the cancellation before it, the
  change rounds, HR's "Back at work", "Put the day back to leave", the withdrawal), `WordPressLeaveReturnStore` (its only SQL),
  `LeaveReturnPorts` (what it reaches in the rest of the plugin) and the `ChangedDaysQuery` read model. The trait functions keep their
  names as thin controllers; nine helpers with no other caller are gone.
- The schedule writes of a return go through the Schedule module (`ScheduleDayService::restoreRow()` / `removeDay()`), not the table.
- The `ews_leave_changes` CREATE moved, byte for byte, to `src/Leave/Data/LeaveReturnSchema.php` (owner, 2026-11-24), so the layer
  baseline only goes down: 303 → 276 references (`trait-leave.php` 52 → 29, `trait-leave-admin.php` 12 → 8).
- Tests: `tests/unit/LeaveReturnServiceTest.php` (fake store and ports), and a golden trace of every path
  (`tests/golden/actions_leave_return.php`), the same on the old and the new code.

## 3.31.163
### Corrections balance in My requests (docs/tasks/corrections-balance.md, mockups docs/mockups/corrections-balance/)
Owner's request (2026-11-24): "in My requests, add the correction balance". A new switch (wp-admin → Features → My approvals
and My requests → **Corrections balance in My requests**), **off by default**: off, My requests is exactly as before.
- On (with Attendance corrections and My approvals on): "Your balance" on top of My requests shows a card **Attendance
  corrections**: how many are left this month of the monthly limit (waiting and approved requests for this month's days count,
  as the limit does). None left: "the next ones go to HR" or "none left this month", following the corrections settings.
- With Leave in My requests on, the card comes after the leave balances in the same strip; off, the strip shows it alone.
- No monthly limit (0): no card. No new query: the count is the one the New request sheet already reads.
- Rules in `src/Attendance/CorrectionBalance.php` (unit tests); e2e `tests/e2e_corrections_balance.py`.

## 3.31.162
### Company holidays are not leave days (docs/tasks/leave-holidays.md, mockup docs/mockups/leave-holidays/)
Owner's report (2026-11-24): a leave over a company holiday took that holiday from the balance (Sun 4 – Thu 8 Oct with 6 Oct a
holiday charged 5 days instead of 4). Payroll was right (the holiday wins over the leave); only the balance was wrong. One new
switch (wp-admin → Features → **Company holidays are not leave days**), **off by default**: off, everything is exactly as before.
- **New leaves** (the employee's request and a leave HR records) are counted without the active company holidays inside them;
  approved, they put no leave day on the holiday, which stays a holiday in the schedule. The leave keeps the holidays it skipped
  (`ews_leave_requests.holidays_skipped`), so its leave days always match what it charges, whatever happens to the calendar or
  the switch before it is approved.
- **The report** (wp-admin → Leaves → **Company holidays**): approved leaves charged to this leave year (or to next year, never a
  past year) with a leave day on a company holiday: asked before the switch, or the holiday was added after the leave was asked. HR gives the days back, one leave or the selected ones: the balance gets them back (and next
  year's carried days follow, as for a late return), the leave counts that many days less, the holiday goes back in the schedule
  as it was before the leave (a day a manager changed is kept), the employee is told, and the Audit Log keeps it
  (`leave_holiday_refund`). A day is never given back twice. Pending leaves show once approved; a leave with a change waiting
  for a decision is shown but not corrected until it is decided. A later cancellation returns only what the leave still charges.
- Database (3.31.162): a new table `ews_leave_holiday_refunds` (one row per day given back) and `ews_leave_requests.holidays_skipped`.
  Nothing changes for existing rows.
- Layers: the feature is the Leave module's first layered slice (`leave.holidays`): controller in the trait, `HolidayRefundService`,
  `WordPressLeaveHolidayStore` (its only SQL), ports for the rest of the plugin. check_layers now also measures the older leave code's
  SQL on the leave tables (layer-baseline.json, recorded once; it only goes down from here).

## 3.31.161
### Leave return: a leave changed more than once, a return HR records, and approved leave days locked (docs/tasks/leave-return.md, mockups docs/mockups/leave-return/)
Owner's report (2026-11-24): an employee cancelled 2 days of a 3-day leave, then could not cancel the last day, and a manager
changing that day in the schedule did not give it back. One new switch (wp-admin → Features → **Leave return**), **off by
default**: off, everything is exactly as before (one change per leave, the schedule open to managers).
- **The employee** (Leave in My requests on): "Change the leave" on any day of an approved leave from today on, the first day
  (all of it) and a single remaining day included; again after an approved change, a refusal or a withdrawal. Each change is
  approved as a cancellation is, and each is a new round of the approval (`ews_approval_requests.entity_round`). A decision
  form from an older round is refused.
- **The balance:** the days that go back are counted from the leave days actually removed, under a lock on the leave, so a day
  never goes back twice. Days in a closed payroll month stay leave (the return starts on the first day of an open month).
  When next year's balance already exists, its carried days follow the carry rule of the type (never more than the days back).
  A day a manager changed before is kept as the manager set it (Audit Log: `leave_restore_kept`).
- **Approved leave days are locked** in the Attendance grid (with or without JavaScript), the single-day edit and the CSV import
  (the preview marks the row; the import reads again), for every manager, even with "Edit a locked week". The refusals are
  counted, shown and in the Audit Log (`schedule_leave_refused`). Pending leave days stay open.
- **HR** (wp-admin → Leaves → **Back at work**): records that an employee was back at work on a day, with a required reason,
  no further approval, never on their own leave; a preview first; a change still waiting is closed; the employee and their
  manager are told; Audit Log `leave_return_recorded` with the reason.
- **Changed leave days** (wp-admin → Leaves): the past days of approved leaves whose schedule is no longer Vacation, with who
  changed them and the day's attendance, and two actions: "Back at work from this day" and "Put the day back to leave".
- Database (3.31.161): a new table `ews_leave_changes` (one row per round), `ews_approval_requests.entity_round` (its unique key
  now includes the round) and a day key on the leave snapshots. Nothing changes for existing rows.

## 3.31.159
### Requests Hub reports (docs/tasks/hub-reports.md, mockups docs/mockups/hub-reports/)
Owner's request (2026-11-22): "every request, even the approved ones, in the Requests Hub under a new tab called Reports".
A new switch (wp-admin → Features → **Requests Hub reports**), **off by default**: off, the Requests Hub is exactly as before.
- **On, the Requests Hub has two tabs:** "Waiting for a decision" (the same table as before, with its count) and **Reports**.
- **Reports** lists every request of every type in every status (waiting, approved, rejected, withdrawn, cancelled):
  leave and the old vacation table, leave cancellations (their own row), overtime, early leave, shift swaps, attendance
  corrections, HR letters and face resets.
  - Filters: the period (the date the request was made; the current month by default), the type, the status, an employee
    (archived ones too, marked; a swap counts for the colleague asked as well) or a department; totals by status.
  - Each row says who decided it and when (the level of a multi-level approval, "X for Y" for a substitute, "Automatically"
    when nobody decided by hand) and a note: the reason of a rejection, withdrawn, shortened, issued, ready to collect,
    "the day passed" for a swap nobody answered in time, "date not recorded" for a cancellation asked without approvals.
  - 20 a page, newest first. **View only**: requests are still decided on the first tab and in My approvals.
  - **Export** CSV or Excel (the Report Center's workbook with the totals as cards and a Department column): every page of
    what the filters show, read in batches; each export is in the Audit Log.
- Administrators only, as the Requests Hub. No database change.

## 3.31.158
### Leave in My requests, and the Leave page behind a switch (docs/tasks/leave-in-requests.md, mockups docs/mockups/leave-in-requests/)
Owner's request (2026-11-21): "the Leave page has no use any more". **Two new switches** (wp-admin → Features, My approvals section);
**nothing changes until they are turned on**, and both act only while My approvals is on.
- **Leave in My requests** (off by default):
  - every leave balance on top of My requests (deducting types: available of the year's days; others: no deduction);
  - **"Request cancellation"** on an approved leave that has not started: the Leave page's own handler, rules and approval path
    (once only, until the day before), back to My requests with a message; the cancellation's states and notes in the list
    (waiting, refused, cancelled at your request with the days back, started);
  - a **Leave** filter: leave and early leave, the whole history in pages of 50;
  - the **office minimum warning** on a leave card in My approvals, as on the Leave page;
  - with leave approvals off, the administrators are told of a cancellation asked.
- **The cancellation's edge cases** (owner, 2026-11-21; with Leave in My requests on):
  - a cancellation approved after the leave started cancels the days from that day on only (the leave then ends the day
    before; the days taken stay leave and charged); approved after the leave ended, nothing changes (closed as Ended);
  - the employee can **withdraw a cancellation** still waiting (the leave stays; a leave has one cancellation);
  - **"Change the leave"** (one button, owner 2026-11-21): before it starts, cancel all of it or pick the day back at work
    (it is shortened); once started, the day back at work, today or later. The days from that day on go back to the balance
    and the schedule, with the same approval as a cancellation, from that day even if approved later; a line says what the
    leave becomes and how many days come back (a new column, `ews_leave_requests.cancel_from`, schema 3.31.158);
  - a manager's substitute ends when a shortened leave now ends; the employee is told it was shortened (or, decided after
    its end, that nothing changed);
  - a leave or cancellation asked while leave approvals were off stays with the administrators after they are turned on
    (until now it could not be decided).
- **Leave page in the app** (on by default = as today): can be turned off only while Leave in My requests is on. Off: the menu item
  and the home tile go; its address and every link to it (notifications saved before included, still marked read) open My requests,
  or My approvals for a decision or without an employee record; "View all leave requests" opens the Leave filter.

## 3.31.157
### Login page: the empty form, and sign-in helpers (docs/tasks/login-assist.md)
- **Fix (always on).** Tapping Sign In on the app's login page with the username or the password empty went to WordPress's own
  login page (wp-login.php). WordPress does not report those two errors as a failed login, so the app never brought the person back.
  It now comes back to the app's login with "Please enter your username and password." wp-login.php's own form is unchanged.
- **Sign-in helpers (new switch, off by default):** wp-admin → Appearance → Login screen → "Sign-in helpers". While it is off the
  page is exactly as before. On:
  - an empty field is pointed at before sending (a red border, a line under it and the cursor), with no page reload;
  - after a wrong password the username stays typed and the cursor is in the password. The username is kept in this browser tab
    only (sessionStorage); the password is never kept;
  - a line under the password while Caps Lock is on;
  - after the first tap the button says "Signing in..." and waits, so a second tap on a slow connection sends nothing more.

## 3.31.156
### Shift swap fixes (docs/tasks/swap-fixes.md; found by the L3 design, docs/tasks/schedule-rest.md §5)
Owner decisions 2026-11-20. **No switch: on as soon as the release is installed** (owner's choice for this release).
- **One swap per person and day.** A person cannot ask for a second swap for a day while one they asked for is still open, or while
  one they were asked in and accepted waits for the approvers ("You already have a swap waiting for this day…"). A swap asked of them
  and not answered does not count. Accepting is refused while they have another swap that day ("Withdraw it before accepting this
  one"); declining is always allowed. A double click never makes two requests. The New request sheet and the Schedule page's form no
  longer offer a day that already has one.
- **Own department only, administrators included.** An administrator who is also an employee swaps only with a colleague of their own
  department, like everyone; the Schedule page's form lists only that department.
- **The colleague's answer and the approver's decision are both kept** (two new columns, `decided_by` and `decided_at`). A swap exchanged
  on an approver's or an administrator's decision shows as **Approved**; one the colleague alone accepted stays Accepted. Older swaps
  stay as they were (no backfill). Achievements count both.
- **An administrator's decision is pushed** to both people, like every other decision.
- **Cancel on the Schedule page:** a day that has passed can no longer be cancelled (as in My requests), and a swap that is not found
  says so instead of "cancelled".
- **A manager away** who may still decide (Substitutes, "managers away may decide") sees on the Schedule page the swaps waiting for their
  substitute, as in My approvals.
- **Approved at start:** if the approval is approved as soon as it starts, the approval and the exchange are saved together; a day changed
  in between leaves nothing approved (before, the swap stayed waiting for ever). This cannot happen with today's swap workflows (it needs
  every level skipped by an amount condition, and swaps have no amount); it is protection only.
- Swap messages are shown on My requests too (the New request sheet's swaps were silent).
- Tests: two race tests first on the unchanged code (two accepts at once; two swaps on one day sharing a person); e2e for every fix and
  the upgrade; unit tests for the rules; a new golden swap trace (`tests/golden/actions_swap.php`), whose changed cases are declared.

Going back to 3.31.155: the two columns stay and are ignored; swaps shown as Approved read "Approved" with a plain icon on the Schedule
page and are left out of new achievement counts.

## 3.31.155
### The managers' counter opens the day's managers (docs/tasks/manager-counter-list.md, mockups docs/mockups/manager-counter-list/)
Owner request 2026-11-19: "the managers' part (2/1): I tap it and see who is coming in". Only with the managers' minimum on (owner: no separate switch); a site without it sees no change.
- **The managers' counter under each day is a button** (a small arrow on it). It opens that day's Managers sheet, on every checked day, short or not.
- **The sheet** lists the managers under three headings with their count: in the office, working from home ("Could come in"), not in the office. A day with enough managers says so in green ("Enough: 3 in the office, the minimum is 2"); a short day is as before.
- **Unsaved changes:** the counter follows unsaved changes in the grid; the sheet shows the saved schedule, and while a manager's cell that day has an unsaved change it says "Changes not saved yet are not shown here" (owner, 2026-11-19).
- A department-scoped viewer still sees managers outside their department only as "In the office" or "Not in the office".
- The card at the top still offers "Managers" only for a day short of managers. Nothing new is read: the day's managers were already worked out for the counter.
- Tests: tests/e2e_manager_office_minimum.py (the button on every checked day, the sheet of a day with enough managers, the headings). Golden also renders the Attendance page with the managers' minimum on; it is the only page declared.

## 3.31.154
### Office minimum by department (docs/tasks/office-minimum-departments.md, mockups docs/mockups/office-minimum-departments/)
Owner request 2026-11-18: "each department has its own way of working and organising its schedule". Off by default: until a department is given its own settings, nothing changes.
- **Each department can have its own Office minimum settings,** the same form as the company's: the minimum, a number per weekday, which statuses count, the teams' shares with fixed numbers, the managers' minimum and the reminder. Feature Configuration → Office Minimum has a tab per active department; ticking "<Department> has its own settings" makes the form that department's. A department without them works with the company's, as before.
- **Who is counted:** a department's people; its teams sized among them; its managers are the team managers in that department (a manager counts in their own department).
- **Attendance page:**
  - A department manager whose department has its own settings sees only that department's counters, card and sheets, under a bar "Sales department · 3 in the office · 1 manager".
  - The administrator sees the company, as before, and can pick a department ("Minimum for"): only the numbers change, the grid stays whole.
  - The company's check still counts everyone.
- **Approving leave:** for an employee of a department with its own settings, the note is that department's, labelled with its name.
- **Weekly reminder:** each person gets one. A department with its own settings sends its own reminder to its schedule managers; the administrator and everyone else get the company's.
- Saving a department's tab keeps the company's settings as they are and writes its own audit line; a company save keeps the departments. No new table or hook; one more read (the active departments) only when a department has its own settings.
- Tests: unit tests (OfficeMinimumScope, the settings); a new e2e (tests/e2e_office_minimum_departments.py). Golden also renders the Attendance page with the Office minimum on for a department manager, and with a department picked that has no settings of its own; it declares only the two Feature Configuration pages.

Going back to an older version: the departments' settings are ignored there, and the first Feature Configuration save on it drops them.

## 3.31.153
### Manager office minimum (docs/tasks/manager-office-minimum.md, mockups docs/mockups/manager-office-minimum/)
Owner request 2026-11-18. A sub-section of the Office minimum (Feature Configuration → Office Minimum → Managers in the office), off by default and only working with the Office minimum on; off, every page is as before.
- **A minimum of managers in the office every working day** (2 by default), with an optional number per weekday (0 = none that day). Managers are the team managers from the Teams page; a manager of two teams counts once, the manager of an inactive team and people without attendance tracking are not counted. They count in the people's minimum too. Same "in the office" statuses, working days, holidays and weekly reminder as the Office minimum. A warning only: saving is never blocked.
- **Attendance page:** a second counter under each day ("managers in the office / minimum"), red when short, following unsaved changes; one card for the days below either minimum (people, managers or both) with a Teams and/or Managers button; the Managers sheet of a day: each manager's plan, those working from home marked "Could come in". Someone who sees only their department sees the other managers only as "In the office" or "Not in the office" (owner, 2026-11-18).
- **Approving a manager's leave** (App → Leave) says what it does to the managers in the office that day, and who could come in.
- **Weekly reminder:** the days short of managers are in the same reminder ("Mon 23 Nov 1 of 2 managers").
- The managers' settings are stored only when used, so a site that does not use them saves what it saved before. No new table, option, hook or query.
- Tests: unit tests (ManagerMinimum, the settings); a new e2e (tests/e2e_manager_office_minimum.py). Golden now also renders the Attendance page with the Office minimum on (twice) and the Leave page, unchanged; it declares only the two Feature Configuration pages.

Not in this release (owner, 2026-11-18): notes when approving swaps; the "Days below minimum" report.
Going back to an older version: the managers' settings are ignored there, and the first Feature Configuration save on it drops them.

## 3.31.152
### Leave type on the Attendance page, and the cards it shows (docs/tasks/leave-type-attendance.md, mockups docs/mockups/leave-type/)
Owner request 2026-11-18. Off by default (Feature Configuration → Leave type on the Attendance page); off, the page is as before.
- **The type of each leave day.** On the manager Attendance page, a day of approved leave shows its type (Annual Leave, Sick Leave, Casual Leave, or any type added in Leave Types) instead of "Leave", in the same colour. A company holiday, a day set to leave by hand, an approved day later changed by hand, and leave with no type still show "Leave". A renamed type shows its new name.
- **Leave days card.** Counts the week's leave days without company holidays, with the types under it ("Annual 3 · Casual 1 · Sick 1 · Other leave 3"). With Attendance card details on, it opens its list: who was on leave, which day and which type, by day or by employee.
- **The cards shown** (not behind the switch): the administrator chooses, for the whole company, which cards appear above the grid (Employees, Present days, Late days, Absent days, Leave days, Attendance rate). All shown by default; a hidden card is only taken off the page. Saving with every card ticked stores nothing.
- One extra read on the Attendance page with Leave type on; none with it off.
- Tests: unit tests for the rules and the card setting; a new e2e (tests/e2e_leave_type.py: real leave records, a cancellation, a holiday, hand-set and untyped days, renamed and deactivated types, the card, the list, the settings). Golden declares only the two Feature Configuration pages.
## 3.31.151
### Performance 3 (docs/tasks/performance-3.md): nothing visible changes
- **The database update after a plugin update runs once.** Right after an update several requests could each start changing the tables at the same moment, and the one that lost showed a false red "the update did not finish" notice (and could add the Annual Leave type twice). Now one request per site does it; another waits up to 10 seconds, sees it done and carries on, or carries on as before if it is still running.
- **Auto Attendance's five-minute run** reads what is already recorded once, for everyone with something due, instead of checking each finished Sign In and Sign Out again under its lock (about 4 queries each, every five minutes, all evening). Everything not yet recorded is decided exactly as before.
- **Substitutes** (when switched on): pages no longer check every minute whether a substitute starts or ends. Each check remembers when the next start or end is due, and the first page after that time does it, up to a minute sooner than before. Saving an employee or the Substitutes settings makes the next page check again. In a rare race (a substitute added while another check is still running) the start waits for the next check of any kind, at the latest the hourly job.

## 3.31.150
### System health: where a slow page's time goes (docs/tasks/health-db-split.md)
Owner request 2026-11-15 (the Sign In / Out page: 1 in 20 loads near 3 s, with about 40 ms of queries on the screen). Rides on the System health switch: with it off nothing changes.
- **Database, outside services, PHP and the server.** On the loads with query detail ("Detailed query data from this share of requests"), System health now keeps each page's load time, its database time (every query: WordPress's, other plugins' and ours) and the time spent waiting for outside services, for all loads and for those longer than the page's limit.
- **Outside services are timed on every load:** calls through the WordPress HTTP API and the Web Push sends (they use cURL directly). A call that is not waited for (WordPress's cron spawn) is not counted.
- **The slow warning names the cause** once at least 5 slow loads were measured: "mostly database queries", "mostly waiting for outside services", "mostly outside the database (PHP or the server)", or that no single part takes most of it (one part at 60% or more of the time). The warning's title, its email and its ranking are unchanged.
- **A page's Details** say how its time splits and on how many loads; below 10 loads (5 slow ones) they say so and suggest a higher share of detailed query data. The overview is unchanged.
- **Upgrade:** System health's own tables get 11 columns (its schema 2), added by the hourly summary or by opening the screen; until then it keeps collecting as before. The schema is marked only once the columns are there, so a database that refuses the change keeps working on the old one and the change is tried again.
- Tests: unit tests for the split and the warning; System health e2e: a page slow in PHP, one slow in the database, one waiting for a slow outside service, 1% sampling, the upgrade from schema 1. Golden declares the two WordPress hooks it adds (`pre_http_request`, `http_api_debug`).

Not in this release: pushes that a scheduled job asks for are sent after the job ends and are not counted in its time; the e2e covers MySQL, not SQLite.

## 3.31.149
### Performance 2 (docs/tasks/performance-2.md): long exports no longer load the whole period into memory
The files are the same, byte for byte (an Excel file differs only by the minute it was generated, as before). One exception, above 25,000 records in the Sign In / Out CSV (a month for about 500 employees): two records that tie exactly (same day, same name, same second) may come out in the other order; their order was never fixed.
- **Sign In / Out CSV**: read up to 25,000 records at a time (whole days), written to a temporary file and sent once every part was read. A year of records costs about the memory of a month. If the database fails part way, an error page is shown instead of a short file.
- **Report Center exports** (Attendance, Summary, Timesheet, Workforce; CSV and Excel): the employees are read a group at a time, the long tables are kept on a temporary file instead of in memory, and the Excel sheets are written to temporary files (removed even if the request is cut off). A group that cannot be read stops the export with an error page instead of showing those employees as absent.
- The Report Center screen, payroll, the employee profile and corrections read exactly as before (one group). Between the parts of a long export the time limit is raised to two minutes where it is shorter, and never where the host has turned that off.

## 3.31.148
### Performance 1 (docs/tasks/performance-1.md): nothing visible changes, fewer and cheaper queries
- **The My approvals count** (the menu, Home, the Schedule page) no longer builds every card in full to show a number: away from the My approvals page each waiting request is checked with the same rules but without its details (a leave's balance and who is away, an advance's salary and history, names). The My approvals page reads its people in one query instead of one per card.
- **"Does this person approve anything?"** (asked on every app page for the My approvals menu item) no longer scans the approval steps of the whole history for an employee who never approved: two indexed lookups in one statement, and a new index on who decided a step.
- **An index by date** on the time logs (work date and time): the Sign In / Out Report, the missing-sign-out reminder, the end-of-day sign-out and Location Capacity no longer read the whole table. Added once on upgrade.
- **Smart Nudges** (every five minutes): each employee's dismissed and sent reminders, pending leave and tomorrow's schedule are read once for everyone instead of once per person.

## 3.31.147
### Safe on a WordPress network (one site per company; docs/tasks/saas.md, phase 1)
Only the sites of a network change. A single site is unchanged: the same pages, files, paths and user settings.
- **Private files**: with `WFO_PRIVATE_DIR` set, each site except the main one keeps its files in its own folder (`{folder}/sites/{site id}/`), so one company's daily cleanup and uninstall can no longer reach another company's photos. The main site keeps its folder.
- **Uninstall**: deleting the plugin walks every site and removes the data only of the sites that chose "Delete all data". A site that did not choose it keeps its private files and user settings when another site did.
- **Linking users**: an employee, an HR or Finance user, or a "Specific User" approver can only be a user of this site, or one an employee of this site is already linked to (so an existing link can still be saved). A user of another company is refused with the messages the pages already have.
- **User settings per site**: Face Sign In recent matches and lock-out, saved report views, Smart Nudge choices, occasion choices and dismissed health alerts are kept per site, so a person with accounts in two companies does not carry them across.
- **Nginx rule** shown to the administrator also covers a network's `uploads/sites/{id}/` folders.

## 3.31.146
### Dashboard (owner, 2026-11-09)
- The Dashboard no longer has the "+ New request" shortcut. New request stays on My requests (and its link in the menu).
- Occasions: the greeting card is no longer covered by the Dashboard's first row (the page's pull-up under the top bar now starts below the card).
- Occasions: New Year greets the nearest New Year: from July to December the coming year (in November 2026 it reads 2027), from January to June the current one. It was December only.

## 3.31.145
### Occasions (off by default; owner decisions and approved mockups 2026-11-09)
- **Feature Configuration → Occasions**: one company occasion at a time (Valentine's Day, Ramadan, Eid al-Fitr, Eid al-Adha, New Year, Halloween, National day · Egypt, the company's birthday), switched on and off by the administrator, with an optional last day. It shows in the top bar and the background, or falling over the whole screen for a few seconds; never over a button, never taking a tap.
- **The employee app, the login page and kiosks** get the occasion's colours, motifs and a greeting card (Dashboard). Kiosks show the company occasion only and follow a switch within one code; the login page never shows a name.
- **Birthdays**: each employee on their own birthday (from Employee Moments; only they see it; the year never shown), and the people the administrator picks (everyone sees theirs).
- **Moments** once a day: the birthday cake (the candle blown out, "HAPPY BIRTHDAY"), the Halloween pumpkin and bats, the Ramadan lantern, and one for every other occasion (not the company's birthday). Reduced motion shows them still.
- **The words** of each occasion in Arabic and English (the greeting card and the moment), written by the administrator; empty boxes use the built-in words; "From the Workforce One team" signs them by default.
- "Hide decorations" for an employee until the next occasion; an administrator's Preview of each occasion (works while off).
- Tests: unit tests for the rules; e2e and browser suites; golden declares the Features card and the one new action.

## 3.31.144
### HR letters (off by default; owner decisions 2026-11-07 to 11-09; PRs #43 and this one)
- **Employees ask HR for a letter** from My requests → New request → HR letter: the type (or "Other" with free text), who it is addressed to ("To whom it may concern" by default), Arabic or English, an optional note. It goes through the new **HR Letter** approval workflow; the first request sets it to one level, HR (HR's own letter goes to the administrators; rejecting needs a reason). One open request per type and language.
- **Each type has its delivery**: a **PDF made at once** from the type's template on approval (Amiri, Arabic-Indic digits, Arabic month names, the Hijri date, amounts in words, the letterhead's logo, signature and stamp), a **file HR uploads**, or **request only** (HR marks it ready to collect, with where). "Other" is always uploaded by HR. Starting types: employment and salary certificates (PDF), experience and embassy letters (uploaded), bank letter (request only).
- **My requests** shows where each letter is and **Download the letter (PDF)**; a waiting one can be withdrawn. **My approvals** shows HR's card ("Shows the salary"; the employee's Arabic name, gender and hiring date as ✓/✗); the **Requests Hub** lists waiting letters.
- **wp-admin → HR letters** (Manage HR letters, given to EWS Administrator): the letters (upload / replace, regenerate, ready to collect, cancel with a reason), **Types & templates** (placeholders, {g:male|female} wording, a template showing the salary needs Manage Payroll), **Letterhead**, and **Letter for an employee** (no request; former employees too; not for oneself).
- **The salary** is read from Payroll only while a letter is made: never stored, never in the Audit Log or a notification. Files are private: only the employee (while letters are on) and HR open them; HR's downloads and the employee's first download are audited.
- **Employee details for letters** (PR #43): the name in Arabic, gender and hiring date on the profile, in Add Employee, from a file, and read only on My Profile; "Employee Since" uses the hiring date.
- **PDF groundwork** (PR #43): Arabic shaping and direction, images, wrapping over pages, Hijri dates, numbers in words.
- Tests: unit tests for the rules, templates, values and the services; storage contracts for the letters and the people; e2e suites for the letters and the employee details; golden declares the changed pages and the new actions (and restores the snapshot with each side's schema marked done).

## 3.31.143
### L5e2: attendance correction requests behind a service (a move only; PR #42)
- A new correction request (the employee's, and HR's own correction applied at once), the employee's withdrawal and the end-of-day "you did not sign out" reminder now run in the `CorrectionRequests` service, with a store and a read model for their SQL. The same reads and writes in the same order, the same transactions, audits and notifications: nothing changes for anyone. Design `docs/tasks/attendance-corrections.md` §11.
- Tests: a new golden trace compares the old and the new code on every refusal, each workflow mode, HR's direct correction, faults on every write, the app form, HR's form and the API, withdrawals and the reminder, plus real photo uploads; unit tests for the service; the storage contract pins the SQL text.

## 3.31.142
### The rest of the QA report on 3.31.138 (owner decisions 2026-11-06; PRs #37–#40)
- **Early leave in My requests** with its state; one still waiting can be withdrawn there (it no longer counts against the month, and the Audit Log has it). A new early leave keeps the site's time. A manager deciding one that was withdrawn meanwhile is told so (not a schedule conflict or a blank page).
- **Tasks: the column counts and the overdue line count what the board shows**: a status or priority filter changes them, and the search updates them as you type (one query less on the page).
- **Why a request is with the administrators.** Their notification, the Requests Hub, the path in My approvals and My requests, and the administrator's card now give the real reason (no direct manager, no manager's manager, no team or department manager, HR or Finance not set, the approver no longer active or without an account, not decided in time with nobody above, or the approver made the request), with a link to the setting that sends the next requests to the right person, only for those who can open it. Requests saved before show a neutral text. Who decides is unchanged; no database change. Design `docs/tasks/admin-fallback-reason.md`.
- **Requests decided outside an approval workflow are cards in My approvals** (with My approvals on): overtime and corrections whose workflow is "Not set yet", leave requests and cancellations while leave approvals are off, and early leave, for the people who decide them today, through the same handlers, with "No approval workflow" and who decides. They count in the menu and on Home; one already on a workflow shows once. A second decision on a leave cancellation comes back with "already decided" instead of a bare page. Design `docs/tasks/legacy-approval-cards.md`; mockup `docs/mockups/approval-reasons/`.

- Tests: the reports test no longer depends on the date (on some days "the 1st to today" is also this week); the golden harness can declare an expected page for one user only; a new e2e suite for the cards outside a workflow; browser tests for the tasks search.

Not in this release: the attachment error inside the task dialog (a mockup first).

## 3.31.141
### Fixes from the QA report on 3.31.138 (each reviewed on its own; PRs #30–#35)
- **No blank page after an advance or a saved report view.** Asking for a salary advance, a level's or Finance's decision on one, and saving or removing a report view sent the person to a blank `admin-post.php` page (the request or decision was saved). They now go back to the app page they came from, with the result shown. The task pages' fallback did the same. Only the redirects changed, not the advance transaction.
- **Reject on the Overtime page asks first** when the overtime confirmation is on (it was sent at once; Early leave already asked).
- **A correction rejected without a reason** shows "Write why you reject it" and no longer opens the approver's own Request a correction sheet.
- **Imports:** a CSV saved with a byte order mark and a quoted first header ("Employee ID") is read (it was refused for missing columns), and so is a workbook whose sheet elements carry a namespace prefix (some tools write `x:worksheet`; it "could not be read").
- **People → Clear** removes the search and the team; **Notifications → All** leaves the Unread tab.
- **Settings Overview** compares the grouped settings with their own defaults: the Offline screen switched on read "Default", and 18 grouped settings never showed as Customised or under Only changed. The per-workflow approval settings count only the workflows that differ from the defaults.
- Tests: the e2e tests that depended on the date (leave admin, corrections, payroll, money safety) work on any day of the year; a browser test for the confirmations; unit tests for the imports.

Not in this release (they need a decision first): legacy requests and leave cancellations in My approvals, early leave in My requests, the reason shown when a request goes to administrators, the task column counts, the attachment error inside the task dialog.

## 3.31.140
### Attendance corrections: the reads move to Stores and a read model (L5e1; design `docs/tasks/attendance-corrections.md`)
No setting, no switch, no database change, and nothing you can see: the golden harness records a trace on the old code first, then on the new one, statement for statement. It covers the day sheet, the month count, the pending request of a day, the facts of a day (many inputs and a failed query), one request, who may decide and who may see it (no workflow, level 1, levels, other departments), the lists of what waits for a decision per user, the evidence of a request, the hub rows, "my requests", the photo serve cases, the export refusal, the corrections tabs of the admin page (list, status, search, report, settings), the requests page, the app pages with the feature on and off, and the corrections CSV.
- **`CorrectionStore`** keeps the requests' own reads (month count, the pending one of a day, a period, the latest, "my requests", the hub list, the table check). **`CorrectionQuery`** is a read model for the pages: one request with the employee, what waits per approver, per open queue and for HR, the departments, the list with its counts, the report and the export; **`CorrectionListFilter`** carries the filter. **`TimeLogStore`** gets the day reads the facts need (live rows, rows with the number that replace them, the last located row, the first work date). **`CorrectionRules::monthBounds`** is the month's first and last day.
- Deviation from the design: this release moves only the SQL. The orchestration (`CorrectionReads`, the ports) stays in the trait functions, which now call the stores; the services and ports arrive in L5e2 and L5e3 with the writes.
- Old behaviour moved as it is, to be fixed in their own releases (the list is in the design, CX-a to CX-y).
- The layer baseline falls for `trait-corrections.php` (33 to 31); `ews_attendance_corrections` joins the layered tables; `WordPressCorrectionQuery` is the third read model.
- Tests: a unit test for `monthBounds`, the in-memory time-log store has the new reads, and the storage contract covers every new read on real tables (the exact text of the old SQL, the filters, the search escaping, the paging, the approver queue).

## 3.31.139
### Sign In evidence and the Sign In / Out report move to Controllers → Services → Stores (L5d; design `docs/tasks/attendance-evidence.md`)
No setting, no switch, no database change, and nothing you can see: the golden harness records a trace on the old code first, then on the new one, statement for statement. It covers keeping an attempt (off, refused, face check, sent late, a failed insert, the alert at exactly N for the department's managers or the administrators), every answer of the offline report, the photo serve (every refusal and the audited full view), the daily cleanup with its faults, one employee's day, the Sign In / Out report page for an administrator and a manager (every filter, the edit and add forms, attempts off, the table missing, a failed count), the Auto Attendance page and the CSV export; and it compares the pages in a browser session.
- **`EvidenceService`** over **`AttemptStore`** keeps the refused and unsent attempts, decides what the offline report drops (it reached us after all, five a day), says which photo a request points at, runs the daily cleanup in its order (files, keys, rows, orphans) and gives a day's timeline its rows. **`EvidenceRules`** holds the words (why an attempt was refused, the Audit Log line) and the "told once, at exactly N" decision; **`EvidenceSite`** is the port for the settings, the schema check, the message to the managers and the photo files. The permission checks stay where they were (the photo serve checks the nonce, the kind, who may see it, the file name, then writes the audit line only for the full view).
- The first two **read models**: **`TimeReportQuery`** (the report's union of records and attempts, the page, the summary, the employee picker and the CSV) and **`AutoRuleQuery`** (the rules list). A read model may join tables for a page; `check_layers` counts it with its slice, lets it touch only the tables it lists, and (new rule L6) fails it if it writes anything.
- Old behaviour moved as it is, to be fixed in their own releases (privacy and money first): the photo's Audit Log line is written only for the full view, though the thumbnail is the same file; turning photos off does not hide the ones already kept; the daily privacy cleanup clears the records' location and address but not the attempts'; an attempt's work day is the calendar day of the press, so an overnight Sign Out pressed after midnight is filed on the next day; the offline report takes no lock. The list is in the design.
- The layer baseline falls for `trait-signin-evidence.php` (10 to 7), `trait-time-report.php` (15 to 1) and `trait-auto-attendance.php` (3 to 1); `ews_signin_attempts` joins the layered tables.
- Tests: new unit tests for the rules and the service on in-memory stores, the storage contract covers every new read on real tables (the exact text of the old SQL, the union with every filter, the paging, the department scope, the summary and the CSV).

## 3.31.138
### Auto Attendance and manual records move to Controllers → Services → Stores (L5c; design `docs/tasks/attendance-auto-manual.md`)
No setting, no switch, no database change, and nothing you can see: the golden harness records a trace of 78 calls first on the old code, then on the new one, statement for statement (the five-minute tick with every kind of rule, one automatic event with every refusal and fault, saving / switching / deleting rules, the bulk Sign Out with open breaks, a lock that is busy, a failed insert and a break that cannot be closed, the report's manual add and edit with every error code and the department scope, and Reset Day with its breaks and their cron events).
- **`AutoAttendanceService`** over **`AutoRuleStore`** runs the tick, records one automatic Sign In / Sign Out under the same per-employee lock, signs out everyone in bulk and saves, switches and deletes rules. **`ManualRecordService`** adds, edits and resets days on the Sign In / Out report. The controllers keep the permission checks, nonces, the form fields, the messages and the redirects; the functions keep their names (`auto_attendance_event` is still called by name in the tests).
- `AttendanceSite` gained five methods (holidays, schedule type, breaks on, cancel a break's cron events, make sure the break table exists); `ManualRecordSite` is the new port for the department scope, working hours and the work site.
- Old behaviour moved as it is, to be fixed in their own releases (the money ones first, after the two already queued): a weekly rule records a day again after Reset Day; an edit can rewrite any row, correction rows included; the bulk Sign Out does not check the Sign In time and leaves an open break open when breaks are off; a manual Sign Out leaves an open break open; a one-time rule that can never be recorded stays enabled; saving a rule that was deleted in another tab says "saved".
- The layer baseline falls for `trait-auto-attendance.php` (15 to 3) and `trait-time-report.php` (22 to 15). The harness now keeps the Employees page 2 check independent of who sorts onto it.
- Tests: 25 new unit tests, the storage contract covers every new read and write on real tables.

## 3.31.137
### Sign In / Sign Out and break writes move to Controllers → Services → Stores (L5b; design `docs/tasks/attendance-store.md`)
No setting, no switch, no database change, and nothing you can see: the golden harness records a new trace of 62 write calls (Sign In and Out with every refusal, Face check and its photo, the position check on an enforced site, a refused or lost insert, the check after the insert, the lock busy or not available, idempotency keys claimed, replayed, in conflict and given back, breaks started, resumed, refused and failed, and both break cron jobs) first on the old code, then on the new one, statement for statement. It caught one slip while moving (the break length setting was read before the reminder's first query instead of after the flag) and that is fixed.
- The context of `AttendanceService` is assembled by `AttendanceContext::assemble()` from **`TimeLogStore`**, **`BreakStore`**, the **`EmployeeLock`** port (the per-employee GET_LOCK, same name and wait) and the **`Idempotency`** port; the service itself is unchanged, byte for byte. The photo of a Face Sign In is kept through `TimeLogStore::setPhoto`.
- The two break cron jobs are **`BreakCronService`** (the reminder and the manager alert) over the break store and the **`AttendanceSite`** port (cron events, notifications, managers). The idempotency functions moved to `trait-api-auth.php` (the app owns that table) with their names; `trait-breaks.php` has no SQL left.
- Quirks AT-a to AT-m are moved as they are (a lock that is not taken does not refuse, the check after the insert ignores corrections, the photo update is not audited, the break jobs may notify twice if two overlap). They are fixed later, each in its own release.
- Tests: 13 new unit tests (the writes through the Stores in order, the lock busy, a failed insert, a duplicate that slipped in, idempotency, the break cron jobs), the storage contract covers every new write on real tables.

## 3.31.136
### Attendance reads move to Controllers → Services → Stores (L5a; design `docs/tasks/attendance-store.md`)
No setting, no switch, no database change, and nothing you can see: the golden harness compares 67 pages and 50 attendance reads (today's events with a corrected row hidden, the attendance day for a normal and an overnight shift, the last device location, the break sessions and open break, the overtime day) with the old code, statement for statement. Sign In / Sign Out, breaks, auto attendance, corrections and payroll are not touched.
- **`AttendanceLog`** over **`TimeLogStore`** and **`BreakStore`** answers today's events, whether yesterday's shift is still open, the last device location, the live Sign In / Sign Out of a day, and the break reads. The trait functions (`today_events`, `attendance_day`, `last_device_location`, `break_sessions_today`, `break_open_session`, and the time-log read of the overtime summary) keep their names and call it; `today_events` and `attendance_day` now live in `trait-attendance.php`.
- The time-log and break tables join the layer check: 274 references outside a Store are counted in 49 files (the baseline can only go down from here; `tl_live()` counts as a reference).
- Tests: 7 unit tests, a storage contract on real tables (`tests/e2e_attendance_store.php`, in CI).

## 3.31.135
### People employee writes and pages move to Controllers → Services → Stores (L4c; design `docs/tasks/people-employee-writes.md`); closes the People refactor
No setting, no switch, no database change, and nothing you can see: the golden harness compares 63 pages and 84 employee calls (adding, updating and archiving an employee with every error code, shift change, lock refused, deactivation with sessions, relink, supervisor change with the chart on and off, team failures, open advance, and the profile picture), with faults injected into each write, with the old code, statement for statement. Old quirks (t–y in the design) are moved as they are.
- **`EmployeeService`** now checks, adds, updates and archives employees and reads the Employees page and the people directory; **`ProfileService`** writes the profile picture. The trait functions keep their names and call them; the permission checks, nonces, uploads, files, redirects and audit rows of the profile stay in the controllers.
- Five more ports (shift history, the app's sessions, salary advances, WordPress users, the organization chart switch), built in one place. No transaction is opened by the employee update: the shift history and the org move keep their own, in the same order as before.
- `trait-employee-admin.php`, `trait-people-view.php` and `trait-profile-account.php` have no SQL now; the layer baseline falls from 194 to 170 references outside a Store.
- Tests: 19 new unit tests (the facts and their order, every path of add, update and archive, the sessions truth table, the chart on and off), the storage contract covers every new read and write on real tables.

## 3.31.134
### People org writes move to Controllers → Services → Stores (L4b; design `docs/tasks/people-org-writes.md`)
No setting, no switch, no database change, and nothing you can see: the golden harness compares 58 pages and 125 org calls (every move, import, supervisor change, department and team save, with faults injected into each write, the transaction start and the commit) with the old code, statement for statement; old quirks are moved as they are.
- **The organization chart's moves** (check, move now, keep for a date, the daily run with its claims, cancel, the history for the chart) are `OrgMoveService` over `OrgMoveStore`; the Employees page's supervisor change, the Approvals page's supervisor list and `approval_set_relationship` are `ReportingService`; the managers import is `OrgImportService`; the Departments and Teams pages (and the teams of one employee) are `DepartmentService` and `TeamService`. The trait functions keep their names and signatures and call them.
- **Ports instead of the plugin object:** the clock, who is signed in, the approvals' request transfer (and telling the new manager), and "this employee changed" are four small interfaces built in one place (`trait-services.php`).
- **`trait-org-import.php` has no SQL at all now**; the layer baseline falls from 226 to 194 references outside a Store.
- Tests: 36 new unit tests (rollback at each write with nothing told or audited, a failed start with no rollback, the claim cases, recover wait/resume/fail, the passes, the cap of five per person), the storage contract on real tables now covers every write and the org-moves table, the golden harness gained an in-process driver for admin-post handlers (`tests/golden/exit.php`).

## 3.31.133
### People reads move to Controllers → Services → Stores (L4a; design `docs/tasks/people-store.md`)
No setting, no switch, no database change, and nothing you can see: every page, query and write is the same as in 3.31.132 (the golden harness compares 51 pages and 77 People calls with the old code, byte for byte and statement for statement).
- **The employees, reporting lines, departments and teams that other modules read now live behind two services** (`PeopleDirectory`, `OrgDirectory`) over four Stores that hold all their SQL. The plugin's `people_*`, `team_*` and `approval_related_employee` / `approval_supervisor_ids` functions keep their names and answers and call them.
- **One owner for the request caches:** the shift each employee is on and the list of active employees (`emps()`) are held in one object (`PeopleMemo`) instead of two statics on the plugin; the speed guarantees of 3.31.126 (one query per 500 people, not one each) are unchanged.
- **New shared read:** `people_names_by_ids()` (a name next to a row, one query per 500 ids), not used by any page yet.
- Five functions nobody called (`team_manager_for_team`, `team_is_member`, `department_for_employee`, `department_same`, `emp_domain`) are removed.
- Schedule's two shift reads (`shift_for_employee`, `prime_shift_cache`) read through the same Store. Tests: 23 new unit tests, a storage contract on real tables (`tests/e2e_people_store.php`, also in CI), and the golden harness now covers the People pages and calls.
## 3.31.132
### Approvals engine fixes, part 4: the attendance correction decision (design `docs/tasks/engine-fixes.md` §2.2); closes the series
No setting, no switch, no database change.
- **With approval levels, the last approver's decision and what it does to the correction are one transaction** (rejecting, the
  manager stage, the events added to the day). Before, the level was saved as decided first and committed on its own; if the day had
  changed meanwhile (the employee signed out after all) or the database failed, the approval stayed APPROVED while the correction
  stayed "pending", and nobody could decide it from the app again. Now nothing is saved, the approver gets the message, the level stays
  open, nothing is added to the day and nothing is audited, and they can decide again. The payroll carry for a closed month, the Audit
  Log and the notes follow the commit.
- **Closing and withdrawing a correction lock the approval before the correction**, the order a decision uses, so a decision and a
  withdraw (or the automatic close of a request whose day became a leave) at the same moment no longer deadlock.
- A request that needs HR as well: the last manager level only moves it to HR (HR's stage checks the day, as before).
  Withdrawing checks the request is the employee's own and still waiting before it touches the approval.
- Corrections that were left half-done by the old behaviour (approval APPROVED, correction still pending) are not repaired
  automatically; a department manager or HR can still finish them from the app, as before.
- The writes of an approval are all checked (before, a failed time-log insert after the first was ignored in one place, and a failed
  `manager_by` update in another); the first failure stops the decision and rolls it back.

## 3.31.131
### Approvals engine fixes, part 3: the face reset decision (design `docs/tasks/engine-fixes.md` §2.2; the correction decisions follow in 3.31.132)
No setting, no switch, no database change.
- **The last approver's decision on a Face Reset, the removal of the face and the closing of the request are now one transaction**
  (the Face Reset page and the Requests Hub). Before, the level was saved as decided first and committed on its own; if the face could
  not be removed (a database error) the request stayed "pending" while its approval was already APPROVED, and no one could decide it
  again from the page. Now nothing is saved, the approver gets the error and the level stays open, so they can try again. The
  audit row and the employee's note are written after the commit. Rejections are saved together with the request in the same way.
  The object cache of the request option is cleared after a rollback, so the next read sees what the database holds.

## 3.31.130
### Approvals engine fixes, part 2: the shift swap decision (design `docs/tasks/engine-fixes.md` §2.2; face reset and corrections follow in 3.31.131–132)
No setting, no switch, no database change.
- **An approver's decision on a shift swap and the exchange of the two days are now one transaction**, as the Requests Hub's already was.
  Before, the level was saved as decided first and committed on its own; if a schedule had changed in between (a leave approved, the
  grid edited) the exchange was refused, the approval stayed APPROVED and the swap stayed "Awaiting" for ever. Now the approver gets the message "The schedule changed after the swap request was created, so it can no longer be accepted", nothing is saved, the level stays open and they can still reject it. A rejection and
  the swap's Rejected status are saved together as well. The audit rows and the notifications are written after the commit.

## 3.31.129
### Approvals engine fixes, part 1 (design `docs/tasks/engine-fixes.md`; the swap, face reset and correction decisions follow in 3.31.130–132)
No setting, no switch, no database change. Three fixes, each decided by the owner:
- **Withdrawing a request no longer deadlocks with a decision.** A withdraw locked the request and then its levels; a decision locks
  the levels and then the request, so two at the same moment could abort one of them ("could not be withdrawn"). Withdrawing now locks
  the levels first, like a decision and like closing a correction. (A decision at the last level against a withdraw can still meet
  on the leave, overtime or advance row itself; that is left for a later release.)
- **An administrator who made a request can decide it from the Requests Hub** (leave, overtime, shift swaps, face reset) when its
  level waits for administrators: because the approver was the requester under the rule "next level" or "administrators", or because
  nobody could decide it, or because it moved up to administrators after the reminder time. It is marked as a self-decision and written
  to the Audit Log. **This reverses 3.31.75**, which said the requester could not decide it, administrators included. A level assigned
  to someone else (HR, the manager's manager) still cannot be decided by the requester, and neither can an override from someone
  without the administrator capability. Attendance corrections and salary advances are unchanged (a correction's requester never
  decides it; advances are not on the Hub).
- **An organisation move also moves the levels a substitute holds.** Open levels waiting for the old manager but held by their cover
  stayed with the cover and, when the cover ended, went back to the OLD manager. They now go to the new manager, or to the new
  manager's active cover. The Org chart's count of waiting requests includes them. A level the old manager holds as a cover for
  someone else is that other manager's level: it is no longer moved or counted (it used to be).
- **Checks:** the golden harness lists the intended differences in `tests/golden/expected.json` (`actions`, with a reason each) and
  compares every other call exactly; new golden scenarios for the Q4 and Q5 cases; unit tests for each fix.

## 3.31.128
### The approvals engine moves to Controllers, Services, Stores (design `docs/tasks/approvals-engine-move.md`)
Nothing changes on any page, in any write or in any message: this release moves code. No setting, no switch, no database change.
The quirks of the engine that the design lists (its section 8) are left exactly as they were, to be decided one by one.
- **Services** (`src/Approvals/`): `ApprovalEngine` (start a request, decide a level, who may decide, withdraw, close, reassign
  on an organisation move), `ApprovalReads` (find a request, its open level, the path of many requests, the My approvals
  inbox), `WorkflowService` (the workflows and saving one in a single transaction), `DeadlineService` (reminders and moving
  a request up) and `SubstituteService` (a manager away with someone deciding for them).
- **Stores** (`src/Approvals/Data/`): the only code that runs SQL on the approval tables (`ApprovalRequestStore`,
  `WorkflowStore`, `SubstituteStore`, each with its WordPress implementation). The SQL is the SQL the traits ran, in the
  same order, so the locks are taken in the same order (a decision locks the level, then the request).
- **Ports** (`src/Platform/Transaction`, `Permissions`; `src/Approvals/ApprovalPolicy`, `ApprovalDirectory`,
  `ApprovalNotifier`, `AfterRequest`, `DeadlineNotifier`, `SubstitutePolicy`, `LeaveFacts`, `SubstituteNotifier`): the
  Services reach the settings, the people, the messages and the end of the page only through them.
- **The functions every module calls keep their names and signatures** (`approval_start`, `approval_act`, `approval_can_act`,
  `approval_close`, `approval_paths`, …): leave, overtime, swaps, corrections, advances and face reset change nothing.
- **Checks:** the golden harness now also runs the approvals engine in process on the old and the new code and compares the
  exact SQL of every call (91 calls and the rows they leave: every request type, levels, the self rule, a substitute,
  withdraw, deadlines, an organisation move) and 9 more pages (My approvals, My requests, Approval Workflows, Substitutes, the Requests Hub);
  `tests/check_layers.py` takes several Stores and counts the table-name helpers; unit tests for each Service on in-memory
  Stores, and `tests/e2e_approval_store.php` for the Stores on the real database.

## 3.31.127
### Layered modules, step 1 (design `docs/tasks/layered-modules.md`)
Nothing changes on any page or in any write: this release moves code and adds the checks that keep it moved. No setting,
no switch, no database change.
- **Schedule days are the first layered slice:** the schedule reads and writes (the Attendance grid's guarded save, the
  free save used by leave, swaps, corrections and imports, the day of an employee, the company holidays) and the Week lock
  notification now live in `src/Schedule/` as Services (`ScheduleDayService`, `WeekLockService`) over a Store
  (`Data/WordPressScheduleDayStore`), the only code that runs their SQL. The old functions keep their names and call them.
- **A small container** (`src/Platform/Services.php`, one per site) builds the services; they reach the rest of the plugin
  only through ports (Audit Log, clock, People, notifications), never through the plugin object.
- **Checks in CI:**
  - `tests/check_layers.py`: a layered table is read only by its Store (the other files may only use it less), Services
    hold no SQL, no request data and no output, Stores touch only their own tables, moved functions stay thin.
  - The golden harness (`tests/golden/run.py`) runs the old and the new code on the same site and data on every PR:
    22 pages must be the same byte for byte and run no more queries, and a set of writes (grid saves, free saves, the week
    lock notice) must leave the same rows.
  - `tests/e2e_schedule_store.php` (the Store on the real database) and unit tests on an in-memory Store.

## 3.31.126
### Speed, and what System Health shows (design `docs/tasks/speed-health.md`)
No switch, no setting, no database change. The pages show exactly what they showed before (checked byte for byte against
3.31.125 on 11 pages); they ask the database much less. System Health on a live site had found each of these.
- **Attendance, Attendance Insights, the Daily Log and the Sign In / Out report** read each person's shift, shift history and
  Work Location for everyone at once instead of one person at a time (a SHOW TABLES and up to four queries per person).
  On the test site, for 78 people: Attendance 269 → 36 queries, Attendance Insights 263 → about 35, the Daily Log 119 → 39,
  the Sign In / Out report 253 → about 30. The count no longer grows with the number of people (tests/e2e_speed.py).
- **My requests → New request → Shift swap:** the colleagues' names in one query (it was one per colleague).
- **Push notifications:** a batch reads everyone's devices in one query (it was one per person).
- **Profile photo:** a photo is made 512 px at most in the browser before it is sent, so a phone photo of several MB no longer
  takes seconds to upload and resize. The server still checks and resizes what it gets.
- **System Health:**
  - "Slow (1 in 20)" is never more than "Worst" any more (it showed the top of a time band: "3 s" with a worst of 2.7 s).
  - The routes that are not one page of the plugin read as words: "App: Dashboard" (was `app:default`), "API: WordPress and
    other plugins" (was `rest:other`), and the same for actions, jobs and other pages.
  - When the database refuses to write the daily summary rows together (they are then written one by one, which System Health
    reported as the same query 115 times), its answer is kept and shown on the Scheduled jobs tab, so the cause can be fixed.

## 3.31.125
### Attendance cards you can open (design `docs/tasks/attendance-cards.md`, mockups `docs/mockups/attendance-cards/`)
A switch on the Features page ("Attendance card details"), off by default; off, the Attendance page is exactly as before.
No database change.
- **The cards at the top of the manager Attendance page** (Employees, Present days, Late days, Absent days, Attendance rate)
  are buttons. Each opens a list of who and when: a side sheet on a computer, a bottom sheet on a phone.
- **Late days:** each late day with the sign-in and sign-out times and the minutes late, counted from the start of the person's
  own shift on that day (the night shift included). The most minutes late come first. Old "late" records show "Late" without
  minutes.
- **Present days** (on time only): sign-in and sign-out, and "No sign-out" (today only once the shift has ended).
  **Absent days:** where the person was planned (and the branch, when branches follow the schedule).
- **Employees:** each person's week (present, late, absent, leave, and company holidays apart).
  **Attendance rate:** the rate day by day and the lowest people this week (up to 10, below 100%).
- The list follows the page's week, search, team, branch and the manager's department, and always counts what the card
  counts; it loads only when a card is opened, 20 rows at a time, by day or by employee. A row opens the person's profile;
  "Open in Reports" opens the Daily Log (with the Reports permission).
- Behind the scenes the page's scope and day loop are shared with the lists; the page itself is unchanged (checked byte for
  byte with the switch off) and costs no extra queries with the switch on.

## 3.31.124
### Shift swaps in My approvals (design `docs/tasks/swap-inbox.md`, mockups `docs/mockups/swap-inbox/`)
Works with My approvals on (Settings → Features); with it off nothing changes. No new setting, no database change.
- **Before:** a colleague could answer a swap only from the Schedule page, and only on the week that page showed, so a swap for a
  later week could not be found. The notification opened the Schedule page on the current week.
- **The colleague** now finds every swap asked of them in My approvals, whatever week its day is in, with what each of them will
  work that day, and accepts or declines it there. The notification opens My approvals on that swap. A swap whose days changed
  since it was asked can only be declined, and the card says why. These cards are never part of "Approve the selected".
- **After the colleague accepts,** the swap goes to the approver as before (when the Shift Swap type has levels), in the same inbox.
- **The Schedule page** lists no requests: one line counts the swaps waiting for your answer and opens My approvals, one counts the
  swaps you asked for and opens My requests. The page stays short however many people the company has.
- **The one who asked** follows the swap in My requests: waiting for the colleague, waiting for the approver, approved, declined,
  withdrawn, or expired (the day passed before the colleague answered). While the colleague has not answered it can be withdrawn
  there; the colleague is told. Their own notifications open My requests.
- A notification opened after the swap moved on says so (withdrawn, already answered, or its day passed) instead of an empty page.
- A swap from someone deactivated since is left out. A day changed since the request is refused before it reaches the approver
  too (before, with levels, an Accept posted from an old page sent it to the approver, whose approval then failed).

## 3.31.123
### Fixes: the swap sheet (owner report on 3.31.122)
No new setting, no database change.
- **"Swap with a colleague" in My requests → New request:** the list of colleagues showed each name one letter per line, because
  the sheet's text-field style made the radio button as wide as the row. Radios and checkboxes in every sheet now keep their own
  size and show a focus outline (the Daily workers "Move to another site" choice had the same fault).
- The sheet's "Send request" button now looks disabled when nobody can swap that day (it already was).
- Next (3.31.124, owner decision): a colleague accepts a swap in My approvals, which lists everything that waits for the person;
  the Schedule page shows one line with the count and a link instead of request lists.

## 3.31.122
### A decision applies only to the approval level you saw (approval engine, every type; design `docs/tasks/approval-level-guard.md`)
A fix to the documented rule (owner decision of 3.31.120); no new setting, no database change.
- **Before:** a second post of the same decision (a double click, a resubmitted page, two administrators, or a page opened before
  another approver acted) found the next level open and decided it too. On the Requests page an administrator could approve two
  levels with one page.
- **Now** every decision form sends the level it shows. When the request has moved to another level since the page was opened,
  nothing is changed and the page says so: "This request moved to another level since you opened the page; nothing was changed."
  Open the page again to decide the level it is at now.
- Every page that decides: the wp-admin Requests page (all types), Face Reset Requests and Attendance Corrections; in the app Leave
  (requests and cancellations), Overtime, Schedule (swaps), Attendance Corrections and My approvals (each card and "Approve the
  selected"). Attendance corrections also send their stage, so a manager's repeat never becomes HR's second approval.
- Two decisions sent at the same moment cannot both count: the level is updated only while it is still the one shown.
- A form without the level (a page opened before the update, an older app) decides the current level, as before (owner decision).
- The app API: `POST /corrections/{id}/decision` takes optional `step` and `stage` (from `GET /corrections/pending`, which now returns
  them); a request that moved on is refused with reason `moved`.
- My approvals, "Approve the selected": a salary advance that could not be decided is now counted as not approved (before, it was
  counted as approved).

## 3.31.121
### Week lock (new, off by default; design `docs/tasks/week-lock.md`, mockups `docs/mockups/week-lock/`)
Feature Configuration → **Week lock**. From a weekly cutoff (Thursday 5:00 PM site time by default) next week's schedule is final and
stays final, so the current and past weeks are final too. When it is off, nothing changes.
- **Managers** can no longer change a final week on the Attendance page: the days are read-only and the page says why. A change saved
  after the cutoff passed while the page was open is refused ("N changes were not saved") and the other changes are saved. The CSV
  import shows rows in a final week as errors in its preview and checks them again at import.
- **"Edit a locked week"**, a new permission (Roles & Permissions), held by site administrators and the EWS Administrator role by
  default: they can still change a final week; each change is in the Audit Log ("schedule_locked_edit").
- **Requests are not blocked** (owner decision): leave, leave cancellations and swaps are requested, approved and applied as usual,
  also on final days; each write into a final week is recorded ("schedule_locked_by_leave", "_by_leave_cancel", "_by_swap").
- **Attendance is not locked**: corrections and HR fix it as today.
- **Employees** see "Final" on the week in their schedule, and get a notification at the cutoff with their days ("Next week's
  schedule is final"; can be turned off). Switching the lock on does not send the cutoff that has passed already.
- Every refused save is one Audit Log row ("schedule_locked_refused"); settings changes are "week_lock_update".
- Next release: a manager's change on a final day becomes a request to HR with a reason (owner decision).
- The schema version moves to 3.31.121 so the roles get the new permission on upgrade; no table or column changes.

## 3.31.120
### Shift swaps decided by an administrator with approval levels (owner decision Q4 of 3.31.119; design `docs/tasks/swap-admin-levels.md`)
Fixes to existing behaviour; no new setting, no database change.
- **Requests page, a swap waiting for approvers with two or more levels:** the administrator now decides the current level only, as
  for leave and overtime. Approving level 1 records it and tells the next approver ("Approval recorded and moved to the next level");
  the days are exchanged only on the last level. Before, approving level 1 exchanged the days at once and left the request open at
  level 2.
- **The last level** and the exchange are saved together. If a schedule day of the swap changed since the request, nothing is saved:
  the level stays open and the page says so ("a schedule day of this swap changed since the request"), so the swap can be rejected.
  Rejecting at any level closes the swap and its approval together. A swap the colleague has not answered yet, and workflows without
  levels, work as before.
- The Requests page shows a swap waiting for approvers with its approval and current level ("Approval #n · Level 2"), not "Peer".
- Swaps exchanged early by this error before 3.31.120 keep an approval request that is still open; it is not repaired (owner
  decision). It is not listed anywhere, but when Shift Swap deadlines are set it can still send a reminder to its approver or an
  escalation notice to the administrators for a swap that is already done; those can be ignored.
- Notifications (internal): a notification without a recipient is no longer recorded as a failed save; the inbox boundary check also
  catches calls written with a leading backslash.
## 3.31.119
### All-or-nothing saves and cleanup (external review F12, F13, F14, F15, F10; design `docs/tasks/cleanup-integrity.md`)
Fixes to existing behaviour; no new setting, no database change.
- **An employee's shift change** (Employee Profile, Employees page) is saved all or nothing: a database error changes nothing ("The
  shift could not be saved"), so the days after a change are never left without a shift. Two people changing the same employee's shift
  at the same moment no longer overlap: the second waits, or is told to check the history and try again.
- **Moving someone under another manager** (Org chart, Excel import, a scheduled move, the Employees page): the new manager, the
  waiting requests and the history are saved together, and the new manager is told only once the move is saved. A failed save keeps the
  old manager (before, a failed write could leave the employee with no manager).
- **A scheduled move interrupted half way** no longer stays "applying" forever: it is done again once; interrupted again, or left from
  before this release, it shows under "Needs attention" as interrupted, for HR to dismiss or redo (owner decision). A second move for the
  same person cannot be scheduled while one is being done. A request step already decided keeps who decided it during a move.
- **Automatic attendance** (rules and Bulk Sign Out) uses the same per-employee lock and duplicate check as a Sign In / Out from the
  app: an automatic Sign Out at the moment the employee taps Sign Out, or two overlapping runs, record one event.
- **Deactivating** the plugin clears every scheduled event (also each break's reminders and the push batches), on every site of a
  network; **uninstalling** clears them and, when the data is deleted, also removes the Site Foreman role. Sites that deactivated or
  uninstalled before this release may keep old break reminders until the next deactivate; they do nothing.
- **Shift histories with a gap** left by a save that failed before this release are listed once in the Audit Log
  ("shift_history_gap") for HR to check; nothing is repaired automatically (owner decision). Changing the shift from the right day
  on the Employee Profile fixes it.
- The daily system health rows are rebuilt all or nothing (diagnostic data).
## 3.31.118
### Sign-in sessions (external review F04, F08; design `docs/tasks/sessions-integrity.md`)
Fixes to existing behaviour; no new setting, no database change.
- **Shared phones:** a Sign In / Out pressed with no network is kept on the phone with the account that pressed it, and is filed only for
  that account. Before, if someone else signed in on the same phone first, it was filed for them (with the first person's location).
  Logging out from the app removes it from the phone; a session that ended on its own keeps it until the same account signs in again.
  Notes kept by the app before this release have no account and are dropped (owner decision; the sign-in attempts log only).
- **The mobile app API never reports a session as ended when it was not:** a database error on sign-out, or on signing out a device from
  the list, answers 500 ("Something went wrong") instead of "signed out", and changes nothing; a retry says when it is done.
- **Sign-in never hands out tokens that were not saved:** the session and its tokens are saved together, or a database error answers
  500 and the earlier session of that app installation keeps working.
- **A password change during a database error:** the account is marked, so every app session from before the change is refused at once
  (DEVICE_REVOKED) and ended at its next use or by the daily cleanup, and it is in the Audit Log ("api_sessions_revoke_pending").
- With "Safer app sign-in refresh" on, a database error while ending the older tokens of a refresh or a reused session answers 500 and
  ends nothing; with it off, the refresh works exactly as before (owner decision).
- The API description documents the 500 answers; an app that gets 500 on sign-out retries up to 3 times, then removes its tokens.
## 3.31.117
### Attendance corrections and shift swaps (external review F06, F07, F05; design `docs/tasks/corrections-swap-integrity.md`)
Fixes to existing behaviour; no new setting, no database change.
- **The leave wins over overtime (owner decision 2026-10-21):** a leave day with nothing recorded can no longer be corrected by the
  employee, even with approved overtime that day (approving it put attendance and a leave on the same day). A day off or a public
  holiday with approved overtime can still be corrected, as in 3.31.115. A leave is read from the schedule, so a leave across a public
  holiday or written on a weekly day off counts as a leave too. A request already waiting on such a day is closed when it is approved (a rejection stays a rejection).
- **Requests approved before this release** on a leave day with approved overtime are not repaired automatically (owner decision): HR
  can find them in the Audit Log ("correction_approved" on a leave day) and correct the day by hand.
- **Closing a correction automatically** (its day became a leave, a holiday or a day off) is now all or nothing: the correction and its
  approval request change together, a database error changes nothing ("It could not be saved"), and a decision made at the same
  moment wins ("try again"). Its approval path says "Closed automatically" instead of "Withdrawn by the employee".
- **A correction waiting for HR can be withdrawn** from My requests (it failed with "Something went wrong" when an approval workflow was on).
- **Shift swaps:** the two days are written only if they are still as read, after the swap is claimed. A schedule saved at the same moment
  (a leave approved, the schedule grid, another swap) is no longer overwritten: the swap is refused ("The schedule changed …") and stays
  waiting, as when the schedule changed earlier (owner decision). Of two accepts at the same moment, the second is told it was decided.
## 3.31.116
### Payroll integrity (external review F11, F02, F01; design `docs/tasks/payroll-integrity.md`)
Fixes to existing behaviour; no new setting, no database change.
- **Working hours:** a save that is refused (a bad "from" day, or times wrong) now changes nothing; before, the grace period, the
  overnight setting and "absent after" were already saved. A change of the **grace period or the overnight setting on its own** is now
  dated like a change of the start and end times: past days keep the lateness and pay they had. Before, it changed every past day,
  also in payroll months not yet closed (closed months keep their payslips).
- **Times saved from a day before a change already saved for later** are refused ("New times are already saved from a later day"),
  for the company hours and for each shift (owner decision): pick that day or a later one.
- When a dated change follows an undated one, the days before keep the times they were counted with until now.
- **Closing payroll:** an advance instalment is never deducted twice. Two months closed at the same moment wait for each other (up to
  20 seconds, then "Payroll is being closed or reopened by someone else"); if an instalment was taken by another month in between,
  the close is undone and refused ("The month changed while it was being closed").
- **Reopening payroll** is all or nothing: the run, its payslips and the instalments it took are returned in one step; a database error
  changes nothing ("The month could not be reopened"), and a second reopen of the same month says it is not closed instead of reporting success.
- **Sites that changed the grace or overnight setting alone since 3.31.108:** that change applied to past days too and cannot be found
  afterwards, so it is not repaired automatically (owner decision). HR who know the day can fix it with two dated saves: the old value
  from the first affected day, then the new value from the day it really started. This works only when no dated change was saved after
  that day: a save from a day before a later saved change is refused (see above).
- The company hours form shows today's times, all four fields (it showed today's start and end with the grace and overnight of a change
  saved for a later day, and saving it as shown undid or refused that change). Saving it with the times unchanged (only "absent after")
  no longer writes the times. The same for the shifts: saving the list as shown (to rename a shift, for example) keeps a shift's change
  saved for a later day.
## 3.31.115
### Attendance corrections: no request on a day nobody works (owner decision 2026-10-20)
- "My recent days" no longer offers **Correct** on a leave day, a public holiday or a day off when nothing was recorded that day,
  and such a request is refused ("there is nothing to correct; ask HR if you worked that day"), from the app, the Web and the API.
  Approving one could have put attendance and a leave on the same day.
- A day like that **with** a Sign In or Sign Out (someone who came in on a holiday) can still be corrected as before.
- HR in wp-admin can still correct any day.
- **Owner decisions on the review's questions:** a day off or holiday with approved overtime can be corrected (the employee was
  expected to work); a day with no schedule at all stays correctable; a day before the employee joined (the day they were added, or
  their first recorded attendance if earlier) is refused; a request whose day has since become a leave, a holiday or a day off is
  closed when it is decided ("Closed automatically", its approval request cancelled, the employee told, the approver shown why),
  so a day never holds both attendance and a leave. Approved overtime counts only while the Overtime feature is on (as in the
  reports); the day an employee was added counts with one day of margin (the database clock may be UTC).
## 3.31.114
### Security: the app's sign-in refresh (switch, off by default)
Design and owner decisions: `docs/tasks/refresh-race.md`. Turned on in wp-admin → Features → Mobile app API → "Safer app sign-in refresh".
Off, the refresh works exactly as in 3.31.111.
- **The problem it fixes:** when a phone refreshed its sign-in three or more times at the same moment (an app and its extensions, or
  several requests waking up together), the third was taken for a stolen token and the phone was signed out; a database error
  (a lock timeout) also signed it out.
- **On:** within 30 seconds of its first use a refresh token is accepted up to 4 more times, each with its own new pair; a later or a
  6th use still ends the device session and is in the Audit Log as before. Every decision is one conditional database update, so
  requests at the same moment cannot both win. A database error answers 500 and never signs the phone out. A refresh during a logout or a
  password change answers DEVICE_REVOKED (not a theft in the Audit Log); a disabled account answers ACCOUNT_DISABLED. New tokens that
  could not be saved are never handed out, and the daily "api_refresh" Audit Log row is written once even for refreshes at the same moment.
- **Database:** a new column `ews_api_tokens.grace_uses` (added on upgrade; unused while the switch is off).
- **Contract:** `docs/api/openapi.yaml` (`/auth/refresh`): the rule above, a 500 response, and a 7th client rule (on a 500 or a network
  failure retry the same refresh token, at most 3 times within 30 seconds; never an older one).
- **Tests:** `tests/e2e_api_refresh_race.py`, with a second 6-worker server in CI so the refreshes really happen at the same moment.

## 3.31.113
### New: Mobile app API 1 (off by default)
First step of preparing Workforce One for the Android and iPhone apps: WordPress stays the backend and the admin, the apps use the REST API.
Nothing changes in any business process, permission or existing endpoint. Design and owner decisions: `docs/tasks/mobile-api-1.md`.
- **Switch:** Feature Configuration → Mobile app API (off by default). Off, the three new routes answer 403 `FORBIDDEN` with `details.reason: "disabled"`;
  `/meta`, `/me`, sign-in and the Web are unchanged.
- **`GET /me/bootstrap`:** the `/me` document (unchanged) plus the features (the same flags as `/meta`), the screens of the user's phone menu (the same
  items, order and labels as the Web's View Navigation, without links or badge counts) and facts about the site (time zone, today, working days).
- **`GET /me/schedule?from=&to=`:** the signed-in employee's own days: status, shift and times (ISO 8601 with the site's offset; an overnight shift ends the
  next day; shift history applies on every date) and branch (only where the Web shows one). Default: the Web's current week; at most 42 days.
- **`GET /attendance/today`:** the current work day (an overnight shift stays on the day it started), the Sign In / Out / break state and what could be done now.
  Built by `AttendanceService::today()`, which asks the same rules with the same facts as recording (shared fact builders), so the two cannot drift apart.
- **The employee is always the one of the token:** a parameter that names another person (`employee_id`, `employee`, `user_id`, `user`, `eid`) is refused with 400.
- **Contract:** `docs/api/openapi.yaml` (OpenAPI 3.1: every native v1 route, full schemas and examples for the new ones, the error codes, and the client rules for
  refreshing tokens); `tests/check_openapi.py` keeps it in step with the routes and the error codes, and validates every example.
- The employee's shift is read once per request (memoized, cleared when it is written), so 42 days cost the same queries as 7.
- Not in this release (on purpose): the app UI, recording Sign In/Out, requests and approvals, and the refresh-token concurrency fix (a separate security release).

## 3.31.112
### Faster: the two repeated queries the System health screen flagged
No change to what any screen shows, no new setting, no database change.
- **System health daily rollup:** the day's rows are written in a few multi-row inserts (100 a time) instead of one insert
  per route; a chunk that fails falls back to one row at a time, and a route seen twice in a release is written once.
- **My requests, My approvals and wp-admin → Requests:** the approval path of every request on the page (levels, names,
  waiting hours) is read with a handful of queries for the whole list instead of several per request. One request at a
  time (Advances, a single card) uses the same code, so the path shown is the same.
- The old warning about these queries on the System health screen goes away by itself within 7 days.

## 3.31.111
### Bug round (the list in docs/tasks/bug-review-2026-10.md)
- **Payroll** (owner's decisions): the deduction limit now covers attendance only (absence, late, early leave); unpaid
  leave is always deducted in full. A first or last month is paid by the month's real days (monthly pay ÷ days in the
  month × days worked), so 2 February and 2 March are treated alike. The payslip shows the rate actually used, and the
  limit as a credit line, so the lines add up to the net pay.
  **Upgrade note:** months that are not closed yet, and months that are reopened, are worked out again with these rules;
  closed months keep their saved payslips.
- **Approving your own request without a workflow:** a manager is refused unless the feature's setting allows it
  (overtime and leave use the workflow's rule "If the approver is the requester", now also shown when there is no
  workflow; Early Leave and Daily Workers have their own switch). Administrators still may; every self-decision is in the
  Audit Log. Defaults keep today's behaviour. The approval of a leave cancellation follows the same rule.
- **Daily Workers:** HR can no longer set today in wp-admin → Days before the site has saved it (it locked the foreman and
  the workers' own Sign In out); an invalid date for the payout PDF is refused.
- **Attendance corrections:** the monthly limit and the lists end the month on its real last day (no 31 February); a
  request that does not go through no longer leaves its photo on disk.
- **App login:** a normal WordPress 6.8 login no longer signs the user out of every phone; a refresh token used twice
  within 30 seconds is a retry, not theft; the per-account login limit counts the user name and the e-mail of one person
  together (whatever the spelling); the limit can see the real client address behind a proxy or CDN when
  `WORKFORCE_ONE_TRUSTED_PROXIES` is set in wp-config.php (off by default); a malformed request is 400, not 403.
- **App links:** menu links no longer carry another page's filters (site, start, dw_day…); the Tasks "Show all" choice
  survives a reload.
- Closed months' detail page uses the day divisor the month was closed with.

## 3.31.110
### New: System health (off by default)
Owner decisions 2026-10-19 (docs/tasks/system-health.md), mockup docs/mockups/system-health/. Turned on in
wp-admin → Features → System health. The data stays in this site's database; nothing is sent anywhere.

- **What it measures** for Workforce One's wp-admin pages, app views, actions, API routes and scheduled jobs: how
  long each takes (typical, slow 1 in 20, worst), database queries per load, peak memory, failed requests,
  PHP warnings and errors from the plugin's own code, and for each scheduled job its last run and whether it is
  late. Names carry no personal data: a page, a view, an action or a route, never a URL, a user or a value.
- **Queries:** from a share of requests (10% by default; always payroll close, exports and scheduled jobs) only the
  *shape* of a query is kept, with its literals removed, with the function it came from. A query repeated many
  times in one load (a loop doing one query per row) and a slow query are found this way.
- **Wp-admin → Settings → System health:** "Look at this first" (ranked: fatal errors, late or failed jobs, failed
  requests, slow pages, pages slower since a release, repeated queries, many queries, memory, new warnings), a
  table of pages and actions with a 14-day line (a dotted line marks a new version), one page in detail, scheduled
  jobs, queries, PHP errors, thresholds and "Delete collected data".
- **Alerts:** a notice on Workforce One pages and the Dashboard (hide for 7 days); an optional email (off by
  default, names and numbers only, new alerts only, at most 5 a day).
- **Cost:** one UPDATE per request at shutdown; about +1 query and a few milliseconds, measured in
  tests/e2e_system_health.py. Off, it adds nothing: no hook, no table, no cron.
- **Data kept:** hourly rows 7 days, daily rows 90 days (30, 90 or 180), query and error detail 30 days; a hard
  cap of 300,000 rows. Who sees it: site administrators (permission "View System Health"); on a network, super
  admins only.
- Not measured, on purpose: network and phone rendering time, and whether the site as a whole is reachable.
- **After an independent review of this release** (fixed before delivery):
  - A query shape could keep a long or odd value: a quoted value over about 10 KB, or a "#" or "--" inside a value, left
    the text in the stored shape. Strings and comments are now found in one pass, an open quote is a value, and a text
    that cannot be parsed is stored as a fixed mark, never as typed.
  - A fatal error was not recorded in wp-admin or on most pages, because WordPress ends the request inside its own
    shutdown function. It is now written from WordPress's fatal-error filter.
  - A PHP error message could keep an unquoted value or a server path (PHP 7 "Undefined index: …", exception traces).
  - A scheduled job is marked failed only by a PHP error or warning, not by a notice or a deprecation.
  - Other plugins' REST calls and actions are recorded only when sampled; sampling is forced for a heavy operation only
    for a signed-in person; a cron request writes only when one of the plugin's jobs ran, with that job's queries.
  - A "new PHP warning" is new once, not every day; the email names no function or file; a job is "late" only when it
    was late at two summaries in a row; the memory limit is the larger of the ordinary and the admin one.
  - The rollup is registered whenever the feature is on (and repairs the schema); a missing table or old schema version
    stops collecting and breaks nothing; days missed while cron was off are built; a day keeps the release it was built
    under; the row limit also stops query rows.
  - Saving Features while it is off writes no option; on a network only a super admin switches it; deactivating the
    plugin clears the rollup; the settings form unslashes its input.
- **After a second review** (fixed before delivery):
  - Jobs: the arguments of a scheduled job are kept apart (a hook run three times is three runs); queue jobs
    that wait for work show "Waits for work", not "never ran".
  - The speed histogram has 20 buckets, so a slow request is no longer hidden in the last bucket.
  - A release in the middle of a day gives one daily row per release, so "slower since the update" compares like with like.
  - Other plugins' routes get no slow, failure, regression or memory finding.
  - Memory is judged by the highest percentage of the limit seen in one request, not by an average.
  - The overhead of the collector is now measured in the tests (requests off, at 10% and at 100%).

## 3.31.109
### New: salary advances (approvals stage 5, off by default)
Owner decisions 2026-10-17 (docs/tasks/approvals.md), mockup docs/mockups/new-types/. Turned on in
wp-admin → Features → Salary advances.

- **Asking.** My requests → New request → **Salary advance**: the amount and the months to pay it
  back over, with what comes off each month as the person types. The limits are settings:
  - the most per advance, in months of salary (1 by default; basic + allowances on file today);
  - a fixed most (none by default);
  - up to 12 instalments;
  - one open advance at a time (on by default);
  - months with the company (none by default).
  Without a salary on file the type says so and has no form.
- **Deciding.** On the approval engine (Approval Workflows → Salary Advance). Never saved: the
  direct manager, then Finance. The card in My approvals shows the salary, the share of the limit,
  any advance still open, the last one and the time with the company. A waiting advance can be
  withdrawn from My requests.
- **Paying.** wp-admin → **Advances** (also for the Finance user of Approval Workflows with no other
  access): approved advances waiting to be paid, recorded with the day and how (cash or transfer).
  The instalments are planned from the month after, equal, the last one taking the rounding.
- **Paying back.** Each instalment is a deduction line in Payroll and on the payslip ("Advance
  instalment (1 of 4)"), taken once its month is closed. One month's instalment can move to after
  the last one (Advances page or the Payroll month), not once its month is closed.
- **Leaving.** Made inactive with an advance open: the Employees page says what is left; the rest
  comes off the pay of the last month, in one line.
- Amounts are not in the Audit Log. Tests: tests/e2e_advances.py, tests/unit/AdvancesTest.php.
- **After an independent review of this release** (all fixed before delivery):
  - An instalment now counts as taken only when the closed month's payslip carries it (`taken_run_id`,
    set inside the close transaction, released when the month is reopened). Before, it counted as taken
    as soon as its month was closed, so an instalment that missed the payslip (paid late, no salary that
    month, the feature switched off for a while) was written off silently. Such an instalment now comes
    off the next month computed, marked "due" with its month.
  - A rest taken from the last pay settles the instalments it covers, so an employee made active
    again is not charged twice.
  - Finance cannot record or move their own advance; an advance for someone who has left is not paid;
    moving an instalment to the end is limited per advance (a setting, once by default; 0 = no limit).
  - The Archive button warns about an advance still owed, like the Employees form; the Advances page
    marks employees who left.
  - Instalments are split in whole cents; an instalment is at least one cent and an advance at most
    9,999,999.99.
  - The Advances menu shows only to who may pay; the Advances page runs fewer queries.

## 3.31.108
### Fixed (owner report): changing an employee's shift changed old reports
Every report counted every past day with the shift the employee was on **now**: lateness, overtime,
early leave, payroll hours, the daily log, the Excel files. Owner decisions 2026-10-17, mockup
docs/mockups/shift-history/.

- **Shift periods per employee**, from a day to a day, the last one open.
  - A new period ends the one before on its own, so periods never overlap and leave no gap.
  - Changing the shift on the Employees page counts from today.
  - wp-admin → Employee Profile → **Shift history** lists the periods and changes the shift from any
    day:
    - a later day waits until then, and can be removed before it starts;
    - a past day is for HR only (to fix a mistake), and counts those days again. Closed payroll months
      do not change.
- **A shift's times have dates too.** Schedule Configuration asks from which day new times count
  (today by default), for the shifts and for the company working hours. The days before keep the old
  times; the page lists the dated times.
- **Every day is counted with the shift and the times of that day:** Sign In lateness, the reports
  and their Excel files, overtime, corrections, the Sign In / Out report, payroll.
- **The employee sees an upcoming change** on My Profile ("From 1 Nov: Evening").
- **On update:** every employee gets one period with their shift of now, from the beginning. Changes
  made before this version were not recorded, so they cannot be brought back. HR can add them by hand
  with a past day.

## 3.31.107
A substitute while a manager is away (approvals stage 4; owner decisions 2026-10-17, docs/tasks/approvals.md,
mockup docs/mockups/substitutes/). **Off by default** (wp-admin → Features → A substitute while a manager
is away); nothing changes until it is turned on.

### Added
- **While a manager is away, the requests that would wait for them wait for their substitute**, marked
  "for" the manager. This covers every request type (leave, cancellation, overtime, correction, swap,
  face reset):
  - new requests;
  - the next level of a request;
  - the ones already waiting when the absence starts.
- **Three ways to set one:**
  - **With a leave request.** A manager is asked "Who decides for you while you are away?". Their own
    manager and the managers in their department are suggested first. It starts when the leave is
    approved and stops if the leave is rejected, withdrawn or cancelled.
  - **"I'll be away" in My approvals**, with a start and an end date and time (a business trip, a
    course). The manager can end it or cancel it there.
  - **wp-admin → Substitutes (HR)**, for any manager. The page also lists every substitute with its
    status and how many requests it decided, and can end or cancel one.
- **On the substitute's side.** My approvals shows "Deciding for Mona Adel until …", and each card
  shows "For Mona Adel". A notification arrives when it is set and when it starts.
- **On the manager's side.**
  - They still see those requests, marked "With Sami while you are away", and can decide them (a
    setting).
  - When it ends, what still waits goes back to them (or stays with the substitute, a setting), and
    they are told what was decided.
- **The path in My requests and My approvals** shows "Sami Ali for Mona Adel".
- **Refusals:**
  - a manager as their own substitute;
  - a substitute who is away then (on leave, or with a substitute of their own);
  - a second substitute for the same time;
  - a person the "who can be a substitute" setting does not allow (any active employee / managers
    only / the same department).
- **A substitute's own request stays with the manager.** A request that moves up after its deadline
  moves up from the manager, not from the substitute.
- **Every change is in the Audit Log** (set, started, ended, cancelled).

## 3.31.106
### Fixed (owner report on 3.31.105)
- **My requests and My approvals were missing on the phone.** They were desktop-only by default, so the
  phone menu had no way to them. They now show under **More** on the phone. A site that already saved
  View Navigation gets them turned on once; an administrator can still hide them there.

## 3.31.105
"+ New request" on My requests (owner decisions 2026-10-16, mockup docs/mockups/new-request/). It uses the
same switch as My approvals and My requests (off by default).

### Added
- **"+ New request"** on My requests opens a sheet with every request the person can make: leave, early
  leave, overtime, attendance correction, shift swap and face reset. Picking one opens its form in the
  same sheet, with Back to the list; after sending, the app comes back to My requests with the new request
  in the list.
  - The forms are the ones on each page (same checks, balance, working days, limits); the forms on the
    Leave, Overtime, Schedule and Attendance pages stay.
  - A type the person can't use now shows why (no department for a swap, no working day in the next two
    weeks, a face reset already asked for).
  - Shift swap: pick the day, then a colleague from the same team or department (teammates first; never
    another department). Colleagues who can't swap that day, or already have a swap waiting with you, are
    shown but can't be picked.
  - Face reset is offered only when a face is registered.
- **Home shortcut** "New request" when the feature is on.

## 3.31.104
### Fixed (owner report on 3.31.103)
- **My requests → Withdraw** opened a blank page: it now comes back to My requests in the app.
- **"All"** on My requests (and on My approvals) kept the filter that was on, so it showed the same list.
- **Pressing Approve showed both Approve and Reject as working.** Only the pressed button shows it now;
  the others are still disabled until the page answers (every form of the app).
- My requests called a leave cancelled after approval, and an expired swap, "Withdrawn". Now: Withdrawn
  (by the employee before a decision), Cancelled, Expired.

## 3.31.103
My approvals and My requests (owner decisions 2026-10-16, docs/tasks/approvals.md, stage 3 of the
approval engine; mockup docs/mockups/my-approvals/). **Off by default** (wp-admin → Features → My
approvals and My requests); nothing changes until it is turned on.

### Added
- **My approvals** (app): every request waiting for the person's decision, of every type (leave, leave
  cancellation, overtime, attendance correction, shift swap after the colleague, face reset).
  - Each card shows who asked and what, "Level 2 of 3", how long it has waited in working hours, and
    "moved up from" when it came from another approver. Overdue requests are marked and listed first.
  - Details show the facts the approver needs (the days, the balance after, others in the department
    away, the reason) and the path, level by level.
  - A decision goes through the request's own handler (the same rules, notifications and Audit Log as
    its page) and comes back here. Face reset is decided on its wp-admin page, linked from the card.
  - Administrators also see the levels waiting for them (nobody else to decide them).
  - **Select** approves several at once, up to 20; rejecting stays one at a time.
  - The menu item shows how many wait, the home page has a card, and the Leave, Overtime, Corrections
    and Schedule pages link to it above their own lists, which stay.
- **My requests** (app): the employee's leave, overtime, corrections and swaps, newest first, each with
  who decides it and where it is, and the reason of a rejection. A leave, overtime or correction still
  waiting can be **withdrawn**: the leave's days are no longer reserved, and its approval is closed.
- **Approval Workflows, per type:** "A reason is needed to reject" (by default only Attendance
  Correction, as before) and "Mark it overdue after N working hours" (0 = the reminder time, or 24).
  An administrator deciding on the Requests Hub is not asked for a reason.

## 3.31.102
### Fixed
- **Requests Hub, leave and overtime: a decision is all or nothing.** The approval and the request itself
  (the leave's status and balance, the overtime's status) are saved together. Before, a failure in
  between could keep the approval while the leave stayed Pending with its balance unchanged, or the other
  way round.
- Administrators are told that a request waits for them only once it is saved: a request rolled back by
  its module no longer sends them a message.
- A leave level waiting for administrators no longer tries to message "no approver" (user 0).

## 3.31.101
### Fixed
- **A request is never refused because a level has nobody to decide it.** Before, someone without a
  manager (the owner, the general manager, a new employee) could not ask for leave, an attendance
  correction or overtime when a level was "Direct manager": they saw "The approval could not be recorded.
  Please try again". Now a level with nobody to decide it (no manager, no department or team manager, HR
  or Finance not set, an approver without a WordPress user) is skipped and the next level decides; when it
  was the last level, administrators decide it and are told (wp-admin → Requests Hub). The Org chart
  already said so for people without a manager. A shift swap still needs its colleague.

## 3.31.100
The approval engine (owner decisions 2026-10-14, docs/tasks/approvals.md, stage 2). Nothing changes
until a workflow is changed: the saved modes, approvers and the Own requests choice work as before,
and nobody is reminded or moved up until hours are set. Database: `ews_approval_workflow_steps.min_amount`,
`ews_approval_steps` (skip_reason, pending_since, reminded_at, escalations, escalated_from_wp_user_id).

### Added
- **Up to four levels in every request type** (Leave, Overtime, Attendance Correction, Shift Swap after
  the colleague, Face Reset): Levels 1, 2 and 3, or Levels 1 to 4, besides the one or two before.
- **New approvers:** the manager's manager, the department manager, HR and Finance (wp-admin → Approval
  Workflows → HR, Finance and the working day). When one of these has nobody for an employee (the top of
  the chart, a department without a manager, HR or Finance not set), administrators decide that level
  instead of the request being refused; the older approvers still refuse it, as before (changed in 3.31.101).
- **A condition per level** for Leave (days) and Overtime (hours): "only if above N"; otherwise the level
  is skipped. A request that no level applies to is approved at once.
- **If the approver is the requester:** they decide it (as before when allowed), it goes to the next level
  (administrators when there is none), or it goes to administrators (as before when not allowed).
- **If nobody decides:** remind the approver after N working hours, and move the request up after M:
  to the approver's own manager, or to the administrators when they have none. Working hours are the
  working day's hours (09:00–17:00 by default) on the working days. The first approver is told, the new
  one too, and the Audit Log keeps every move. Hourly job `ews_approvals_tick`.
- The Approval Workflows page: the request types with their approval and deadlines at the top, a
  numbered card per level, and the path the request takes, updated as you choose.

### Changed
- The Supervisor Relationships rows wrap on a phone instead of running off the screen.

## 3.31.99
Leave types, planned and unplanned (owner decisions 2026-10-14, docs/tasks/approvals.md, stage 1 of the
approval engine). Nothing changes until a leave type is changed: every type stays planned with nothing
carried over, as before. Database: `ews_leave_types` (kind, after_days, carry_mode, carry_max),
`ews_leave_balances.carried`.

### Added
- **Planned / unplanned per leave type** (wp-admin → Leaves). Planned leave is asked before its day
  starts (from tomorrow), as every leave was. Unplanned leave (sick, emergency) can be asked on its
  own, on the day or up to the days the type allows after it (0 = on the day only, at most 60); it uses
  its own balance. A request later than that is refused with its own message.
- **Left at year end per leave type:** not carried over (the default), all carried over, or carried
  over up to a number of days. The balance renews every 1 January; the carried days are kept apart, so
  a year's own days are never added up year after year.
- The app's Request Leave form: the dates start at the first day the chosen type allows, and a line
  says whether it is planned or unplanned and how late it can be asked.
- Leave type changes are in the Audit Log with the new rules.

## 3.31.98
Organization chart, stage 3 (owner decisions 2026-10-14, docs/tasks/org-chart.md): moving people, the
managers file in Excel, Needs attention. Everything is part of the Org chart (off by default).
Database: new table `ews_org_moves` (the history of moves).

### Added
- **Move** (Org chart → a person → Move, or "Set manager" under Needs attention): a new manager or none,
  from a date, and a reason kept in the Audit Log. The dialog says, before saving, that the people under
  them move with them and how many approvals waiting for the current manager go to the new one; it
  refuses a manager who reports to them, or the manager they already have.
  - Approvals waiting for the old manager (their open requests, at any level) now wait for the new
    manager, who is told. Approvals already decided keep who decided them.
  - A date after today is a **scheduled move**, done on that day (the daily job, and at the latest
    within an hour of the first visit). Scheduled moves are listed and can be cancelled. One that can
    no longer be done on its day (the employee or new manager archived, or it would make a loop) is
    not done and shows under Needs attention.
  - Every move is kept: each person's last moves (date, from → to, reason, where it was made) are in
    their panel.
  - While the chart is on, a supervisor changed on the Employees page is a move too (from today, no
    reason), with the waiting approvals moved.
- **Excel**: Export (every active employee: ID, name, domain name, job title, department, manager ID,
  name and domain name, with a "How to import" sheet). Import the changed file (.xlsx, or .csv with
  commas or semicolons): a preview of every new manager and job title, and every row that cannot be used
  and why (unknown or archived employee or manager, twice in the file, their own manager, or a loop,
  checked with every other change in the file), before anything is saved; then saved as moves from the
  chosen date with the chosen reason. A file can reorder people in any row order.
- **Needs attention**: people without a manager, people whose manager was archived (with who it was),
  managers going round in a circle in old data, and scheduled moves that could not be done, each with
  the way to fix it.

## 3.31.97
Organization chart, stage 2 (owner-approved mockup docs/mockups/org-chart/, docs/tasks/org-chart.md).
**Off by default** (Feature Configuration → Organization Chart). Database: `ews_employees.job_title`.

### Added
- **wp-admin → People → Org chart**: the chart built on each employee's Direct Supervisor (nothing
  entered twice). Counts (in the chart, managers, levels, without a manager), the people without a
  manager with a link to set one, managers with more direct reports than the chosen limit, a search
  that opens the branches down to each match, a person panel (department, manager, direct reports,
  everyone under them, the reporting line, open profile, change manager), zoom. Each branch is drawn
  when it is opened, so a large company stays fast. Arabic reads from the right; a phone browses one
  person at a time.
- **The app → My team** (menu item, desktop): the reporting line above, the direct reports, the
  teammates; tap anyone to go to them. Who may open it: administrators and managers, or everyone
  (setting); what an employee sees: their line, teammates and the people under them, or the whole
  company (setting).
- **Job title** on the Employees page while the chart is on (titles in use suggested); can be made
  required when adding an employee.
- Feature Configuration → Organization Chart: on/off, who sees it, what an employee sees, flag a
  manager with more than N direct reports (default 8), job title required. Changes go to the Audit Log.

### Changed
- A supervisor is refused when they report to the employee at any level (before: only two people
  supervising each other). A loop already in old data is shown as people without a manager.
- `employee_picture_url()` moved to People (modular monolith); boundary baseline lowered.

## 3.31.96
Modular monolith, step 2 (docs/architecture/modules.md): People owns the employees table. No change in
behaviour or in the database.

### Changed
- People has functions for the other modules (`includes/trait-employees.php`): an employee by id or by
  user, active or not, the name, the WordPress user, in a department, the active list, the active ids,
  users and counts. 62 places in 30 other files used the table directly and now ask People; the rest
  are joins that put the employee's name next to rows in lists and reports, for a later step.
- `tests/check_modules.py` counts calls to a module's public functions (its `api` in
  `docs/architecture/modules.json`) as allowed. Crossings: 295 → 239 uses of another module's table.

## 3.31.95
Choose the page each kind of notification opens (owner's request, mockup docs/mockups/notification-links/).
No database change.

### Added
- **Notification Settings → Opens** (wp-admin, Notification Policy): for each kind of notification, the
  page it opens from the phone and from the app's Notifications page. "Recommended" (the default) is
  the list agreed in 3.31.94 and shows what it opens; it opens the exact item when there is one (the
  task, the presence check, the Sign Out form for that day). Another app page (Home, Schedule, Sign
  In / Out, Leave, Overtime, Corrections, Tasks, My Pay, My Profile, Polls, Presence, Notifications)
  opens that page only. "A link…" takes a link on this site only; one to another site is refused and
  the page says so. Someone who may not open the chosen page still sees the notification on the
  Notifications page. Smart Nudges keep their own place per reminder. Applies to notifications sent
  from then on; changes are in the Audit Log (`notification_links_update`), the choices in Settings
  Overview (`ews_notification_links`).
- **Sign Out reminder** has its own row in Notification Settings (it shared Attendance Corrections'):
  its own In-App / Push switches and Opens. A site that had set the corrections switches keeps them for
  the reminder.

### Tests
- `tests/e2e_notification_links.py` (29): the Opens column, saving (a link elsewhere refused, the Audit
  Log), a choice used from the phone and the list, Recommended unchanged, the Sign Out reminder.
- `tests/unit/NotificationLinksTest.php`: the choices, links on this site only, applying a choice.

## 3.31.94
Where each notification takes its reader (owner-approved list), and the app is named Workforce One.
Database: column `ews_notifications.link` (schema 3.31.94).

### Changed
- **The app is named Workforce One** (was Employee Hub): the name under the icon, the offline screen
  and the app info in the API. The app's id is unchanged, so installed apps stay the same app (an iPhone
  keeps the name it was installed with until the app is added again).
- **A notification opens the same page from the phone and from the Notifications page**, saved with
  the notification (`link`). Without a link of its own it opens the app page of its kind
  (`src/Notifications/Links.php`):
  - Schedule: schedule changes (they opened the Notifications page) and shift swaps, including swaps to
    approve (they opened Home);
  - Leave: leave, its cancellation and early leave, decisions and requests to approve (some opened Home);
  - Corrections, My Pay, My Profile (achievements; Kudos when People is off), Polls, Presence, My sites,
    the attendance planner (office minimum), and the task's details for a task.
- **No more white WordPress pages.** A link into wp-admin (Face Reset Requests, Daily Workers' changes,
  the Sign In / Out report for refused Sign Ins, the Requests Hub) is kept only for someone who may
  open that page; anyone else gets the app's Notifications page with the notification shown. An app
  page that needs a permission (the attendance planner) does the same.
- **Opened from the phone, a notification is marked read.**
- **Refused Sign In, new polls and presence checks reach the phone**: they were missing from the
  Notifications settings, so they were never pushed. Now listed there, pushed by default.

### Fixed
- Opening a notification from the list without one (or one that is gone) ended on an error page.
- Smart reminders sent by the cron job linked to `wp-cron.php?ews_view=…` (a white page); the test
  push from Smart Nudges linked into wp-admin. Both now open the app.

### Tests
- New `tests/e2e_notification_links.py` (17, in CI): every kind of notification, followed as its
  reader, from the phone and from the list; never a white page; marked read; the open handler.
- New `tests/unit/NotificationLinksTest.php`; `e2e_pwa` and `ManifestTest` check the new name.

## 3.31.93
The installed app's own offline screen instead of the browser's blank page (off until turned on in
Features, owner-approved mockup docs/mockups/offline-page/). No database change.

### Added
- **Offline screen** (Features → Installed App: Offline Screen, off by default). When an app page cannot
  be loaded, the installed app shows its own screen, in English:
  - **No internet** ("No internet connection"), with the employee's schedule for today and the days
    after it, as last seen with the internet on;
  - **The server not responding** ("Workforce One is not responding": the internet works, the server
    does not). It is shown when opening a page meets no network, a server error, or no answer within
    the set time (20 seconds by default, 5 to 60). A Sign In / Out form is never timed out, as the
    server may still record it: only no network or a server down (502/503/504) shows the screen;
  - **Sign In / Out pressed with no connection** ("You are not signed in", with the time of the press
    and a clock), using the note kept by Refused Sign In Attempts (3.31.92);
  - **Back online**: the screen checks every 5 seconds and opens the app again by itself; the app then
    says "You are back online", or that the Sign In / Out of 8:04 was sent to the manager.
- **Every text on the screen can be changed** in Features (badge, title, message and button of each
  state, the schedule card's words, the "back online" messages), each with "Reset to default"; an empty
  box uses the default. `{time}`, `{action}` and `{updated}` are filled in. Also: the time to wait for
  the server, the schedule card and the "keep the app open" note can be turned off. A live preview of
  the real page, with sample data, follows what is typed. The app's name and colour are the ones on its
  icon. Changes are written to the Audit Log (`offline_screen_update`).
- The screen's page (`?ews_pwa=offline`) holds no employee data and is the same for everyone; the
  service worker keeps it with the app's files and fetches it again when a text changes (the page's
  revision is part of the service worker). The schedule is kept on the phone only while the screen and
  its schedule card are on, and is removed when nobody is signed in on the app page.
- Tests: `tests/e2e_offline_screen.py` (settings, page, service worker, preview access),
  `tests/offline_browser.js` (Chromium with the service worker: no internet, Sign In pressed, server
  down, slow server, back online, a changed text, logout, the preview), `tests/unit/OfflineScreenTest.php`.

## 3.31.92
Sign In evidence (two features, both off until turned on in Features, owner-approved mockups
docs/mockups/signin-attempts/ and face-photo/), the IP in the Sign In / Out Report, and the last four
fixes from the second code review (items 10–13). Database: table `ews_signin_attempts`, column
`ews_time_logs.photo_key` (schema 3.31.92).

### Added
- **Refused Sign In attempts** (Features → Refused Sign In Attempts, off by default): every Sign In /
  Out the app refuses is kept with the reason, the time, where the phone was and how far, the device
  ("iPhone · Safari") and the IP; face checks too (matched or not). In Sign In / Out: "Show" recorded /
  refused / both, refused rows marked with the reason, a summary by employee, **Record it manually**
  (the add form filled in with the employee, the event and the time), and each employee's day as a
  timeline (click the name). The department's managers are told when one employee is refused N times
  in a day (3 by default; 0 = never). Kept 60 days by default.
- **A Sign In pressed with no network**: the phone notes it when the button is pressed and sends it the
  next time the app opens. Shown as "Did not reach the server", apart from records and never counted as
  attendance. Its time is counted from the server's clock when the page opened plus the time since
  (changing the phone's clock does not move it); the phone's own time is kept and a gap of more than 2
  minutes is shown ("the phone's clock was off by 47 min"). One that did reach the server is not kept
  again; at most 5 a day per employee.
- **Photo with Face Sign In** (Features → Face Verification, off by default; needs Face Sign In): a small
  photo from the same camera frame as the face check is kept with the Sign In / Out, and with a refused
  face check. Seen by HR and the employee's department manager, or HR only; every opening is in the
  Audit Log; never stored by the browser. Kept 30 days by default. The camera screen tells the employee.
  Stored as a private file (trait-private-files.php: the direct-link check and WFO_PRIVATE_DIR cover it).
- **The IP of each record** in the Sign In / Out Report and its CSV (it was saved, never shown).
- **In the Audit Log too** (owner's request): `signin_refused` (who, Sign In / Out, why, device, IP),
  `face_check_failed`, and `signin_not_reached` (the real time from the server's clock, what the phone
  said, and the gap when its clock was changed). A matched face check is not written there.

### Fixed
- **Service worker** (10): on update it deleted every cache of the site, including other apps' on the
  same domain. Only its own older caches now.
- **Database update** (11): it was marked done even when a table or a column could not be created. Each
  step's database errors are collected and the core tables and later columns are checked; on a failure
  it is not marked done, it is tried again after 10 minutes, and administrators see what failed.
- **Overnight shifts** (12): an administrator could not add a Sign Out after midnight on the Sign In /
  Out Report ("must be on the Work Date"); for a shift that ends after midnight the next calendar day
  is allowed. A correction could also add a Sign Out later than now on such a shift.
- **Overtime after an overnight shift** (13): a window after a 22:00–06:00 shift (06:00–08:00) was put
  before the shift on the same day and never counted as worked. It is now the next morning.

### Tests
- New `tests/e2e_signin_evidence.py` (48), in CI. `e2e_schema` (an update that fails), `e2e_pwa`
  (caches), `e2e_time_report` (IP). Unit: `SignInEvidenceTest`, `DeviceLabelTest`, `SchemaCheckTest`,
  `DayMetricsOvernightOvertimeTest`, overnight cases in `ManualRecordRulesTest` and `CorrectionRulesTest`.

## 3.31.91
Security fixes from the second code review (docs/tasks/bug-review-2026-10.md, items 1, 2, 6, 14, 17). No
database change. The photo kept with each Face Sign In (the owner's decision for item 1) is a mockup
waiting for approval (docs/mockups/face-photo/), not in this release.

### Fixed
- **Face Sign In replay.** The browser works out the face descriptor, so one recorded once could be sent
  again to sign in. Now each verification needs a single-use code from the server (new route
  `GET /face/challenge`, valid 2 minutes, asked for by the page right before the check), and a
  descriptor already seen (the enrolled one, or one accepted in the last 30 days) is refused like a
  mismatch and written to the Audit Log ("face_replay"). Two live captures are never that close. The
  recent descriptors are kept encrypted and deleted with the face.
- **Private files on servers that ignore .htaccess (Nginx).** Correction photos, task files and daily
  workers' photos are checked once a week (and on "Check again"): when one opens by a direct link, an
  administrator sees a warning on Workforce One pages with the Nginx rule to add, or the option to set
  `WFO_PRIVATE_DIR` in wp-config.php. With that set, new files go there and older ones are moved there
  (the move is in the Audit Log); uninstall removes them there too. By default files stay in uploads, so
  site backups keep them.
- **Two leave requests sent at the same moment** could both pass the overlap and balance checks. Leave is
  saved under a per-employee lock; inside the transaction the overlap is checked again and the days are
  reserved only while the balance has them (a conditional update). The same for HR recording a leave.
- **Two overtime requests sent at the same moment** could both pass the overlap check (minutes counted
  twice). Overtime is saved under a per-employee lock and checked again after the insert.
- **Private photos stayed in the browser's cache** after logging out or losing access (and a replaced
  photo showed old for a day). Photos are sent with `no-store`, and logging out sends
  `Clear-Site-Data: "cache"` (the cache only: the installed app and push notifications stay).

### Tests
- New `tests/e2e_request_races.py` (12) and `tests/e2e_private_files.py` (14), in CI.
- `e2e_api_foundation`: challenge and replay checks; the Face tests send live-like descriptors and a
  challenge. Unit: `FaceReplayTest`.

## 3.31.90
Money and permission fixes from the second code review (docs/tasks/bug-review-2026-10.md, items 3, 4, 5,
7, 8, 9, 15, 16). Database: a new employee column, `last_working_day`.

### Fixed
- **Closing a payroll month is all or nothing.** The run and every payslip are saved in one transaction;
  if one payslip cannot be saved nothing is closed and the page says so ("try again"). Before, the month
  could be left closed with payslips missing.
- **An archived employee is paid up to their last working day.** Archive now asks for the last working
  day (today suggested). Payroll includes an archived employee in every month not closed yet up to that
  day, paid for the days to it (day value × days, as for a mid-month start), and days after it are not
  counted. The payroll list marks them "Archived · last working day …"; payslip, PDF and Excel show
  "Paid from … to …". Employees archived before this version have no last working day: when they signed
  in during a month, Payroll names them in a warning until it is set (Employees → Inactive → Last
  working day).
- **Sign In / Out Report: a manager sees and changes their own department only** (list, add / edit,
  Reset Day, CSV), archived employees included. Administrators see everyone. A manager without a
  department sees nothing.
- **Daily workers payout**: every line and every day link is checked; the first failure undoes the
  payout and removes its photo. The payout is worked out again under a lock, so an advance is deducted
  once even when two payouts are saved at the same moment, and a change approved in between is either
  in the payout or refused.
- **Daily workers change approved after the day was paid**: refused ("already paid"); the day changes
  only while it is still unpaid, in one transaction. Days set in wp-admin take the same lock.
- **Correction carried to the next payroll month**: added once (a retry never adds it twice); when the
  adjustment cannot be saved the correction says "NOT CARRIED" and the Audit Log asks HR to add it by
  hand, instead of saying it was carried.
- **Push after switching accounts on the same phone**: the app re-saves the device for the account now
  signed in, at once (before, it stayed with the previous account for up to 3 days). Logging out alone
  changes nothing: the phone keeps receiving the last account's notifications (owner's decision).

### Tests
- New `tests/e2e_money_safety.py` (28): payroll close with a payslip that fails, archived employee pay,
  department scope of the report, correction carry-over. Writes are made to fail on purpose with
  `tests/e2e_break_writes.php` (copied into mu-plugins only while a check needs it).
- `tests/e2e_daily_workers.py`: a payout line that fails, a change approved after the payout.
- `tests/push_sync_browser.js`: account switch on the same phone (15 checks).
- Unit: last working day in `PayCalculator`.

## 3.31.89
Approval Workflows: what is really in force, and Shift Swap approvals. No database change.

### Fixed
- **"No approval" was shown for workflows that were never saved, while something else applied.** A
  workflow is created inactive; until its card is saved each module uses its own rule (Attendance
  Correction and Overtime: managers with Manage Time decide; Face Reset: Manage Settings), which is not
  what "No approval" does once saved. A card never saved now says "Not set yet" and what happens until
  it is saved.
- The note about the workflows not in use said managers decide Shift Swaps; it is Early Leave only now
  (managers with Manage Time in the app, administrators on the Requests Hub).

### Added
- **Attendance Correction card**: which requests go to HR whatever the mode (a Sign In moved earlier,
  above the monthly limit), from Attendance Corrections → Settings, with a link there.
- **Shift Swap approvals.** Approval Workflows → Shift Swap: "Colleague only" (as before: the days are
  swapped when the colleague accepts), "Colleague, then Level 1" or "Colleague, then Level 1 + Level 2".
  With levels, an accepted swap waits for approval (both see it in its own "Waiting for approval" group); the
  approver gets a notification and decides in App → Schedule ("To approve"); the days are swapped only
  when the last level approves, and only if neither schedule changed. A rejection closes it and tells
  both. Administrators can still decide it on the Requests Hub (the approval request is closed too).
  No second request for the same day while one waits.

### Tests
- tests/e2e_swap.py (37), tests/e2e_approvals.py (35).

## 3.31.88
wp-admin menu in sections (owner-approved mockup, docs/mockups/admin-menu/). No database change.

### Changed
- **The menu is "Workforce One" with 8 sections instead of 32 items**: Home, People, Attendance,
  Requests, Schedule & places, Pay, Engagement, Settings. Each section opens its first page, and every
  page of a section shows the section's pages as tabs at the top (none for a section with one page).
  The section of the page being shown stays highlighted, also for pages opened from another page (an
  employee's profile is under People → Employees).
- **Every page keeps its address and its permission.** Old links, bookmarks and links in emails and
  notifications still open the same page, now inside its section. A person sees only the sections and
  tabs they may open (a manager allowed only Sign In / Out and reports sees Home and Attendance).
- **A tab whose feature is off is not shown** (Tasks, Recognition, Face resets; Corrections and Daily
  workers as before); its page still opens from a link.
- Section and tab names are translated (Arabic).

### Tests
- tests/unit/AdminNavTest.php; tests/e2e_admin_nav.py (18 checks, in CI).

## 3.31.87
Push notifications that stopped reaching some employees. No database change.

### Fixed
- **A notification was dropped if the phone did not take it within 5 minutes.** Every push was sent
  with `TTL: 300`, so a phone asleep in a pocket, in battery saving or briefly offline never got it.
  Now the push service keeps it for a day (`TTL: 86400`) and delivers it with high urgency.
- **Push stopped for good when the browser renewed the subscription.** Browsers replace a
  subscription from time to time (and after an update, a reinstall or cleared data); the server only
  learned of a subscription when the user pressed "Enable", kept sending to the old one, got "gone"
  (410) and removed it, while the phone still showed notifications as on. Now:
  - the service worker handles `pushsubscriptionchange`: it subscribes again and reports the new
    subscription (new action `ews_push_resubscribe`; no login needed, the old endpoint is the proof;
    an unknown old endpoint changes nothing);
  - the app re-saves its subscription by itself when permission is granted: every 3 days, 1 to 5
    minutes after it opens (at random, so it never adds to the rush at shift start), or at once when the
    server has no device for the user;
  - a subscription made with other server keys (the site's push keys were renewed) is replaced instead
    of reused, which could never receive;
  - turning push off on a device is remembered, so the app does not turn it back on.

### Tests
- tests/e2e_push.py: renewed subscription keeps the device and user, unknown / private / missing old
  endpoint refused, one row per endpoint, the app page and service worker carry the sync, TTL a day.
- tests/push_sync_browser.js (Chromium, in CI): saved at once when the server has none, not again
  within 3 days, then after a 1–5 minute wait; off is kept; a subscription with other keys is replaced.

## 3.31.86
Review of 3.31.78–3.31.85. No database change.

### Fixed
- **An earlier day of a site opened "Page not found"** (App → My sites → ‹): the link used `?day=`,
  which WordPress reads as a date archive. It is now `?dw_day=`. wp-admin → Daily Workers → Days is
  not affected.
- **Daily workers test (CI)**: the Paid form is shown only once a period can be paid (3.31.83), so the
  test took its nonce from a form that was not on the page and failed on every day but the period's
  last. It now asks for the nonce directly, and checks that an earlier day is a page, not a 404.

## 3.31.85
Daily workers: earlier days. No database change.

### Added
- **Earlier days in the app.** A site's day sheet has ‹ Today › arrows: an earlier day shows as it was
  recorded (workers, marks, extra hours, cost, group photo), read-only. A wrong day is fixed with
  "Ask to change" (⋮), the same request a manager approves in Changes. Before, the page showed today
  only, so an earlier day could not even be asked to change.
- **wp-admin → Daily Workers → Days.** HR picks a site and a day (today or earlier) and sets each
  worker's attendance and extra hours: a day the foreman did not record (no position or photo; the
  app shows "Set by … in wp-admin"), or a correction. A reason is required; every changed worker gets
  an approved entry in Changes ("Not recorded → Present", by whom, why) and the Audit Log. A paid
  period, a day recorded at another site and a day with a change waiting cannot be set there.

## 3.31.84
### Fixed
- **Day sheet and payout pages were slow, and a photo could not be opened on a phone.** The small photo
  on the page was the full camera photo (often several MB), sent as a download with caching turned
  off, so it was fetched again on every visit; tapping it opened a download, which the installed app
  on phones ignores. Now:
  - the page shows a small copy (made the first time it is asked for, also for photos already saved);
  - photos are sent to be shown, not downloaded, and the browser keeps them for a day;
  - a new photo is stored at most 2000 px on its long side (still sharp for a signed sheet), upright;
  - tapping a photo opens it over the page (day sheet, signed payout sheet, a correction's photo).

## 3.31.83
Daily workers review. No database change.

### Fixed
- **The day sheet could not be sent from a browser** ("Confirm the day" did nothing; the same for a
  worker's "I am at the site"): the page reads the GPS first and then sends the form again, and the
  app's double-submit guard counted the first try and blocked the real send. The guard now runs after
  each form's own handlers and ignores a send that a handler held back (also for confirmations).
- **Paying a period before it ended locked the rest of it**: paying a week on Wednesday made Thursday's
  and Friday's sheets (and self sign-ins) fail with "This period is paid and locked". A period is now
  paid on its last day or later, and on its last day only after that day's sheet is saved; the Payout
  page says so instead of showing the Paid button.
- **Worker sign-in (mobile + PIN)**: the 5-tries limit was per phone *and* network, so trying from
  several networks could go on. A mobile number is now also locked after 10 wrong PINs in 15 minutes.
- **Advances** can be recorded only for a worker of that site (there today, or with unpaid days there).
- **A site whose work location was switched off** no longer breaks "My sites" when opened from an old link.
- **The worker's page** shows what the next payout will hand over (unpaid days less advances not yet
  deducted), not the days alone.
- A change decision other than approve / reject is refused.
- Going back to the day sheet in the browser reads the position again before the next send.

### Changed
- Neutral wording for workers: "The worker is in today's list for this site", "self sign-in",
  "Days at the old site stay in the worker's history…", and the others that said he / his / him.

## 3.31.82
### Fixed
- **A popup on every page after Daily Workers** ("Worker added", "Day sheet saved", "Worker moved"…) and
  after a few other forms (Overtime updated / rejected, Kudos sent, Polls): the result stayed in the
  address and the menu links kept it. The menu links and the address now drop any one-time result of a
  form (a key ending in _error, _sent, _done, _saved, _added…), in one place, so a new feature cannot
  forget it again.

## 3.31.81
### Changed
- **Face Sign In off means no Face card.** With "Face Verification for Sign In" off (Feature
  Configuration), Sign In / Out no longer shows the Face Sign In card ("available but currently
  optional"), its camera dialog or the "Face check" line. Turning it back on shows them again; enrolled
  faces are kept.

## 3.31.80
### Changed
- **A correction request offers only what fits the day.** Before, every enabled kind could be picked for
  any day and the request was refused only after sending (e.g. "Forgot Sign Out" on a day that has a
  Sign Out). Now: Forgot Sign Out needs a Sign In and no Sign Out, Forgot Sign In needs no Sign In,
  Whole day missing needs neither, Wrong time needs a recorded time (and only that time can be chosen).
  The others are greyed out, and the first that fits is chosen.
- **"Correct" only on days that can be corrected.** A day where no enabled kind fits (with only the two
  "Forgot" kinds on, a complete day) has no button, and is "nothing to correct" in the form's day list.
  If no day fits, the form says so and Send is off. The server still refuses anything that does not fit.
- API `GET corrections/days`: each day has `kinds`; `can_request` is false when none fit.

## 3.31.79
### Fixed
- **Sign In / Out layout**: "My recent days" sat against the left edge and was wider than the cards above
  and below it (the app's `.wfo-app .wfo-panel{margin:0}` overrode its centring). It is now centred at
  the same 760px width.

## 3.31.78
Two fixes in the employee app. No database change.

### Fixed
- **Approve / Reject did nothing useful** (Corrections, and every app form with Approve / Reject buttons):
  the double-submit guard disabled the clicked button before the browser read it, so the choice
  (`decision=approve`) was not sent and the page answered "Something went wrong". The clicked button's
  value is now carried in a hidden field.
- **A corrections pop-up on every page**: after a request or a decision, the result (`cx_error`, `cx_done`,
  `cx_sent`) stayed in the address, and the menu links kept it, so "Not saved" came back on each page.
  The menu links and the address now drop it, as they already did for Leave, Overtime and the others.
- **"My recent days" said "On time" for a day with no Sign In** (Sign In / Out): only a day with a Sign In
  is "On time"; otherwise the day says why none was needed: Not scheduled, On leave, the holiday,
  Day off, Not signed in yet, or the planned status (a business trip). "none" is red only on a day that
  needs a correction.

## 3.31.77
Office minimum (owner-approved mockups, docs/mockups/office-minimum/): a fixed number of people planned
in the office every working day, for the whole company. Whoever sets the schedule is warned, never
blocked. Off by default: Feature Configuration → Office Minimum. No database change.

### Added
- **Attendance page**: under each day "in the office / minimum" (red when below, green otherwise),
  also in the "Set… for the whole day" row; it updates live while cells are changed, before saving.
  A card above the grid lists only the days below the minimum ("This is only a warning: the schedule
  still saves"). Saving shows nothing extra.
- **Teams on a short day** (a sheet from the card): each team's share, how many it has in the office and
  how many it is short or above, biggest shortfall first, with who could come in (people working from
  home that day, never people on leave). A team's share is proportional to its size, rounded (largest
  remainder) so the shares add up to exactly the minimum; people in no team share one line.
- **Approving leave** (App → Leave): when approval would leave a day below the minimum, the manager sees
  "Approving makes Thu 15 Oct 9 of 12 in the office" and the employee's team against its share. Only a
  warning; the buttons stay.
- **Weekly reminder** (on by default when the feature is on; day and time in the settings): schedule
  managers get a notification with next week's days below the minimum, once a week. New notification
  category "Office minimum".
- **Feature Configuration → Office Minimum**: the switch, the minimum, a different number per weekday
  (empty = the minimum, 0 = no minimum that day), which statuses count as in the office (Office by
  default; business trips are not counted unless ticked), a fixed number per team (the rest is shared by
  the others), and the reminder. Invalid values are refused and nothing is saved; changes are in the
  Audit Log.
- Company holidays and days that are not working days are never checked.

### Not in this release
- The Location Capacity report line and a "days below the minimum" report, and warnings on swap and
  work-from-home requests (only leave approval warns for now).

### Tests
- tests/unit/OfficeMinimumTest.php (shares, fixed teams, ties, weekday numbers, the day check).
- tests/e2e_office_minimum.py (43 checks), run in CI.

## 3.31.76
Daily workers (owner-approved mockups, docs/mockups/daily-workers/): day labourers with no email and
often no smartphone, recorded on site by a foreman (or by themselves with a mobile + PIN), paid daily or
weekly in cash, with the labour cost of every project. Off by default: Feature Configuration → Daily
Workers. Database version 3.31.76 (ten new tables ews_dw_*).

### Design decision
- **Workers live in their own tables, not in ews_employees.** The brief suggested an employee row of type
  "daily"; 141 queries in 37 files list employees (pick lists, Attendance, Team Schedule, reports,
  Payroll, exports, counts, push, achievements…), and every one of them would have needed a filter and a
  test. Separate tables make it impossible for a daily worker to appear in any staff screen, and nothing
  built for staff changed. A future gate tablet can still link a worker to a face profile by worker id.

### Added
- **App → My sites** (foremen): each assigned site with today's state; **the site's day sheet**: every
  worker present / half day / absent with extra hours, the live counts and cost of the day, a group photo
  from the camera, and "Confirm today's sheet", which needs the foreman's position inside the site (the
  same integrity rules as Sign In: no position, a stale phone clock or an impossible movement is
  refused). A saved day is locked; a later change is a request with a reason that a manager approves in
  wp-admin (the original values stay with the request). Quick-add a worker (no account) and move a
  worker to another site from today or tomorrow (the history stays).
- **App → Payout** (foremen, cashiers, managers): what each worker is owed for the period, advances
  deducted (up to the payout; the rest waits), earlier unpaid periods, record an advance, print the
  **payout sheet** (A4 PDF, Arabic, with a signature / thumbprint column), then "Paid · lock the period"
  with a photo of the signed sheet. A paid period is locked (no new days, no changes).
- **The worker's own page** (?ews_view=worker, "Daily worker? Sign in with your mobile" on the login
  page when a site allows it): mobile + PIN, "I am at the site" (GPS inside the site), recent days and
  what he is owed. Recording mode per company, overridable per site: foreman only, workers themselves,
  or both (the foreman's sheet then sets the day).
- **wp-admin → Daily Workers**: the list (search by name, mobile, code or the full national ID; trade,
  subcontractor, site, status, rating), the profile (sites, payouts, owed, advances), add / edit (PIN,
  photo, rating, "Do not rehire"), delete (only without paid days), change requests, settings (mode,
  pay period and week start, default hourly rate, group photo, project sites with project name, dates,
  foremen / cashiers, mode and period per site; trades and subcontractors), reports (labour cost per
  project / site / subcontractor / trade, the project so far, owed, workers per site and day, unpaid
  balances) with Excel, PDF and the **social insurance report** for the accountant (CSV per month).
- **National ID**: Egyptian numbers checked (14 digits, century, birth date, governorate) with a clear
  message; other nationalities as text. Sealed with libsodium secretbox (authenticated) under a key
  derived from the wp-config salts (never stored); searched by a keyed hash; shown masked
  (2900••••••1234). The full number only with the new permission "View national IDs" (not given to EWS
  Administrator by default), and every reveal or full export is in the Audit Log. Never in plain text in
  the database, logs or the Audit Log.
- Permissions: Manage Daily Workers, Foreman (daily workers), Pay daily workers, View national IDs; role
  "EWS Site Foreman". Notifications category "Daily Workers".
- API (token): GET /daily-workers/sites, GET/POST /daily-workers/sites/{id}/day, POST
  /daily-workers/sites/{id}/workers, GET/POST /daily-workers/sites/{id}/payout — the same rules as the Web.
- Pay: present = daily rate, half day = rate ÷ 2, extra hours × the worker's hourly rate (else the
  company default); the rates are kept on each day. Amounts never go to the Audit Log ("payout
  recorded", "advance recorded").

### Tests
- tests/e2e_daily_workers.py (CI), tests/unit/DailyWorkersTest.php (national ID, pay, periods, payout
  with advances, site rules, settings).

## 3.31.75
Self-approval in approval workflows: each workflow says whether the person who made a request may
approve it when they are its approver (for example the owner or the head of HR, who has nobody above).
Allowed by default, so nothing changes for anyone until a workflow turns it off. Every self-decision is
marked. Database version 3.31.75 (ews_approval_steps.acted_by_wp_user_id, self_decision, rerouted).

### Added
- **Approval Workflows → each workflow → "Allow the requester to approve their own request"**
  (on by default; option ews_approval_allow_self). Off: a level whose approver is the requester goes
  to the site's administrators instead (Requests Hub, "For an administrator (the approver made the
  request)"); administrators get an "Approval needed" notification; the requester cannot decide it,
  administrators included. Peer approval (swaps) is not affected. Changing it is in the Audit Log.
- **Self-decisions** on the Approval Workflows page: the latest 50 decisions taken by the requester
  (date, employee, workflow, request, level, Self-approved / Self-rejected), and an Audit Log entry
  `approval_self_decision` for each.
- Every decided step records **who actually decided** it (`acted_by_wp_user_id`), so a decision an
  administrator takes for the approver no longer looks like the approver's own.

### Tests
- tests/e2e_self_approval.py (CI).

## 3.31.74
Attendance corrections (owner-approved mockups, docs/mockups/attendance-corrections/): an employee who
forgot to sign in or out, or whose time is wrong, asks for a correction; the manager decides with the
day's evidence; HR can correct directly. Recorded events are never changed or deleted. Off by default:
Feature Configuration → Attendance Corrections. Database version 3.31.74 (ews_attendance_corrections;
ews_time_logs.source, corrects_id, correction_id).

### Added
- **Sign In / Out → My recent days**: the days within the deadline; a day without a Sign Out (or Sign
  In) has the yellow "Request correction" button, the others "Correct". The request sheet: the day's
  record, the kind (forgot Sign Out, forgot Sign In, wrong time, whole day missing), the correct
  time(s), the reason and a photo (off / optional / required per kind).
- **Corrections page** (app): my requests (waiting / decided, the monthly count) and, for managers and
  HR, the requests to decide with **what the system knows about the day** (the day's events with
  their location and device checks, presence checks, the last device location, the schedule and
  shift, this month's count, the photo); approve, or reject with a note (required).
- **Approval**: workflow `attendance_correction` (No approval / Level 1 / Level 1 + 2) on Approval
  Workflows; without it, managers with Manage Time decide for their department. A second level (HR,
  the new permission "Manage Attendance Corrections") for a Sign In moved earlier and, if set, above
  the monthly limit. Never one's own request. The Requests Hub lists and decides them.
- **wp-admin → Attendance Corrections**: requests (status, kind, department, employee, month),
  a direct correction by HR (reason required, no deadline), settings (kinds, photo, deadline, monthly
  limit and what happens above it, earlier Sign In to HR, end-of-day reminder), and a report by
  employee and department with "frequent" flagged, as CSV.
- **End-of-day reminder** (19:00 by default): a notification to anyone still without a Sign Out;
  it opens the form on today with "Forgot Sign Out".
- **API**: GET /corrections/days, GET and POST /corrections, GET /corrections/pending,
  POST /corrections/{id}/decision (token, the same rules as the Web).

### Changed
- Every reader of ews_time_logs skips an event a correction replaced (reports, payroll, insights,
  dashboard, My Profile, employee profile, achievements, overtime, auto attendance, Sign In).
- The Sign In / Out report and its CSV show where each event came from (App, QR, Automatic, Admin,
  Correction) and mark a replaced original "(kept)".
- Payroll: a correction in a closed month never reopens it; the difference goes to the next open
  month as an adjustment with its reason. Days to review (no Sign Out) clear once corrected.

### Tests
- tests/e2e_corrections.py (75 checks, CI) and tests/unit/CorrectionRulesTest.php.

## 3.31.73
Database upgrade fix (found by the load test): many tables were written on one line, which WordPress
dbDelta() cannot read, so every upgrade sent broken ALTERs, logged database errors and never added
indexes introduced after a site was installed. Database version 3.31.73 (indexes only, no data change).

### Fixed
- Every plugin CREATE TABLE goes through src/Support/SchemaSql.php (the dbdelta_queries filter): one
  column or key per line, "KEY name (cols)", "PRIMARY KEY  (id)", no "IF NOT EXISTS", and integer
  columns with their display width (MariaDB and MySQL before 8.0.17 report it; without it every
  integer column was changed on every upgrade). On a 3,000-employee MariaDB site an upgrade went from
  239 ALTERs and 124 database errors to none; a second upgrade changes nothing.
- Installed sites now get the indexes they missed: notifications user_read_date, leave requests
  employee_status and type_year, employees default_shift_id. The base tables (employees, schedule,
  time logs, leave requests, audit log, tasks, notifications, push subscriptions) are re-checked on
  each schema upgrade, not only on activation.
- Leave requests status is VARCHAR(30) in both definitions (they changed it back and forth); the
  achievements icon has no emoji default (MariaDB stored it as "?" and it was reset on every upgrade).

### Tests
- tests/e2e_schema.py (CI, MySQL 8): drops the indexes older versions missed, upgrades, and checks no
  database errors, every index each CREATE TABLE defines exists with its columns, and a second upgrade
  sends no ALTER. tests/unit/SchemaSqlTest.php.

## 3.31.72
Branches (owner-approved design): an employee can work at more than one branch (a branch is a Work
Location), and each company chooses how the branch is decided. Database version 3.31.72
(ews_employee_branches; ews_schedule.location_id; ews_time_logs.location_id and branch_flag).

### Added
- **Feature Configuration → Branches** (src/Settings/BranchSettings.php, option ews_branch_settings):
  **One branch** (as before, the built-in choice), **Any of their branches** (the branch they were at
  is recorded) or **By the schedule** (each Office day has a branch). Options: also allow their other
  branches (accepted and flagged), a kiosk QR counts at any branch allowed today, show today's branch
  to employees, managers see their department's branches only.
- **Employee Branches** (Work Locations, and its own page): main branch + other branches, 50 a page
  with a search. A new permission, **Manage Employee Branches**: administrators always; a manager
  given it changes their department's people only, with the branches they may give. Every change is
  in the Audit Log.
- **Attendance grid** ("By the schedule"): each Office day shows its branch; the picker offers that
  employee's branches; "Branch…" above a day sets it for everyone who has it; a Branch filter.
- **Sign In** (src/Attendance/BranchRules.php): checked against the day's branch; at another of their
  branches it is recorded there (and flagged "At Another Branch" by the schedule, the employee is
  told); at a branch that is not theirs the expected branch's rule decides, as before.
- **Home and Sign In** show today's branch ("Planned for today"); upcoming days show theirs.
- **Reports**: "At Another Branch" in the daily log (filter and flag) and a column in the Attendance
  Summary; Location Capacity counts planned at the day's branch and actual where they signed in.

### Tests
- New `tests/e2e_branches.py` (30, in CI) and `tests/unit/BranchRulesTest.php`; AttendanceService and
  Capacity unit tests cover branches; `e2e_locations` follows the Employee Branches list.

## 3.31.71
Large companies: found with a load test (nginx + PHP-FPM + MariaDB on 2 cores, 1,000 and 3,000
employees with 3 months of data). Signing in at the start of a shift was already fast and did not
depend on the number of employees; some manager and admin pages grew with it, and two ran out of
memory. No database change.

### Fixed
- **wp-admin → Employees** and **Approval Workflows** no longer run out of memory with thousands of
  employees: every row had a list of every employee (3,000 × 3,000 options). The WordPress user and
  the supervisor are now typed into a field that suggests from one shared list (src/Support/Picker.php,
  "Name · #id"); a name typed but not picked is refused. Both pages show 50 employees at a time with a
  search, and saving returns to the same page and search. A WordPress user that does not exist is
  refused.
- **Team Schedule** and **Attendance** (app): above 60 people, the search and the team filter run on
  the server and the page shows 50 people at a time (src/Ui/ListPage.php); the cards and day counts
  still count everyone, the swap form still offers everyone. Smaller teams see no change.
- **Team Schedule for employees** opens on **My team** (the people in their teams) with a **My
  department** switch for everyone in their department (owner request). Employees without a team and
  administrators see the list as before. The PDF follows what is shown; the swap form still offers the
  whole department.
- **wp-admin → Sign In / Out Report**: 100 records a page with a search by employee (a month for
  3,000 people was 30,000 rows in one page).
- **Push notifications** to many devices go out 20 at a time instead of one by one, and the VAPID
  token is signed once per push service per batch (30 devices: about 2 s instead of one request
  time each).

### Measured (3,000 employees, 2 cores)
| Page | Before | After |
|---|---|---|
| wp-admin Employees | out of memory | 0.06 s, 621 KB |
| wp-admin Approval Workflows | out of memory | 0.06 s, 515 KB |
| Attendance (app, manager) | 1.5 s, 13.7 MB | 0.47 s, 303 KB |
| Team Schedule (app, manager) | 0.66 s, 11.7 MB | 0.11 s, 263 KB |
| Team Schedule (app, employee) | 0.14 s, 1.2 MB | 0.11 s, 274 KB |
| wp-admin Sign In / Out Report | 2.1 s, 31 MB | 0.19 s, 192 KB |

### Tests
- New `tests/e2e_big_lists.py` (in CI), `tests/unit/PickerTest.php`; `e2e_employees`,
  `e2e_approvals` and `e2e_push` cover the pick lists and the parallel sending.

## 3.31.70
Tasks: the five features from the owner-approved designs, each one switched on or off and tuned in
the new wp-admin → Workforce One → **Tasks** page (src/Settings/TaskSettings.php, option
ews_tasks_settings). Database version 3.31.70 (new task columns; ews_task_items, ews_task_comments,
ews_task_activity).

### Added
- **Task details** (a task opens in a sheet): a checklist with a progress bar, comments between the
  people on the task with a file (types and size set by the admin; kept outside the public uploads
  space and sent only to people who can see the task), and the activity (who created, moved, edited,
  ticked or commented, and when). People on the task are told about a new comment.
- **New task**: a manager can send a task to a whole team (a copy each, or one task the first person
  takes; "Take it"), make it repeat (daily, chosen week days, a day of the month; each date gets its
  own task, a missed date is not made up, "Stop repeating"), add a due time and a reminder before it.
  The repeats and reminders run every 5 minutes (and on a page view, at most once a minute).
- **Workload** tab for managers (or administrators only): open, overdue and finished tasks per
  person, the team's totals and on-time rate.
- **My tasks today** on Home: overdue, due today and in progress, with the next step in one tap
  (the task reminders are not repeated there as separate cards).
- **Drag** a card to the next column on a computer (only the allowed moves accept it).
- Admin settings also cover personal tasks, the Done list length, the Home card size and whether the
  creator is told about a new status.

### Fixed
- The overdue / due today task reminders now reach employees whose attendance is not tracked (all
  reminders were skipped for them), and their text is translated (no emoji).

### Tests
- New tests/e2e_tasks_more.py (41 checks, in CI) and tests/unit/TaskSettingsTest.php; the
  tests/e2e_tasks_view.py parser follows the task title link.

## 3.31.69
The last app pages in the new look, from the owner-approved HTML designs ("B" for Overtime, the same
look for swap requests). Every new text is translated (Arabic).

### Changed
- **One request look** (assets/css/app-requests.css, assets/js/sheet.js): a dark summary card, the
  requests grouped (waiting / decided) and the form in a sheet (`<dialog>`): from the bottom on a
  phone, in the middle on a computer; Esc, ✕ or a tap outside closes it.
- **Overtime:** the month's approved total and what is waiting; Today / Tomorrow buttons; a manager
  sees the requests waiting for a decision first (Approve / Reject). A refused request opens the form
  again.
- **Swap requests (Schedule):** waiting for you (Accept / Reject), sent by you (Cancel), decided; the
  form in the same sheet, opened from My week.
- **Tasks:** a board by status on a computer, one list on a phone (In progress first); one button for
  the next step (Start / Done), a menu for the rest (Back to To Do, Reopen, Edit, Delete, asked
  first); search, priority filter, overdue count, Done list cut at 8 (Show all). The page moved from
  PHP strings with an inline `<style>` to templates/app/tasks.php; its notifications are translated.
- **Presence check:** a ring with the time left (counts down; the page reloads when it runs out), the
  camera with a frame, the location status in colour, and clear "verified" / "nothing open" cards.
  A request past its time shows as expired.
- **My Pay:** dark net-pay card, coloured month figures, chevrons instead of text arrows, all text
  translated.
- **Employees (in the app):** a list with search, initials, email and team, rows open the profile;
  Add employee beside it.
- **Kiosk screen:** the Appearance colours, logo, location, a clock, three steps for the employee,
  a large QR and a bar until the next code; side by side on a landscape screen, stacked on a tablet.

### Tests
- New tests/e2e_tasks_view.py (28 checks, in CI): create, refuse an empty title, Start / Done /
  Reopen, To Do cannot jump to Done, Edit, priority filter, a manager assigns, the assignee cannot
  edit or delete, delete, switched off.

## 3.31.68
Attendance page (manager grid) made light, as shown in the owner-approved HTML preview. Measured on
the local test site with 300 employees: page 4.5 MB → 2.0 MB, 4,222 dropdowns (25,327 options) → 8
(43), 830 → 160 ms.

### Changed
- **One picker instead of a dropdown in every day.** Each day is now a coloured button with its plan;
  tapping it opens one shared list (next to the day on a computer, a sheet from the bottom on a
  phone). Keyboard: arrows move, Enter picks, Esc closes.
- **The grid is built once.** The phone layout was a second copy of the whole grid; the same grid now
  turns into one card per employee at 700px and narrower (seven days in a row, an empty day shows a
  dash).
- **Save bar:** counts the days changed and not saved yet, has **Undo** (back to how the page opened),
  and the browser asks before leaving with unsaved changes. Changed days get an amber ring.
- Unchanged: the statuses, "Set…" for a whole day, search, team filter, CSV import and saving.
  The page still sends only the changed days with the value each had when it opened, so a stale
  page cannot overwrite another manager's newer change (reported as a schedule conflict).

## 3.31.67
Performance, after the owner asked for it. Nothing a user does changes; pages need fewer database
queries and the app downloads less. Measured on the local test site (PHP built-in server).

### Changed
- **Settings in one query.** Most Workforce One settings are not autoloaded, so every page read
  them one by one (about 20 queries per page). They are now loaded together at start-up
  (`prime_options()`, WordPress 6.4+). App pages: 40–60 → 22–40 queries.
- **No query per employee in lists.** With 300 employees:
  - Attendance and Attendance Insights: 361 → 30 queries (each employee's shift came from its own
    query; the shifts now come with the employee list).
  - wp-admin → Employees: 655 → 28 queries, 433 → 167 ms (supervisor and teams per employee are now
    two queries for the whole list).
  - wp-admin → Approvals: 346 → 31 queries, 333 → 159 ms (supervisors in one query).
- **Polls** are looked up once per page instead of up to three times (Home, menu, Polls page).
- **The app downloads less:** 433 KB in 14 files → 291 KB in 9 files on Home.
  - Employees no longer get the WordPress toolbar on the app page (it covered the app's header and
    cost two stylesheets, about 80 KB, plus a few queries). Site administrators keep it.
  - The full-screen app page no longer downloads the site theme's fonts (about 50 KB); the app uses
    its own.

### Checked, no change needed
- Indexes on the large tables (attendance, schedule, notifications, audit log, swaps, leave) cover
  the queries the pages run.
- The old stylesheet is already compact (about 21 KB once the server compresses it).

## 3.31.66
New look: the Notifications page (look A, chosen by the owner). Opening a notification, Mark read,
Mark all read, All / Unread and turning phone alerts on or off work as before (same admin-post
actions and nonces; the push tests pass unchanged: 26).

### Changed
- Notifications are **grouped by day** (Today, Yesterday, Earlier), newest first, each with an icon
  and colour for what it is about (leave, swap, schedule, attendance, poll, kudos, tasks, pay…),
  the message, and when it came ("5 minutes ago", "Yesterday · 16:20", "Sun 4 Oct · 11:35").
- Unread ones are bold with a dot; the **dot is the Mark read button**. The whole row opens the
  notification (a real link now, so it also works with the keyboard and screen readers).
- **All / Unread** switch with the unread count, and **Mark all read** (an icon button on phones).
- **Alerts on this device** is a small strip at the top with Turn on / Turn off; it stays hidden
  where the browser cannot receive alerts.
- No emoji, no intro text; translated (Arabic). The page's script moved from inline code to
  `assets/js/notifications.js`; styles in `assets/css/app-notifications.css`.

### Tests
- New `tests/e2e_notifications_view.py` (15): grouping and order, only my notifications, unread
  count and dots, icons, kept formatting, times, Unread filter, Mark read, opening marks read,
  Mark all read (only mine), empty states.

## 3.31.65
New look: the employee login (look C, chosen by the owner), set up from wp-admin. Signing in, a
wrong password coming back to the app, "logged out" and the Remember me / redirect behaviour work
as before (same wp_login_form fields; the layout tests pass unchanged: 14).

### Added
- **wp-admin → Appearance → Login screen:** background (theme colours, one colour, or a picture,
  darkened so the white text stays readable), welcome title, subtitle and a help line under the
  form, and switches for "Remember me", "Forgot password?", the app name / company / tagline, and the
  show-password eye. Empty title and subtitle use the built-in text. A colour too light for white
  text is refused, like the header colours.

### Changed
- The login is a white card on the brand colours with the logo (or the app's initials), the app
  name and "company · tagline" above it; fields with icons, an eye button to show the password,
  "Remember me" and "Forgot password?" on one row, and a Sign In button in the highlight colour.
  It uses the Appearance colours, font and corners, on phones and computers.
- The login's text is translated (Arabic: "أهلًا بعودتك", "تسجيل الدخول", …); before it was English
  only, and the company name was written into the page instead of taken from Appearance.
- "You are already signed in" uses the same card.

### Fixed
- wp-admin → Appearance: the segmented choices (Corners, and now the login background) showed their
  labels in the top corner of each pill instead of centred.

## 3.31.64
Zoom on phones, after the owner asked to stop zoom in / out.

### Changed
- **No accidental zoom:** on phones every field in the app (search, selects, forms) uses 16px text,
  so iPhones no longer zoom into the page when a field is tapped; double-tapping no longer zooms
  either (and taps answer without the short delay).
- **New setting, wp-admin → Appearance → "Stop pinch-zoom on phones"** (off by default): turns off
  pinch-zoom on the full-screen app page. Android honours it; iPhones always allow pinch-zoom
  (Apple ignores this since iOS 10). Leave it off if some employees need to zoom to read.

## 3.31.63
The Team Schedule page again, after the owner's review on a phone (design C, "slim cards").

### Changed
- **No explanation text:** the lines under Team Schedule ("Everyone can view…"), in the swap panel
  ("Choose a colleague… No approval is required.") and at its end ("Use this shared schedule…") are
  gone, on phones and computers.
- **My week** is a dark card in the app's header colours with white day tiles; each day shows its
  status as a coloured word, today is outlined, and **Request a swap** is the only swap button.
- The **swap panel** only appears when there are swap requests this week (or while the form is
  open); the big "No Swap Requests" box and the second "Request Swap" button are gone. People
  without a My week card (no employee record in the list) still get the panel's own button.
- **Colleague cards** are slimmer: name, manager badge and team on one line, the week in one row
  of small coloured boxes.
- On phones the search and the **PDF**, **WhatsApp** and **Email** buttons share one row (square
  buttons, icon over a short label).

### Fixed
- On some phones the page was wider than the screen (header, week switcher and My week cut off on
  the right): the three action buttons could not shrink. Everything now fits from 360px up.

## 3.31.62
Fix for 3.31.61, after the owner's test on the live site.

### Fixed
- **The WhatsApp / PDF button made the site hang** ("The web page loads very slowly … 32000ms").
  A cache, minify or compression plugin (or the host) buffers every response and rewrites it; the
  PDF reached the phone shorter than the size announced in its header, so the phone kept waiting
  for the rest until the host gave up. Files are now sent with every output buffer dropped first,
  and the size header only when nothing can change the bytes (new `Support\Download`). The same fix
  covers the payslip PDF, the payroll Excel and the report Excel downloads, which had the same risk.
- The WhatsApp button no longer leaves the page when something goes wrong: it gives up after
  20 seconds and shows "The PDF could not be prepared. Please try again." (it used to open the PDF
  link inside the installed app, with no way back). When the phone refuses to share the file, the
  PDF is downloaded and WhatsApp opens instead; a cancelled share does nothing.
- Native app sign-in: `expires_in` could read 899 instead of 900 when the clock crossed a second
  while the tokens were being issued; the lifetimes are now counted from the moment of issue.

## 3.31.61
The employees' Team Schedule page, after review (design A), and a working WhatsApp button.

### Changed
- On phones and tablets (820px and narrower) every colleague has **their own card**: picture, name,
  team and the week as small day boxes in one row (status in words, today outlined). The wide table
  stays on computers and in print.
- **My week** comes first: your own days, today's status and a **Request a swap** button that opens
  the swap form. Swap requests follow, then the team.
- The team part has a **colleague search** (cards and table alike) and labelled **PDF**,
  **WhatsApp** and (managers) **Email everyone** buttons. The legend and the "Team Schedule" blurb
  are hidden on phones.

### Fixed
- **WhatsApp did not send a PDF.** It opened the browser's print dialog (which often does nothing in
  the installed app) and then WhatsApp with text only, because a WhatsApp link cannot carry a file.
  The week is now made into a real PDF on the server (new `SchedulePdf`, endpoint
  `admin-post.php?action=ews_schedule_pdf`, signed-in users, nonce-checked, Arabic shaped). On a
  phone the WhatsApp button hands the PDF to the share sheet, so it is sent as a file in WhatsApp;
  where files cannot be shared (most computers) the PDF is downloaded and WhatsApp opens with a note
  to attach it. The PDF button downloads the same file.

## 3.31.60
### Added
- **Full-screen app page** (wp-admin → Appearance → Brand, on by default): the page that holds the
  app shows only the app, without the site theme's header, footer and page spacing. This removes the
  empty band above the app header, most visible in the installed app. The theme's and other
  plugins' head / footer code still runs (styles, the install tags). Untick it to keep the theme's
  header and footer around the app.

### Changed
- Home's cards use the full width of the app, matching the header.

## 3.31.59
The managers' Attendance page on phones and tablets (700px and narrower), after review. Only the
look changed; the grid tests pass unchanged (23).

### Changed
- An employee's card opens to the week's days **side by side in one row** (day, date, the planned
  select and the result under it), like the earlier design; today's column is highlighted, and on a
  narrow phone the row scrolls sideways.
- The "Set…" boxes for whole days are one scrolling row too.
- The stat tiles fit in one row on a tablet (icon above the number) and two per row on a phone.
- Fixed: the Schedule Controls title was pushed aside on tablets.

## 3.31.58
New look, step 11: Attendance Insights. The week and day switchers, team and day filters and the
names drawer behind every count work exactly as before (same data attributes and script; the
insights tests pass unchanged: 13 + 12).

### Changed
- **Switchers**: week and day as two cards with arrows, a Today button when another day is shown,
  and the team / day pickers beside them.
- **Workforce Overview** tiles with icons (Office, WFH, Leave, Business Trip, Other, Absent,
  Not Set) instead of emoji; **Attendance** results as coloured tiles with an icon + word.
- **Weekly table**: row icons, the chosen day's column highlighted, counts as tappable pills
  (zeros greyed out).
- **Names drawer** slides in from the side on desktop and up from the bottom on phones.
- Remaining texts translatable (Arabic added).

## 3.31.57
New look, step 10: the Report Center. Every report, filter, quick range, saved view, CSV / Excel
export and sortable column works exactly as before (same tables, columns and data attributes; the
report tests pass unchanged: 41 + 27 + 23).

### Changed
- **Report tabs** as a row of pills with icons (scrolls sideways on a phone), the report's
  description under them.
- **Saved views** as chips with a remove button.
- **Report Period** card: quick ranges as pills, then From / To, team, employee, status and result
  side by side with one Generate Report button. "Save this report as a view" folds away under a
  link.
- **Report cards**: summary tiles with icons instead of symbols, KPI tiles with the change versus
  the previous period, the daily attendance chart in the theme colours, and tables with sticky
  headers and status chips with icons (Present, Late, Absent, Leave…). The planned status uses
  the same chips as the Schedule page.
- Export buttons with icons; the filter texts are translatable (Arabic added).

## 3.31.56
New look, step 9: the managers' Attendance page. Planning the week, "Set…" for a whole day, search
and team filter, saving only the changed cells (with the stale-page conflict check), and the CSV
preview / import work exactly as before (same form, fields and the classes attendance-grid.js uses;
the grid tests pass unchanged: 23).

### Changed
- **Week switcher** card (arrows and the date range, tap it to pick a date) beside a short intro.
- **Five stat tiles** with icons: employees, present, late and absent days, attendance rate.
- **Schedule Controls**: search with an icon, the team filter, one "Set…" box per day (today
  outlined) and a colour key.
- **The grid**: pictures or coloured initials, You / Manager badges, the planned type coloured in
  each select, and the result under it as an icon + word (Present, Late, Absent, Leave, Awaiting
  sign in, Not scheduled, trips) instead of symbols; the names column and the day headers stay in
  place while scrolling.
- **Save bar** stays at the bottom of the screen while you edit, with one yellow Save button.
- **Phones**: one card per employee that opens to two-column day boxes.
- The CSV preview and the Bulk CSV Import section are cards in the same style.
- All texts are translatable (Arabic added).

## 3.31.55
New look, step 8: People and a colleague's profile. Searching, the team filter, the profile
sections chosen in wp-admin → Employee Profile, and Kudos work exactly as before (same form and
fields; the People tests pass unchanged: 15).

### Changed
- **People**: one search bar (name, team, Search / Clear), the number of people found, and
  cards with each person's picture or avatar (or coloured initials), name and login.
- **A colleague's profile** uses the My Profile look: a header card with the picture in a ring,
  name and team; **Work Profile** (teams, a clickable work email, supervisor); **Achievements**;
  **Recognition** with a Give Kudos button, the Kudos form and the received Kudos as cards.
- All texts are translatable (Arabic added).

### Fixed
- Home: the "No upcoming schedule" message in My Week had oversized text; it now uses the
  same empty-state style as the other pages.

## 3.31.54
New look, step 7: My Profile. Changing the picture (avatar, photo upload, initials) and the
password work exactly as before (same forms, fields and the ids the page script uses; the profile
tests pass unchanged: 12, plus 3 new checks).

### Changed
- **Header card** with your picture large in a ring (photo, avatar or initials), an edit button on
  it, your name, email, and Active / team chips.
- **Today**: three tiles for the planned status, attendance and working hours.
- **My Information** as a clean two-column list; **Security** with a Reset Password button;
  **Achievements** as small cards.
- **My Week** uses the same seven-day strip as the Schedule page (icon + word, today outlined).
- **Leave Balance**: days available, a bar and "Used · Pending · % used" per leave type.
- **Recent Attendance** table restyled; the status shows a dot + word.
- **Picture dialog**: centred on desktop, a sheet from the bottom on phones; avatar filters as
  pills and round avatar choices with a check mark; the password dialog in the same style.
- All texts are translatable (Arabic added); emails, times and English names line up correctly
  on the Arabic app.

## 3.31.53
New look, step 6: Polls (the Polls page and the poll card on Home). Voting, changing a vote, the
results rules (after voting / when the poll closes / admins only) and anonymous polls work exactly
as before (same form and fields; the poll tests pass unchanged: 33, plus 3 new checks).

### Changed
- **Poll card**: an icon, "Employee poll · Open/Closed", the question and its description, and
  chips for "Closes in 2 days" and "Anonymous" (icons instead of emoji).
- **Choices** are large tappable rows (two per row on wide screens, one on phones) grouped as a
  labelled set for screen readers; one main Vote button.
- **Results**: one row per choice with the percentage, a bar and the vote count; your choice is
  outlined and marked "your vote"; a closed poll says "Here's the final result".
- **Polls page**: "Open polls" and "Past polls" with their counts, cards side by side on wide
  screens, and a friendly empty state.
- The Polls texts are translatable (Arabic added, with Arabic plural forms); the page title and
  the menu item "Polls" are translated too. Questions typed in English keep their punctuation
  in the right place on the Arabic app.

## 3.31.52
New look, step 5: the Schedule page. The team schedule, week switching, PDF / WhatsApp / Send
schedules, and swap requests (send, accept, reject, cancel) work exactly as before (same forms and
fields; the schedule and swap tests pass unchanged: 13 + 26, plus 6 new checks).

### Changed
- **Week switcher** as one card (arrows, "This week", the dates), with the date picker and the
  PDF / WhatsApp / Send schedules buttons beside it (two rows on phones).
- **My week**: a new strip with your seven days, each with an icon and the word (Office, WFH, …);
  today is outlined.
- **Team table**: each person with their picture or avatar (or initials), team name and the
  You / Manager badges; every day is a status chip with an icon + word (no emoji); today's column is
  highlighted; the names column stays in place while the days scroll sideways on a phone.
- **Swap panel**: requests show who asked whom, the day and the two statuses being traded, with
  Accept / Reject / Cancel buttons and a status chip (Pending, Accepted, Rejected, Cancelled).
- The Schedule page texts are now translatable (Arabic added).

### Fixed
- On themes that limit page content to a narrow column (block themes such as Twenty Twenty-Five,
  ~645px), the app was squeezed on desktop; it now uses up to 1440px.

## 3.31.51
New look, step 4: the Leave page. Requesting, cancelling and approving leave and Early Leave work
exactly as before (same forms and fields; the leave tests pass unchanged: 77 + 17 + 26).

### Changed
- **Balances first**: one card per leave type with the days available (or "No balance deduction").
- **Request Leave** and **My Leave Requests** side by side on wide screens, stacked on phones;
  the form has larger fields, the live working-day count and one main button.
- Each request shows the leave type, dates as "25 Oct – 27 Oct 2026", working days and reason, and
  its status as an icon + word (Approved, Pending, Rejected, Cancelled); cancellation notes and the
  Request Cancellation button keep their rules.
- Managers' lists (leave approvals, cancellations, pending Early Leave) use the same rows with
  Approve / Reject buttons; Early Leave is a card in the same style.
- The page's own header card was removed (the app header already says Leave).

## 3.31.50
New look, step 3: the Sign In / Out page. Signing in and out work exactly as before (same forms,
location check, Face, QR, breaks; the attendance behaviour trace is identical to 3.31.47).

### Changed
- **Your picture in the middle**: your photo or avatar (or initials) inside a ring. Before Sign In
  the ring shows how much of the Sign In window has passed; signed in, how much of the shift you
  have worked; on a break it turns amber; signed out it is full. A small badge on the picture says
  where you are (not signed in, signed in, on a break, signed out). Name, schedule (icon + word).
- **The time**: before Sign In the site's current time (it keeps ticking, in the site's time zone,
  not the phone's); then your Sign In or Sign Out time.
- **One main button**: Sign In before, Sign Out after (the other form stays in the page, hidden,
  exactly as the server would refuse it anyway); nothing after Sign Out. The window message
  (available / not yet / no longer / signed in / signed out) sits under your name.
- **Checks**: location needed or not, the Sign-in window (open until …, closed, or your result),
  and Face check (optional, camera opens on Sign In, or set up your face first).
- Breaks, Today's Record (a small timeline), QR Sign In, Presence Verification and Face Sign In
  are cards in the same style; the location request and the Face / QR camera dialogs too.
- No emoji on the page (the Face button no longer adds a camera emoji either).

## 3.31.49
New look, step 2: the Home page (Dashboard). Same information, same links, nothing removed.

### Changed
- **Greeting in the header**: "Good to see you, Mona." with today's date; the page's cards sit over
  the header's lower edge.
- **Employees**: a "Today" card with today's schedule (icon + word), location, Sign In / Sign Out
  times and one main button (Sign In / Out, or View Attendance once signed in); Smart Nudges as
  compact cards with their action and Dismiss; **quick tiles** for the pages you may open (from
  the menu, so permissions and View Navigation apply) plus Notifications with the unread count;
  My Week with each day's status as an icon + word; Overtime Today; Today's Moments; the poll.
- **Managers**: four numbers over the header (active employees, office, WFH, leave / mission),
  the same tiles, Today at a glance (bars labelled with icon, word and number), This Week with the
  working days and View Schedule.
- No emoji on the page (SVG icons); the bell's list uses the SVG icon too.
- The page's styles load in the <head> (no unstyled flash).

## 3.31.48
New look, step 1: the app frame and the theme. Every page keeps what it does (same forms, links,
permissions and results); pages themselves are redesigned in the next steps.

### Added
- **wp-admin → Workforce One → Appearance** (needs Manage settings): company name, app name,
  tagline and logo; four ready themes (Indigo Night, Nile Teal, Royal Blue, Sunset) or your own
  four colours (header start / end, highlight, main colour); gradient or solid header; font
  (Alexandria, Cairo, IBM Plex Sans Arabic, Tajawal, or the device font); corners (sharp, soft,
  round). A live preview follows every change. Colours that would make text hard to read (WCAG
  contrast below 4.5 : 1) are refused and the previous colour kept, with a message saying why.
  Restore the built-in look at any time. Saves and resets are in the Audit Log; the setting is in
  Settings Overview and its export.
- **Fonts are part of the plugin** (`assets/fonts/`, SIL Open Font License); the app never loads
  fonts from Google or any other site.

### Changed
- **App frame**: on desktop a narrow menu rail with line icons; a coloured header with the page
  title, the bell and your picture. On phones a new bottom bar: Sign In / Out is the big middle
  button, with a dot showing whether you are signed in (green), not yet (amber) or signed out;
  the active page is highlighted; items that do not fit, My Profile and Log out are in a **More**
  sheet. Which items appear, their names and order still come from View Navigation.
- Menu, bell and profile-menu icons are SVG instead of emoji.
- Buttons and accents on the older pages follow the theme colour.
- The phone's "Add to Home Screen" hint (previously never shown) is in the More sheet, and hidden
  once the app is installed.

### Not changed
Page content, forms, field names, links, permissions, notifications and every action. The
Sign In / Out page, reports and wp-admin pages work as in 3.31.47.

## 3.31.47
API Phase 0B: sign-in for the future Android / iOS apps. Nothing changes for the Web app or
wp-admin: they keep the WordPress login. No attendance, schedule or other data endpoints yet.

### Added
- **Native sign-in** with the WordPress user name and password (`wp_authenticate()`, so lock-out and
  two-factor plugins on the WordPress login still apply; WordPress application passwords are not
  accepted). Allowed: an active employee linked to the user, or a Workforce One administrator or
  manager without an employee record. An archived employee gets ACCOUNT_DISABLED, a WordPress user
  with neither gets ACCOUNT_NOT_LINKED.
- **Tokens**: an access token (15 minutes) and a refresh token (60 days, never past 180 days after the
  sign-in), both random opaque strings tied to the site, the user and one device session. Only
  HMACs of them are stored. Every refresh replaces both tokens; presenting a refresh token a second
  time is treated as theft: the device session ends, it is written to the Audit Log, and the app
  must sign in again.
- **Device sessions**: one per app installation (installation id, platform, model, app version, first
  and last seen). The user can list their devices and sign one out; signing out (or signing in again
  on the same installation) ends that session and its tokens. The browser login is never affected.
- **Endpoints** (`/wp-json/workforce-one/v1/`): `GET /meta` (public: product, site, API and app
  versions, feature flags, branding), `POST /auth/login`, `POST /auth/refresh`, `POST /auth/logout`,
  `GET /me`, `GET /me/devices`, `DELETE /me/devices/{id}`. Every answer uses the API envelope with
  stable codes (INVALID_CREDENTIALS, RATE_LIMITED, TOKEN_MISSING, TOKEN_INVALID, TOKEN_EXPIRED,
  REFRESH_INVALID, REFRESH_REUSED, DEVICE_REVOKED, ACCOUNT_DISABLED, ACCOUNT_NOT_LINKED,
  HTTPS_REQUIRED, ...), `Cache-Control: no-store`, and never a database error or file path.
- **Login limits**: 5 failed sign-ins per user name and 20 per address in 15 minutes; then every
  attempt is answered 429 RATE_LIMITED with Retry-After, the same for existing and unknown users.
- **HTTPS required** for sign-in and every authenticated request (for development only:
  `define('WORKFORCE_ONE_API_ALLOW_HTTP', true);` in wp-config.php).

### Isolation
An access token is read only by the permission check of the native routes above (the
`Authorization: Bearer` header, or `X-WFO-Authorization: Bearer` where hosts strip Authorization;
never the URL, a cookie or the body). The plugin does not hook `determine_current_user`, so a token
does not sign anyone in to wp-admin, admin-post.php, `/wp/v2`, the Web Face routes or other
plugins' routes, and the WordPress user it sets for a native request is put back as soon as the
handler returns.

### Sessions end when
the user signs out of that device or signs it out from another one; signs in again on the same
installation; a refresh token is reused; the password is changed or reset (WordPress
`wp_set_password`; on WordPress 6.0 / 6.1 `after_password_reset` and a changed hash on
`profile_update`); the WordPress user is deleted or removed from the site; the employee is archived,
made inactive or linked to another user on the Employees page; the 180 days are over. An account
that stops qualifying in any other way (role removed, employee made inactive directly in the
database) is refused on its next request.

### Database
Schema version 3.31.47: `ews_api_devices`, `ews_api_tokens`, `ews_api_rate_limits` (the idempotency
table of 3.31.46 is reused). Expired tokens, old device sessions (90 days after they ended) and old
rate-limit buckets are removed by the daily cleanup; uninstall drops the tables.

### Not changed on purpose
The Web app, wp-admin, the WordPress login, the Face routes and Sign In / Out (the attendance parity
trace is identical to 3.31.45 and 3.31.46).

## 3.31.46
API foundation, Phase 0A: security fixes, the Attendance service and the API skeleton. No new
endpoints, no change to what employees see on the Sign In page (except one Face message), no
change to any attendance rule.

### Security
- **Face verification no longer returns the match distance.** `POST /face/verify` answered with
  the distance and the threshold, so a script could adjust a face descriptor step by step until it
  matched (a similarity oracle). It now returns only `{ok}` (plus the single-use token on a match).
  After **5 failed attempts in 10 minutes** a user gets HTTP 429 with `Retry-After` until the 10
  minutes are over, and the lock-out is logged (`face_verify_locked`). A successful verification
  clears the count. Enrolment, the token (120 s, single use) and Sign In are unchanged; the page
  now says "Face did not match. Please try again." without a number.
- **No more double Sign In / Sign Out / break.** The "already signed in?" check and the insert were
  separate steps, so two requests at the same moment (a double tap, a retry on a slow network)
  could both be recorded: 6 simultaneous Sign Ins left 2-3 rows on 3.31.45. Now each employee's
  attendance writes run one at a time (MySQL / MariaDB `GET_LOCK`, named per site and employee, no
  table or privilege needed, released automatically), and every insert is checked afterwards: if
  another request recorded the same event first, the later row removes itself and that request
  gets the usual "You have already signed in today." The check works on any database, including
  those without `GET_LOCK` (SQLite, some clusters). The same applies to Sign Out, to starting a break
  (one open break) and to Resume Work (a break ends once: one notification, one Audit Log row).

### Changed (internal; the Web behaves as before)
- **Attendance service** (`src/Attendance/AttendanceService.php`): Sign In, Sign Out, QR Sign-In and
  breaks are decided in one place. The Web handlers (`time_event()`, `presence_qr_signin()`,
  `break_start()`, `break_resume()`) only read the form, call the service and show the same
  messages as before. The service sees the site only through `AttendanceContext` (the plugin's
  existing helpers), so the future API will call the same code. Break rules are in
  `src/Attendance/BreakRules.php`, Face decisions in `src/Attendance/FaceMatch.php`.
- **Idempotency keys** (for the API; the Web does not send them): a request with a key returns the
  stored result of the first request with that key (24 hours), a different request with the same
  key is refused, and a failed save is not kept so a retry can succeed. New table
  `ews_api_idempotency` (schema version 3.31.46).
- **API skeleton** (`src/Api/`): one route table under `/wp-json/workforce-one/v1/` (today only the
  four Face routes, same paths and authentication as before), the response envelope and request
  ids (`Response`), and stable error codes with HTTP statuses for every attendance, break and
  location result (`ErrorMap`). No new endpoints.

### Proof that the Web did not change
`tests/e2e_attendance_parity.py` runs 46 steps (normal day, duplicates, grace, WFH, Office,
leave, General Leave, attendance off, the Sign In window, geofence inside / outside / no GPS,
stale and inaccurate locations, Face required and the token's timing, QR Sign-In, breaks, an
overnight shift after midnight, achievements) and records what each did: message, time log rows,
Audit Log rows, break sessions, notifications, achievement awards, cron events. The trace of
3.31.45 and of 3.31.46 are identical.

### Not changed on purpose
- A normal Sign In still records location integrity (stale, inaccurate, impossible movement)
  without blocking it, as before; QR Sign-In and Presence still block. That is a product decision.
- No token authentication, no attendance / leave / manager / payroll endpoints, no FCM, no native
  Face, no QR window or Presence changes (Phase 0B and later).

## 3.31.45
A targeted hardening release: security, speed and correctness fixes found in the architecture audit.
No new features, no database changes, no settings removed.

### Security
- **Web Push endpoints can no longer point inside the server's network (SSRF).** Any signed-in user
  could save a "push endpoint" such as `http://169.254.169.254/…` or `https://127.0.0.1/…`, and the
  server would later POST to it. Now an endpoint must be HTTPS on the standard port, without a user
  name or password, with a real public host name (not `localhost`, `.local`, `.internal`, a single
  word or a disguised number such as `127.1`); an IP address must be public (loopback, private,
  link-local, carrier-grade NAT, multicast, documentation and other reserved IPv4/IPv6 ranges are
  refused, including IPv4 inside IPv6). Checked when subscribing and again just before every
  delivery: the host name is resolved, every address must be public, and cURL connects only to the
  address that was checked (no second DNS answer), HTTPS only, no redirects. There is no list of
  allowed providers, so every standard push service keeps working (FCM, Mozilla, Apple, Windows).
  Subscriptions saved earlier with an endpoint that can never be valid are removed at their next
  delivery and logged in the Audit Log (`push_endpoint_removed`).
- **Presence Verification now checks where the phone is.** Scanning the right QR was enough, so a
  photo of the kiosk screen sent to someone at home verified their "presence". The employee's own
  device location must now be inside the requested work location (its radius), with the same rules
  as QR Sign In (`LocationAssessment`: a missing or stale location is refused, impossible movement
  counts as outside). The QR signature, its 15-second freshness, the request's expiry and the
  location of the QR are checked as before. The page asks for the location when it opens and says
  so if the permission is denied; the Audit Log has the reason and the distance.

### Fixed
- **Payroll → Close month now sends the "Payslip ready" push** (as the Notification Policy's
  Payroll row, on by default, says). It only created the in-app notification.
- **A slow or dead push service no longer freezes actions.** Pushes were sent during the request,
  each device with a 15-second timeout. They are now sent right after the response (WP-Cron), with a
  3-second connect / 5-second total limit. The last delivery (sent, failed, last errors) is shown on
  Notification Settings.
- **Reports, payroll and the admin pages no longer look up each employee's shift one by one.** One
  query for the whole list (or none when the employee rows are already loaded). Measured with 60
  employees: Timesheet 123 → 61 queries, Attendance Summary 127 → 66, Payroll month 116 → 56, admin
  dashboard 94 → 35, Sign In / Out report 212 → 153. Shifts, the Company Working Hours fallback and
  the per-request cache work as before.
- The presence request notification was saved with the wrong fields (its id as the category).

### Changed (internal; same results)
- **One rule for "late"** (`src/Attendance/Lateness.php`): the reports and payroll and the dashboard /
  My Profile / Sign In / Out report labels now use the same code. Tested against the old code every
  5 minutes over two days for day, overnight, midnight and no-grace shifts, and at the boundaries
  (exactly at the end of the grace is on time; one second later is late).
- **One way to notify** (`notify()`): saves the in-app notification and queues the push, each as the
  Notification Policy allows. All notifications use it. Differences, by design: a category's push
  setting now also applies where only an in-app notification was sent before (leave / vacation
  decisions and approver steps, overtime approver steps; their push is off by default, so nothing
  changes unless an administrator turned it on), and Kudos follow the Recognition in-app setting.

### Not changed on purpose
- Admin Requests page decisions still do not push (as before).
- Polls and presence requests still have no push: their categories are not in the Notification Policy
  (unchanged; adding them would be a new setting).
- A Sign In entered or imported by an administrator for another day is labelled On Time / Late by
  its time on the dashboard, but by its work day in the reports (as before).

## 3.31.44
Values that were fixed in the code are now settings. Every default is the old value, so nothing
changes until an administrator changes it; all four are on Settings Overview.

### Added
- **Schedule Configuration → Absent After** (default 120 minutes): when a no-show on a shift shows as
  Absent today on dashboards and today's reports (Pending before that). Past days, reports over past
  periods and payroll are not affected: a past day without a Sign In is Absent anyway.
- **Feature Configuration → time to answer a presence request** (default 3 minutes, 1–60); the
  employee's notification says the time.
- **Work Locations → near capacity from** (default 90% of seats, 50–100) for the Location Capacity
  report.
- **Payroll → Rules → late arrival by tiers** as an alternative to by the minute: "more than N minutes
  = a share of a day's pay", the highest tier passed counts.

### Not changed on purpose
- The location checks at Sign In (GPS accuracy 100 m, phone clock within 5 minutes, no "travel"
  faster than 180 km/h) stay fixed: they stop location spoofing.
- The installed app's name and colour stay fixed: changing them can make phones treat it as a new app.

## 3.31.43
### Added
- **Payslip PDF** for every closed month: "Download payslip (PDF)" in My Pay (the employee's own)
  and on an employee's month in wp-admin → Payroll (logged in the Audit Log). Same lines as My Pay:
  net pay, figures, earnings, deductions with the days behind them, and how a day is valued.
  Made on the server (no browser printing), so it downloads the same way on phones, including the
  installed app. Months not yet closed have no PDF.
- Arabic names and reasons print correctly (letters joined, right to left), using the bundled
  DejaVu Sans font; each PDF embeds only the letters it uses (about 25 KB).

### Internal
- `src/Pdf/` (Document, TrueTypeFont, ArabicText), `src/Payroll/PayslipPdf.php`,
  `assets/vendor/dejavu/`. Tests: `tests/unit/PdfTest.php`; `tests/e2e_payroll_close.py` now reads
  the PDF back with `pdftotext` (43 checks; CI installs poppler-utils).

## 3.31.42
Payroll, phase 2.

### Added
- **Bonuses and deductions** for an employee's month, each with the reason the employee sees.
  The limit on deductions covers attendance only, not these. The Audit Log records them without
  amounts.
- **Closing a month:** every payslip is kept as it is at that moment and no longer follows
  attendance, adjustments or rule changes. A month can be closed only after it ends and once no day
  needs review (a missing Sign Out must be fixed first). A closed month can be reopened to correct a
  mistake (logged). Export uses the closed figures.
- **My Pay** in the employee app (English, the employee's own pay only), switched on by an
  administrator under Payroll → Rules (off by default; listed on Settings Overview). It shows closed
  months as final payslips and the current month as an estimate ("Expected net"), with the days
  behind each figure. When a month is closed with My Pay on, each employee is notified (new
  notification category "Payroll").

### Notes
- Database 3.31.15: new tables `ews_pay_adjustments`, `ews_payroll_runs`, `ews_payslips`.
- A PDF payslip is not included.

### Internal
- `tests/e2e_payroll_close.py` (33 checks); `PayCalculator::month()` takes the adjustments.

## 3.31.41
### Added
- **wp-admin → Payroll** (phase 1; WordPress administrators, or a role given the new "Manage
  Payroll" permission on Roles & Permissions — no EWS role has it by default). Employees see nothing.
  - **Salaries:** basic salary and allowances per employee, with the date each salary starts.
    Earlier months keep the salary they had; the history can be opened and a wrong entry removed.
    The Audit Log records that a salary was set, never the amounts.
  - **Monthly Payroll:** each employee's pay for a month, worked out from attendance with the
    report engine's figures: absence, late arrival (from the shift start, once past the grace),
    early leave without an approved request, unpaid leave, and approved overtime actually worked
    (× 1.35 on work days, × 2 on days off and company holidays). Opening an employee shows the days
    behind every figure. Days without a Sign Out are flagged for review (counted as worked).
  - **Rules:** a day's pay (basic + allowances, or basic only, ÷ 30), what an absent day deducts,
    the overtime rates and an optional monthly limit on deductions. Listed on Settings Overview.
  - **Export to Excel:** one row per employee, plus a sheet with every day behind the figures.
- **Leaves → leave types: "Paid %"** (100 = paid, the default for every existing type; 0 = unpaid),
  used by Payroll.

### Notes
- Amounts are before income tax and social insurance. The rates and limits must follow the labour
  law and company policy; check them with HR or the accountant.
- An employee's first salary is paid from its start date (÷ 30 per day); after that, the salary in
  effect on a month's last day covers the whole month.
- Database 3.31.14: new table `ews_pay_rates`, column `paid_percent` on `ews_leave_types`.

### Internal
- `src/Payroll/` (PayCalculator, PayRules, Hooks), `includes/trait-payroll.php`,
  `templates/admin/payroll.php`. Tests: `tests/e2e_payroll.py` (33 checks, a month with every kind of
  day and the net pay worked out by hand), `tests/unit/PayrollTest.php`.

## 3.31.40
### Added
- **wp-admin → Settings Overview** (administrators only): every Workforce One setting in one
  read-only list, grouped by area, with its current value, its default, whether it was changed and
  an Edit link to the page where it is set. "Only changed" shows just the changed ones. Settings the
  plugin writes itself and values kept from older versions are labelled as such; stored settings
  this version does not use are listed by name.
- **Export settings (JSON)** on the same page, for support: every setting with value, default and
  changed, plus the plugin, WordPress and PHP versions. Secrets (push private key, kiosk secrets)
  are never shown or exported, only whether they are set; employee data (birthdays, face reset
  requests) is only counted. Each export is recorded in the Audit Log.

### Internal
- `src/Settings/Options.php` lists all 59 settings with their defaults. Code reads settings through
  `$this->option()`, which uses those defaults, instead of repeating a default at each
  `get_option()` (about 90 places). No default changed: every one was checked against the value
  the code used before.
- `tests/unit/OptionsTest.php` fails when code uses a setting that is not listed, or passes
  `get_option()` a different default. `tests/e2e_settings_overview.py` (27 checks) runs in CI.

## 3.31.39
### Fixed
- The installed app (Add to Home Screen) opened on the site's home page instead of the employee
  app when the `[employee_app]` page is not the front page. It now opens on the app page.
- Phones that already installed the app keep it: the manifest now has an `id` equal to the old start
  URL, which is how phones identify an installed app. Nothing changes on sites whose app page is the
  front page.

### Internal
- `tests/e2e_pwa.py` 27 checks (start page, id, front-page case); `tests/pwa_browser.js` checks the
  id and start page as Chromium reads them.

## 3.31.38
The installable app (PWA, `includes/trait-pwa.php`) moved to the new structure. **No change for
phones:** the manifest, the service worker, the page tags, the splash screen, the install banner and
the push helpers are byte-for-byte the same as before (checked against a snapshot of the old output
for several splash settings, and the full app pages).

### Internal
- `src/Pwa/Manifest.php` (manifest and service-worker values; unit tested) and `src/Pwa/Hooks.php`
  (registered in the same order as before). Output in `templates/pwa/head.php`, `footer.php` and
  `service-worker.php`.
- `tests/e2e_pwa.py` (24 checks: manifest, icons, service worker headers and cache, offline assets,
  head tags, splash settings and escaping, install banner, push helpers, other pages untouched) and
  `tests/pwa_browser.js` (Chromium: the service worker installs, controls the app page and fills its
  cache; the manifest is installable; the splash goes away; no errors). Both run in CI.
- This was the last module with HTML inside PHP strings.

## 3.31.37
Employee Polls: reworked and moved to the new structure (`includes/trait-polls.php`).

### Added
- **Audience:** a poll is for everyone or for one department; other departments neither see it nor
  can vote in it.
- **When results are shown:** after the employee votes (as before), when the poll closes, or to admins
  only. Employees who voted see "Results will be shown when the poll closes" in the meantime.
- **Changing a vote** until the poll closes (optional per poll); the employee's own choice is marked
  in the results.
- **Anonymous or named:** anonymous (the default, as before) exports only the counts; a named poll
  also exports who voted for what.
- **Notify employees** when a poll opens (in-app and push, once), to its audience only.
- **Polls page** in the employee app (menu item "Polls", shown when there is a poll for the
  employee): open polls, unanswered first, then past polls with their results. The Dashboard shows
  the newest poll the employee has not answered, with "See all polls" (before, only the newest poll
  was ever shown, so an older open poll could not be answered).
- **Admin list:** each poll's state (Open, Scheduled, Closed, Hidden, Archived), audience,
  participation ("12 of 40 voted (30%)"), results and **CSV export**. "Closes in 3 days" on open
  polls. Percentages now add up to 100.

### Fixed
- Creating a poll was recorded as an update in the Audit Log.
- A refused vote (poll closed or switched off, not for the employee's department, a second vote)
  showed a bare error page; the employee now goes back to the poll with the reason.
- Archiving a poll now ends it properly: it is shown to its audience under past polls with its
  results, and cannot be voted in or reactivated by mistake.
- The admin page showed any text put in its link as an error; it now shows only its own messages.

### Internal
- `src/Polls/PollRules.php` (state, audience, voting, results visibility, checks, percentages,
  participation; unit tested) and `src/Polls/Hooks.php`. HTML in `templates/admin/polls.php`,
  `templates/app/polls.php` and `templates/app/poll-card.php`; `assets/css/admin-polls.css` and
  `assets/js/admin-polls.js` (were inline). Schema 3.31.13 adds the poll settings columns.
- `tests/e2e_polls.py` (33 checks).

## 3.31.36
Auto Attendance (`includes/trait-auto-attendance.php`) moved to the new structure.

### Fixed
- **Overnight rules never signed out.** A rule such as 22:00 → 06:00 tried to record the 06:00 Sign
  Out on the same day, before the 22:00 Sign In, and skipped it. A Sign Out earlier than the Sign In
  now means an overnight shift: it is recorded the next morning, on the day the shift started (as
  for manual Sign Out after midnight), and a one-time overnight rule switches off after it. The list
  shows "(next day)" next to such a Sign Out.
- **Weekly rules ran on the wrong weekday on sites west of UTC** (the Americas): the weekday was
  read from midnight UTC converted to the site's time zone, i.e. the day before. It now comes from
  the date itself. Sites in Egypt and the Gulf were not affected.
- A one-time rule for a day the employee was off or on leave stays listed as enabled no longer: it
  switches off once its day has passed.

### Internal
- `src/Attendance/AutoRules.php` (days, overnight rules, what is due; unit tested) and
  `src/Attendance/AutoHooks.php`; HTML in `templates/admin/auto-attendance.php`; the confirmations
  in `assets/js/admin-organization.js` (were inline).
- `tests/e2e_auto_attendance.py` (22 checks): saving, the cron (times, no duplicates, leave and
  holidays skipped, weekly days, overnight, a site west of UTC), switch off, delete, bulk Sign Out.

## 3.31.35
Departments and Teams (`includes/trait-departments.php`, `includes/trait-teams.php`) moved to the
new structure.

### Fixed (wp-admin → Departments)
- **The page's checks did not stop anything.** Each check redirected with an error but then carried
  on (`wp_safe_redirect(...) or exit` never reaches `exit`), so a department was saved with a
  duplicate name, with no code, or with a manager from another department, and **a department that
  still had employees or teams was archived** (its employees kept pointing to an archived
  department). Every check now stops the save or the archive.
- **Creating a department was recorded as an update** in the Audit Log (same for teams).
- The page showed any text put in its link as an error; it now shows only its own messages.

### Fixed (wp-admin → Teams)
- **The reason a team could not be saved is shown.** It always said "Please verify the team name,
  manager and members"; it now says which: a missing field, a manager or member from another
  department, or a name already used (also by an archived team: archived names stay reserved, which
  is why creating a team with an archived team's name failed with no explanation).
- The team form lists only the chosen department's employees as manager and members, and each
  employee shows their department. The team list shows each team's department.

### Internal
- `src/Organization/OrgRules.php` (the checks and their messages; unit tested) and
  `src/Organization/Hooks.php`; HTML in `templates/admin/departments.php` and `teams.php`; the
  Archive confirmations and the team form filter in `assets/js/admin-organization.js` (were inline).
- `tests/e2e_organization.py` (26 checks).

## 3.31.34
Kiosks, QR codes and Presence Verification (`includes/trait-presence.php`) moved to the new
structure.

### Fixed
- **Links sent outside the app opened the home page.** Push notifications (presence requests,
  breaks, tasks, face resets, notifications) and redirects without a referring page went to
  `/?ews_view=…`. On a site where the app has its own page (e.g. `/app/`), the home page does
  not show the app, so the employee landed on the website instead of the request. They now go to
  the page that holds `[employee_app]`, or to the home page when there is none.
- **The Presence Verification page showed any text put in its link.** Its error message came from
  the link itself (`presence_error=<text>`), so a forged link could show a fake message on the
  page. The link now carries only a code, and the page shows only its own messages.

### Internal
- `src/Presence/QrCode.php` (QR payload, parsing, slot freshness, signature; unit tested) and
  `src/Presence/Hooks.php`. HTML in `templates/admin/presence-kiosks.php`, `templates/kiosk.php` and
  `templates/app/presence.php`. The kiosk script and style (`assets/js/kiosk.js`,
  `assets/css/kiosk.css`) and the camera scanner (`assets/js/presence-scan.js`) are files instead of
  inline code.
- `app_home_url()` (the app page, remembered in `ews_app_page_id`).
- `tests/e2e_presence.py` (25 checks): kiosks (create, secret stored as a hash, audit, disable)
  and the presence request flow (notification, wrong location, invalid or expired codes, double
  verification, expiry, forged messages).

## 3.31.33
Work Locations (`includes/trait-locations.php`) moved to the new structure.

### Fixed (wp-admin → Work Locations)
- **Archiving the default location left it marked as the default.** The next active location
  became the default too, so two rows carried the flag (one archived). Archiving now clears it and
  hands the default to the next active location straight away; the list shows "Default" only on an
  active location.
- The employee location list said "No default location" for an employee without an assigned
  location; it now says "Default location", which is what Sign In uses for them.

### Removed
- The old single-location "Location Settings" page and its save action. The page had no menu entry
  (Work Locations replaced it), so it could not be opened. Its saved values are still used, as before,
  when no work location exists.

### Internal
- `src/Locations/LocationRules.php` (coordinates, radius 10–5,000 m, seats, default; unit tested)
  and `src/Locations/Hooks.php`; HTML in `templates/admin/locations.php`; the Archive confirmation in
  `assets/js/admin-locations.js` (was inline).
- `tests/e2e_locations.py` (21 checks): add, validation, default, edit, seats, employee assignment,
  archive, access.

## 3.31.32
Internal: `includes/trait-core.php` (1,462 lines) split by topic. No behaviour change: the 109
methods and properties were moved, not edited, and a check confirmed each one is byte-for-byte the
same before and after.

### Internal
- `trait-core.php` keeps the request caches and small shared helpers (316 lines). New:
  `trait-schema.php` (tables and the schema upgrade), `trait-work-time.php` (shifts, working hours,
  working days, holidays), `trait-schedule-types.php`, `trait-breaks.php`, `trait-face.php`,
  `trait-permissions.php` and `trait-profile-account.php`.
- CI reads the schema version from `trait-schema.php`.

## 3.31.31
The approval engine (`includes/trait-approvals.php`) moved to the new structure, with its
wp-admin page.

### Fixed (wp-admin → Approval Workflows)
- **Settings that did nothing are gone.** The page offered Early Leave and Shift Swap approval,
  but neither module uses approval workflows: whatever was saved was ignored. They are now named
  in one line that says managers decide them.
- **Only the modes a workflow supports are offered.** Vacation and Overtime act only on
  "Level 1" and "Level 1 + Level 2". "Sequential" or "Peer" could be saved for them, and then
  the workflow was silently ignored and any manager could approve. They now offer No approval,
  Level 1 and Level 1 + Level 2; Face Reset also offers Sequential. Saving another mode is refused
  with the reason, and a mode saved by an older version is pointed out on its card.
- **"No approval" says what it does.** It differs per module: a leave is still decided by
  managers (no approval chain), while overtime and face resets are approved automatically. The
  page used to say "proceeds without approval" for all of them.

### Internal
- `src/Approvals/Workflows.php` (modes, checks, steps) and `StateMachine.php` (request and step
  states), unit tested; `src/Approvals/Hooks.php`; HTML in `templates/admin/approvals.php`, the
  page script in `assets/js/admin-approvals.js` (was inline). An unused helper was removed.
- `tests/e2e_approvals.py` (26 checks): the settings page, supervisors, and the two-level flow
  through Leave (order of levels, double decisions, rejection, missing or unlinked approvers).

## 3.31.30
Reports: Location Capacity (the last report of the plan's phase 2).

### Added
- **Seats per location** (wp-admin → Work Locations): how many people a location holds; empty
  means no limit. Shown in the locations list.
- **Location Capacity report** (employee app → Reports): for each active location and working day,
  the people planned there against its seats, the occupancy and, on past days, how many of them
  signed in. A day is "near capacity" from 90 % and "over capacity" above the seats. Without dates
  it shows the next two weeks (a plan; "Next 2 Weeks" quick range). A per-location summary gives
  the peak and the days over / near capacity. CSV and Excel (one row per location and day).
  - Who takes a seat: an employee scheduled with a type that requires the location (e.g. Office),
    at their assigned location (or the default location, as at Sign In). WFH, leave, missions and
    company holidays take none.
  - A department manager sees the whole location (the seats are shared) and how many of the people
    are their own employees.

### Internal
- `src/Reports/Capacity.php` (unit tested); `seats` column on the locations table (schema 3.31.12).
- `tests/e2e_capacity.py` (19 checks).

## 3.31.29
Reports, phase 2: the Overtime and Leave & Balances reports, overtime on days off, the daily
attendance trend and saved views.

### Added (employee app → Reports)
- **Overtime report** (when the Overtime feature is on): per employee, the requests of the period
  by status, approved hours, the hours actually worked in them, utilisation (worked / approved),
  days worked and unapproved extra time after the shift. Only employees with overtime are listed.
  CSV and Excel.
- **Leave & Balances report**: per employee, the days on leave in the period by type, the leave
  requests overlapping the period (approved / pending, with their days), and the remaining balance
  of every active leave type for the period's year ("16 / 21", with entitlement, used and pending on
  hover; overdrawn balances in red). CSV and Excel.
- **Daily attendance trend** on the Attendance Summary: one bar per working day, coloured by the
  rate (90 %+, 75 %+, below), with the day's present / late / absent counts on hover.
- **Saved views**: save the report shown, with its filters, under a name; it is listed above every
  report for you (up to 12; same name replaces). A quick range (This Month, Last Week, …) is saved
  as the range, so the view always opens on the current period; other periods keep their dates.

### Fixed (Reports → Timesheet)
- **Work on a day off was missing from the Timesheet.** Only configured working days were counted,
  so hours and approved overtime on a weekend did not reach payroll. Days off on which the employee
  signed in or had approved overtime now count (net hours, worked days, overtime), with no expected
  hours. The Daily Log, Summary and Workforce reports still list working days only.
- **Overtime on a company holiday or a day off** counted only the part outside the normal shift
  hours. There is no shift on those days, so the whole approved window now counts.

### Internal
- `src/Reports/OvertimeReport.php`, `LeaveReport.php`, `Trend.php`, `SavedViews.php` and
  `DayMetrics::offDayOvertime()` (unit tested). Saved views are user meta `ews_report_views`.
- `tests/e2e_reports_more.py` (27 checks).

## 3.31.28
### Fixed (Sign In / Out)
- **QR Sign In works on sites outside UTC (Egypt, the Gulf, …) (K3).** The phone's location time
  (Unix time, UTC) was compared with WordPress *local* time, so on a UTC+3 site every location
  looked three hours old: QR Sign In was refused with "Location access is required", and every
  Sign In was saved as "unreliable / stale_timestamp", so the integrity column of the
  Sign In / Out Report was wrong. The comparison now uses `time()`.
- **Existing records are repaired once.** On upgrade, rows saved as "stale_timestamp" are
  re-checked against their own time in UTC; rows that really were stale stay that way.
- **Sign Out after midnight on an overnight shift (K4).** After midnight the app looked only at
  the new day, found no Sign In and refused the Sign Out (the Sign In page showed no actions at
  all). An overnight shift now belongs to the day it started: after midnight, and after its end
  while it is still open, the Sign In page, Sign Out, breaks and the holiday check use that day,
  and the Sign Out is recorded on it.

### Internal
- `src/Attendance/ShiftDay.php` (which day the current shift belongs to; unit tested) and
  `attendance_day()`; schema target 3.31.11 runs the one-time integrity repair.
- `tests/e2e_timezone.py` runs on Cairo time: Sign In integrity, QR Sign In, Sign Out after
  midnight and after the shift end, and the repair. `tests/e2e_setup.php` resets the site to UTC.

## 3.31.27
Reports, phase 1 / round 4: the Workforce report on the engine, and clean-up. This completes
phase 1 of the reports plan (engine, Attendance Summary, Daily Log, Timesheet, Excel).

### Fixed (employee app → Reports → Workforce)
- **Every schedule type is counted.** The report had a fixed list of types, so a type you added
  (e.g. Field Visit) disappeared from the counts. Types are now grouped as Office, WFH, Leave,
  Business Trip (incl. Training Course), Other and Not Set.
- **Company holidays have their own column** (the holiday was counted as an ordinary Office day).
- **Actual absences are shown next to the plan** (an absent employee planned for Office was not
  counted as absent).
- The CSV and Excel export the same columns as the screen.
- The Export CSV / Export Excel buttons no longer grow to giant size on narrow screens.

### Fixed (Schedule → Send schedules)
- A department manager's "Send schedules" emailed every employee in the company; it now emails
  the employees the sender manages (administrators: everyone).

### Internal
- `src/Reports/Workforce.php` (unit tested). The Daily Log and Workforce views moved to
  `templates/app/report-daily.php` and `templates/app/report-workforce.php`. Removed the never-shown
  `overtime_report_content()` (an Overtime report on the engine is planned for phase 2).

## 3.31.26
Reports, phase 1 / round 3: the Timesheet and a fuller Excel export.

### Added (employee app → Reports)
- **Timesheet** tab: worked hours per employee for payroll — worked days, net and expected hours
  (also as decimals, e.g. 7:10 = 7.17), the balance, overtime approved / worked / unapproved extra
  (when Overtime is on), late and early-leave minutes, absent days, leave days with the leave taken
  by type (e.g. "Sick Leave 1; Vacation 2") and holidays.
- **Excel exports have more sheets.** The Attendance Summary and the Timesheet add a "Daily Details"
  sheet (every employee-day behind the totals), and every export ends with a "Definitions" sheet
  explaining each figure. Decimal hours are real numbers, so Excel can add them up.
- **Exports are recorded in the Audit Log** (report, format, period and filters).

### Fixed
- Overtime worked used the first Sign Out of the day instead of the last, and was measured
  against the shift of the user looking at it rather than the employee's. Neither showed on the
  screens in use (the Dashboard asks about the signed-in employee; the overtime report that
  asked about others was never displayed), but the Timesheet relies on it. Overtime now has one
  rule set (`DayMetrics::overtime()`, unit tested) used by the Dashboard and the reports.
- Excel files declare a default cell style (some readers warned that it was missing).

### Internal
- `src/Reports/Timesheet.php` and `src/Reports/Definitions.php`; `report_days()` adds approved,
  worked and unapproved overtime to every day; the Excel writer builds any number of sheets.

## 3.31.25
Reports, phase 1 / round 2: the Report Center and the Attendance Summary.

### Added (employee app → Reports)
- **Report Center.** One page with the reports as tabs (Attendance Summary, Daily Log, Workforce)
  and one shared filter bar: period with quick ranges, team, employee and employee status (the
  result filter appears on the Daily Log only). Reports opens on the Attendance Summary.
- **Attendance Summary.** One row per employee: expected days, present / late / absent / leave,
  attendance and punctuality rates, late and early-leave minutes, missing Sign-outs, average first
  Sign In, net and expected hours and the balance between them. Columns sort by clicking their title.
  Every count opens the Daily Log days behind it. A rate with no days behind it shows "—", not 0%.
- **KPIs compared with the previous period** of the same length (e.g. "▲ 3 pts vs previous");
  when that period has no data the card says so instead of showing a made-up change.
- CSV and Excel export of the summary, with the same columns and cards.

### Internal
- `src/Reports/EmployeeSummary.php` (per-employee and total figures, previous period) is unit
  tested; the shell and the summary are `templates/app/reports.php` and
  `templates/app/report-summary.php`; sorting is `assets/js/reports.js`. The Daily Log and
  Workforce reports no longer carry their own copies of the filter form.

## 3.31.24
Reports, phase 1 / round 1: one calculation engine for report days, and the numbers it fixes.

### Fixed (employee app → Reports → Attendance, and its CSV / Excel exports)
- **Working hours now deduct breaks.** A 09:05–17:00 day with a 45-minute break showed 7 h 55 min;
  it now shows 7:10 net. Overnight shifts get their hours (they showed nothing).
- **A company holiday is "Holiday", not "Leave".** Every employee's holiday counted as a leave day,
  so the Leave card was inflated (7 instead of 1 in the test week); holidays have their own card
  and expect no hours.
- **The Excel summary shows the screen's numbers.** It recomputed its own cards from the CSV text
  (Office / WFH from the plan, Leave from Vacation only) and disagreed with the screen.
- New columns on screen and in the exports: late minutes (from the shift start), early-leave
  minutes (before the shift end), break minutes, net hours and expected hours (shift length minus
  the allowed break).
- Business-trip types such as Training Course count under Business Trip.
- The report opens on this month to date (it opened on today only), using the site's time zone.

### Internal
- `src/Reports/DayMetrics.php` measures one employee-day (result, late / early minutes, net and
  expected minutes, missing Sign Out) and `src/Reports/Summary.php` counts them; both are unit
  tested. `report_days()` loads schedules, first Sign In, last Sign Out and closed breaks for a
  period and runs every day through the engine. The CSV and the Excel file are built from one
  `report_export_table()`. Removed the unused `report_csv()` and `report_xlsx_cell()`.
- `tests/e2e_reports.py` pins the report, its CSV and Excel, the default period and department scope.

## 3.31.23
### Changed (employee app)
- The profile menu (picture / initials at the top right, with My Profile and Log out) now shows
  on desktop too. It was shown only on phones, so on a computer My Profile could not be reached
  from the menu.

## 3.31.22
### Fixed (employee app → login and frame)
- **A wrong password now stays in the app.** Nothing ever sent a failed login back to the app's login
  page, so employees landed on the plain WordPress login screen and the app's "The username or
  password is incorrect" message never appeared. A failed login from the app's form now returns
  to it with that message.
- **"You have been logged out successfully" now appears.** Log out links returned to the app
  without the "logged out" flag the login page waits for.
- A page you may not open (e.g. Attendance for an employee) showed the Dashboard but kept the
  other page's title; the title now matches what is shown.
- The menu highlights People on a colleague's profile, and the right item when the address uses
  capitals (e.g. `ews_view=Schedule`).
- The profile menu initials use first and last name, as on the profiles.

### Internal
- The frame moved to `includes/trait-app-layout.php` (which view is shown and who may open it is
  now one list, used by both the page and the menu), HTML to `templates/app/layout.php` and
  `templates/app/login.php`, the login styles to `assets/css/workforce-one.css` (+ RTL), and the
  frame's inline script (profile menu, notices) to `assets/js/workforce-one.js`. Behaviour is
  pinned by `tests/e2e_layout.py`. `includes/trait-frontend.php` is now 441 lines (from 2061): the
  face REST routes, small shared helpers, asset registration, Smart Nudges and the Sign In view.

## 3.31.21
### Fixed (employee app → People and a colleague's profile)
- **Profiles broke when "Show supervisor" was on.** The page asked the database for a
  `supervisor_id` column that does not exist (supervisors are approval relationships), so every
  profile said "Employee not found". The supervisor now comes from the same relationship as
  wp-admin → Employees.
- **Kudos explain why they were refused.** Over the weekly limit, a duplicate, an unknown category
  or an unavailable colleague all showed "Unable to send Kudos"; the reason was dropped on the
  way back. Each now has its own message.
- Kudos can no longer be sent while profiles hide the Recognition section (the form is not shown
  then, but the action accepted direct requests).
- A colleague's profile said "Your earned milestones" / "Your achievements will appear here", and
  showed Achievements even with the Achievements feature switched off.
- Initials use first and last name, as on the other profiles.

### Internal
- People and the colleague profile moved to `includes/trait-people-view.php`, HTML to
  `templates/app/people.php` and `templates/app/employee.php`, styles to `assets/css/workforce-one.css`
  (+ RTL), the Kudos toggle (inline `onclick`) to `assets/js/people.js`. Behaviour is pinned by
  `tests/e2e_people.py`. `includes/trait-frontend.php` is now 691 lines.

## 3.31.20
### Fixed (employee app → Dashboard)
- **The managers' snapshot counts the right people.** Archived employees' schedules were counted
  in "Office Today"; Training Course and other mission/leave types were left out of
  "Leave / Mission" (only Vacation and Business Trip counted); a department manager saw the whole
  company. Now: active employees of the manager's department, every leave and mission type.
- On a company holiday nobody is counted in the Office or at home, and the holiday is named.
- The managers' dashboard closed one `<div>` too many, breaking the page around it.
- The employee's "Today's Schedule" and "My Week" show a company holiday as General Leave
  (they showed the planned Office/WFH and "Working day").

### Fixed (employee app → My Profile)
- "View Leave" opened the Dashboard (it linked to a view that does not exist).
- Recent Attendance showed every Sign In as "Present" even when late, and an older-style late
  Sign In as "No Sign In"; the result now follows the employee's shift.
- On a company holiday "Today" and "My Week" show General Leave (not "Not Signed In").
- Leave balances show 19.5 instead of 19.50; initials follow the admin profile (first + last name).

### Internal
- Dashboard moved to `includes/trait-dashboard-view.php` + `templates/app/dashboard.php` (the
  snapshot rule is `Insights::snapshot()`, unit tested); My Profile to `includes/trait-my-profile.php`
  + `templates/app/my-profile.php`, its styles to `assets/css/workforce-one.css` (+ RTL) and its
  script to `assets/js/my-profile.js`. Behaviour is pinned by `tests/e2e_dashboard_view.py` and
  `tests/e2e_my_profile.py`. `includes/trait-frontend.php` is now 817 lines (from 2061).

## 3.31.19
### Fixed (employee app → Leave and Overtime)
- **Managers' Leave page layout.** With no cancellation requests waiting, the "Cancellation Requests"
  card was never closed, so the cards after it (Pending Early Leave) were drawn inside it. Empty
  manager lists now say so ("No Pending Leave Requests", "No Cancellation Requests").
- **Results were shown twice.** Every result (leave sent, errors, Early Leave errors, overtime sent…)
  appeared both as the layout's pop-up and again inside the page — an Early Leave error opened two
  dialogs. Only the pop-up remains.
- "View all leave requests" appeared with exactly six requests (nothing more to show); it now
  appears only when there are more.
- The Early Leave allowance showed hours like "1.6666666666667"; it now shows "1.67".
- Durations read "1 hour 30 min" in English only; they now use the translated "1 h 30 min" also
  used by the Overtime form. The working-day counter, "working day(s)", "day(s)", the approval
  "Level" and the overtime reason placeholder are translated too (Arabic added).
- Cancelled leave requests are shown in grey instead of red (as if rejected).

### Correction (3.31.17)
- The 3.31.17 notes said conflicting grid changes were not reported; they were (the "Schedule
  Conflict" pop-up). The inline sentence added for them duplicated that pop-up and was removed.

### Internal
- Leave and Overtime views moved to `includes/trait-leave-view.php`, HTML to `templates/app/leave.php`
  and `templates/app/overtime.php`, styles to `assets/css/workforce-one.css` (+ RTL), scripts to
  `assets/js/leave.js` and `assets/js/overtime.js`; number/duration formats to
  `src/Support/Format.php` (unit tested). Behaviour is pinned by `tests/e2e_leave_view.py`.
- Removed the unused pre-3.x `vacation_request_create()` / `vacation_request_respond()` handlers
  (the hooks have pointed to the Leave module for a long time).

## 3.31.18
### Fixed (employee app → Attendance Insights)
The app's Attendance Insights page had its own copy of the calculations and disagreed with the
wp-admin page (fixed in 3.31.15). It now uses the same code, so:
- Employees with attendance tracking switched off are left out (they counted as Office and Absent).
- Training Course and other business-trip types count as Business Trip, and custom schedule types
  get their own "Other" row (both counted as "Not Set").
- An impossible date in the address (e.g. 2026-02-31) falls back to today instead of another week.
- In Arabic the employee drawer opens from the left and the first column sticks on the right
  (the page's inline styles were never flipped for RTL).

### Internal
- The page moved to `includes/trait-attendance-insights.php` next to the wp-admin page, which
  now shares `insights_teams()` / `insights_employees()` / `insights_compute()` with it. HTML in
  `templates/app/attendance-insights.php`, styles in `assets/css/workforce-one.css` (+ RTL), the
  drawer and pickers in `assets/js/app-attendance-insights.js`. Behaviour is pinned by
  `tests/e2e_app_insights.py`.

## 3.31.17
### Fixed (employee app → Attendance, the managers' grid)
- **Refused changes are now reported.** A change with an unknown status, or for an employee the
  manager may not manage, was dropped while the page still said "Saved 0 schedule record(s)";
  it now says how many changes could not be saved. (Changes lost to another manager's newer edit
  were already reported by the layout's "Schedule Conflict" pop-up; that pop-up no longer
  reappears after the next successful save.)
- **Department managers can no longer change another department through the no-JavaScript form**
  (the normal grid already refused it).
- A Training Course or other business-trip type showed "— Not scheduled"; it now shows its name.
- A company holiday shows its name under "Leave".
- Day results use the same rules as wp-admin → Attendance Insights, so the two pages agree.

### Internal
- The grid moved to `includes/trait-attendance-grid.php`, HTML to `templates/app/attendance.php`,
  its inline script and `onchange` handlers to `assets/js/attendance-grid.js`, and the badge /
  result-message rules to `src/Attendance/GridRules.php` (unit tested). Behaviour is pinned by
  `tests/e2e_attendance_grid.py` (results, saving and its concurrency guard, department scope, CSV import).

## 3.31.16
### Fixed (employee app → Team Schedule)
- **A day that has already passed can no longer be swapped.** The swap form offered every
  Office/WFH day of the week, including past days, and the server accepted them, so a swap could
  rewrite yesterday's schedule (and its attendance). Requests and acceptances for a past day are now
  refused with a clear message (translated to Arabic); an administrator can still decide from the
  Requests page.
- The week label said "This week" for every week; it now says This week / Next week / Previous
  week, or the date range.
- When no day can be offered, the swap panel says so instead of showing an empty Day list.
- The "No employees found" row spans every working-day column (it was fixed at 6 columns).

### Internal
- The Team Schedule moved to `includes/trait-schedule-view.php`, HTML to `templates/app/schedule.php`,
  its inline scripts and `onclick` handlers (swap form, PDF, WhatsApp, confirm) to
  `assets/js/schedule.js`, and the team ordering to `src/Schedule/TeamOrder.php` (unit tested).
  Behaviour is pinned by `tests/e2e_schedule_view.py`.

## 3.31.15
### Fixed (wp-admin → Attendance Insights)
- **Clicking a count always shows the employees behind it.** The overview tiles, the Workforce
  Distribution rows and the "Review" buttons did nothing; only the weekly table and the attendance
  buttons opened the list. "Review" now opens the employee's profile.
- **Vacation and other leave types are planned as Leave** (the overview tiles counted them as
  "Not Set" while the card above said "Leave"), custom schedule types get their own "Other" row,
  and business-trip types count as Business Trip.
- Employees with attendance tracking switched off are left out (they were Absent every day).
- "Expected to sign in" counts every schedule type that requires Sign In (it counted Office and
  WFH only); the Missing Sign-out list uses the employee's last Sign Out of the day.
- An impossible focus date falls back to today.

### Internal
- Attendance Insights moved to `includes/trait-attendance-insights.php`, HTML to
  `templates/admin/attendance-insights.php`, styles to `assets/css/admin-attendance-insights.css`
  (+ RTL), the drill-down to `assets/js/admin-attendance-insights.js`, rules to
  `src/Attendance/Insights.php` (unit tested). `includes/trait-admin.php` now holds only the menu, the
  shared admin assets and a few one-line pages (124 lines, from 2101).

## 3.31.14
### Fixed (wp-admin home and Audit Log)
- **The admin dashboard counts the right people.** It only looked at Office and WFH days, so
  employees on a custom schedule type that requires Sign In were never counted; employees with
  attendance tracking switched off were counted as No Show every day; and on a company holiday
  everyone scheduled was a No Show. Expected now = active, tracked, and scheduled on a type that
  requires Sign In, on a day that is not a company holiday (which is shown instead).
- **Audit Log:** an Action filter; the Target column now names shift swaps (employees and date),
  leave types, company holidays and Kudos (they showed "—"); a From/To range entered the wrong
  way round is swapped; impossible dates are ignored.

### Internal
- Admin home and Audit Log moved to `includes/trait-admin-dashboard.php`, HTML to
  `templates/admin/dashboard.php` and `templates/admin/audit.php`, rules to
  `src/Attendance/TodayStatus.php` and `src/Audit/AuditFilters.php` (unit tested).

## 3.31.13
### Fixed
- **On Time / Late Arrival now follows the employee's own shift everywhere.** The Sign In / Out
  report, its CSV, the admin dashboard and the employee's own dashboard and Sign In page judged a
  sign-in against the company working hours, so someone on a 10:00 shift who signed in at 10:05 was
  shown as late. (The attendance reports already used the shift.)
- **Employee profile:** today's card now shows "Late" for a late sign-in (it showed "Present"
  unless the record was an old-style late sign-in), and initials of Arabic and other non-Latin
  names are shown (they came out empty).
- The hidden "Employee Profile" menu entry no longer appears in the admin menu on other pages
  (opening it there only said "Employee not found").

### Internal
- Employee profile moved to `includes/trait-employee-profile.php`, HTML to
  `templates/admin/employee-profile.php`, styles to `assets/css/admin-employee-profile.css`
  (+ RTL), summary rules to `src/Employees/ProfileSummary.php` (unit tested).

## 3.31.12
### Fixed
- **View Navigation: the People page can be configured.** It was missing from the admin page
  (the app had its own list), so it could not be renamed, reordered or hidden. The page and the
  app now use one list.
- **Employee Moments: saving no longer erases the dates of archived employees**, which were
  dropped because only the employees shown on the form were kept. Impossible dates (e.g. 30 Feb)
  and birthdays in the future are refused. Birthdays and work anniversaries on 29 February are
  celebrated on 28 February in other years.
- Smart Nudges: sending a test push no longer also says "settings saved".
- Employee Profile, View Navigation and Recognition: changes are posted and then redirected, so
  refreshing the page no longer repeats a save, reset or Kudos removal. Navigation changes are
  audited.

### Internal
- These five pages moved to `includes/trait-engagement-admin.php` with HTML in
  `templates/admin/`, Smart Nudges styles in `assets/css/admin-smart-nudges.css` (+ RTL), rules in
  `src/Settings/{Navigation,Moments,SmartNudges}.php` (unit tested, also used by the app) and
  hooks in `src/Settings/EngagementHooks.php`.

## 3.31.11
### Fixed (wp-admin → Achievements)
- **Manually granted achievements no longer pile up in the "Automatic Achievements" list.**
  Each grant is stored as its own definition, and every one of them was listed there.
- Removing a manual achievement from an employee's profile also retires its definition, and the
  profile now confirms the removal (the message was only on the Achievements page).
- An unsupported badge icon is replaced by the default 🏅 instead of being saved empty.
- The "Earned achievements" total counts Swap achievements too.
- Errors (feature off, no name, unknown employee) are shown on the page instead of a blank
  error screen; the icon picker is labelled "Badge Icon".

### Internal
- Achievements page moved to `includes/trait-achievements-admin.php`, HTML to
  `templates/admin/achievements.php`, styles to `assets/css/admin-achievements.css` (+ RTL), the
  icon picker to `assets/js/admin-achievements.js`, rules to `src/Achievements/ManualGrant.php`.

## 3.31.10
### Fixed
- **Roles & Permissions: users with two roles kept losing permissions.** Switching a permission
  off stored it on the role as an explicit "false", and WordPress lets that "false" override a
  "true" from the user's other role, so e.g. someone who is both EWS Manager and EWS Employee
  lost the Manager's permissions. A switched-off permission is now removed from the role. The
  upgrade converts existing "false" entries (they stay off) and remembers the matrix, so later
  upgrades never turn removed permissions back on.
- Someone who manages roles through an EWS role (not a WordPress administrator) can no longer
  remove "Manage Roles & Permissions" from every role they hold and lock themselves out.
- Notification Settings: the **VAPID Subject** next to "Send Test Push" was never saved. It is
  now saved when the test is sent (only a mailto: address or an https URL, as Web Push requires).
- Notification Settings: saving the retention period now shows a confirmation; policy changes
  are audited.

### Internal
- Both pages moved to `includes/trait-settings-pages.php`, HTML to `templates/admin/roles.php` and
  `templates/admin/notifications.php`, styles to `assets/css/admin-notifications.css` (+ RTL),
  rules to `src/Settings/RolePermissions.php` and `src/Settings/NotificationSettings.php` (unit tested).
- Schema version 3.31.10 (runs the role migration once).

## 3.31.9
### Fixed (wp-admin → Sign In / Out Report)
- **Manual records are checked like real ones:** a second Sign In (or Sign Out) on the same day
  is refused, and a Sign Out must be after the Sign In. Before, any number could be added.
- **Editing a record keeps its employee and type.** The form did not select the record's
  employee, and a Late Sign In could only be saved back as a plain Sign In.
- **Location of manual records** is checked against the employee's Work Location, like a real
  Sign In (it used the old single-location setting). The Radius column shows that location's radius.
- Records of archived employees can be edited.
- **CSV exports are safe to open in Excel:** cells starting with `=`, `+`, `-` or `@` (e.g. a name
  typed as a formula) are written as text instead of being run as formulas. Applies to the
  Sign In / Out and Reports exports.
- The Sign In / Out CSV link is protected against cross-site requests.
- Errors are shown on the page instead of a blank error screen.

### Internal
- Sign In / Out Report moved to `includes/trait-time-report.php`, HTML to
  `templates/admin/time-report.php`, rules to `src/Attendance/ManualRecordRules.php`, CSV helper to
  `src/Support/Csv.php` (both unit tested).

## 3.31.8
### Fixed (wp-admin → Employees)
- **Every check now runs before anything is saved.** Making an employee their own supervisor was
  refused only after the other changes were already saved (and on Add, after the employee was
  created).
- **A WordPress user can be linked to one employee only.** Linking the same user to two
  employees made it unclear who was signing in.
- **A team manager cannot be moved out of their team's Department**, including to "No
  Department". The check read the old department from a query that never selected it.
- Two employees can no longer supervise each other, and an inactive employee cannot be chosen as
  supervisor.
- An employee whose default shift was deactivated keeps it when their row is saved (the
  inactive shift is still listed for them).
- Errors and confirmations are shown on the page instead of a blank error screen.
- The page loads the WordPress user list once instead of once per employee.

### Added
- An **Archive** button per active employee (asks for confirmation when "Delete Employee"
  confirmations are on).

### Internal
- Employees page moved to `includes/trait-employee-admin.php`, HTML to
  `templates/admin/employees.php`, checks to `src/Employees/EmployeeRules.php` (unit tested).

## 3.31.7
### Fixed
- **Apostrophes and quotes are saved as typed everywhere.** Text from forms (leave and overtime
  reasons, employee and department names, task titles, holiday titles, notes, settings…) was
  stored with a backslash: "Ahmed's" became "Ahmed\'s". 77 inputs across the plugin are fixed.
- Feature Configuration: the **"Reject Early Leave Request" confirmation can now be turned off**
  (it was shown but never saved, so it always came back on).
- Feature Configuration: an Early Leave monthly allowance lower than the per-request maximum is
  refused with a message, and nothing is saved.
- Feature Configuration: the face detector input size is a choice of the sizes the model supports
  (any other number was silently replaced by 320); an empty PWA splash title falls back to the default.

### Internal
- Feature Configuration moved to `includes/trait-features.php`, HTML to
  `templates/admin/features.php`, styles to `assets/css/admin-features.css` (+ RTL), value rules to
  `src/Settings/FeatureSettings.php` (unit tested). Face and splash defaults and the confirmation
  list now live in one place.

## 3.31.6
### Fixed (wp-admin → Schedule Configuration)
- **Working hours that end before they start are refused** unless "Allow Overnight Shift" is on
  (e.g. 17:00 → 08:00 was accepted as a normal day). A refused change no longer saves the grace
  period and overnight setting on its own.
- **Shifts:** a shift that ends before it starts must be marked Overnight; two shifts cannot
  share a name; and a new shift never reuses the id of a removed one (employees whose default
  shift was removed were silently moved onto the next shift added).
- **Schedule types:** Office, WFH and Vacation (which the plugin relies on) can no longer be
  renamed or removed, and a type used in employee schedules can only be deactivated, not
  renamed or removed (that left those days with an unknown type). Duplicate names are refused
  instead of silently dropped.
- **General Leave:** a second holiday on the same date is refused.
- Every save now shows a confirmation or a clear error on the page instead of a blank error
  screen; Working Days and Working Hours had no confirmation at all.

### Internal
- Schedule Configuration moved to `includes/trait-schedule-config.php`, HTML to
  `templates/admin/schedule-config.php`, styles to `assets/css/admin-schedule-config.css` (+ RTL),
  rules to `src/Schedule/ConfigRules.php` (unit tested), hooks to `src/Schedule/ConfigHooks.php`.

## 3.31.5
### Fixed (wp-admin → Leaves)
- **Record Leave no longer eats other pending reservations.** Recording a leave subtracted its
  days from the employee's *pending* balance although they had never been reserved, so the days
  held for the employee's own pending requests were lost. The days are now reserved and approved
  through the same path as an employee request.
- Recorded leaves now remember the balance they were charged to. Before, cancelling a leave
  recorded for another year gave the days back to the current year's balance.
- Recording is checked against the balance left for that year (the page already said the normal
  balance rules apply). The message tells how many days are left.
- **Assign Annual Balance** has a Year field (last, this or next year), so next year's
  entitlements can be prepared in December. It no longer accepts a missing employee or leave type.
- Editing a leave type that no longer exists is refused instead of silently doing nothing.
- After saving, the page always returns to Leaves.

### Added
- The Leaves page lists every employee's balances (entitlement, used, pending, remaining) for
  last, this or next year.

### Internal
- Leaves admin page moved to `includes/trait-leave-admin.php` with HTML in
  `templates/admin/leaves.php` and rules in `src/Leave/AdminRecordRules.php` (unit tested).

## 3.31.4
### Fixed
- The **Face Reset Requests** admin page is now in the menu (Employee Schedule → Face Reset
  Requests). It was never registered, so every "Face Reset Request" notification sent to
  managers and approvers linked to a page that answered "not allowed".
- With the Face Reset approval workflow on, an employee can request a reset **again** after an
  earlier one was decided. Before, the second request failed and could only be pushed through by
  an administrator.
- Face Reset decisions from the Requests Hub now tell the employee and are written to the audit
  log in every case (the workflow path did neither), and a failed face removal is reported.
- On the Face Reset page, approving the first of several approval levels shows "moved to the
  next level" instead of "Face reset approved".
- Legacy vacation approvals from the Requests Hub are atomic: if marking a day fails, nothing is
  changed.

### Internal
- Requests Hub moved to `includes/trait-admin-requests.php`, Face Reset to
  `includes/trait-face-reset.php`; page HTML in `templates/admin/`; presentation rules in
  `src/Requests/Hub.php` (unit tested). Every hub decision now calls the owning module's
  operation (`leave_admin_decide`, `overtime_admin_decide`, `early_leave_admin_decide`,
  `swap_admin_decide`, `face_reset_decide`), and the four copies of the Face Reset decision are one.

## 3.31.3
### Fixed
- Pending **schedule swaps now appear on the wp-admin Requests page** and can be approved or
  rejected there. The page read a table that never existed (`ews_shift_swaps`), so swaps were
  never listed and the admin decision could not run.
- An administrator's swap decision now also notifies the colleague whose day changes, and is
  written to the audit log.
- Cancelling a swap without a linked employee account shows the swap error instead of
  redirecting to the Sign In page.

### Internal
- Schedule Swaps moved to `includes/trait-swap.php` with rules in `src/Schedule`; the admin
  Requests page reuses the same swap operation (schedule re-check + transaction).

## 3.31.2
### Fixed
- Leave decisions taken on the wp-admin **Requests** page now use the same rules as the employee
  app: they are charged to the leave's year (the 3.31.1 fix did not apply on that page) and
  cancellations restore balance and schedule through the same code.
- Overtime overlap check compares times consistently (HH:MM:SS) on every database.

### Internal
- Overtime and Early Leave moved to `includes/trait-overtime.php` with rules in `src/Overtime`
  and `src/EarlyLeave`; the admin Requests page reuses them. No behaviour change.

## 3.31.1
### Fixed
- Leave is now charged to the balance of the **year the leave falls in**. Previously every
  request was checked against and charged to the current year's balance (e.g. a December
  request for January used up the old year's days).
- A leave spanning two calendar years is refused with a clear message: submit one request
  per year.
- Each request now records the balance it was charged to (`balance_id`). Requests created
  before this version are settled on the balance of the year they were submitted in, which is
  where their days were reserved, so existing balances stay consistent.

## 3.31.0
- Internal refactor of the Sign In / Sign Out module (rules in `src/`, page template in
  `templates/app/time.php`, page JavaScript in `assets/js/time.js`). No behaviour change.
- Version bump so browsers load the new CSS/JS instead of cached copies.

## 3.30.0
### Fixed (all present in 3.28.0)
- The plugin did not load at all on PHP 7.4–8.0 (PHP 8.1-only syntax in the Excel report).
- Bulk CSV attendance import crashed (missing `parse_csv()` and preview screen). Now supports
  Excel's `;` separator, BOM, duplicates, unknown employees/dates/statuses, department scope.
- Attendance screen fatal error on PHP 8 when no Teams exist.
- Early Leave form validation never ran in the browser (a `<` in inline JS made WordPress
  encode `&&`).
- Face Reset push notification opened a broken link.
- Logged-in employee was not sorted first in their team on the schedule.
- "Back to recent requests" link with an undefined URL; "1 hours" labels.
- Minimum PHP is now 7.4 (Web Push already needed 7.3+).

### i18n
- Translated: Sign In / Out page, Dashboard, Leave, Overtime, Early Leave, navigation and
  header, notifications bell, all confirmation/result dialogs, request statuses, and the
  face/QR JavaScript (`wp.i18n`). Arabic translation: 440+ strings.

### Tooling
- GitHub Actions: PHP 7.4/8.1/8.3/8.4 lint, PHPStan (level 2), PHPCompatibility, and a
  WordPress + MySQL 8 job running the security e2e, an all-pages smoke test, a Chromium
  JavaScript-error check, an Arabic/RTL pass and uninstall checks.

## 3.29.0
### Security
- Face Sign In can no longer be bypassed by posting `face_verified=1`: a successful
  `/face/verify` issues a single-use, user-bound token that Sign In verifies server-side.
- Employees can no longer overwrite or delete their own face enrollment (bypassed the
  admin-approved reset workflow).
- QR Sign-In requires the employee's own GPS to be inside the kiosk's work location
  (a forwarded QR photo no longer works remotely); QR rotates every 15 s.

### Fixed
- Kiosk display always returned "Kiosk access denied".
- QR Sign-In always failed with "The link you followed has expired".
- Face module lost its REST base URL because of a broken HTML attribute.
- Plugin activated via WP-CLI never received the employee profile/department columns.
- Kiosk errors return 403 instead of 500.

### Performance
- No SHOW TABLES / SHOW COLUMNS / dbDelta on normal requests; schema work runs once
  per schema version (`ews_schema_target()`).
- Kiosk fetches its QR payload once per slot instead of twice per second.

### Privacy
- Optional retention period for GPS coordinates and IP address in attendance logs.
- Face templates of archived employees are deleted automatically (default on).
- `uninstall.php`: opt-in removal of all plugin data.
- face-api.js + models, jsQR and the QR generator are bundled; no third-party CDNs or
  QR APIs are contacted.

### i18n
- Text domain `workforce-one`, `.pot` template, Arabic translation for the attendance,
  face, QR, presence and privacy strings, automatic RTL stylesheets.
