# An archived employee's account opens nothing (3.31.230, #118)

## The problem
Archiving an employee, or making them Inactive, ended their mobile app sessions only. Their WordPress user kept its role, and `can()` asks for the role and nothing
else, so a manager who had left still opened wp-admin with everything their role allows. The app in a browser stayed open too: with no active employee behind the
user, the Team Schedule showed everyone.

## The rule
An account is **closed** when employees of this site are linked to the WordPress user and none of them is active. It is the rule the mobile app already has
(`api_account_gate()`). A closed account opens nothing of the plugin.

| Who | What happens |
|---|---|
| Archived, or made Inactive with Save | Closed on their next request; no need to sign them out. |
| Archived before this version, or by any other way (a file, SQL) | Closed from the update: it is asked each time, nothing is written and nothing is upgraded. |
| Made active again | The role they had works again. It was never taken from the user. The Audit Log names it, so HR sees what came back. |
| A WordPress administrator (`manage_options`) | Keeps everything. The Audit Log says so when they are archived. |
| A user linked to no employee | Not closed: a manager or an accountant may have a role and no employee record. |
| An inactive employee whose user is unlinked or changed | That user would become "linked to no employee" and open again, so its EWS roles are really taken away. To give them back: WordPress → Users. |

**Default chosen, the owner may change it:** a returning employee has their old role back at once. The other way, taking the role at archiving, loses it also after a
mistake, needs a WordPress administrator to give it again, and does nothing for people archived before.

## Where it is asked
1. `closed_account_caps()` on `user_has_cap`, last: takes every `ews_*` permission out of what the user may do, so `can()`, the menus, `user_can()` and the API agree.
   Only when a permission of ours would be given, so it costs nothing for people without one. What WordPress and other plugins allow is not touched.
2. `closed_account_gate()` on `admin_init`, `admin_page_access_denied` and `wp_admin_page_not_found` (WordPress 7.2): our pages and `ews*` actions that ask only for a signed-in person or for one user by name
   (the Finance user, the approver of a request). 403 with one sentence. Left open (`AccountAccess::OPEN`): a daily worker's own page, turning a phone's notifications
   off, and what a phone kept while the person worked here (those handlers look for an active employee themselves).
3. `app()` and the forced views: "Your access has ended" and Log out, on the login card.

## Not covered
- Notifications and pushes that go to everyone with a permission (`get_users(['capability'=>…])`) still count a closed account. Its owner cannot open them here, but a
  phone that allowed notifications can still show the text.
- Another plugin's role that was given `ews_*` permissions by hand is closed like ours, but is not taken away when the user is unlinked.
- Someone with Manage Employees can close the account of anyone but a WordPress administrator, as they could always archive anyone. It is in the Audit Log.

## Tests
`tests/e2e_archived_access.py`, `tests/unit/AccountAccessTest.php`, `tests/unit/EmployeeServiceTest.php`.
