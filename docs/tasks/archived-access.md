# An archived employee's account opens nothing (3.31.230, #118)

## The problem
Archiving an employee, or making them Inactive, ended their mobile app sessions only. Their WordPress user kept its role, and `can()` asks for the role and nothing
else, so a manager who had left still opened wp-admin, and the managers' pages of the app in a browser, with everything their role allows.

## The rule
An account is **closed** when its employment ended (a mark on the WordPress user) and no active employee is linked to it. A closed account opens nothing of the plugin.

| Who | What happens |
|---|---|
| Archived, or made Inactive with Save | Marked. Closed on their next request; no need to sign them out. |
| Archived, and the database refuses the mark | Not archived, and HR is told that it was not saved. The mark is written first and read again, so nobody is archived with an open account until the daily job. |
| Archived before this version | Marked after the update (`access_marks_once()`), 200 at each request, whoever asks for the page first. Again after every new version, and in the daily job, for a mark that could not be written and for employees changed outside the plugin. |
| Made active again | The mark goes. The role they had works again; it was never taken. The Audit Log names it (`employee_access_restored`), so HR sees what came back. |
| Unlinked from an inactive employee, or an inactive employee given another user | Stays closed, so clearing the field does not open the door. |
| Back on a new employee record | The mark goes when the new, active record is linked to the user. |
| Someone who left and works on without a record (a consultant) | Two steps: clear the user on the archived record, then a WordPress administrator gives them a Workforce One role in WordPress → Users (audited, `employee_access_given`). WordPress does nothing when the role chosen is the one they already have: another role, or "No role" and then the same one again. |
| A WordPress administrator (`manage_options`) | Keeps everything. The Audit Log says so when they are archived. |
| A user who never was an employee | Not closed: a manager or an accountant may have a role and no employee record. |

**Default chosen, the owner may change it:** a returning employee has their old role back at once. The other way, taking the role at archiving, loses it also after a
mistake, and needs a WordPress administrator to give it again.

## Where it is asked
1. `closed_account_caps()` on `user_has_cap`, last: takes every `ews_*` permission out of what the user may do, so `can()`, the menus, `user_can()` and the API agree.
   What WordPress and other plugins allow is not touched.
2. `closed_account_gate()` on `admin_init`, `admin_page_access_denied` and `wp_admin_page_not_found` (WordPress 7.2): our pages and `ews*` actions that ask only for a
   signed-in person or for one user by name. 403 with one sentence. The action is compared exactly as WordPress will run it. Left open (`AccountAccess::OPEN`): a daily worker's
   own page, turning a phone's notifications off, and what a phone kept while the person worked here (those handlers look for an active employee themselves).
3. `approval_can_act()` and `approval_act()`: a closed approver decides nothing. `resolveApprover()`: a closed HR, Finance or chosen user counts as none, so a new request
   goes on to the next level or to the administrators. The notices meant for them (an advance to pay, an HR letter) go to everyone with the permission.
4. `notify()` and `push_deliver()`: nothing is saved, pushed or sent by WhatsApp to a closed account, whether it was told by name or as one of everyone with a
   permission (`still_here()`). While nobody on the site ever left it reads nothing (`ews_access_marked` says so, and WordPress has it already); after that, the
   permissions of the people about to be told. A push or a WhatsApp message that was queued before the archiving is left out when it is sent. Where an empty list means "tell the
   administrators instead", the list is made without closed accounts (`permission_holders()`).
5. `app()` and the forced views: "Your access has ended" and Log out, on the login card.

The mark is a capability of the user itself, `ews_access_ended`, kept beside their roles: WordPress has read it by the time any permission is asked, it is per company on
a network, and changing the role leaves it. So asking about somebody's permissions costs a query only for a
marked user: is an active employee linked now? So a mark left behind by a failed write never keeps an active employee out.

## Not covered
- A request that already waited for the person when they were archived keeps waiting for them, as before, and nobody is told when it reaches their level: an
  administrator decides it in the Requests Hub, or its deadline moves it up where deadlines are set (they are off at first).
- A manager unlinked from their WordPress user while still active, and archived later: nothing says that the user was theirs.
- Someone with Manage Employees can close the account of anyone but a WordPress administrator, by linking it to an inactive employee. The Audit Log has it
  (`employee_access_ended`), and the two steps above open it.

## Closed before the merge (owner's review, 2026-12-31)
1. A mark that could not be written left an archived manager their role until the daily job. The mark is now written before the archiving, which is refused without it.
   While the employee is active a mark closes nothing, so a failure between the two keeps nobody out, and it is taken back when the employee could not be saved.
   It is looked at once more after the archiving, and the daily job and "active again" look whether the person still works here after taking one away: two people at
   the same moment leave nobody archived with an open account. For people archived before the update whose mark is refused, whoever asks for a page is looked up in the
   employees instead, and the marking is tried again after 5 minutes, not by every request.
   People archived while an older version's files were put back are marked by the daily job, or once the plugin is switched off and on.
2. Notices to everyone with a permission still reached someone who had left. See 4 above.

## Tests
`tests/e2e_archived_access.py`, `tests/unit/AccountAccessTest.php`, `tests/unit/EmployeeServiceTest.php`.

## The second review of the follow-up (31 December 2026)
Seven findings, none that closes somebody who works here. Fixed:
- Two HR users archiving the first people ever at the same moment, or a stale object cache: one was told "not saved". Who is told of things never decides any more whether somebody is archived.
- More than 200 leavers whose WordPress user was deleted: the marking never finished. They are left out.
- A list that could not be read was hidden by the next read, and taken for an empty one. Each read is looked at.
- Somebody archived while the daily job found nobody could still get notifications until the next day. The flag is put right.
- While a mark is refused, or not everybody is marked yet, the notifications look the person up instead of the mark.
- The Audit Log said "access ended" of somebody with a second, active employee record.
- Put back an older version and then this one again: cleared when the plugin is switched off and on. When only the files are replaced, the daily job marks who was archived meanwhile.
