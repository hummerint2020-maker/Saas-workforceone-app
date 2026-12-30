# Money is saved whole or not at all (design; advances + payroll = 3.31.228, daily workers = 3.31.229)

Architect, read-only, on `claude/leave-atomic` (`37bfbea`, 3.31.227). It comes from reading the code, the leave lab and the CI timings; nothing was run. Paths are under `/home/user/WFplugin/workforce-one/`. ADV = `includes/trait-advances.php`, PAY = `includes/trait-payroll.php`, DW = `includes/trait-daily-workers.php`.

## 0. The answer in short

- Every money transaction moves to `WholeSave::run()`. No schema change, no switch, no new option.
- **A transaction alone is not enough here. Two more things are needed:**
  1. **Reads before the transaction.** Payroll reads for a long time and then writes. One lost read (salaries, adjustments, instalments, sign-ins) gives a wrong payslip that is then saved "whole". `$on` covers it.
  2. **One-statement saves.** Five of them ignore the result and say "saved". They get a small new method, `WholeSave::one()`, which adds no SQL on a normal save.
- **Two releases.** Advances and payroll share the instalments, so they go together. Daily workers share no table with them, and have photos and two saves that have no transaction today.
- **Declared exception to "no extra SQL":** in 3.31.229, deleting a worker and moving a worker (also inside quick-add) get `START TRANSACTION` and `COMMIT`. They are several writes with no transaction today, and cannot be whole without one.

## 1. What writes money, and what a lost connection does today

"Lost at X" means: the server took everything before X back, WordPress connected again, and X and the rest were kept one by one.

### Transactions (all with the hole)

| Path | Place | Today, concretely |
|---|---|---|
| Ask for an advance | ADV 151-181 | Lost at the approval's insert: an approval for an advance that does not exist. The person reads "sent". |
| Decide an advance | ADV 199-230 | Lost at line 218: the advance is **Approved with no approval on record**, and Finance is told to pay. Line 218's result is ignored, so a deadlock there says "done" with nothing saved. |
| Withdraw | ADV 233-242 | Lost at the closing of the approval: the advance is Pending with a cancelled approval. Nobody can decide it, and "one at a time" blocks the employee from then on. |
| Record as paid | ADV 393-420 | Lost at the first instalment: instalments exist but the advance is still Approved. Finance pays again, and **both sets come off the salary**. |
| Close a month | PAY 311-340 | Lost at the first payslip: payslips of a month that does not exist, the COUNT check passes (same number), and the instalments are taken by it. The page says "closed", but the month is open. Closed again, the payslips have **no instalment: that money is never collected**. |
| Reopen a month | PAY 357-371 | Lost at the payslips' delete: the month stays closed **without payslips**, and its instalments are due again, so they are deducted twice. The page says "reopened". |
| Day sheet | DW 689-737 | Lost midway: the sheet and the first workers' days are gone, the rest are kept, and it says "saved". The results of START and COMMIT are not checked at all. |
| Approve a changed day | DW 829-859 | Lost at the day: the amount is changed but the request still waits. It can then be rejected with the new amount in place. |
| Payout | DW 964-996 | Lost at the first line: days marked paid by a payout that does not exist. Lost at a later line: the first workers have no line, so their **advance is deducted again**. |
| HR sets a day | DW 1446-1502 | As the day sheet. START and COMMIT are not checked. |

### Several writes without a transaction

| Path | Place | Today |
|---|---|---|
| Delete a worker | DW 1518-1531 | Some tables are deleted, others not. If the "has paid days" read is lost, **a worker with paid days is deleted**, with the national ID. |
| Move a worker | DW 642-646, from 654, 769, 1429 | Lost between DELETE and INSERT: the worker falls back to another site or none, and is not on the sheet. Lines 654 and 1429 ignore the result. |
| Payroll rules (10 options), Daily Workers settings | PAY 496-513, DW 1533-1564 | Half saved, says "saved". |

### One statement (whole by nature, but the answer can be false)

| Path | Place | Today |
|---|---|---|
| Add a bonus or deduction | PAY 270 | **Result ignored:** "saved" when it was not. If the "is it closed" read is lost, it goes into a closed month and is never paid. |
| Remove one; salary add; salary delete | PAY 283, 478, 491 | Result ignored. |
| Move an instalment | ADV 438 | Result ignored. If the months' read is lost, the target month is wrong. |
| Worker's advance, ask for a change | DW 932, 799 | Checked. But a statement lost while it ran may have been done: "not saved", tried again, and **the advance is recorded twice**. |
| Reject a change | DW 852 | A failure says "already decided". |
| Worker's own Sign In | DW 1152 | A failure says "already recorded". |
| Worker's card (daily rate) | DW 630, 634 | Checked. |

### Reads that do damage

- `payroll_month()` (PAY 117-165):
  - lost salaries: those employees are **filtered out and the month closes without them**;
  - lost time logs: everyone is absent;
  - lost adjustments or instalments: they are missing from the payslips.
- `advance_workflow_ready()` (ADV 144-148): a lost read looks like "never set up", so the **company's own approval path is overwritten** with the default.
- `dw_outstanding()` (DW 872-883): the advance is not deducted, and the worker is overpaid.
- `advance_form()`: "your salary is not on file"; or a second advance is let through.

**Not here:** `cx_payroll_carry()` (`trait-corrections.php` 550-583) writes an adjustment. It belongs to the corrections release.

## 2. Platform additions

**`WholeSave::one()`**, in `WholeSave.php`, `Data/WordPressWholeSave.php` and `tests/unit/Fakes/MemoryWholeSave.php`:

```php
/** One statement that is a save by itself: no transaction, and nothing added to it. WordPress repeats it when the connection was found
 *  closed, which is harmless. Lost while it ran, nobody knows whether it was done: $kept looks for it.
 *  @return mixed what $write returned (0 is not a failure); true when $kept found it; FAILED otherwise */
public function one(callable $write, ?callable $kept = null, ?object $on = null);
```

- `!same($on)`: FAILED before anything is sent.
- `$write` returns anything but false: that is the answer, with no more SQL.
- False with the connection alive: FAILED, `lost()` false.
- False with the connection gone: `ask($kept)`, exactly as `run()` does for COMMIT (including `uncertain()` and `onLost`).
- Inside an open `run()`: only the statement.

**`trait-services.php`**
- `save_answer($on, $code, $failed='save')`: `$code` when `same($on)`, else it writes the "connection lost" audit row and returns `$failed`. This is the `$stop` closure of `leave_decide()`, once for all money paths. Leave stays as it is.
- `connection_lost_audit()`:
  - Text for everything: "something was not saved … and nothing of it was kept" (`e2e_leave_atomic.py` looks for that phrase). The uncertain one: "look at the latest requests, decisions, payroll months and payouts".
  - The uncertain case gets its own once-a-day key, so an ordinary loss does not hide it.
  - It first runs `wp_cache_delete('notoptions','options')`. When an option's read is lost, WordPress remembers "does not exist". The payroll rules are not autoloaded, so with Redis **the retry would close the month with the default rules**. No SQL, and only after a loss.

**Rules for every `$kept`**
- The row's id **and** a value of our own (`employee_id`, `closed_by`, `photo_key`, `created_at`). After a server restart an id can be given again.
- `FOR UPDATE`, only on the payroll and dw tables, which are not layered, so `check_layers` does not move.
- "It is gone" (reopen, deletes) must be `$row===null && $wpdb->last_error===''`. Otherwise a failed read counts as gone.

## 3. Path by path

### 3.31.228: advances

| Path | `$on` from | `$kept` | Answers |
|---|---|---|---|
| `advance_request_create` | After the nonce, before `current_employee()`. The lock is then on the same connection, because `ews_with_lock()` goes on without a lock when GET_LOCK's answer is lost. | Advance id + employee | `access`, the limits, `open`, `approval`: through `save_answer()`. The save: `save`. |
| `advance_respond` | After the nonce | None, as `leave_decide` | `adv_done`, `moved`, `access`: through `save_answer()`. Engine refusals keep their codes. |
| `advance_withdraw` | First line | id, employee, `status='Cancelled'` | 0 rows: `done`; false: `save` |
| `advance_paid` | After the nonce | id, `status='Paid'`, `paid_by` = me. One row proves the instalments too. | `access`, `self`, `inactive`: through `save_answer()`; `save` |
| `advance_move` (`one()`) | After the nonce | id, `moved=1`, the new month | `access`, `closed`, `moves`: through `save_answer()`; `save` instead of a false "moved" |

- Codes come back from the closure. The redirect happens outside it, never inside the transaction.
- `advance_workflow_ready($on)` returns "not known" (answer `save`) when the read found nothing and `!same($on)`, **before** it saves the default path.
- `WorkflowService::configure()` keeps its own transaction for now. A loss there always takes back "active", so the next request sets the path again, and `$on` refuses the current one.
- Lines 173 and 218: `===false` becomes `save`. 0 rows stays as today.

**Nested use.** `approval_start()`, `approval_act()` and `approval_close()` are called with "the caller owns the transaction", so they send no START.
- Their audit rows go with the transaction.
- The note to administrators waits for the end of the request and checks the database again.
- `advance_mark_taken()` and `advance_release_run()` run inside payroll's `run()` and do not change.

### 3.31.228: payroll

| Path | `$on` from | `$kept` | Answers |
|---|---|---|---|
| `payroll_close_locked` | First line, under the lock, before `payroll_run()` and `payroll_month()` | `payroll_runs` id + `closed_by`. The COUNT check already made one row prove all. | `nothing`, `review`, `already_closed`: through `save_answer()`. Kept: `already_closed`, `save`, `changed`. |
| `payroll_reopen_locked` | First line, under the lock | The run is gone | FAILED: `reopen_save`; `not_closed` through `save_answer()` |
| Adjustment add / remove, salary add / delete (`one()`) | After the nonce | Add: every field + `created_by` + `created_at`. Delete: gone. | New code `not_saved` in `PayRules::ERRORS`: "It could not be saved. Try again." The present `save` text speaks about closing a month. |
| `payroll_rules_save` | After the nonce | n/a | After the writes: `!same($on)` gives `not_saved`. **Not** in a transaction: `update_option()` fills the cache, and a rollback would leave the cache and the table different. |

### 3.31.229: daily workers

| Path | `$on` from | `$kept` | Notes |
|---|---|---|---|
| `dw_save_sheet` | First line | Sheet id + `by_user` + `saved_at` | `same($on)` is checked right before the photo. With a photo, `run()` then gets null, as a new leave does. The transaction part becomes `dw_sheet_write()`, so the lab can use a file. `locked` stays for the unique key. |
| `dw_decide_change_locked` | First line | Approve: id, `approved`, `decided_by`, `decided_at` | Reject: `one()`, 0 rows: `done`, FAILED: `save` |
| `dw_mark_paid_locked` | First line, under the lock | Payout id + `photo_key` | See the photo below |
| `dw_admin_set_day_locked` | First line, under the lock | The id of the last `changes` row | START and COMMIT are now checked |
| `dw_worker_delete` | After the nonce | The worker is gone | New transaction; `has_paid` through `save_answer()`; the photo is deleted after it |
| `dw_move_to` | From its caller | The move's id | New transaction inside it; quick-add wraps the worker and the move together; lines 654 and 1429 check the result |
| Advance, ask a change, own Sign In, worker's card | After the nonce | Own fields (the card: none) | `one()`. Own Sign In: `lost()` ? `save` : `recorded` |
| Settings | After the nonce | n/a | `same($on)` after the writes, as the rules |

**The payout's photo.** Today it is made smaller inside the `dw_money` lock, between the reads and the save. On a host with a short idle limit, a slow photo would now refuse a good payout.
- Prepare it **before** the lock, and pass `[$key,$error]` in. The error is said at the same place as today, so the order of answers does not change.
- Any refusal, `busy` included, deletes the file.
- It also shortens the lock for the other sites.

**Files:** `dw_delete_file()` only when `!uncertain()`. If the database stays down and the request ends, one unused photo may stay on disk, which is harmless.

### Outside the transaction, as now

Every notification and main audit row comes after the save. After a payroll close whose COMMIT answer was lost, `$kept` says yes and the "Payslip ready" messages go out.

## 4. Closing a month for hundreds of people

- **Holding adds nothing to the transaction.** It only stops WordPress from reconnecting; the statements and their timing are the same.
- **Inside the transaction:** one run, one insert per payslip, one COUNT, one UPDATE, COMMIT. Between two of them there is one `json_encode`, so no idle limit (`wait_timeout`, `idle_transaction_timeout`) can be reached.
- **`max_statement_time`** counts per statement. An aborted write returns false and the answer is `save`, as today.
- **Lock timeout (1205):** already `save` today, through `advance_mark_taken()`.
- **PHP's time limit:** `atTheEnd()` rolls back.
- **Memory:** unchanged; `$people` is already held.
- **The one new refusal:** a connection lost during the long reading. Today WordPress reconnects and closes the month without the payroll lock, possibly from missing reads. Now it says "try again". That is right.
- One lab scenario closes 300 people and records its time and statement count. The numbers go in the PR.

## 5. The lab

**Files in `tests/`**
- `atomic_lab.php`: the engine (`LabStop`, `Lab`, saving and restoring the site), moved out of `leave_atomic_lab.php` unchanged, with the folder and the allowed "not saved" answers as parameters.
- `leave_atomic_lab.php`: only the leave scenarios.
- `money_atomic_lab.php` and `daily_workers_atomic_lab.php`, with the fronts `e2e_money_atomic.py` and `e2e_daily_workers_atomic.py`.
- `atomic_front.py`: runs a lab and checks it.

**Not weakening the leave lab:** in the PR, run it on `bee5ee4` after the move and get the same 2,672 tries and 848 wrong ones. The front pins the 49 names and a lowest number of tries.

**New in the engine (leave gets them too)**
1. A try whose fault never fired is a failure. Caches can make a second run shorter.
2. `cold()` before each try: a clone of an untouched plugin object, the class's static caches put back, `wp_cache_flush()`. The `static $cache` in `dw_site()` becomes a property, or one lost read would spoil every later try.
3. New ids are replaced by their order, not by `#`, so a link to a missing row shows.
4. After each try, "does not exist" is not remembered for an option that exists.
5. Rules of money, read on the second connection:
   - every payslip has its run, and the run's count and total match;
   - an instalment is taken exactly when it is on a payslip of that run;
   - Paid means all instalments, adding up to the amount; not Paid means none;
   - Pending has an open approval, Approved has an approved one;
   - every paid day and every line has its payout, and the totals match.
6. The list of statements of each untouched run. Compared once between 3.31.227 and the new code, and shown in the PR. **Golden cannot prove "same SQL" here:** it has no payroll, payment or daily-worker save, only two approval starts of an advance.

**Scenarios**
- **Advances:** ask (two levels; approved at once; the company's own path must survive a lost read; the first one ever, without the two workflow tables in the comparison), approve first and last, reject first and last, withdraw, paid over 1 and 3 months, move.
- **Payroll:** close without advances; with an instalment of this month, a late one and the rest of a leaver; with My Pay on; `changed`; reopen with and without instalments, and with advances off; bonus add and remove; salary add and delete; rules; 300 people with faults at chosen places only (first, middle and last payslip, COUNT, UPDATE, COMMIT).
- **Daily workers:** sheet without and with a photo and over a worker's own Sign In; ask, approve, reject a change; payout with an advance; HR sets a day with and without a sheet; advance; own Sign In; quick-add; move; delete.

**Time (estimate):** the leave suite takes 45 to 60 seconds in CI. I expect 1 to 2 minutes for money and about 40 seconds for daily workers. Run them after the leave lab, and in the "oldest" job (WordPress 6.2, PHP 7.4).

**Over HTTP** (`e2e_journey_mu.php`, `cut`): pay, decide, close, reopen, a bonus, and a payout with a real photo. Each: the usual "could not be saved", nothing kept, then the same form works. Also the REST payout: `reason: save`.

**Existing tests**
- Nothing they assert today has to change. The failing-write checks in `e2e_advances.py` (about 330), `e2e_money_safety.py` (98) and `e2e_daily_workers.py` (360) must still give `reopen_save`, `save` and `save`.
- Add checks for `one()` to "the holder alone" in `e2e_leave_atomic.py`.
- Add a failing-write check for a bonus, a salary and a moved instalment; there is none today.
- Rerun: advances, payroll, payroll_close, money_safety, daily_workers, my_approvals, approval_engine, level_guard, corrections, leave_atomic, leave_limit, leave_return, journey_leave, private_files, golden.

## 6. Unit tests and layer rules

- `tests/unit/WholeSaveUseTest.php`: add `trait-advances.php`, `trait-payroll.php`, `src/Payroll/*` (229: `trait-daily-workers.php`, `src/DailyWorkers/*`): no `START TRANSACTION`, `COMMIT` or `ROLLBACK`.
- A second test there: no `$wpdb->insert/update/delete` in these files whose result is dropped.
- `MemoryWholeSave::one()`; `PayRules` has `not_saved`.
- `modules.json` and both baselines do not change: `services` is already Platform's public function, and no layered table gets a new reference.
- `expected.json`: the release number only.

## 7. One release or two: two

1. **3.31.228: advances + payroll**, `one()`, the shared engine. They cannot be split: closing and reopening write the instalments.
2. **3.31.229: daily workers**, right after.

**Order inside 228:** the engine move and its proof on the old commit; `one()`; advances; payroll; the HTTP tests.

## 8. Upgrade and risks

**Upgrade:** nothing to run. Going back is safe.

1. **A read before the save is missed.** The lab faults every read; the rules of money are a second check.
2. **A false "not saved" for a payment.** `$kept` covers paid, close, reopen, payout and every one-statement save. Only an advance *decision* keeps leave's limit: "not saved", then "already decided". Finance still sees it in Advances.
3. **The engine move weakens leave.** Proven on `bee5ee4`.
4. **HyperDB, LudicrousDB, SQLite:** as today; say so in the notes.
5. **Settings are not atomic**, only honest about it.

## 9. Money bugs that are not about a lost connection (not designed in)

Found by reading. **1 and 2 were then reproduced on the test site (2026-12-30):** a month whose right net is 10,141.25 closed at 2,800.00 when the read of the
sign-ins was refused, with no warning; a bonus of 500 written while the month was closing is in the table and on no payslip. 3 was not tried.

1. **A refused read closes a wrong month.** The host stops the sign-ins query of 500 people (`max_statement_time`). The connection stays, the list is empty, everyone is absent, and the month closes with absence deductions and no warning. The exports already have a strict mode for this (`report_days_each()`, `trait-reports.php` 309-327); payroll does not use it. **The most serious one.**
2. **A bonus added while the month is closing is lost.** `payroll_adjust_save()` does not take the payroll lock. HR A presses Close and HR B adds a bonus in the same seconds: B reads "saved", and no payslip has it. The corrections carry-over has the same gap.
3. **An instalment "moved" while the month closes.** The update (ADV 438) does not check that it is still not taken. The page says moved, but the employee paid it this month. Small.

## 10. Questions for the owner

1. **Advances and payroll now, daily workers in the next release right after?** Suggested: yes. Each can then be reviewed properly.
2. **Damage already on real sites.** For leave you said not to look. Here it can be money never collected or deducted twice. Do we look once, read-only, changing nothing? Suggested: yes, only for money. Three checks: instalments taken by a month that does not exist; an advance not paid that already has instalments; a closed month without all its payslips.
3. **A month whose data could not be fully read (bug 1): refuse to close it and say "try again"?** Suggested: yes, as a small fix right after 3.31.228, together with bug 2.
