# A leave is saved whole or not at all (3.31.227)

Design by the read-only architect, base `bee5ee4` (3.31.226). It comes from reading the code and WordPress's source. No switch, no schema change, no extra SQL on a normal save.

## 0. The answer in short

- While a leave transaction is open, **WordPress is not allowed to reconnect**. The first statement that finds the connection gone stops the work with an internal exception, which one small class catches.
- MySQL has already rolled back everything written so far, and nothing after that point is ever sent. So there is nothing to undo.
- The person gets the existing "could not be saved" answer.
- The same class also covers deadlocks and a lost COMMIT.
- One new Platform class is used by every leave transaction. Other modules can adopt it later.

**Tried before building (2026-12-29, a prototype on the test site):** three rows in one transaction, the fault at the second one. Today's code keeps `2,3` after a
closed connection, `3` after one lost during the statement, `1,3` after a simulated deadlock that the caller ignores. With reconnecting held: nothing in all three, the
site's `db-error.php` is not reached, and every value is back afterwards.

## 1. Facts from the code

**`wpdb::query()`** (read in 6.2 and in 7.2, the copy in `/tmp/wpclean`):
- On error 2006 it calls `check_connection()`. If that returns true, it **repeats the statement**.
- Errors 2013 and 1927 are not repeated. They return false, and the next statement gets 2006 and reconnects. A caller that ignores the false has the same hole.
- `check_connection()` reconnects in a loop `for ($tries=1; $tries <= $this->reconnect_retries; …)`. With 0 it never connects.
- After the loop: `did_action('template_redirect')` returns false. Otherwise it translates its message with `__()`, then `bail()`, then `dead_db()`, which **ends the request** (or loads a site's own `db-error.php`).
- `admin-post.php`, cron, REST and WP-CLI have not run `template_redirect`, so there the request would die.
- `reconnect_retries` is protected, but `__set()` allows it: it is not on the refused list in 6.2 or 7.2.
- `db_connect()` always makes a **new `mysqli` object**, so comparing `$wpdb->dbh` shows a reconnect without any SQL.

**Two neighbours with the same result**
- **Deadlock (1213), and a lock timeout (1205) with `innodb_rollback_on_timeout`:** the server rolls back the whole transaction, but the connection stays. If the caller ignores the failed statement, the rest is autocommitted and COMMIT succeeds.
- **`GET_LOCK` taken, connection lost before `START TRANSACTION`:** the transaction is fine but the employee's lock is gone, so two requests could pass the overlap check together.

**Drop-ins**

| Drop-in | What it does |
|---|---|
| Query Monitor | Extends wpdb and calls `parent::query()`. It is safe to treat as WordPress's own. |
| HyperDB, LudicrousDB | Their own `query()`, reconnect logic and several connections. |
| SQLite | Its own `query()`, `check_connection()` and `db_connect()`. No server connection to lose. |

## 2. The options compared

| Option | Verdict |
|---|---|
| (a) Compare `CONNECTION_ID()` before and after | Detects only. Autocommitted rows stay and need compensation code. Costs 2 statements per save. The `mysqli` object says the same for free. |
| (a2) `SAVEPOINT` at the start, `RELEASE SAVEPOINT` before COMMIT | The best detector (it also sees deadlocks and implicit commits), but still only a detector, with 2 more statements. |
| **(b) Never reconnect inside the transaction** | **Chosen.** Nothing can be written outside the transaction. |
| (b1) As (b), but fake `template_redirect` so `query()` returns false | Rejected. The code goes on with empty answers, and WordPress can store them: `get_option()` caches "does not exist" and `update_meta_cache()` caches an empty user. With Redis that outlives the request. An exception stops at the first statement. |
| (c) New connection starts with `autocommit=0`, through `incompatible_sql_modes` | Rejected. `set_sql_mode()` returns before that filter when the server's `sql_mode` is empty, which happens on real hosts, and then the repeated statement is kept. `init_connect` needs server rights and is skipped for privileged users. |
| (d) A second connection of our own, or a wrapped `$wpdb` | Rejected. Every store holds the global `\wpdb`. |

## 3. The class

**New files**
- `src/Platform/WholeSave.php` (interface)
- `src/Platform/ConnectionLost.php` (`extends \RuntimeException`)
- `src/Platform/Data/WordPressWholeSave.php` (adapter)

```php
interface WholeSave {
    public const FAILED = 'save';
    /** $work returns true = keep; anything else = nothing is kept and that value comes back (FAILED when the save itself failed).
     *  $kept: asked only when COMMIT gave no answer: is it there? $on: connection() read when a lock was taken. @return true|mixed */
    public function run(callable $work, ?callable $kept = null, ?object $on = null);
    public function connection(): ?object;   // the mysqli object in use, no SQL; null on SQLite and unknown drop-ins
    public function lost(): bool;            // the last run() ended because the connection or the transaction was lost
    public function uncertain(): bool;       // COMMIT gave no answer and $kept could not be asked
}
```

`Transaction` stays as it is, so the other modules and their fakes do not change.

**`run()`, step by step**
1. `START TRANSACTION` is sent with reconnecting still allowed, as today. A reconnect here is harmless.
2. **Hold:** keep `$wpdb->dbh` and its thread id. Remember `reconnect_retries`, `suppress_errors`, `show_errors`, `error_reporting()` and `$wp_current_filter`. Set `reconnect_retries` to 0 (through the public `__get()` and `__set()`). Add three hooks at `PHP_INT_MIN`:
   - `query`: throws `ConnectionLost` when `dbh` is another object or thread, or when the previous statement failed with 2006, 2013, 1927, 4031, 1053, 1213 or 1205.
   - `gettext`: throws when the held connection is gone. The first thing `wpdb` does after refusing to reconnect is translate its message, so this runs **before** any `wp_die()` or `db-error.php`.
   - `shutdown`: section 4, "Exit inside the work".
3. If `$on` is given and is not the held connection, the lock was lost: answer `FAILED`.
4. Run `$work`. On `true`, send `COMMIT`; it is never repeated.
5. `finally`: remove the hooks and restore every value. Then, unless committed, send `ROLLBACK` as today. If the connection is dead, this is where `wpdb` reconnects normally, so the rest of the request works. Any other exception is rethrown after this.
6. In the `ConnectionLost` catch, put `$wp_current_filter` back (the exception skipped its `array_pop`).

**If a future WordPress changes these internals,** the worst case is its "database error" page. The transaction is still rolled back by the server.

**When it holds:** only if `dbh` is a `\mysqli` and both `check_connection` and `db_connect` are declared by `wpdb` itself (`ReflectionMethod`). On SQLite, HyperDB, LudicrousDB or anything unknown, it sends the same statements as today and holds nothing. Do not guess there: those drop-ins change connection on purpose.

**Statements on a normal save are the same, in the same order.** The only extra work is two small PHP checks.

## 4. Edge cases

- **COMMIT lost.** The server may or may not have done it.
  - After the rollback, `run()` asks `$kept` on the new connection. For a new leave that is `leave_lock_row($id)`; its `FOR UPDATE` waits if the server is still finishing.
  - There: answered as saved, because one row proves all of them. Not there: `save`.
  - Cannot be asked: `save`, `uncertain()` is true and the staged files are **kept** on disk, so a saved leave never loses its files.
- **Decisions have no `$kept`.** If only the answer to COMMIT was lost, the approver reads "not saved", and trying again says "already decided". The employee's message is not sent. Very rare; accepted.
- **Nested `run()`** joins the outer one. A failed inner one makes the outer one fail. No leave path nests today.
- **Exit inside the work** (`wp_die`, a redirect, a fatal error): the `shutdown` hook rolls back and releases, so later shutdown jobs do not write into an open transaction.
- **Messages and audit:**
  - Leave notifications and the main audit row already come after the transaction.
  - Audit rows written inside go with it.
  - The engine's note to administrators waits for shutdown and checks the database again.
- **Bulk decisions:** one lost item answers `save`, and the next ones go on with the new connection.
- **Someone catches `\Throwable` inside the work:** the next statement throws again, and COMMIT too. No such catch exists in the leave path today.
- **1205:** a transaction with a lock timeout is now never kept, even if the caller ignored it. This is the only change without a lost connection, and it is on the safe side.
- **After a loss:** one audit row a day, `leave_connection_lost`, on or off (replaces `leave_limits_connection_lost`; same transient idea).
- **Files on disk:** already right. `private_files_cleanup()` deletes, at the end of the request, every staged file that `leave_files_keep()` did not mark. Only a killed PHP process leaves one behind.

## 5. What changes

**Wiring**
- `trait-services.php` builds the adapter.
- `Platform/Services.php` gets a last optional constructor parameter `?WholeSave $wholeSave = null` and an accessor `wholeSave()`. It is passed to `LeaveReturnService` and `HolidayRefundService` **instead of** `$tx`.

**All of these are in this release** (they are all the transactions that write a leave):

| Path | Place |
|---|---|
| Employee's request: with or without levels, files, approved at once | `leave_transaction()`, `leave_transaction_result()`, `leave_request_create_locked()` |
| HR records a leave | `leave_admin_record_locked()` |
| Approve or reject: app, bulk, WhatsApp | `leave_decide()`, through `leave_transaction_result()` |
| Decision in wp-admin → Requests, leave and cancellation | `leave_admin_decide()`, both transactions |
| Withdraw a request | `leave_withdraw()` |
| Ask for a cancellation or a change | `leave_cancel_request()`, `leave_return_ask()` |
| Decide a cancellation | `leave_cancel_decide()` |
| Withdraw a cancellation, HR's "Back at work", put a day back | `LeaveReturnService::withdrawCancellation()`, `recordReturn()`, `putBackDay()` |
| Company holidays given back | `HolidayRefundService::giveBack()` |
| Add or remove a file | `leave_file_add()`, `leave_file_remove()` |
| Old vacation table | `legacy_vacation_admin_decide()` |

**Signatures**
```php
private function leave_transaction(callable $fn, $codes = null, ?callable $kept = null, ?object $on = null, array $staged = [])
private function leave_transaction_result(callable $fn, ?callable $kept = null, ?object $on = null)   // = wholeSave()->run()
private function leave_connection_lost_audit()   // was leave_limit_lost_audit()
```

**Notes**
- `$on` is read as the first line of `leave_request_create_locked()` and `leave_admin_record_locked()` (`wholeSave()->connection()`). No SQL runs between `GET_LOCK` and there, so `ews_with_lock()` does not change.
- `leave_admin_decide()` keeps its Hub answers in a variable by reference, starting at `Hub::ERROR`.
- `leave_admin_record_locked()` keeps its own messages. `FAILED` becomes "Could not commit the leave record."
- `$kept` for files: `leave_files_store()->get()` or the row's key.
- `$kept` uses `leave_lock_row()`, so no new reference to a layered table is added (`check_layers` L1 may only go down).

**Not a transaction, and already whole (one statement):** a cancellation asked without levels, `ensure_leave_balance()` including the yearly carry-over, HR's balance form.

**Left as it is:** a substitute picked with the leave (`substitute_leave_saved()`) is saved after the transaction. It is not among the four things asked for.

### LimitService: leave it in this release
- With the hold, these are redundant on ordinary sites: `settle()`, `undoLeave()`, the `EXISTS` in `reserve()`, the connection comparison in `checkInserted()`, `leave_limit_begin()`.
- They remain the only protection on an unknown drop-in with limits on, and they were just reviewed. Remove them in a later clean-up, except `steady()`, which stays.
- `lockRules()` turns errors off without a `finally`. `run()` restores that value, so it is safe.

## 6. Other START TRANSACTION users with the same hole (list only)

- **Money:** advances (`advance_request_create`, `advance_respond`, `advance_withdraw`, `advance_paid`), payroll close and reopen, daily workers (`dw_save_sheet`, `dw_decide_change_locked`, `dw_mark_paid_locked`, `dw_admin_set_day_locked`).
- **Requests:** overtime (`overtime_create_locked`, `overtime_request_respond`, `overtime_admin_decide`, `overtime_withdraw`), early leave (`early_leave_respond`), corrections (`cx_decide_open`, `cx_close`, `cx_finalize`, `CorrectionRequests`), swaps (4 places), schedule changes (`ScheduleChangeService`, 4), HR letters (`LetterRequests`, `LetterDecisions`).
- **The approval engine's own** (`start()` and `act()` when they own the transaction), `WorkflowService`.
- **People and schedule:** `TeamService`, `OrgMoveService`, shift history, `PlanApplyService`, locations.
- **Rest:** announcements, journeys and office days (they already detect it with `CONNECTION_ID()`), face reset, app login, System Health's daily build.

## 7. Tests

### `tests/leave_atomic_lab.php`, the generic loop
One PHP process, run by `wp eval-file`, with `tests/e2e_leave_atomic.py` as the front. No WordPress start per try.
1. For a scenario: reset the leave tables, take a fingerprint (rows without ids and times, plus the files in the private folder). Run it once without a fault: this gives the "after" fingerprint, the answer and the **number of statements** N from `GET_LOCK` to `COMMIT`.
2. For n = 1…N: reset, run again and hit statement n from a `query` filter (priority 10, after the class's own).
3. Every try must satisfy: the database is exactly **before or after, never between**; the answer matches it; files on disk match the rows.
4. After each try: `reconnect_retries`, `error_reporting()`, `suppress_errors` and `$wp_current_filter` are back, no hook of ours is left, and the next query works.

A handler's redirect is caught with a `wp_redirect` filter that throws. After a KILL, poll the process list instead of sleeping 300 ms. Expected: about 1,000 tries in one or two minutes.

**Faults, each at every statement**

| Fault | How |
|---|---|
| Closed before the statement (2006) | `KILL` from a second connection |
| Lost during it (2013, 1927) | The statement becomes `KILL CONNECTION_ID()` |
| Deadlock | `SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO=1213` |
| COMMIT done, answer lost | COMMIT sent on the same connection by the filter, then `KILL`: must answer "saved" for a new leave and keep its files |

**Scenarios**
- The request, with limits **off and on**: no levels, two levels, approved at once, with 2 files, a type that deducts nothing.
- Everything else in section 5's table. Decisions at a middle and at the last level. Cancellation before 3.31.161 and with Leave return.

**Also in the lab**
- No second `START TRANSACTION` and no DDL inside any scenario (both would commit silently).
- A `wp-content/db-error.php` is present and never reached. `template_redirect` already fired. `WP_DEBUG` on and off.
- A `wpdb` subclass with its own `check_connection()`: same statements as today, nothing held.
- Exit, exception and nested `run()` inside the work.
- `prepare()` does not clear `mysqli_errno()` (the deadlock check depends on it). If it does, read `$wpdb->last_error` instead.

**Proof:** run the lab once on `bee5ee4` and show in the PR that it fails there.

### The rest
- **HTTP:** `tests/e2e_leave_atomic_mu.php` (as `e2e_journey_mu.php`): a real request from the app and a decision with the connection cut. The answer is a redirect with `leave_error=save`, not a 500 page.
- **Unit:** `LeaveReturnServiceTest` and `HolidayRefundServiceTest` with a `WholeSave` fake in `tests/unit/Fakes`.
- **CI:** one small job with the oldest supported pair (WordPress 6.2, PHP 7.4) running only the lab, since the class depends on `wpdb`'s internals.
- **Update** `e2e_leave_limit.py`: the audit action's new name. Its killed-connection cases must still pass.
- **Rerun:** leave, leave_admin, leave_requests, leave_view, leave_type, leave_types, leave_return, leave_holidays, leave_files, leave_limit, request_races, my_approvals and legacy, admin_requests, whatsapp_leave, substitutes, week_lock, query_batching, system_health, check_layers, check_modules, golden.

**Golden:** no SQL, page, query count or hook changes, because the hooks are added only while saving. In `expected.json`: release `3.31.227` and the four 3.31.226 lists emptied. Any other difference is a bug.

## 8. Rows already orphaned on real sites

All of this is read-only, and nothing is repaired automatically.

```sql
-- 1. Reserved days that no waiting leave explains
SELECT b.id,b.employee_id,b.leave_type_id,b.leave_year,b.pending,COALESCE(SUM(r.requested_days),0) waiting
FROM {p}ews_leave_balances b
LEFT JOIN {p}ews_leave_requests r ON r.balance_id=b.id AND r.status='Pending'
GROUP BY b.id,b.employee_id,b.leave_type_id,b.leave_year,b.pending HAVING ABS(b.pending-waiting)>0.005;
-- 2. Approvals whose leave does not exist
SELECT a.id,a.entity_type,a.entity_id,a.requester_employee_id,a.status FROM {p}ews_approval_requests a
LEFT JOIN {p}ews_leave_requests r ON r.id=a.entity_id
WHERE a.entity_type IN ('leave','leave_cancellation') AND r.id IS NULL;
-- 3. Files whose leave does not exist
SELECT f.id,f.leave_request_id,f.employee_id FROM {p}ews_leave_files f
LEFT JOIN {p}ews_leave_requests r ON r.id=f.leave_request_id WHERE r.id IS NULL;
```

- **Query 1 can be right to differ:** a type whose "deduct" setting changed while a leave waited, or leaves from before 3.31.1 without `balance_id`. A person must look at each one.
- Also worth listing: leaves still Pending with a finished approval, and files on disk with no row.
- **Proposal for a later release:** a read-only "Leave data check" for HR, run on a button press, and only later a repair for one row at a time, with an audit row.

## 9. Upgrade and risks

**Upgrade:** none. No table, option or cache. Going back to 3.31.226 is safe.

**Risks, ranked**
1. **`wpdb` internals change.** The lab on the oldest and the current WordPress. The fallback is an error page, not wrong data.
2. **A value is not put back** and the rest of the request cannot reconnect. One `finally`; checked after every try.
3. **A leave path is missed.** Add a check that no file of the leave module sends `START TRANSACTION` itself, except `LimitService`'s store (`steady()`).
4. **HyperDB, LudicrousDB and other replacements stay as today.** Say so in the release notes; do not claim them.
5. **A network cut the server has not noticed** can keep the row locked for a while, and the retry says "busy". As today.
6. **Old `libmysqlclient` with `mysqli.reconnect=On`** could reconnect below WordPress. Very rare, off by default; not covered.

## 10. The owner's answers (2026-12-29)

1. The message: the existing one, "could not be saved, try again" (no new text).
2. Old damage on real sites: **not looked for**. Only the fix; section 8 stays as notes.
3. Next after leave: **advances and payroll**, then overtime and corrections, then the rest, one release each.

## 11. As built, and the review (2026-12-29)

**Different from the design**
- The exception is `SaveBroken` (it also stands for a deadlock). The audit row is `connection_lost`, written by an `onLost` callback of the class, once a day for every path.
- **Reads before the transaction count too.** The lab showed that a read lost just before the save was taken for an answer: a request saved without its approval levels, a
  decision charged to another year's balance, "already decided" for a decision that was not made. The connection is now noted at the start of each handler (`$on`), `run()`
  refuses to save on another one, and `same()` tells a real "not found" from a read that failed. After photos are prepared a new request takes the connection of its lock,
  as a slow preparation may outlive an idle connection.
- A refusal given inside a broken transaction is answered `save`: what could not be read is no reason.
- Error 1317 is in the list (MySQL's answer where MariaDB says 1927).
- The HTTP tests use `tests/e2e_journey_mu.php`, which can already cut a connection.
- `tests/unit/WholeSaveUseTest.php` checks that nothing of the leave module opens a transaction by itself.

**The lab:** 49 ways of saving, 2,672 tries. On 3.31.226 (`bee5ee4`) 848 of them were wrong; now none is.

**The review** (read-only, nine findings, no path missed). All fixed:
1. The Audit Log said "nothing was kept" also when only the answer to COMMIT was lost. It is silent when the leave was found, and says "it may have been saved" when nobody knows.
2. The files of a leave could be deleted when the database stayed down right after COMMIT. They are kept until it is known.
3. Withdrawing skipped the release of the days when the balance could not be read. It is refused.
4. Slow photos on a host with a short idle limit: see above.
5. to 8. The lab accepted WordPress's own error page and any wrong reason, did not test the reads of the two handlers, and left three users behind. HR now reads "could not commit" also
   when a step had given its own reason.
9. This section, and two exceptions in the changelog.

**Accepted:** a decision whose COMMIT was done but whose answer was lost says "not saved", and its message is not sent. While the database stays down people get WordPress's own error page.

**A second review** (from the owner, on PR #116, 2026-12-30): the ordinary loss and the uncertain save shared one once-a-day mark, so a loss in the morning hid a save that
may have been done later that day. CONFIRMED by a test, in both orders. The uncertain save now has its own row, `connection_lost_uncertain`: every time, as each is another
request to look at, and with its number (`WholeSave::about()`, called inside each save). The ordinary one stays once a day.
