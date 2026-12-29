# Adding employees from a file (3.32.7)

Owner, 2026-12-29: start with adding employees from Excel (the third problem of the trial with three companies: a new company adds its people one by
one). The main version (WFplugin) is not touched.

DRAFT for the architect: everything below may be corrected.

## 1. What the admin does
Employees -> "Add employees from a file" (view=add-import), next to "Update details from a file".
1. Download the template (.xlsx, or CSV without the PHP Zip extension).
2. Fill one row per person, upload it.
3. See the preview: who will be added, who is already in the company, which rows cannot be added and why, the seats left in the plan. Nothing is saved yet.
4. Choose about accounts and invitation emails (only when "Employee accounts by invitation" is on and the person may create users): none now (default),
   or an account and an email for each, with the number of emails on the choice and on the button.
5. Press "Add N employees". The result page says what was added and what was not; invitations go in small batches with a visible count and a Stop button.

## 2. Switch
`ews_feature_employee_import`, off by default, in the Organization Chart card of Features beside employee accounts. Off: no button, the view and the
actions answer "Access denied", every page is as before. `tools/new_company.sh` turns it on for a new company (as it does for break alerts).

## 3. The file
| Column | Needed | Rule |
|---|---|---|
| Name | yes | 190 at most |
| Email | yes | valid; not used by another employee or an earlier row |
| Domain name | no | empty: the part of the email before @; not used by another employee or an earlier row |
| Job title | when Features requires it | OrgChartSettings::title() |
| Department | no | the name or code of an active department |
| Manager | no | domain name, email or full name of an active employee, or of a row in the file; a name two people share is refused |
| Shift | no | the name of an active shift; empty: company working hours |
| Attendance tracking | no | yes / no (نعم / لا); empty: yes |
| Name in Arabic, Gender, Hiring date | no | EmployeeDetailsRules, as "Update details from a file" |

- Headers are found in English or Arabic, any order, any letter case. Unknown columns are ignored and named in the preview.
- A row with any wrong value is refused whole. A row whose manager is a refused row, or in a circle of managers, is refused too, naming the row to fix.
- Someone already in the company (same domain name, and the same email or name) is skipped, not changed. The same domain name with another person is a refusal.
- 1,000 rows and 5 MB at most.
- The template: "Employees" (headers only, text columns, drop-down lists for department, shift, gender, yes / no), "How to fill it" (each column, an example), "Lists".

## 4. The plan's limit and the modes
- Preview: seats left = the plan's limit minus the active employees. More rows than seats: no Add button; it says how many fit and how many rows to remove.
- Apply: `seats->within('max_employees', N, ...)` once for the whole file: all the seats or none.
- Limited, blocked, setup: every action of the import is paused at the Gate, and `license_writes_or_die()` at the top of the two that write. The page says why.

## 5. Code
- `src/Employees/AddImportPlan.php` (pure): headers, rows -> `people` (ready to add, managers first), `existing`, `problems`, `ignored` columns, `error`.
- `src/People/EmployeeImportService.php`: the facts (every employee, departments), `apply(plan, file)`: under the seat, each row through
  `EmployeeService::check()` again and the same insert as one employee, managers first; one Audit Log row each and one for the file.
- `src/People/EmployeeService.php`: `addMany()`.
- `includes/trait-employee-import.php`: controllers `ews31_employees_template`, `ews31_employees_import`, `ews31_employees_import_apply`,
  `ews31_employees_import_invite`; the preview in a 30-minute transient per user, tied to the page by a token, as the details import.
- `includes/trait-employee-accounts.php`: the "make a user from the email and link it" part of the list's Send invitation becomes a function both use.
- `src/Support/Xlsx.php`: an optional 5th value per sheet (text columns, lists). Files written without it stay byte for byte the same.
- `templates/admin/employees-add-import.php`; `Download::FILES`, `tests/check_file_exports.py`, `tests/fixtures/limited-paused-actions.txt`, modules.json, Options, FeatureSections.

## 6. Invitations
After Apply the added ids wait in a transient (1 day). Each request takes ids one at a time (removed from the list before the send, so nobody gets two),
for about 10 seconds, then the page goes on by itself (or by a button without JavaScript). Stop empties the list. Closing the page stops it; the page
offers to go on. Someone whose email already belongs to a site user is added and gets no invitation; the preview and the result say so.

## 7. Edge cases, 8. Tests, 9. Open questions for the owner
(for the architect)
