# Adding employees from a file (3.32.7)

Owner, 2026-12-29: start with adding employees from Excel. It is the third problem of the trial with three companies: a new company adds its people one
by one. The main version (WFplugin) is not touched.

Design by the read-only architect on this branch, corrected against the code; condensed here. No separate mockup was drawn: the owner looks at pictures
of the working pages before the merge.

## 1. What the admin does
Employees -> "Add employees from a file" (`view=add-import`), next to "Update details from a file".
1. Downloads the template (.xlsx, or CSV without the PHP Zip extension).
2. Fills one row per person and uploads it.
3. Sees the preview: who will be added, who is in the company already, which rows cannot be added and why, the room in the plan. Nothing is saved.
4. Chooses about accounts and emails, only when "Employee accounts by invitation" is on and they may create users: none now (the default), or an account
   and an email for each, with the number of emails on the choice and on the button.
5. Presses "Add N employees". The page shows how far it is, then who was added and who was not. Invitations have a count and a Stop button.

## 2. Switch
`ews_feature_employee_import`, off by default, on the Organization Chart card of Features. Off: no button, the view is the ordinary list, the four actions
answer "Access denied". `tools/new_company.sh` turns it on for a new company, as it does for break alerts. A plan can turn it off (`employee_import`); HQ's
plan screen does not list it yet, as with the other new features.

## 3. The file
| Column | Needed | Rule |
|---|---|---|
| Name | yes | 190 characters at most |
| Email | yes | valid as typed (nothing is dropped from it silently); no other employee and no earlier row has it |
| Domain name | no | empty: the part of the email before @; no other employee and no earlier row has it |
| Job title | when Features requires it | only while the organization chart is on, as in the Add form |
| Department | no | the name of an active department |
| Manager | no | the domain name, email or full name of an active employee or of another row; two people with it: refused |
| Shift | no | the name of an active shift; empty: the company's working hours |
| Attendance tracking | no | yes / no / نعم / لا; empty: yes |
| Name in Arabic, Gender, Hiring date | no | `EmployeeDetailsRules`, as "Update details from a file" |

- Headers in English or Arabic, any order. A column that is not known is named in the preview and not used. The same column twice: the file is refused.
- A row with any wrong value is refused whole. So is a row whose manager is a refused row (the message names the row to correct first) or in a circle.
- In the company already (the same email or domain name, and either the name says so or the domain name written is theirs): skipped, nothing about them
  changes. The same email with another person's name is not that person: the row is refused with whose email it is. Archived: refused, with where to go.
- A manager's name that belongs to an employee and to a refused row of the file: refused, never the namesake.
- Spellings are compared as the database compares them: no letter case, أ إ آ ا as one, ة ه, ى ي, invisible direction marks dropped.
- 1,000 people and 5 MB at most. The upload is read from PHP's temporary file and never kept.

## 4. The plan and the modes
- The preview: more new people than room: no Add button, and how many rows to take out. Add sent anyway is refused.
- Each part asks `seats->within('max_employees', everyone still to be added)`. If someone else took a seat meanwhile, it stops before the next person.
- Limited, blocked, setup: the four actions are paused at the Gate and by `license_writes_or_die()`; the page opens and says so.

## 5. How it is saved
- In parts of about 5 seconds, each its own request (the page goes on by itself, or by a button without JavaScript): 1,000 people took two parts here.
- Each person on their own, through `EmployeeService::check()` again and the same insert as the Add form. One transaction for a file is not possible: the
  shift history and the manager open their own. Managers go in before their people.
- The progress is written after each person. A part that was cut off goes on where it stopped; the person who was in the middle is recognised by domain
  name and email, not added again, and their manager is put right.
- The end of an upload, Add, Close and every part take the same lock (one per user) and look again under it, past the request's own cache. A file that was
  being read while another tab began one is refused: "not finished yet", or "another file was added", and the first one's page stays.
- Every save of the progress is read back. One that was not kept stops the work before anybody more is added or emailed, the page says so and does not go
  on by itself. A start that cannot be kept adds nobody and keeps the preview. A part whose lock was lost does not write over newer progress.
- Locks: the user's own import, then `employee_import` (one import at a time on the site), then the plan's seats, then the shift history's.
  `employee_account` is never taken inside the seats: accounts are made after everyone is added.
- Audit Log: one `employee_create` per person, marked "import", and `employees_imported` for the file.

## 6. Invitations
The people added wait in a list. Each is taken off it, and that is saved, before their email goes: nobody gets two. For someone cut off in the middle the page
says that the email may not have gone. After three failures in a row, counted over the parts, the rest wait for "Send the rest". Stop is heard before the next person or email, in the part that is
running too, and keeps the rest waiting. An email that belongs
to a user of the site: the person is added, no account is made, and the preview and the result say so (only to who may create users).

## 7. Tests
`tests/unit/AddImportPlanTest.php`, `EmployeeImportServiceTest.php`, `XlsxTest.php`; `tests/e2e_employee_import.py`; `tests/employee_import_browser.js` (a real browser: the preview, the choice of
emails, Stop, a phone, Arabic); the storage contract; golden (only the Features pages and the four hooks differ).

## 8. Found on the way
- Any CSV saved by Excel on Arabic Windows stopped every upload with an error (mbstring does not know Windows-1256). Fixed in `Support\Xlsx` for all.
- An Excel file with a value or a format far away filled the memory. Fixed there too.

## 9. Open questions for the owner (what is built now)
1. More people than the plan has room for: add nobody (built), or add the first ones?
2. The manager's row cannot be added: their people wait too (built), or go in without a manager?
3. Two employees with one email: the file refuses it (built); the Add form allows it.
4. New companies start with it on (built). Should they start with "Employee accounts by invitation" on too? Without it nobody can be invited from the
   file. It needs a site that can send email.
5. Which plans have it? Every plan (built).

## 10. Review before the release (read-only, against this design)
All nine findings were fixed, and the related tests run again:
1. The manager named was a refused row, and an employee with the same name was taken instead.
2. The same email with a different name was taken as "in the company already".
3. Three failures in a row were counted in one part only, so a broken mail server was tried again in every part.
4. People still waiting for an invitation could be dropped from the list when the work stopped.
5. Stop was heard only when the running part had finished.
6. Going on after a cut-off left out the Audit Log row and the result of the manager for the person in the middle.
7. Pressing twice showed an error about work that was going well.
8. Limited mode showed the upload form without saying that it is paused.
9. A row with cells far to the right was read whole (now 256 columns at most).

## 11. Second review, of the pull request (brought by the owner, 2026-12-29)
Both points were shown with failing tests first, then fixed:
1. A file still being read in one tab wiped the import that another tab began meanwhile: its people stayed, its invitations were lost.
2. Progress that could not be saved did not stop the adding or the emails.
Its suggestion (one lock over upload, Add and Close; check the save before every write) is what was built. Also changed with it: Stop carries the file it is
for, and a Stop that cannot be written down stops too. A read-only review of the fix found nothing serious; its small points are in.
Left as it is: the progress is a WordPress transient. On a site with a persistent object cache, emptying that cache in the middle of an import loses it (the
sites made by `tools/new_company.sh` have none). Uploading the same file again adds whoever is missing.
