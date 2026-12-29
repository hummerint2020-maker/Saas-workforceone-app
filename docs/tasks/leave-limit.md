# Leave limit and closed days (3.31.226)

Mockup: `docs/mockups/leave-limit/index.html` (pictures of the real screens with the new parts placed on them). The owner approved it on 2026-12-29.

The owner asked (2026-12-29) what similar products have that this one does not, then chose this one to be drawn.

- **The most people away on one day**, by department or for the whole company, as a number or a share of them, all year or between two dates.
- Over the limit, per rule: the request is stopped, or the approver is only warned.
- **Closed days**: days on which planned leave cannot be asked, with the reason shown.
- The employee sees which day is full or closed before sending, with the nearest free days, and not who is away.
- The approver sees who is away on those days, by name, and the count with this request in it.
- Off by default. Unplanned leave (sick, emergency) is never stopped. Leaves already approved stay.

What exists already: the office minimum warns the approver when a leave takes a day below the people needed in the office
(`templates/app/om-leave-note.php`). It counts people in the office; this counts people on leave, and can stop the request.

## The owner's answers (2026-12-29)

1. **Who is counted:** the whole department (or the whole company), whoever their managers are.
2. **A leave still waiting takes a place.** Refused or cancelled, its place is free again.
3. **The employee sees only that the day is full**, never the names. Names are for the approver.
4. **Only HR may go over a limit that stops the request**: HR records the leave from the Leaves page, is warned that the number is exceeded, and it is
   kept in the Audit Log under their name.

## The design (architect, 2026-12-29, base 3.31.225)

Code read, nothing run. Paths are under `workforce-one/` unless they start with `docs/` or `tests/`.

### 0. Facts from the code

- **Two roads insert a leave.** Both go through `leave_insert_request()` (`includes/trait-leave.php:222`): the employee's request (`:506`, `:534`) and HR's record (`includes/trait-leave-admin.php:99`). It is the first call of all three transactions. That makes it the single gate.
- **A leave never moves to other days.** It can only end earlier or be cancelled (`src/Leave/Data/WordPressLeaveReturnStore.php:162`, `:172`, and `applyReturn` in `src/Leave/LeaveReturnService.php`). Changing a leave can only free places.
- **A waiting leave already counts as taken** in the overlap check (`status IN ('Pending','Approved')`, `trait-leave.php:69`).
- **One department per employee, no hierarchy** (`employees.department_id`, `includes/trait-departments.php:57`). "Delete" archives a department, and only an empty one (`src/Organization/OrgRules.php:48`).
- **Working days are company-wide** (`ews_working_days`). There are no half-day leaves. A leave never crosses 31 December (`src/Leave/RequestRules.php:49`, `src/Leave/AdminRecordRules.php:28`).
- **Planned or unplanned** is a property of the leave type (`TypeRules::config()`, `src/Leave/TypeRules.php:24`).
- **"Others in the department away"** on the card counts approved leaves only (`trait-leave.php:965`) and is one query per card. It would contradict the new block, so section 6 replaces it.
- **The mobile API has no leave endpoint** (`docs/api/openapi.yaml`, paths list). It is not touched.
- **The app never uses admin-ajax.** Scripts post to `admin-post.php` with `ajax=1` (`assets/js/report-ask.js:76`). This design does the same.
- **"HR" means `ews_manage_settings`:** the Leaves page and its record form (`trait-leave-admin.php:22`, `:62`).

### 1. Every road, and what the limit does

| Road | Where | Limit |
|---|---|---|
| Employee sends, New request sheet or Leave page | `leave_request_create()` `trait-leave.php:449` | **Stop** or nothing. Checked early (after `:481`) and again under the lock inside `leave_insert_request()` |
| Same, workflow approves at once | `:512-516` | Covered by the same gate |
| Unplanned type (sick, emergency) | same | **Never stopped**, also on closed days. Whether it takes a place: Q1 |
| Type with required files | `:486` | Same gate. The early check runs before the files are staged, so nothing is uploaded for a full day |
| HR records a leave | `trait-leave-admin.php:61`, `:95` | **Ask, then allow**, with an audit row |
| Approve or reject: Leave page, My approvals, bulk (one post per card, `assets/js/approvals.js`) | `leave_decide()` `:566` | Nothing stopped. The card warns |
| WhatsApp 1 / 2 | `includes/trait-whatsapp-approvals.php:204` → `leave_decide()` | Nothing stopped. One phrase in the prompt |
| wp-admin Requests | `includes/trait-admin-requests.php:446` → `leave_admin_decide()` `trait-leave.php:835` | Nothing |
| Level reminders and moves (DeadlineService) | `src/Approvals/DeadlineService.php:46` | Nothing: they move a level, never decide |
| Withdraw a waiting leave | `:1132` | Frees the place |
| Refuse a leave | `:279` | Frees the place |
| Ask to cancel or come back early | `:632`, `:705` | Keeps its place until approved |
| Cancellation approved, HR "Back at work" | `LeaveReturnService` | Frees the days from then on |
| Holiday given back | `src/Leave/HolidayRefundService.php` | Nothing (a holiday is never a place) |
| "Put the day back to leave" | `LeaveReturnService::putBackDay()` | Nothing: the leave row never changed |
| "Vacation" written straight in the schedule: grid, CSV import, schedule change (leave types off by default, `src/Schedule/ScheduleChangeSettings.php:15`), old vacation table (`trait-admin-requests.php:483`) | no leave row | Not counted, not stopped (Q5) |
| Employee archived or activated again, moved department, type changed | no leave write | The count follows from then on. Nothing is refused later |

There is no import of leaves and no daily job that creates or approves one.

### 2. Data and upgrade

**One table, `ews_leave_limits`,** for both lists.

| Column | Type |
|---|---|
| `id` | BIGINT UNSIGNED, primary key |
| `kind` | VARCHAR(10): `limit` or `closed` |
| `name` | VARCHAR(190), the reason of closed days |
| `department_id` | BIGINT UNSIGNED, 0 = whole company |
| `amount` | SMALLINT UNSIGNED |
| `unit` | VARCHAR(10): `people` or `percent` |
| `start_on`, `end_on` | DATE NULL; both NULL = all year |
| `yearly` | TINYINT |
| `leave_types` | VARCHAR(500), ids. Limit: the planned types it is for, empty = all planned. Closed: planned types still allowed |
| `action` | VARCHAR(10): `stop` or `warn` |
| `rev` | INT UNSIGNED |
| `created_by`, `created_at`, `updated_by`, `updated_at` | |

No second index: at most 100 rows, always read whole. `ews_leave_requests` already has `KEY dates(start_date,end_date)` (`includes/trait-schema.php:147`). The read uses `start_date BETWEEN from − 366 days AND to`, which is safe because a leave never exceeds a year.

**Why a table and not an option:**
- Its rows are what we lock (section 4). A new table has the same engine as `ews_leave_requests`. `wp_options` is still MyISAM on some old sites, where a row lock does nothing.
- Each row has its own `rev`, so two administrators editing do not overwrite each other.

**When it is made:** when the switch is turned on, before anything is saved, as for leave attachments (`includes/trait-leave-files.php:419`). On failure nothing is saved (`ll_table`).
- `ews_schema_target()` stays 3.31.225 and `SchemaCheck` is unchanged. Otherwise every site would run an upgrade for a feature that is off.
- Uninstall: add the table to the list in `uninstall.php:57-67`. Options go with `ews_%`. The table holds no employee data, only the ids of who edited it.
- Going back to 3.31.225: the old code ignores the table and the option, so there are no limits.

**When something is wrong:**
- *Table missing* (a restored database): requests pass without a limit, the Leaves tab says "The limits cannot be read" with a button that makes the table again, and one audit row a day is written. A missing settings table must not stop people asking for leave.
- *Any other failed read* under the lock (timeout, deadlock, connection): the request is not saved (`busy` or `save`).
- *A row that makes no sense* (unknown unit, amount 0, end before start without "every year"): ignored by the rules, shown in red in the list with Edit and Delete.
- *Department archived:* it has no active employee, so the rule touches nobody. The row stays, grey, "archived department". Nothing is deleted automatically.

**Switch:** `ews_feature_leave_limits`, autoloaded, read through `wp_load_alloptions()` as `office_days_on()` does (`includes/trait-office-days.php:23`), so off costs no query.

### 3. The rules

New `src/Leave/LimitRules.php`, pure. A rule is a normalised row; days are `Y-m-d`.

```php
public static function fromRow(object $r): ?array;                 // null: makes no sense
public static function fromPost(string $kind, array $post, array $departmentIds, array $plannedTypeIds): array; // ['row'=>?array,'error'=>string]
public static function covers(array $rule, string $day): bool;
public static function touches(array $rule, int $departmentId): bool;       // 0 = everybody
public static function stops(array $rule, int $typeId, bool $unplanned): bool;
public static function counts(array $rule, int $typeId, bool $unplanned): bool; // does a leave of this type take a place (Q1)
public static function places(array $rule, int $headcount): int;
/** The days that take a place: working days, not company holidays, on or after $from ('' = all). */
public static function days(string $start, string $end, array $workingWeekdays, array $holidays, string $from = ''): array;
/** @param array{employee:int,department:int,type:int,unplanned:bool} $me
 *  @param list<array{employee:int,department:int,type:int,unplanned:bool,start:string,end:string,waiting:bool,name:string}> $leaves
 *  @param array<int,int> $heads department => active people, 0 => company
 *  @return array<string,array{state:string,closed:?array,over:list<array{rule:int,stop:bool,count:int,places:int}>,by:array<int,array{count:int,places:int}>}> */
public static function judge(array $me, array $days, array $rules, array $leaves, array $heads): array;
public static function refusal(array $judged): ?array;             // ['code'=>'full'|'closed','day'=>...] the first day that stops
public static function fingerprint(array $judged): string;        // what HR was shown
public static function nearest(array $me, string $start, string $end, string $earliest, array $calendar, array $rules, array $leaves, array $heads, array $own): ?array;
```

- **Who it touches:** the employee's department now, plus every whole-company rule. Someone without a department is touched by company rules only.
- **A place:** one person on one day that is a working day and not a company holiday, whatever the "Company holidays are not leave days" switch says. Two leaves of one person on a day are one place.
- **Counted:** `Pending` and `Approved` leaves of **active** employees. Refused, withdrawn and cancelled are not. A cancellation still waiting keeps its place, because the leave stands (`trait-leave.php:1065`). A shortened leave counts to its new `end_date`.
- **Count:** the other people away that day, plus the requester once. Over = count > places. Full, for the employee = the others already use all places.
- **Percent:** `max(1, intdiv(people × percent, 100))`, rounded **down**. "At most 20%" of 14 is 2; 3 would be 21%. At least 1, so a small department is never shut completely by a rounding. The table shows "20% (2 of 14 now)". People = active employees now, the requester included.
- **Several rules:** all that touch the day apply and the strictest result wins. Closed beats full, stop beats warn. A looser rule for one month does not loosen an all-year rule. The form says so; "every month but August" can be written as 1 September to 31 July, every year.
- **Every year:** month and day are compared as text. If the first is after the last, the period crosses the new year (27 December to 5 January). 29 February needs no special case: a period ending on it ends on the 28th in other years, and a rule for that day alone applies in leap years only. A yearly period of a year or more is refused.
- **Past days** (before today) are never full or closed and are never asked about, for anybody. They still count as places.
- **Closed days:** a planned type not in "still allowed" is stopped, always; there is no warn mode, as drawn.

**Nearest period:** the same number of leave days (counted as `vacation_working_days_count()` counts them), every place-day free, no overlap with the person's own leaves, in the same calendar year, starting between `max(earliest, start − 45 days)` and `start + 90 days`. The nearest start wins; a tie goes to the later one. No suggestion for more than 31 leave days, or when none is found.

### 4. Two people, one last place

**The lock:** `SELECT * FROM ews_leave_limits ORDER BY id FOR UPDATE`, the first statement after `START TRANSACTION`, at the top of `leave_insert_request()`, before its holiday read (`:228`). It returns the rules as they are now, so it is the read and the lock in one. Everybody who saves a leave queues here for the length of one short transaction.

**Order inside:** lock → insert (as now) → overlap (as now) → read the leaves of those days and judge → refuse, or go on to the balance.

**Why it holds:**
1. The second person waits at the lock until the first commits. InnoDB opens a transaction's view at its first ordinary read, which comes after the lock, so the second sees the first's row.
2. HR's record takes the same lock, so HR's leave is seen too.
3. Deciding, withdrawing and cancelling never add a place, so they need no lock.

**Why not `ews_with_lock()`** (GET_LOCK, `includes/trait-attendance.php:208`):
- It runs unlocked when the server answers NULL (`:216`).
- In `leave_request_create()` it is held until the end of the request, notifications included (`:489-492`). For a company-wide lock that is too long.
- Old MySQL drops the first named lock when a second is taken.

**Silent reconnect.** wpdb connects again after error 2006 and repeats the statement (WordPress `class-wpdb.php`, `query()`). The transaction and the lock are then gone and later writes are kept one by one.
- Read `CONNECTION_ID()` **before** `START TRANSACTION`, and again in the same query that reads the leaves after the insert.
- Equal: nothing was lost in between, so lock, insert and count were one transaction.
- Different, or our own row is missing: delete our row by id, employee and status `Pending`, and answer `save`.
- Reading the id only at the lock is not enough: a connection lost just before the lock would compare equal.
- If the connection is lost after the check, the server throws our insert away, so the limit cannot be passed.
  Corrected 2026-12-29: true for the limit, not for the balance. The reservation comes after the check and would be saved on its own (see the second review).
- Already there, not part of this: `leave_transaction_result()` (`:204`) can report a lost COMMIT as sent.

**Deadlocks:** the limits lock always comes first inside the transaction, then the leave, the balance, the approval rows, the schedule. No other code locks this table while holding those rows, and nothing inside the transaction takes a named lock, so no circle can form. Saving a limit is one plain statement. SQLite has no `FOR UPDATE` (left out as elsewhere, `WordPressLeaveReturnStore.php:19`); it lets one writer through at a time.

### 5. Screens

#### The employee: New request sheet and Leave page
Both forms use the same field ids (`templates/app/new-request.php:51-59`, `templates/app/leave.php:68-80`) and the same script. One line, printed only while on and without indent, goes after `#ews-vac-days` in both: a placeholder with the address and a nonce. Unplanned types get no strip.

**`assets/js/leave-limits.js`** (new, loaded only while on): when the type and both dates are chosen, waits 250 ms, posts, ignores late answers, puts the server's HTML in the placeholder, hides the "5 working days" line while the strip shows, and disables Send only if the server says so. The suggestion button writes the two dates and asks again.

**Endpoint:** `admin_post_ews_leave_days`, POST, JSON `{html, stop}`.
- Always registered; answers 404 while off. Logged out: WordPress answers 400.
- Always about the signed-in employee; there is no employee parameter.
- Nonce `ews_leave_days`, `nocache_headers()`.
- Limits: valid dates, start not before the type's earliest day, at most 366 days, at most two years ahead, 30 calls a minute per person (a transient; then 429).
- It writes nothing. Template: `templates/app/leave-days.php`.

**What it shows:**
- Up to 7 leave days: a tile each, "available", "full", "closed", as drawn.
- More than 7: one line "18 of 20 days are available" and tiles for the full and closed days only, at most 7, then "and N more".
- Full: the first full day by name, the text drawn for a department limit, a neutral text for a company limit, and the nearest period.
- Closed: the reason, its dates and which types stay open. No suggestion when the days are only closed, as drawn.

**What it never says:** names, numbers, the limit, waiting or approved, or that a "warn only" day is over (Q4).

**What someone can still work out by trying:** which days are full. In a department of two with a limit of 1, a full day means the colleague is away. Any refusal says the same, so it cannot be hidden; the settings form says it when the limit is 1.

**No JavaScript, no internet, an old page, an error:** no strip and Send stays enabled. The server decides on Send and answers with the app's usual pop-up through `leave_error=limit_full_20270112` or `limit_closed_20270112`, handled by prefix next to `files_` (`includes/trait-frontend.php:272`). The key is already dropped from every link. The closed reason is read from the rule, not from the address.

#### The approver's block (`templates/app/leave-away.php`)
- Included after the office note in `templates/app/approvals.php:88`, `templates/app/leave.php:120` and, inside Details, `templates/app/approvals-overdue.php:116`, where a line outside the card also says "Tue 12: 4 of 3 on leave".
- As drawn: limit at the top, a row per person with bars, the requester last and darker, a count per day; amber at the limit, red over it.
- At most 7 days. A longer leave shows the 7 around its fullest day, "7 of 22 days", and names the other days over the limit in the text (two, then "and N more").
- At most 6 other people, those with most days first, then "and N more". The counts always include everybody.
- Names and days only, never another person's leave type or reason. A hidden text list for screen readers.
- Two rules on one card: the block shows the one with least room; another one that is over gets one line ("Whole company, Tue 12: 41 of 40").

#### Style
`assets/css/app-leave-limits.css` and its `-rtl`, loaded only while on. Every colour as `var(--wfo-role, literal)` with the mockup's literals as fallback, so dark mode works. CSS grid mirrors itself in Arabic. Checked at 390 px.

#### wp-admin
- `?page=ews31-leaves&tab=limits`, new `templates/admin/leave-limits.php`. The tab is added to the four tab bars: `templates/admin/leaves.php:34`, `leave-return.php:38`, `leave-holidays.php`, `leave-files.php:26`.
- Add and Edit open one form under the table, working without JavaScript. The drawn table edits the number and the action in the row but has no Save button: add "Save changes" next to "Add a limit".
- A limit as large as the department shows "this never stops anyone".

#### HR records a leave
- After the checks at `trait-leave-admin.php:84`: planned type, today or later, any limit over or a closed day → nothing is saved. The page comes back with the form filled in, the days listed ("Tue 12 January: 4 away, 3 allowed, Customer Support") and "Record it anyway".
- The typed values wait in a 10-minute transient of that user, not in the address (a leave reason is private).
- The second press carries `fingerprint()`. If the days changed meanwhile, the new list is shown.
- Unplanned leave and past days are recorded as today, without a question.

### 6. The approver's data

- **Batching:** `leave_approval_card()` adds only the leave's id, type and dates (`ll`) while on. `my_approvals_items()` calls `leave_limit_cards($out)` once, before its sort (`includes/trait-my-approvals.php:182`), in full mode only. The Leave page does the same for its rows next to `leave_view_office_minimum()` (`includes/trait-leave-view.php:95`). For any number of cards: rules, holidays, leaves with names, and headcount only when a percent rule touches. At most 4 extra queries a page.
- **The menu and Home counts** use light cards and read nothing new.
- **Who sees names:** only the lists of requests the person may decide. For a company limit they see people of other departments too (the owner's answers 1 and 3).
- **The old "Others in the department away"** line, chip and query are left out when a limit touches the leave. The WhatsApp prompt then takes that number from the block. Without a limit on that leave the card stays as today.
- **WhatsApp prompt:** `leave_prompt_facts()` (`:920`) adds a flag and `trait-whatsapp-approvals.php:127` one phrase, "more people on leave than the limit". Never names.
- **With the office minimum note:** the block speaks of people *on leave*, the note of people *in the office*. "This is only a warning; you can still approve." is printed once: in the note when there is one, else in the block. The note's file does not change.

**Is approval ever stopped? Proposed: never** (Q2). The leave holds its place since it was sent, so approving adds nobody. It can still be over a stop limit: the rule was added or lowered later, the department shrank, or HR recorded over it. The card then says in red: "Tuesday 12 January is over the limit: 4 away, 3 allowed. This request was sent before that; you can still approve." On a day closed since: "These days are closed for leave now: New branch opening."

### 7. The switch

- `FeatureSections` key `leave_limits`, tab `requests`, card `ews-leave-limits`, fields `leave_limits_present`, `leave_limits_enabled`, `ERROR_FIELDS['ll_table']`, search words in both languages. Needs no other feature.
- **Who:** the switch = who saves Feature Configuration; the rules and "Record it anyway" = `ews_manage_settings`. No new permission.
- **Audit:** `leave_limits_feature_update`; `leave_limit_added`, `_updated`, `_deleted` (before → after); `leave_closed_added`, `_updated`, `_deleted`; `leave_limit_over` on the leave when HR goes over (days, count, limit, who).
- **Off, all of this must be absent:** any query on `ews_leave_limits`; any extra option read by SQL; `CONNECTION_ID()` and `FOR UPDATE` in the leave traces; the placeholder, script, style and block; the tab; the new `leave_error` texts; any change in the cards, in the WhatsApp prompt or in what `leave_insert_request()` returns.
- **Golden `expected.json`:** release 3.31.226, last release's entries removed. The three `ews31-features` variants, `features:_rows:options`, and `hooks_added`: `admin_post_ews_leave_days`, `admin_post_ews_leave_limit_save`, `admin_post_ews_leave_limits_rows`, `admin_post_ews_leave_limit_delete`. No other page.

### 8. Files

**New**
- `src/Leave/LimitRules.php`: section 3.
- `src/Leave/LimitBoard.php` (pure): the approver's block from what `judge()` returned; the caps live here.
- `src/Leave/LimitPorts.php`: `workingWeekdays()`, `holidays($from,$to)`, `today()`, `actorId()`.
- `src/Leave/LimitService.php`: `strip()`, `refusal()`, `lockRules()`, `checkInserted($leaveId, $me, $start, $end, $connection)`, `boards(array $leaves)`, `save()`, `delete()`.
- `src/Leave/Data/LeaveLimitStore.php` and `WordPressLeaveLimitStore.php`: `ensureSchema()`, `exists()`, `rows()`, `lockRows()`, `connection()`, `insert()`, `update($id,$rev,…)`, `delete($id,$rev)`, `undoLeave()`.
- `src/Leave/Data/LeaveAwayQuery.php` and `WordPressLeaveAwayQuery.php` (read model over leave_requests, leave_types, employees): `between($from,$to)`, `heads()`.
- `includes/trait-leave-limits.php` (controller, no SQL): `leave_limits_on()`, `leave_days_answer()`, the admin handlers, `leave_limit_cards()`, `leave_limit_message()`, `leave_limits_features_validate()` and `_save()`, `leave_limits_assets()`.
- The three templates, the script, the two stylesheets.

**Changed**
- `trait-leave.php`: `:222` (new last parameter `$confirmed=null`, the lock, the check), `:481`, `:505`, `:533` (connection read before the transaction), `:920`, `:937-984`.
- `trait-leave-admin.php`: `:26-52`, `:84-110`.
- `trait-leave-view.php`, `trait-my-approvals.php`, `trait-frontend.php:272`, `trait-whatsapp-approvals.php:127`, `trait-features.php`, `trait-services.php:176`, `src/Platform/Services.php`, `src/Leave/Hooks.php`, `src/Settings/Options.php`, `FeatureSections.php`, `FeatureSettings.php`, `templates/admin/features.php`, `uninstall.php`, `employee-schedule-manager.php`.
- `docs/architecture/modules.json`, module leave: trait `leave-limits`, table `leave_limits`, a layered slice `limits` with its store, service, read model and `traits_clean`; api: `leave_limits_on`, `leave_limit_cards`, `leave_limit_message`, `leave_limits_features_validate`, `leave_limits_features_save`, `leave_limits_assets`.
- **Words:** app strings in formal Arabic, as in the mockup, with plural forms and the catalogue. The new admin tab is translatable, as its three neighbours are.
- **Docs:** this file, `CHANGELOG.md`, `readme.txt`, the version, `tests/README.md`, the workflow, `assets/css/README.md`. OpenAPI: none.

### 9. Tests

**Unit** (`LeaveLimitRulesTest`, `LeaveLimitBoardTest`, `LeaveLimitServiceTest`)
- Period: all year, one-off, yearly, crossing the new year, 29 February alone, starting and ending on it.
- Percent: 20% of 14, 1, 4, 5; at least 1. A person with two leaves, weekend, company holiday, past day.
- Department and company together; stop with warn; closed over full; no department; unplanned; named types.
- Nearest: both directions, a tie, own leaves, the year's end, none found, more than 31 days.
- Block: 7 days, 6 people, two rules, both notes at once.
- Service: connection changed before the insert, before the lock, after the insert; table missing; read failed.
- Extend `FeatureSectionsTest`, `FeatureSettingsTest`, `OptionsTest`, `LifecycleTest`, `LeaveAdminRecordRulesTest`.

**`tests/e2e_leave_limit.py`** (new)
- Off: no tab, no strip, requests as before. On and off again: the rules are kept, nothing stops.
- Stop: the third passes, the fourth is refused with the day; a waiting one counts; refused, withdrawn, cancelled and shortened free it.
- Warn only: passes, the employee sees nothing, the approver sees red.
- Closed, still-allowed type, sick leave. Percent when someone is archived. Moved department.
- HR: asked, not saved, confirmed, audit row; the days changed between the two presses.
- **Last place:** 6 PHP processes at once, as `tests/e2e_api_foundation.py:151` does: exactly one is saved. Again with two departments under a company rule, and HR against an employee.
- **Connection killed** between lock and insert, and between insert and check: no leave left, balance unchanged.
- Endpoint: logged out, wrong nonce, off, too long, too many, no name or number in the answer.
- Approver: names only for who decides; query count equal for 1 and 15 cards; both warnings, the sentence once; approving over a stop limit passes; bulk; WhatsApp phrase; both My approvals layouts.
- Two administrators editing one row; bad row; archived department; dropped table.

**`tests/leave_limit_browser.js`** (new): strip, suggestion button, Send disabled and enabled, changing type, a slow then a fast answer, request blocked, JavaScript off, 30-day leave, dark, Arabic, 390 px, Leave page and sheet.

**Rerun, most likely to break first:** request_races and leave_admin (they call `leave_insert_request()` directly), my_approvals, my_approvals_legacy, approvals_overdue, leave_requests, leave_view, leave_type, leave_types, leave_return, leave_holidays, leave_files, whatsapp_leave, office_minimum and its two variants, query_batching, features, features_sections, features_tabs, lifecycle, schema, dark_mode, golden, check_modules, check_layers, check_translations, check_message_catalog.

### 10. Risks, ranked, and what is left out

1. **Someone passes the limit in a race or after a reconnect.** Guard: section 4, the process test, the killed connection.
2. **Someone is refused wrongly** (count too high). One person counted once, active people only, no holidays. HR can always record.
3. **Off is not off.** The gate sits in the most used leave function. Guard: the first line checks the switch; Golden.
4. **Names leak to an employee.** The strip's template receives states only, never the rows. Test on the raw answer.
5. **A slow lock.** One transaction at a time, company-wide, while on. Measure with 500 people; nothing is sent inside it.
6. **Two different numbers on one card.** Guard: the old "others away" goes when the block shows.
7. **Limits added later look broken** ("4 of 3"). The card says why.

**Left out:** limits by team, branch, job or weekday; exceptions for a person; a waiting list or a message when a place frees; a calendar of free days; the block on the wp-admin Requests page; early leave; the mobile API.

### 11. The open questions, answered by the owner (2026-12-29)

- **Q1. Sick leave takes a place** in the number (it is never stopped). A limit on named types counts only those types.
- **Q2. A request waiting since before the limit may still be approved**, with a red warning.
- **Q3. An HR person may record their own leave over the limit**; the Audit Log says it is their own.
- **Q4. In "warn the approver only" the employee is not told**: the day shows as available.
- **Q5. Only leave requests count**, not a day marked "Vacation" in the schedule.
- **Q6. HR may record leave on closed days**, with the same warning and audit row.

## As built, and the review (2026-12-29)

**Different from the design**
- The tiles say Free, Full, Not open ("Available" and "Closed" already had other Arabic words). The row of counts is "People away".
- A code of a closed day carries the row that closes it (`limit_closed_20270112_5`), so the message gives the right reason.
- "Others in the department away" is taken off the card only when the limit counts the same people (a department's limit on all planned leave). With a
  company's limit, or one on named types, it stays: it is another number.
- Turning it on is refused when the database does not keep one connection inside and outside a transaction (`ll_proxy`).

**The review** (read-only, eleven findings; none in the lock, in what an employee may learn, or in the off path). All fixed:
1. "Between two dates" without dates was saved as all year. Refused now.
2. The WhatsApp question's "others in the department away" counted the whole company with a company's limit, only seven days of a long leave, and only the named types.
3. Days closed since the request was sent were announced as "more people on leave than the limit". They have their own words.
4. With two closed periods on a day the message could name the wrong one, and the form could offer a type that the other forbids.
5. Behind a database proxy or read replicas a leave could never be saved, with no trace. Refused when turned on, and a lost connection is written to the Audit Log once a day.
6. HR's row in the Audit Log was worked out again after saving. It is now what they said yes to, under the lock.
7. Dates that do not come back every year show their year in the list.
8. A refused form kept the newest version of the row, and could overwrite somebody else's change.
9. "Save changes" stopped at the first row it could not save. It checks all of them first, and one changed by someone else does not hold back the others.
10. The limit of 30 questions a minute was renewed by each question.
11. The chosen days answer in the site's language, as the page, not in that of the person's profile.

**The second review** (from the owner, on PR #115): days could be reserved without a leave when the connection is lost during the head count. CONFIRMED by
killing the connection: no leave, one day reserved, and the employee told that it was sent. Two causes, both fixed:
- With a limit that is a share of the people, the head count was read after the leaves, so nobody checked the connection that answered it. It is read first now.
- Whatever the limit, a connection lost just before the reservation did the same. With the feature on, the reservation is one statement that also asks for the
  leave itself (`LimitService::reserve()`); when it is gone the answer is `save` and nothing is kept.

The reviewer of that fix found two rarer neighbours, both fixed: a request refused after a lost connection could stay saved (seen on days already taken), and a
leave that deducts nothing could be answered "sent" when it was gone. `LimitService::settle()` now ends every save while the feature is on: kept means that
the leave is there, refused after a change of connection means that it is taken back.

**Already there before this release, and left as it is** (off changes nothing; a release of its own):
- With leave limits off, all of the above: days reserved without a leave, a refused leave that stays, "sent" without a leave.
- On or off, a connection lost after the leave was saved and before the end (its files, its approval) leaves an approval without a leave (nothing
  reserved), and the employee is told that it was sent.

**Not covered by a test:** a real proxy or read replicas; WordPress on SQLite; a leave of 500 people's company measured under load.
