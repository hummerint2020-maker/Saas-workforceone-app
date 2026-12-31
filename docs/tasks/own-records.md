# Nobody changes their own attendance or records their own leave (3.31.232; #119, R91 of #127, R65 of #128, R49 of #129)

## The problem
All four were still there on 3.31.231.
- **#119.** The Sign In / Out Report asked for the department only, so a manager or a supervisor added, edited and reset their own day, and payroll counted it. Both have
  `ews_manage_time` by default.
- **R91.** Auto Attendance asked for its permission only: a rule for any employee, for oneself, and a bulk Sign Out for the whole company.
- **R65.** HR's direct correction applies at once, also on oneself. An ordinary request is refused to its own requester.
- **R49.** "Record an approved leave" did not look at who the employee is. It needs `ews_manage_settings`, which the default Manager role has too, not only HR.

## The rule
A record is somebody's **own** when the employee record's `wp_user_id` is the signed-in WordPress user. It is read from the record itself, so an archived or a second
record counts too. Nobody changes their own, except a WordPress administrator (`manage_options`): theirs goes through and is marked in the Audit Log. EWS Administrator is
not `manage_options`, so they are refused.

| Who | What happens |
|---|---|
| Manager, supervisor, EWS Administrator: add, edit or Reset Day on their own record | Refused, nothing written, the reason on the report |
| The same: an automatic rule on themselves (add, edit, enable, disable, delete) | Refused, the reason on the Auto Attendance page |
| Moving a colleague's record or rule to oneself, or one's own to a colleague | Refused: the saved employee and the chosen one are both looked at |
| HR: a direct correction on oneself | Refused, nothing applied, the form keeps what was typed |
| HR, or a manager with Manage Settings: a leave for oneself | Refused before anything is written |
| The rest of their department | As before |
| A rule of another department (R91) | Refused ("This employee is not in your department."), and not listed |
| Bulk Sign Out by a manager | Their department only. Their own open Sign In stays open, and the page says so |
| Manage Auto Attendance, but no employee record or no department | No rules, no names, no bulk Sign Out, and a notice says why. **New: until now they managed everybody.** The Sign In / Out Report has been so since 3.31.90. Question 1 |
| WordPress administrator, on anybody | As before, the whole company |
| WordPress administrator, on themselves | Goes through; the Audit Log line says "(their own record)" |

No table changes, no switch. Always on, as it closes a hole.

## Where it is asked
1. `src/Platform/OwnRecord.php`: what "own" is and the mark. Pure.
2. `time_report_refusal()` in `includes/trait-time-report.php`: '' | own | scope. "Own" first, so a manager without a department gets the true reason. An employee who could
   not be read is refused. `time_report_may_manage()` stays as it was: it also decides who may *see* a photo and a day's timeline, and people may see their own.
3. `ManualRecordSite::refusal()` for add and edit, asked for the saved and for the chosen employee; Reset Day asks it in the handler.
4. `auto_attendance_guard()` for save, enable, disable and delete. The bulk Sign Out gets the ids of the department; the reads of the time log did not change, so an administrator's
   statements are the same.
5. `correction_direct()` and `admin_admin_leave_record()`: the row they read anyway.

On the pages, one's own rows show "Your own record" in place of the buttons. A person stays in the form's employee list: choosing oneself gives the sentence that explains it.

## Audit Log
Only a WordPress administrator can produce the mark; refusals are not logged, as "not in your department" never was.
- `Admin added Sign In for Omar (their own record) on 2026-12-30`; when their own record is moved to somebody else: `… / moved from (their own record)`.
- `time_reset`, `auto_attendance_rule_*`, `auto_sign_out` of the bulk, `correction_direct` and `admin_leave_record`: the same mark.
- `auto_sign_out_bulk` by a manager ends with `/ the manager's department only`, and `/ own Sign In left open`.

## Edge cases
- **Unlinking oneself.** On the report and in Auto Attendance nothing can be managed then: without a linked record there is no department. The direct correction and the
  direct leave ask for no department: see "Not covered".
- **A rule that is gone, or could not be read:** not saved and not deleted, as nobody knows whose it is.
- **Archived employees.** Their records and rules stay manageable by their department. The bulk Sign Out of a manager takes active people only.
- **The only manager of a department.** Nobody else there can fix their attendance: a correction request, HR, or an administrator.
- **Rules people made for themselves before this version** keep running; a colleague or an administrator can stop them. Question 2.

## Not covered
- **Changing whose record it is first.** Somebody with Manage Employees can clear or change the WordPress user on their own file, correct it or record a leave on it, and link
  themselves again. That is R5 (#131): the account link is not theirs to change. The release for R5 closes this.
- Two managers who change each other's attendance: allowed, and in the Audit Log.
- A second employee record that is not linked to the person's user.
- What was changed before this version is not looked for.
- One's own leave balance, one's own planned days on the attendance grid, one's own shift: question 3, and R5 (#131). One's own requests where "They decide it" is set: R66 (#130).

## Questions for the owner (nothing waits for them)
1. People with Manage Auto Attendance but no department no longer see its rules, as in the Sign In / Out Report. If HR should manage everyone, both pages change together.
2. Rules people made for themselves keep running. Stopping them unasked would leave days without attendance.
3. The same rule for one's own leave balance and one's own planned days?

## Tests
`tests/e2e_own_records.py`, `tests/unit/OwnRecordTest.php`, and cases in `ManualRecordServiceTest`, `AutoAttendanceServiceTest`, `CorrectionRequestsTest`.
