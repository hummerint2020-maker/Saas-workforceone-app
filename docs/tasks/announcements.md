# Company announcements (owner, 2026-12-22)

A new feature the owner chose. Mockup: `docs/mockups/announcements/` (drawn in the real app; names and numbers are samples; `mock.js` holds the markup and CSS).

## Decisions (owner)
1. **Who writes:** HR (or whoever has the permission) to anyone; a manager to the people under them only. Employees read.
2. **Read:** an ordinary announcement is read when it is opened. An important one needs "I have read and understood it"; the writer chooses.
3. **Delivery:** a notification for every one; WhatsApp for important ones only, to linked numbers.
4. **Content:** text, with a photo or a PDF.
5. A switch in Features, off by default (the project's convention); off changes nothing.

6. **Governed by permissions** the owner gives from Roles & Permissions, to whoever they choose (second round, same day).

## Permissions (approved with mockup v2: "ابدأ ابني الإعلانات")
- `ews_announce_all` "Announcements: to anyone": everyone, departments, branches or people; sees every announcement and who read it.
- `ews_announce_team` "Announcements: to their own team": only the people under them; sees the reads of their own announcements.
- Ticked by default: EWS Administrator (both), EWS Manager (team, as in decision 1). The owner can untick either.
- "Give announcements to one person" under the table: the same two permissions for a named person, whatever their role is.
- Shown on the page only while the feature is on; ticks are kept while it is off.
- For the architect: `has_ews_admin_access()` is true for any `ews_*` capability. These two must not open wp-admin or the management
  dashboard by themselves.

## Added in the review of the mockup (approved)
- **Show until:** then it leaves the list; the record of who read it stays.
- **New employees too:** whoever joins before that day gets it, and confirms an important one.
- **Who gets it:** departments, branches and people together; one person gets it once.
- **Check, then send:** how many people, how many by WhatsApp, and who has no app account and will not get it.
- **Edit after sending,** with "Ask everyone to confirm again" (the earlier confirmations stay in the record); **Withdraw.**
- No reminder to someone on leave until they are back; the export carries the time of each confirmation.
- Writers get the tabs "For you" and "Sent by you"; everyone else sees neither the tabs nor the button.

## From the first mockup (approved)
The card on the Dashboard until it is confirmed; sending later; a date to confirm by, with a reminder the day before; who has read it,
by department, with "Remind them" and an export; the employee does not see who has read it.

# Design (target 3.31.205)

Paths are under `workforce-one/` unless they start with `tests/` or `docs/`.

## 0. Findings that shape the design

| Finding | Where | Consequence |
|---|---|---|
| Adding a cap to `permission_defs()` opens wp-admin | `includes/trait-permissions.php:59-66`, used at `includes/trait-admin.php:113` | The two caps do **not** go into `permission_defs()` |
| ...it also makes an unlinked user an "EWS admin" in the API, and is listed in `/me` | `includes/trait-api-auth.php:239-245`, `:520-523` | Same |
| ...and is copied to the WordPress Administrator role on every schema step | `includes/trait-settings-pages.php:51-54` | Same |
| `roles_apply()` replaces the whole saved matrix | `includes/trait-settings-pages.php:29-40` | The two caps need their own merge, or saving Roles while the feature is off forgets the ticks |
| `Navigation::fromPost()` loops over `DEFAULTS`; a missing checkbox means hidden | `src/Settings/Navigation.php:55-66` | Saving App menu while the feature is off would hide Announcements for ever. Hidden keys must be preserved |
| The notification, link and WhatsApp policy saves keep only the known kinds | `includes/trait-settings-pages.php` `admin_notification_policy_save()`, `includes/trait-whatsapp.php:1016` | Same preserve step |
| "People under them" exists: `OrgTree::everyoneUnder()`, direct and indirect, active only, safe with loops | `src/Organization/OrgTree.php:27-50,120`; `org_tree()` at `includes/trait-org-chart.php:44` | Use it. It works with the Org chart feature off. Substitutes are an approvals matter and give no scope here. `department_scoped_employees()` (`includes/trait-departments.php:91`) is "my department", a different thing |
| New features make their tables at first switch-on, with no schema bump | `src/Leave/Data/WordPressLeaveFileStore.php:28-60`, `includes/trait-leave-files.php:517-545` (which also calls `ensure_roles_permissions()`) | Same pattern. `ews_schema_target()` stays 3.31.169 |
| WhatsApp reads its switch from autoloaded options: no query while off | `includes/trait-whatsapp.php:36-42` | Same |
| `notify()` accepts `whatsapp=>false`, `url`, `entity_id`; push and WhatsApp are flushed at shutdown | `includes/trait-notifications.php:138-165,201-210`; `includes/trait-whatsapp.php:133` | Used as is |
| WhatsApp never carries a notification's own text | `includes/trait-whatsapp.php:203-226` | An announcement gets a neutral line plus the link |
| `leave_overlap()` counts Pending leave; `typesByDay()` may miss weekends (snapshot days) | `includes/trait-leave.php:59`; `src/Leave/Data/WordPressLeaveDayQuery.php:17` | Add one small leave query (§4) |
| An option not saved with autoload costs a query when read | `option()` in `includes/trait-core.php:87` | The switch is saved autoloaded |

## 1. Data model

New module `announcements`, five tables. Dates and times are site-local strings (`current_time('mysql')`), as in polls.

**`ews_announcements`**
```
id BIGINT UNSIGNED AI PK
submit_token CHAR(36) NOT NULL            UNIQUE submit_token
status VARCHAR(12) NOT NULL DEFAULT 'draft'   draft | planned | sent | withdrawn | stopped
stop_reason VARCHAR(16) NULL              permission | late | nobody | left
rev INT UNSIGNED NOT NULL DEFAULT 1       every UPDATE checks it and adds 1
scope VARCHAR(4) NOT NULL                 all | team  (the level it was written with)
audience TEXT NOT NULL                    JSON {"mode":"everyone|choose","departments":[],"branches":[],"people":[]}
title VARCHAR(190), body TEXT, photo_id BIGINT NULL, pdf_id BIGINT NULL   (current version)
version INT DEFAULT 1, round INT DEFAULT 1, round_at DATETIME NULL
important TINYINT DEFAULT 0, confirm_by DATE NULL, show_until DATE NULL, new_too TINYINT DEFAULT 0
send_at DATETIME NULL                     NULL = now
author_user_id BIGINT, author_employee_id BIGINT DEFAULT 0, author_name VARCHAR(190), author_title VARCHAR(190)
last_employee_id BIGINT DEFAULT 0         MAX(employees.id) at send, for "New employees too"
sent_at, reminded_at DATETIME NULL, reminded_by BIGINT NULL
withdrawn_at DATETIME NULL, withdrawn_by BIGINT NULL, created_at, updated_at DATETIME
KEY status_send(status,send_at)  KEY status_until(status,show_until)  KEY author(author_user_id,status)
```
**`ews_announcement_versions`**: `id, announcement_id, version, round, title, body, photo_id, pdf_id, edited_by, created_at`; UNIQUE(announcement_id,version). Version 1 is written at send. Drafts and planned ones have no versions.

**`ews_announcement_people`** (the recipient snapshot):
```
id PK, announcement_id, employee_id, user_id BIGINT DEFAULT 0, department_id BIGINT DEFAULT 0 (at that time)
state VARCHAR(10) DEFAULT 'in'            in | no_account
added_why VARCHAR(6) ('send'|'new'), added_at DATETIME
todo VARCHAR(8) NOT NULL DEFAULT ''       '' | new | again | remind   (the outbox)
todo_at DATETIME NULL, notified_at DATETIME NULL, notified_round INT DEFAULT 0
auto_round INT DEFAULT 0 (the day-before reminder of that round was queued), reminded_at DATETIME NULL
UNIQUE person(announcement_id,employee_id)  KEY mine(employee_id,state,announcement_id)  KEY outbox(todo,todo_at,announcement_id)
```
**`ews_announcement_reads`** (never deleted): `id, announcement_id, employee_id, round, version, user_id, opened_at, confirmed_at NULL`; UNIQUE(announcement_id,employee_id,round), KEY(employee_id). One row per person **per round**, so earlier confirmations stay without copying anything.

**`ews_announcement_files`**: `id, announcement_id, file_key VARCHAR(40), kind, orig_name, size, uploaded_by, uploaded_at, deleted_at NULL, deleted_why`; KEY(announcement_id,deleted_at).

**Why a snapshot, not a live audience.** It gives fixed "38 of 52" numbers, "one person gets it once" through the unique key, an outbox that survives a crash, and a record. A live audience would rewrite history whenever someone moves department.

**Derived, not stored**
- Ended = `sent` and `show_until < today`. The last day itself is still shown.
- Live = `sent` and not ended.
- Read = a reads row of the current round: opened for an ordinary one, `confirmed_at` for an important one.
- Counted people = `state='in'` and (employee active or already read). Someone who left without confirming does not block 100%; the export shows them as "Left".

**New employees too** needs `show_until`. The tick adds active, linked people who match the audience, have no row, and have `employee.id > last_employee_id`. It also turns `no_account` rows into `in` once they are linked. Moving into Sales later is not "joining". Someone added after `confirm_by` sees no date and gets no reminder.

**Ask again**: `round+1`, `version+1`, `round_at=now`, active people get `todo='again'`. Without the switch only `version+1`, and nobody is notified.

**Upgrade path.** `AnnouncementStore::ensureSchema()` runs at first switch-on, then `ews_announcements_made=1` (autoloaded; its number is the module's own table version). A later release that needs a column raises the constant and `maybe_upgrade` compares. Sites that never switch it on get no tables.

**Uninstall.** Add the five tables to `uninstall.php:57-67` and the folder `workforce-one-announcements` to the list at `:32`. Options `ews_*` already go by prefix. Add the cron hooks to `src/Support/Lifecycle.php:19`. Add the folder to `private_files_move_legacy()` (`includes/trait-private-files.php:71`). There are no WordPress privacy exporters and no other list of tables. Employees are archived, never deleted or merged (`includes/trait-employee-admin.php:97`), so no row handling is needed there.

## 2. Permissions

**Level of a person** (`announce_level_of($uid)`, memoised): `all` | `team` | ''.
1. Feature off: ''.
2. `user_can manage_options`: `all`.
3. The linked employee is archived, or there is no linked employee: ''.
4. The higher of the role cap (`user_can`) and the grant (`ews_announce_grants[employee_id]`).

`team` with nobody under them: tabs and button show, and the form says "Nobody reports to you in the organization chart yet".

| Action | team | all / WordPress admin | reader |
|---|---|---|---|
| Write, plan, check, preview | people under them | anyone | no |
| See announcement and reads, export, Remind | own | every one | own copy, no reads |
| Edit text, files, dates | own | own | no |
| Withdraw | own | every one | no |
| Edit or stop a planned one | own | own; stop: every one | no |
| See drafts | own | own | no |
| Open files | own | every one | recipient, while live |

"Own" always needs a level now: a writer who lost the permission sees neither tab nor button. Editing stays with the author because it goes out under their name (Q3).

**Grants**: option `ews_announce_grants` = `[employee_id => 'all'|'team']`, autoloaded. By employee, not user or WordPress cap: it survives relinking, ends by itself on archiving, and cannot be picked up by any "ews_*" cap loop. Every change is audited (`announce_grant_update`).

**Role ticks**
- `announce_permission_defs()` returns the two labels, team first as in the mockup.
- `announce_role_defaults()`: `ews_administrator` both, `ews_manager` team.
- `role_permission_defs()` = `permission_defs()` + the two only when `ews_announcements_made` is set. Used in `roles_matrix()`, `admin_roles()` and `admin_roles_save()`. **Not** in `has_ews_admin_access()`, the API, `role_defs()` or the Administrator role loop at `includes/trait-settings-pages.php:51-54`.
- `announce_hidden_caps()` joins the two existing hidden lists (`admin_roles()` and `admin_roles_save()`), so ticks are kept while off.
- First switch-on: set `made`, then `ensure_roles_permissions()`. `RolePermissions::desired()` finds neither a saved value nor a role cap, so it takes the default. Any later run finds the saved value, so an owner's untick is never undone.

**wp-admin** stays closed because no "any cap" loop knows these caps. A person with only them also gets the personal dashboard, since that depends on `ews_view_dashboard` (`includes/trait-dashboard-view.php:38`).

**Writer loses the permission or leaves**
- Sent ones stay; "all" writers can remind, export and withdraw them.
- A planned one is checked at its time: `stopped/permission` or `stopped/left`; the writer is notified if still active, and it shows as "Not sent" to "all" writers.
- `scope='all'` but the writer now has only `team`: stopped, never silently narrowed. `scope='team'` with a writer now `all`: stays team.
- "New employees too" on a team announcement needs the writer active, permitted and still their manager. On a company one it goes on.

**Team scope** is computed in the form, on Check, **again inside the send transaction**, and at a planned send: audience ∩ `everyoneUnder(author)`. A posted id outside the scope is dropped on the server and refused if nothing is left. People moved out of the team afterwards keep the announcement.

**Someone who has left** cannot be chosen (`people_active_*`), is skipped at send, and their queued messages are dropped.

## 3. Files, classes, signatures

### New, pure (src/, unit tested)
- `src/Announcements/AnnouncementRules.php`: constants `STATUSES`, `TITLE_MAX=150`, `BODY_MAX=5000`, `REMIND_HOURS=20`, `LATE_HOURS=24`, `REMIND_AT='09:00'`;
  - `fromPost(array $post, string $now): array{0:array,1:string}`; errors: title, body, long, audience, send_past, confirm_before_send, until_before_confirm, new_needs_until
  - `state(object $a, string $today): string` (draft, planned, stopped, live, ended, withdrawn)
  - `may(string $action, string $level, bool $own, string $state): bool` (the table above)
  - `reminderDue(object $a, object $p, string $now): bool`, `canRemind(?string $last, string $now): bool`, `plannedLate(string $sendAt, string $now): bool`, `excerpt(string $body, int $max): string`
- `src/Announcements/Audience.php`: `clean($raw): array`; `resolve(array $aud, array $people, ?array $within, int $exceptEmployee): array{in:int[],no_account:int[]}` (people: id => user, dept, branch; unique by construction); `label(array $aud, array $deptNames, array $branchNames, bool $forReader): array` (a reader never sees other people's names: "to Sales and 2 people")
- `src/Announcements/ReadStats.php`: `summary(array $rows, bool $important): array`, `byDepartment(array $rows): array`
- `src/Announcements/Grants.php`: `clean($saved): array`, `fromPost($posted, array $activeIds): array`
- `src/Announcements/Hooks.php`: like `src/Polls/Hooks.php`
- `src/Support/UploadRules.php`: `sniff, extension, contentType, validKey, thumbKey, cleanName, stripJpegMeta, stripPngMeta` moved from `src/Leave/LeaveFileRules.php:31-177`, which delegates to it.

### New, SQL
- `src/Announcements/Data/AnnouncementStore.php` (interface) and `WordPressAnnouncementStore.php`: `exists, ensureSchema, get, byToken, insert, save(int $id, int $rev, array $fields, array $statuses): bool, addVersion, addPeople(int $id, array $rows): int` (INSERT IGNORE, chunks of 500), `markOpened, confirm, outbox(string $now, int $limit), claim(int $personId, string $todo): bool, queue(int $id, string $todo, array $employeeIds), clearOutbox(int $id), deferPeople, file methods, dueToSend(string $now), staleDrafts(string $before)`
- `src/Announcements/Data/WordPressAnnouncementQuery.php`: read model over its own tables plus employees and departments (the HR letters precedent in modules.json): `mine(int $employeeId, string $filter, string $today, int $limit, int $offset), waitingFor(int $employeeId, string $today), counts(int $employeeId, string $today), sentList(int $authorUserId, int $limit, int $offset)` (0 = everyone's), `readers(int $id, int $round), allRounds(int $id), candidates(object $a), reminderCandidates(string $today)`
- `src/Platform/Services.php`: `announcements()`, `announcementQuery()`.

### New traits
**`includes/trait-announcements.php`** (pages, actions): `announce_on(), announce_level(), announce_level_of($uid), announce_permission_defs(), announce_role_defaults(), announce_hidden_caps(), announce_view_allowed(), announcements_content(), announcements_home_card(), announce_people_map($level,$emp), announce_file_can_view($f,$a)`, plus the handlers and features view/validate/save.

**`includes/trait-announcements-send.php`**: `announce_send_now(object $a, bool $planned): string, announce_dispatch($deadline), announce_tick(), announce_schedule(), announce_add_new(), announce_queue_reminders(), announce_purge_drafts()`.

### Actions (`admin_post_*`, signed-in only, each refuses while off)

| Action | Method | Nonce |
|---|---|---|
| `ews_announce_save` (form to draft, multipart) | POST | `ews_announce_save` |
| `ews_announce_send` (`ann`, `rev`) | POST | `ews_announce_send_{id}` |
| `ews_announce_edit` (`ann`, `rev`, `again`) | POST | `ews_announce_edit_{id}` |
| `ews_announce_withdraw` (planned: back to draft) | POST | `ews_announce_withdraw_{id}` |
| `ews_announce_remind` | POST | `ews_announce_remind_{id}` |
| `ews_announce_confirm` (`ann`, `round`, `version`) | POST | `ews_announce_confirm_{id}` |
| `ews_announce_export` | GET | `ews_announce_export_{id}` |
| `ews_announce_file` (`id`, `t=1` thumbnail) | GET | `ews_announce_file_{id}` |
| `ews_announce_pick` (JSON for the picker) | GET | `ews_announce_pick` |

Page args: `ews_view=announcements`, `ann=ID`, `act=new|check|preview|edit|reads`, `tab=sent`, `f=unread|important`, `by=all`, `ap=N`. Messages: `ann_done`, `ann_error` (codes only).

### Changes to existing files
- `employee-schedule-manager.php`: requires, `use`, `Announcements\Hooks::register($this)`, `$this->announce_schedule()` beside `whatsapp_schedule()` (`:345`), version.
- `includes/trait-settings-pages.php`, `templates/admin/roles.php`: §2 and the "Give announcements to one person" block **inside the same form**: `announce_grants_present`, `announce_grants[EID]` = all | team | remove, `announce_add` (datalist, parsed by `src/Support/Picker.php:20`), "Add person" is a submit button that also saves. Works without JavaScript.
- `includes/trait-features.php`, `src/Settings/FeatureSections.php`, `src/Settings/Options.php`, `templates/admin/features.php`: section `announcements`, card `ews-announcements`, tab `people`, cap `settings`, fields `announcements_present`, `announcements_enabled`, error `an_table`; attention note when private files are exposed. Options: `ews_feature_announcements`, `ews_announcements_made` (internal), `ews_announce_grants`.
- `includes/trait-notifications.php`: kind `announcement` (push on) **only while on**; icon in the list at `:367`.
- `src/Notifications/Links.php`: `VIEWS['announcement']='announcements'`; `announcement` in `NOT_CHOSEN` (each one opens its own page). Do not add it to `CHOICES`: that would change the page while off.
- `includes/trait-whatsapp.php`, `src/WhatsApp/WhatsAppSettings.php`: `announcement` in `ON_BY_DEFAULT`; label and two neutral lines ("there is an important announcement for you."); new `whatsapp_reach_count(array $uids,$category): int` using `contactsOf()` and `Eligibility::why()`.
- `src/Settings/Navigation.php`: `announcements`, desktop order 15, mobile order 47 (under More). `includes/trait-engagement-admin.php:129-152`: leave it out of the page while off and keep its saved row on save and reset. The policy, links and WhatsApp column saves keep it the same way.
- `includes/trait-app-layout.php`: `app_view_allowed` (`:33`), `render_app_view` (`:61`), `$titles`, `$i18n`.
- `includes/trait-dashboard-view.php`: `announce_html` in `$common`; leave the key out of `tiles`, as the approved Home shows none. `templates/app/dashboard.php`: echo it after the today section (employee) or the KPIs (manager).
- `src/Ui/Icons.php`: `megaphone` (path from mock.js) and the view map; `src/Ui/Skeleton.php:29`.
- `includes/trait-frontend.php`: register `app-announcements.css` (RTL replace) and `announcements.js`; enqueue only while on, and on the Dashboard only when a card is printed.
- `includes/trait-leave.php`, `src/Leave/Data/LeaveDayQuery.php`: `approvedUntil(array $ids, string $day): array<int,string>`, exposed as `leave_approved_until()`.
- `includes/trait-private-files.php`: generic `private_files_stage($files,$folder,$opts)`, `private_files_keep()`, `private_files_cleanup()` extracted from `includes/trait-leave-files.php:97-195`; the leave functions stay as thin wrappers with the same codes.
- `docs/architecture/modules.json`: module `announcements` (two traits, five tables, api); add to the owners' `api`: `leave_approved_until`, `whatsapp_reach_count`, `push_flush`. A new unlisted crossing fails `tests/check_modules.py`.

### Templates and assets
`templates/app/announcements.php` (list and desktop two columns), `announcement.php`, `announcement-card.php`, `announcement-form.php`, `announcement-check.php`, `announcement-edit.php`, `announcement-reads.php`, `announcements-sent.php`; `assets/css/app-announcements.css` with `-rtl`; `assets/js/announcements.js`.

## 4. Send pipeline

1. **Write to draft.** The form carries a UUID `submit_token`. Next and Preview both save the draft. A second press hits the unique key and lands on the same draft.
2. **Check** counts on the server: people, WhatsApp reach (important only), no-account names (first 10, then "and N more"), the reminder day. The reminder line is left out when the send day is the reminder day or later.
3. **Send, one transaction:** `save(id, rev, status='sent', from draft|planned)`. Zero rows changed means someone was first: roll back and show the sent page. Then resolve the audience, insert version 1, insert people (`todo='new'`), set `last_employee_id`. Nobody left: roll back. 3,000 people are 6 inserts. Everyone sees it in their list from this moment, before any notification goes.
4. **Dispatch.** The request sends the first 50 so it works even without cron; the rest goes to the single event `ews_announce_send`, and the 5-minute tick is the safety net. Under `ews_with_lock('announce_send',…,null,0)`, batches of 50: one transaction holds the claims (`UPDATE … SET todo='' WHERE id=%d AND todo=%s`) and the `notify()` inserts, then commit, then `push_flush()` and `whatsapp_flush()`. 25 seconds a run, then reschedule.
   - Crash before commit: everything rolls back, sent again once. Crash after commit: the in-app notice is there, at most one batch of 50 loses its push. The announcement is in their list either way.
   - Every row is checked again before sending: still live, person active, has an account, not already confirmed.
   - `cache_users()` once per batch; texts grouped by reader language (`switch_to_locale`).
   - Call: `notify($uid,'announcement',$title,$excerpt,['entity_id'=>$id,'url'=>…&ann=ID,'whatsapp'=>$important])`. The administrator's notification policy still applies.
5. **WhatsApp** uses the existing outbox: linked numbers, the person's own preferences, quiet hours, limits. With 200 a day (50 in the first two weeks) the rest goes the next day; Check says so when the reach is over today's limit.
6. **Planned send**: the tick reads `dueToSend`. More than 24 hours late (site asleep, feature was off): `stopped/late` and the writer is told, never an old announcement by surprise.
7. **Day-before reminder**: from 09:00 on `confirm_by - 1`, once per round (`auto_round`), to people who have not confirmed, were notified before today and were added before `confirm_by`. A manual reminder the same day counts as it.
8. **Leave**: `reminderCandidates` and the dispatcher ask `leave_approved_until()`. Someone away keeps `todo='remind'` with `todo_at` = the day after the leave at 09:00, and is checked again then. An early return is handled because deferral is capped at 1 day and re-evaluated. The first notification is not held back; only reminders are, as decided.
9. **Remind them**: once per announcement per 20 hours, claimed by one conditional UPDATE. The button then says "Reminded today at 10:20". Result: "Reminded 12. 2 on leave get it when they are back."
10. **Withdraw** clears the outbox. Notifications already sent open "This announcement was withdrawn".

**Cron**: `ews_announce_tick` (`ews_auto_five_minutes`) is scheduled only while on; it clears itself while off (as `includes/trait-whatsapp.php:245`).

## 5. Attachments

- One photo and one PDF, each up to 10 MB or the server's limit. Type from the bytes, 40 MP limit, photo turned upright, max 2400 px, EXIF removed, 480 px thumbnail (`_t`). HEIC is accepted only when the server can turn it into JPEG, otherwise a clear message.
- Folder `workforce-one-announcements`, random 32-character names, `Download::privateFile()` (no-store, nosniff, sandbox for photos).
- Access: §2 table. The nonce alone is never enough. A recipient loses access when it ends or is withdrawn.
- Replace on edit: the new file is a new row; the old one stays because an earlier version and its confirmations refer to it. Readers get only the current version's files.
- Purge: drafts with no change for 7 days, with their files, in the daily `ews_privacy_cleanup`; staged files of a failed request at its end. Files of sent announcements stay with the record (Q6).
- A post over `post_max_size` arrives empty: same message as leave files (`includes/trait-leave-files.php:74-80`).

## 6. Screens

| Mockup | Page | Notes |
|---|---|---|
| p-list, p-ar, p-dark, p-normal | default | "Needs your OK" first, then Latest, 20 at a time with "Show older". Filters are links |
| d-desk | default, over 900 px | Right column shows `ann=ID`. Without it: "Choose an announcement". **It never opens one by itself**, as that would mark it read |
| p-open | `ann=ID` | Opening writes the read (GET, skipped when `Sec-Purpose` or `Purpose` says prefetch). Confirm is a POST |
| p-write, p-who | `act=new` | One form; "Who gets it" is a panel inside it |
| p-send | `act=check` | Preview is the reader's page without the confirm button |
| p-edit | `act=edit` | Also file chips, Confirm by, Show until (Q4). Button text follows the switch |
| p-reads, d-reads | `act=reads` | 5 people, then "N more" (`<details>`). Ordinary: "Not opened" |
| d-manage | `tab=sent` | Chips Draft, Planned, Not sent, Ended, Withdrawn. "all" also gets Yours / Everyone's |
| p-home | Dashboard | The oldest one waiting for confirmation; "and N more" when several |
| d-roles | Roles page | §2 |

- **Confirm**: `INSERT … SELECT … WHERE status='sent' AND round=%d` on the unique key, `confirmed_at=COALESCE(confirmed_at,…)`. If the text was sent again meanwhile: "The text changed. Please read it again."
- **Without JavaScript**: everything works. Date fields are native inputs, departments and branches are checkboxes, people a `<select multiple>` in `<noscript>`. JavaScript adds the panel, search, live count, chips and file names. The live count is a help; Check is the truth.
- **Employee without permission**: no tabs, no button, and `act=new|edit|reads|check` show the list.
- **Accessibility**: real checkboxes behind switches; `aria-current` on tabs; status in words, not colour alone; bars `role="img"` with a label; `role="status"` for results; 44 px targets; focus on the heading after a step.
- **Text**: plain, `esc_html` then `wpautop` and `make_clickable`; `dir="auto"` on title and text.
- **Dark**: shell tokens only, plus the mockup's `[data-wfo-theme=dark]` avatar rule. The green `#0F6B43` and bar colours need a contrast check in dark. **RTL**: rtlcss twin, README line.
- Service worker: no change; app pages are no-store and `EWS_ASSET_VERSION` changes with the release.

## 7. Off = the same as before

Guarded touchpoints: menu, view switch, Dashboard card, CSS/JS, notification kind (settings page, defaults), WhatsApp column, App menu page, Roles page, `/me` and `/me/bootstrap`, cron, `permission_defs()`, wp-admin menu. No table, no role change and no query while off.

What does change while off, as with every feature: its card in Feature Configuration (sections 40 to 41), three rows in Settings Overview, and the registered hooks inventory.

Switched off again: pages and card go, ticks, grants and records stay, planned ones wait and follow the 24-hour rule.

## 8. Edge cases, security, performance

- Edit by two people, or edit against withdraw: `rev`; the second gets "Someone changed it meanwhile" with the current text.
- Edit racing confirm: solved by the round condition in SQL.
- Withdraw during dispatch: status is read again in each batch.
- The writer is left out of the recipients (Q2). A WordPress admin without an employee record can write; the name is the display name.
- Confirm-by before the send day, Show until before Confirm by: refused. Asking again with a past confirm-by: a new date or none is required.
- Archived department or branch in a planned audience: contributes nobody. Branch = the employee's main branch (`branch_main_id()`, primed in bulk), so 9 + 43 = 52 as in the mockup.
- Ids from another writer's announcement: 404-style "not available", no hint that it exists. Every handler re-reads level and ownership.
- **Export**: BOM, `Csv::row()` on every line (formula safe). Columns: Name, Employee ID, Department, Status, Opened, Confirmed, Round, Text version. Earlier rounds included; `no_account` and Left marked. Audited.
- Audit: saved, planned, sent (count), edited (asked again or not), withdrawn, reminded, stopped, exported, grants. No text in the audit log.
- **Query budget**: Dashboard +1; list 2 (+1 counts); open 3 and 1 write; Sent by you 2 with one grouped count; reads 3; form up to 6 for any number of people; dispatch about 2 per person plus 4 per batch. `ews_announce_pick` sends id, name, department, branch only.

## 9. Tests

**Unit**: `AnnouncementRulesTest` (dates, states, whole permission table, reminder, late), `AnnouncementAudienceTest` (union once, team scope, no account, reader label), `AnnouncementStatsTest`, `AnnouncementGrantsTest`, `UploadRulesTest`; updates to `FeatureSectionsTest`, `NotificationLinksTest`, `WhatsAppTest`, `LifecycleTest`.

**`tests/e2e_announcements.py`**
1. Off: no tables, no nav key, no `/me` change, same Roles, App menu and Notifications pages, actions refuse.
2. First switch-on gives the default ticks; untick, off, save Roles, on: still unticked. App menu and policy choices survive the same path.
3. A person with only the new caps: no Workforce One menu, no management dashboard, API gate unchanged.
4. Team writer: posted outsider dropped; indirect report included; someone else's announcement refused for view, edit, reads, export and file.
5. Send: counts, double post gives one announcement, one person in two groups once, no-account listed.
6. 520 people with a crash injected mid-batch (`tests/e2e_announcements_mu.php`): everyone exactly one notification.
7. Planned: sent on time; late by 25 h; permission lost; writer archived.
8. Read, confirm, ask again keeps round 1, typo edit does not, stale round refused.
9. Reminder once; leave skipped then caught up; early return; 20-hour limit; confirmed in between is skipped.
10. New employee, account linked later, ended, withdrawn.
11. WhatsApp: important only, linked only, neutral text.
12. Files: wrong type, size, replaced, access lost. Export formula cell. Query counts.

**Browser** `tests/announcements_browser.js`: four widths, both directions, dark, keyboard, the picker's live count, no JavaScript, desktop does not mark read by itself.

**Changed suites**: `tests/e2e_features_tabs.py:131-133` (41), `tests/golden/pages.json` and `tests/golden/expected.json` (features page, inventory), and the saved lists of `e2e_leave_files.py`, `e2e_settings_pages.py`, `e2e_settings_overview.py`, `e2e_lifecycle.py`, `e2e_notifications_view.py`, `e2e_schema.py` rerun.

**Checks**: phpstan, phpcs, `check_modules.py`, `check_layers.py`, `check_translations.py`, `check_message_catalog.py`, `check_openapi.py`; the .pot, .po, .mo, .l10n.php and catalog; CHANGELOG, readme.txt.

**CI** `.github/workflows/ci.yml`: the e2e step after "Employee Polls" (`:309`), the browser step in the list at `:383-430`, and an uninstall check of the folder and options near `:452`.

## 10. Risks, order, left out

**Risks**
1. Moving the leave upload code touches medical files. Do it first, alone, with `e2e_leave_files.py` green and no behaviour change.
2. The Roles merge. The untick test above is the guard.
3. WP-Cron on a quiet site: planned sends and reminders wait for a visit. Say so on the form when the last tick is old, as WhatsApp does.
4. Managers with no reports in the org chart see an empty form (Q1).
5. WhatsApp limits with a large audience.

**Build order**
1. `UploadRules` and private-files extraction.
2. Pure classes with unit tests.
3. Store, query, modules.json.
4. Switch, options, Roles page, grants; e2e 1-3.
5. Reader pages, confirm, Dashboard card, notification kind.
6. Write, choose, check, send, dispatch.
7. Reads, export, remind, edit, withdraw, Sent by you.
8. Tick: planned, reminders, leave, new employees, purge.
9. WhatsApp.
10. Styles (dark, RTL), browser test, translations, golden, changelog; then the review.

**Not in this release**: native app API endpoints, comments or reactions, formatted text, pinned announcements (`pin` in mock.js data is not drawn), several files, e-mail, a deletion screen, templates, teams as an audience, changing audience or importance after sending.

## 11. Questions, answered by the owner (2026-12-22)
1. "People under them": the organization chart only, direct and indirect.
2. The writer does not receive their own announcement and is not counted.
3. "To anyone" people may see, remind, export and withdraw others' announcements, not change their text.
4. "New employees too" is for people who join the company, not for someone who moves department.

Not asked, the proposed default is used and told to the owner: the file, Confirm by and Show until can be changed after sending;
files stay with the record.

# Built (3.31.205)

Differences from the design
- The uploaded file's list thumbnail is 480 px, made with the photo; without an image library the photo itself is shown.
- The audience is resolved just before the send transaction, not inside it: a gap of milliseconds; `rev` guards the announcement itself.
- Drafts and planned ones are first in "Sent by you".
- "Announcements for one person" is kept by employee (`ews_announce_grants`), as designed; ownership of an announcement too, so a new account keeps it.

Review (13 findings, all handled)
- Fixed: "Stop" pressed just after a planned one was sent no longer withdraws it; a batch undone by a database error sends none of its pushes or
  WhatsApp lines, and is tried again a minute later; a refused change keeps what was typed; Roles shows the department and who left; ownership
  follows the employee; "New employees too" always needs "Show until"; a planned one whose own last day passed is not sent and its writer is told;
  no "late" date for someone reached after it; "Their team" for another manager's; a deleted draft's text becomes a new one; "asked again" counts
  active people only; no HTML codes in a phone push; the form says when the site's scheduled jobs are late.
- Accepted: the audience resolved just before the transaction (above).

Performance (`tests/load/announcements.py`; 3,000 employees, 100 past announcements = 300,000 rows, the development machine)
- Dashboard 52 ms with it on, 51 ms off, one query more; list 60 ms; form 86 ms; check 79 ms; "Sent by you" 274 ms; who has read it 120 ms.
- Sending to 3,000: the button answers in 0.2 s; the rest go at about 700 a second. The five-minute job with nothing to do: 6 ms, 7 queries.
- 200 people opening and confirming, 20 at once: 95% under 0.4 s, none lost.

Tried by hand (owner: "جرب انت على السرفر عندك و شوف المشاكل"), fixed in 3.31.206: a poster cut in the reading page; the bell still counting one
already read; people without an account inside "Not confirmed"; 4 / 10 shown as 10 / 4 in Arabic; "Remind them" possible seconds after sending; no way
to delete a draft; narrow words beside a date on a phone; two files too large together losing the text; two Arabic words ("Open", "Planned").
