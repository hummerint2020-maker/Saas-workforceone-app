# Employee journey

Mockup: `docs/mockups/employee-journey/index.html`. Built: 3.31.222, the first days (release 1a, at the end of this file). The rest is an idea. The owner asked for it to be prepared on 2026-12-26, beside the
company rules (`docs/tasks/company-rules.md`).

One road for each person: before the first day, the first week, the probation, every year, the last day. Each station has its list: what, who, by when.

Already in the plugin: the hiring date, the last working day, tasks with checklists and templates, HR letters (experience, salary), advances left when
someone leaves, leave balances, the approval engine, private files, achievements and recognition.
New: lists that start from a date, documents that expire, equipment handed over and returned, the probation decision, goals and the yearly review.

Proposed releases: 1 the first days and the leaving (lists); 2 documents and equipment; 3 probation; 4 goals and review.

Assumed in the mockup, to be confirmed: the lists differ by job; a probation of 90 days, with a reminder two weeks before; the decision passes through
the approvals; someone's leaving is not complete before every step is done; the review shows the numbers and the manager decides; the employee reads and
answers it before it is kept; nothing is paid out by itself.

## After five rounds on the mockup (2026-12-26, asked for by the owner)
1. The first screen is the whole company on the road and what is asked of whoever looks (HR, a manager, IT, payroll), not five people.
2. HR sees their own steps and those late elsewhere, with a reminder button; the lists are written once, by job, in working days from the first or the
   last day, and move with it.
3. The employee's own screens: before the first day (a private link, no account yet), the first day, the end of the probation (the manager's numbers, and
   their own words), the last day.
4. When someone forgets: reminders, then HR; the plugin never confirms, dismisses, renews or deducts by itself. Who sees what, as a table.
5. A new person added, or a last day written, moves the road and reaches everyone's list; a manager sees no personal papers or contract.

New questions it raises: the private link before there is an account (what it may open, for how long); whether the manager may see the contract's end date;
who may write a last day.

## Seven more rounds (2026-12-26), each through someone's eyes
6. HR: everyone can be found by name, a station lists all its people, "remind all".
7. A manager: a decision needs its reason, goes to HR, comes back with a remark or is approved; then the person moves and the letter follows.
8. A new employee: the four screens work and reach the others (papers close HR's step; their own words reach the manager; IT's receipt shows on the last day).
9. The owner: where the work is waiting, and three numbers of the last three months.
10. On a phone: the road and what is due come first; three explanations share one place.
11. Mistakes: undo, a log for each person, a moved first day, someone who declines the job.
12. A critic: goals by job, real yearly numbers, only HR adds people, the yearly review needs a reason and goes to the employee.

## Release 1, the first days and the leaving: the architect's design (2026-12-26, base 3.31.221, shortened)

**What the mockup cannot keep.** A hiring date in the future is refused today. An active employee counts everywhere at once (absence, leave, payroll lists),
so someone who has not started lives on the road only, until HR presses "Add to employees". A planned last day has no place: archiving with a later date
stops the person today, so the plan is kept on the road. Nothing closes an account by itself: archiving ends the app's sessions and unlinks. "Not complete"
is the road's own state; it stops neither archiving nor payroll. HR, IT and payroll are not roles here: they are groups of named people. Job titles are free
text; departments are records. The experience letter starts as an uploaded file; the step links to HR letters. Not in this release: probation, yearly
stations, papers, equipment, the private link, the quarterly numbers, farewell messages.

**Own tables, not Tasks:** tasks need an employee, have no relative dates and no late reminders, and whoever manages tasks sees all of them.

**Data** (module `journey`): `ews_journey_list` (kind join|leave, department or all, title, owner hr|manager|it|payroll|employee, day_offset, position, rev);
`ews_journeys` (kind, employee_id once linked, name, job, department, manager, anchor, floor_on, status open|done|cancelled, outcome, rev, submit_token,
open_key: one open road of each kind a person); `ews_journey_steps` (title, owner, day_offset, system add_employee|archive, state open|done|skipped, by whom
and when, reminder marks). The log is the audit log. Opening copies the lists: editing a list changes new roads only; a step can be added to or skipped for
one person.

**Dates are worked out, never stored:** day_offset in working days (company days without holidays) from the first or the last day. Moving the day moves every
open step. Nothing is due before the day the road was opened or last moved, so a sudden leaving is due today, not late.

**Who owes:** the named group; the direct manager and an active substitute; the employee. Nobody there: HR, and it says why. System steps close only when the
thing is really done. Others: ticked by their owner or HR, undone by whoever ticked or HR.

**Screens** (`ews_view=journey`, all without JavaScript): the road (a number for everyone at work), what is due from me, a person, the lists and who is who;
the employee's own steps on the Dashboard. Privacy: HR all; the direct manager their reports, without advance and balance; IT and payroll their own steps
only; the employee theirs. Phone and WhatsApp texts never say who is leaving.

**Work in the background:** a tick only while on; one message a day a person; on the due day, once more after two working days with HR, then silence.

**On and off:** tables on turning on; nothing opens for existing employees; off keeps the data.

**Split:** 1a (3.31.222) lists, groups, joining, the road, what is due, reminders, declined, "Add to employees". 1b (3.31.223) leaving, archive and
reactivation, advance and balance, the letter link, the leaving person's screen. All tables in 1a.

### The owner's answers for release 1 (2026-12-26)
1. Someone who has not started is on the road only, until HR presses "Add to employees".
2. "I want a department for IT": each group (HR, IT, payroll) is a department, people chosen by name, or both; any one of them can finish a step.
3. One list for everyone, with extra steps by department.
4. A reminder on the due day, a second one two working days later with HR told, then silence; one message a day a person.
5. Someone who declined: kept 6 months, then deleted by itself.
6. The first days first (3.31.222), the leaving after it (3.31.223).

Still to ask before 3.31.223: whether HR presses the archiving on the last day (recommended) or it happens by itself; when the leaving person sees their list
(recommended: only after HR presses "They have been told").

## 3.31.222 as built (2026-12-26)
Files: `src/Journey/` (rules, suggested list, hooks, store), `includes/trait-journey.php`, `includes/trait-journey-tick.php`, `templates/app/journey*.php`,
`assets/css/app-journey.css`. Tests: `tests/unit/JourneyTest.php`, `tests/e2e_journey.py`. Switch: Features → People.

**What differs from the design, and why**
- "One message a day a person" is the reminder: gathered, from 9:00 on working days, once. A new or moved step is told at once, in its own message; what is
  due already counts as reminded with it, so nobody hears of one step twice on a day.
- A step knows who was told of it, by person. Whoever it is with now and has not heard of it is told (someone joins IT, IT is chosen later, a manager is
  appointed, the new colleague gets an account); when none of them had heard of it, its reminders begin again.
- The days before the first day of someone added ahead of it are not theirs: planned or not, no absence in the reports, the Attendance page or payroll,
  and "Plan the week" leaves them empty. The days are from the one they were put on the road to their first day, read from the road and never from the
  hiring date alone: a trainee made official, or someone hired again, keeps every absence.
- A step has its own floor (`floor_on`): one added by hand for a day that has passed is due today, not late.
- The road shows Before, The first days, At work. The last day joins it with 3.31.223, not as an empty station now.
- "First days" lasts until every step is done, not seven days: someone with open steps does not disappear.
- "They are in Employees already": someone added the usual way can be put on the road too, or be named as the person on it.
- The person is archived in Employees while on the road: it ends by itself ("left before the end"); no step is asked for any more.
- "This is not them": the wrong employee chosen for a road can be taken back.
- "Not needed" is one form on the person's page, not a link on every step.
- The audit log never carries the newcomer's name (it stays after they are deleted), only the road's number.
- A file of employee details may hold a hiring date ahead of today when it is the one saved already; no other.

**Limits**
- At most 500 people on the road at once, 60 steps for everyone and 60 for each department.
- Only whoever manages employees can add them to Employees or move the first day of someone who is there already; HR without that permission is told so.
- Reminders do not look at leave: the others of the group have them, and a manager's substitute.

**The review (read-only, 2026-12-26): 16 findings, all looked at**
Fixed: a column named `system` (reserved in MySQL 8, so the switch could not have been turned on there); the hook list of the Golden test; a step that
changes hands was never told to its new owner; a day typed for someone with a hiring date was ignored; a failed read lost the day's reminders; a
connection lost while telling told twice or never (now the marks and the notifications are both taken back, with a test that cuts it for real); holidays
that could not be read counted as none; "whoever did it is not told" looked at who opened the road; IT and payroll saw the whole road's numbers; the
reason of a step not needed was read by whose it was; no way back from a wrong "This is them"; an unchanged hiring date ahead of today blocked the
profile's form; no message after the last step; HR not told about steps announced late; "With others" stopped at 60 without a word.
Not changed: "Add them to Employees" stays three working days before (the manager needs them there to plan the first week).

**A second review of the pull request (relayed by the owner, 2026-12-27):** two findings, both confirmed and fixed.
1. Who was told was kept by the group's name, so someone who joined IT later heard nothing: now by person.
2. A test was asked for: added three days before the first day. Written first, it failed: "Plan the week" planned the days before the first one, and they
   then counted as absences, in payroll too when the salary is written from an earlier date. Fixed; `tests/e2e_journey_start.py`.
Those two fixes were reviewed as well (read-only): the first version went by the hiring date alone, and would have taken away real absences of people never
on the road; now it goes by the road. Also: a step that comes back to earlier hands is told again; someone who joins before nine hears of a due step once;
no "you are not signed in" and no "No Show" before the first day.

## 3.31.223 (2026-12-27): what the owner found while trying 3.31.222
- **What was typed is kept** when something has to be corrected, for someone new and in "Edit their details": ten minutes, for that user only, read once, never
  in the address. Not kept when somebody else changed the person in the meantime: their change is shown.
- **A manager typed by name** is found when exactly one active employee has that whole name. "Name · #12" is number 12 only while the name is theirs.
- **"Edit their details"** (HR; open; not in Employees yet): name, job title, department, manager. The new department's steps are saved with the change or
  neither is. Steps there already stay. The audit log says which fields, never what.
- **My approvals and the Leave page: Reject asks first** for a leave and for every other request that did not ask. Two boxes under Confirmation Dialogs, on.
- Not changed: the Corrections page's own Reject. It cannot go by accident: it needs a written note first.

An independent review found six things; all six are fixed and tested: "Edit their details" lost what was typed on an error; the department's steps could fail
while the change was reported as saved; a step of the same title on another day was taken for the same step; a name typed over another's number kept the
number; odd spaces in the name of a manager who left; three checks that proved less than they said.
