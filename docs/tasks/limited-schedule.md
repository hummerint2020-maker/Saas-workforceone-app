# Planning the schedule in limited mode (3.32.5)

Owner, 2026-12-29: go ahead with the first fix from the trial with three companies. In limited mode a manager can save the schedule; adding
employees, leave, payroll and settings stay paused, and the site still stops after 30 days.

## The problem

Limited mode keeps sign in open and paused every save, the schedule included. Sign in needs a planned day, so attendance stopped after the last
planned day: the employee read "Today is not a working day for you" and no manager could plan another.

## Every way a day of the schedule is written

| Way | Action | In limited |
|---|---|---|
| Attendance page, the grid (with and without JavaScript) | `ews31_att_grid_save` | **opened** |
| Attendance page, a CSV file: preview, then import | `ews31_att_preview`, `ews31_att_import` | **opened** |
| The planner's draft (off by default, administrators) | `ews_sp_plan`, `_edit`, `_refresh`, `_discard`, `_apply` | **opened** |
| One day, no form in the plugin sends it | `ews31_att_single` | paused |
| A change asked from HR for a final week, and HR's answer | `ews_schedule_change_*` | paused, as every request |
| A swap, a leave, a return from leave, a correction | their own actions | paused, as every request |
| REST | no route writes the schedule | |

Shifts, hours, working days, schedule types and a person's shift period are settings: paused. So is the planner's Gemini box, as every AI feature is;
it is not shown in limited mode.

## Kept apart from what stays paused

The same three saves could also give a leave, correct a past day (which changes absence and pay) or mark someone absent. So in limited mode each day
goes through `Schedule\LimitedPlan::refuses()`:

- a day before today is refused, except the empty day of an overnight shift that still runs after midnight: Sign In asks for that day;
- a day that would become a leave, or is a leave now, is refused ("Vacation" by its name too: it is what an approved leave writes);
- "Absent" is refused (a result, not a plan).

The other days of the same save go in. The page says how many were not saved and why. The draft of the planner goes in whole or not at all, as before.
Who may save does not change: `ews_manage_attendance` and the department for the grid and the file, administrators for the planner, and the week lock
and the days of an approved leave as before.

Blocked and setup refuse all of it at the Gate, as before. Off, observing and full: `license_mode()` is `full` and nothing is checked.

## Tests

- `tests/unit/LimitedPlanTest.php`, `tests/unit/LicensingPolicyTest.php`.
- `tests/e2e_limited_schedule.py`: limited, no planned day, sign in refused; the manager plans; the employee signs in. Past days, leaves and "Absent"
  in each of the three saves; an employee and a manager of another department still cannot save; the paused actions; suspended.

## Known

- Today stays open to change until midnight: a manager can still turn today's Office into "Business Trip", as before the pause, and then the day is no
  absence. Limiting it would also stop a real change of today's plan.
- With the week lock on, a final week is changed only by who may edit a locked week, as before; asking HR for a change is a request, and paused.
- HQ's email about limited mode says that sign in and out keep working; it does not name the schedule.

## Open for the owner

Archiving someone in limited mode (asked with 3.32.4) is not part of this: still paused.
