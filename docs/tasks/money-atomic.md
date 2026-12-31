# Money is saved whole or not at all (design; advances + payroll = 3.31.231, daily workers = the release after it)

**Numbers:** this was written before 3.31.228 to 3.31.230 were used for other work. Where the text below says 3.31.228, read **3.31.231**; where it says 3.31.229, read the release of the daily workers. The owner's decisions, what was built and where it differs are in sections 11 and 12.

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

## 11. Reopening a month takes back what its corrections carried (owner, 2026-12-31; issue #126)

> When a closed month is reopened, the difference that an attendance correction carried from it to a later month is removed automatically if that later month is still open. If that later month is closed, the reopening is refused, with the reason.

**Why:** a reopened month M is worked out from the corrected attendance again. The adjustment in the later month N would pay or deduct the same difference a second time. Always on, no switch, no schema change, nothing to upgrade.

### 11.1 Finding them: by the reason text, checked against the correction

A row of `ews_pay_adjustments` belongs to M when **all** of these hold:
1. `reason` is exactly `Attendance correction #<id> for <date> (closed month <M>)`. The SQL `LIKE` only narrows; an anchored regex in PHP decides.
2. `month` is later than M, and `<date>` is in M.
3. An **approved** correction with that id has the same `employee_id` and `work_date`.

**No new column.**
- The present code writes the reason in one place, always in English, and an adjustment can only be added or removed, never edited. So the text is as good as a key.
- A column would be empty on every old row, so the text match would be needed anyway.
- `payroll_note` is not the key: its write is not checked and can be missing.

**Look-alikes**
- HR copied the exact text by hand (after NOT CARRIED): it matches and is removed. That is right, because it is the same difference.
- Other wording, or an exact text with no matching correction: never removed. It goes on the "check" list (11.4).

**One owner of the text:** new pure class `src/Payroll/CarriedDifference.php`, with no WordPress calls.
- `reason(int $id, string $date): string`. `cx_payroll_carry()` uses it instead of its own `sprintf`.
- `match(array $adjustments, array $corrections, string $month): array{remove: list, check: list, months: string[]}`.
- `months(string $csv): string[]` checks what came back in the redirect.

### 11.2 The order inside `payroll_reopen_locked()` (under the payroll lock)

1. `$save = wholeSave(); $on = $save->connection();`
2. Inside one `completeRead()->run()`:
   - the run of M. If there is none, stop here: `not_closed`, through `save_answer()`;
   - the adjustments: `month > M AND reason LIKE 'Attendance correction #%'`;
   - the corrections of M, with names (11.6), then `match()`;
   - the closed months among `months`, with `payroll_closed_months(min, max)`. Inside `completeRead()` a refused read there counts as failed.
3. **A read failed:** `reopen_save` ("Nothing was changed; try again"), and a `payroll_unread` audit row with the database's words. Its text now says "closed or exported"; it must also fit a reopening.
4. **Any matched row is in a closed month:** `carried_closed`, through `save_answer()`, with `later=2026-11,2027-01` in the redirect. All or nothing: rows in open months stay too, because a half-done reopening would pay the closed one twice.
5. `$save->run($work, $kept, $on)`, with `about('payroll', $run_id)`:
   1. delete the run (must be 1 row, else `not_closed`);
   2. delete the payslips;
   3. `advance_release_run()`;
   4. `DELETE` the matched adjustments by id. `false` is `reopen_save`; fewer rows is fine, they are gone;
   5. set `payroll_note` to NULL on the corrections of M that have one. `false` is `reopen_save`.
   
   `$kept` stays "the run is gone": one row proves all.
6. After the save, the audit rows, **never an amount**:
   - `payroll_reopened`, as now;
   - per removed row, `pay_adjustment_removed` on the employee, in the form of a removal by hand: `<name> 2026-11: bonus — <reason> — 2026-10 was reopened`;
   - per "check" correction, `pay_adjustment_check` (11.4).

Steps 4 and 5 send no SQL when there is nothing to remove. Every writer of adjustments already takes this lock, so N cannot close and no row can appear between the reads and the save.

**Why the note is cleared:** "carried to 2026-11 +300.00" is no longer true, and a second reopening would warn again.

**Words, `PayRules::ERRORS['carried_closed']`:** "An attendance correction of this month was carried to a later month that is closed. Nothing was changed: reopen the later month first, or the difference is paid or deducted twice." `admin_payroll()` adds "Closed: November 2026." from the checked `later` months.

### 11.3 Afterwards, traced in the code

| Case | Result |
|---|---|
| A correction is approved while M is open | Carries nothing: `cx_payroll_net_read()` gives null without a run. The next closing has it. |
| M is closed again | Closing does not carry. A correction is approved once, so the "once per correction" check has nothing to stop. |
| The same day is corrected again after that | New id. Only its own difference is carried. |
| A day corrected twice while M was closed | Two rows, each with its own difference. Both are removed. If either is in a closed month: refused. |
| N is reopened, M stays closed | M's row says "closed month M", so it stays in N. Only what N carried further is removed. |
| M→N, N closed | Refused, naming N. Reopen N, then M. If N carried to a closed O, N is refused, naming O: work back from the latest. |
| Closing again | In any order: M's row is gone, so N is right with or without M closed. |

### 11.4 What the plugin cannot undo: say so

"Check" = a correction of M whose `payroll_note` is not empty but for which no row was removed:
- **NOT CARRIED:** never saved, or HR added it by hand with other words;
- **removed by hand:** HR took it out, or replaced it with an amount of their own.

Nothing is removed and the reopening is not refused, because nobody can tell which row it is. The page warns, and the audit row says: `<name>: correction #12 for 2026-10-05. 2026-10 has it in its figures again. If its difference was added by hand to a later month, remove it there.`

### 11.5 Other cases

- **Employee archived:** same rule; the name comes from a LEFT JOIN. No code deletes an employee, only archives.
- **Corrections or advances switched off:** same rule. The reads must not ask `corrections_enabled()`.
- **Corrections table missing:** nothing is reopened (section 13; until then: nothing matched, and reopening worked as before).
- **Nothing else carries a difference from a closed month** (grep: the only inserts into `ews_pay_adjustments` are `trait-payroll.php:276` and `trait-corrections.php:627`):
  - an offline press for a closed month becomes a correction (`trait-offline-mode.php:354`), so this rule covers it;
  - leave return and schedule change leave a closed month's days as they are;
  - advance instalments have their own way back (`advance_release_run()`);
  - HR's manual edit or reset of a day carries nothing.

### 11.6 Where the code lives

`attendance_corrections` belongs to Attendance and is a layered table, so `trait-payroll.php` must not name it.

| File | Change |
|---|---|
| `src/Attendance/Data/CorrectionStore.php`, `WordPressCorrectionStore.php` | `clearPayrollNotes(array $ids)`: rows or false. Also in the fake in `tests/unit/CorrectionRequestsTest.php`. |
| `includes/trait-corrections.php` | Two thin functions without SQL: `cx_payroll_corrections($month)` (the existing `correctionQuery()->export()`, approved only) and `cx_payroll_released(array $ids)`. |
| `docs/architecture/modules.json` | Both names in attendance `"api"`. Without this, `payroll->attendance` goes from 2 to 4 and `check_modules` fails. |
| `includes/trait-payroll.php` | `payroll_carried($month)` (the reads and `match()`), the reopening, the page's variables. |

Both baselines stay as they are: corrections 21 references and payroll 8, no new pair. This replaces "`modules.json` does not change" in section 6.

### 11.7 What the page says (`templates/admin/payroll.php`, plain English)

- **After reopening** (the notice at line 62), from `removed`, `check` (numbers) and `later` (checked months) in the redirect:
  - "The difference of 2 attendance corrections was removed from November 2026: this month has them in its figures again."
  - "Check 1 more: its difference was not carried automatically, or was changed by hand. If you added it to a later month yourself, remove it there. The Audit Log says which."
- **Before** (the confirmation, line 138), add: "What its attendance corrections carried to a later open month is taken back."

### 11.8 Tests

**Unit** (`CarriedDifferenceTest`)
- The literal reason text is pinned, because old rows depend on it.
- Not removed: another month, employee or date; a pending correction; extra words; no correction; the row in M itself.
- `months()` refuses anything but `Y-m`. `PayRules` has `carried_closed`.

**E2E** (new `tests/e2e_payroll_carry.py`, next to `e2e_payroll_reads.py` in `ci.yml`). Salary 9,000, divisor 30, so a day is 300; three past months M, N, O, all worked, one absence in M.
1. M closes at 8,700.00. HR corrects the whole day: N gets a bonus of 300.00 and shows 9,300.00.
2. Reopen M: the row and the note are gone, N shows 9,000.00, M shows 9,000.00. Close both: **18,000.00 together; before this change 18,300.00**. The Audit Log has the removal and no "300".
3. The same with a deduction (HR moves a Sign In later).
4. N closed with the row: M is refused, naming N; run, payslips, row and note are unchanged. Reopen N: M's row is still there. Reopen M: done.
5. One correction in closed N, another in open O: refused, and O's row is still there.
6. The day corrected twice: two rows that add up to 300.00, both removed.
7. A correction approved while M is open: no row. After closing, a new correction of that day carries only its own difference.
8. HR's bonus "Correction of 5 Oct" stays. The exact text copied by hand is removed. NOT CARRIED and removed-by-hand: the warning, the audit row, nothing deleted.
9. Employee archived; corrections and advances switched off; no corrections table.
10. Each of the reads refused in turn: `reopen_save`, nothing changed.

**Fault lab** (`money_atomic_lab.php`)
- Scenarios: reopen with two carried rows; reopen refused; reopen with only a "check".
- New rule of money after every try: **a row carried from M exists only while M is closed.**

Rerun `e2e_corrections`, `e2e_money_safety`, `e2e_payroll_close`, `e2e_payroll_reads`, `e2e_advances`, `e2e_attendance_store`.

### 11.9 Questions for the owner

1. **Months that are already open at the update, with a carried row still in a later month.** The rule acts at reopening, which has already happened, so closing them would still pay twice. Do the same step when a month is closed (remove if the later month is open, refuse if it is closed)? Suggested: yes. In normal use it finds nothing.
2. **Months already closed twice.** Add a fourth check to the read-only look in question 10.2: a carried row whose month was closed **after** the row was made (`closed_at > created_at`) was probably paid or deducted twice. Suggested: yes, a list only, changing nothing.

## 12. What 3.31.231 built, and where it differs from the design

**The owner:** start advances and payroll (31 December 2026), with the rule of section 11. The questions of 10.2 and 11.9 are asked with the delivery; nothing was built for them.

**Already done by 3.31.228** (`payroll-close-reads.md`): the three bugs of section 9; a bonus, a removal and a moved instalment are checked and under the payroll lock; closing reads inside `CompleteRead`.

**Differences**
- The refused read and the lost connection are two things and both are looked at: `CompleteRead` sees a read that the database refused, `$on` one that was repeated on a new connection. Closing says `unread` for the first and `save` for the second; reopening says `reopen_save` for both.
- `payroll_close_locked()` says `already_closed` only for a duplicate month; any other refused insert is `save`.
- `payroll_closed_months()` that cannot read answers `null`, "not known". A schedule change and a return from leave then answer `save`: neither written nor closed for good. An offline press takes it for closed, so the manager gets it.
- `one()` does not let WordPress send the statement again (section 2 called that harmless). "Server gone" is also what a statement leaves that was done and whose answer never came. It is looked up; not there, the person is told that it was not saved.
- Reopening also says which later adjustments are worded like one of the month and are not the plugin's own. They stay.
- An automatic offline press of an earlier month is recorded under the lock of closing, and the month is looked at again there: closed meanwhile, the manager gets it.
- Section 11.6: `cx_payroll_released($month)` and `clearPayrollNotes($from, $to)` go by the month, not by ids: one statement, and it also clears a note whose row HR had removed.
- The amount no longer goes to the Audit Log with an approved correction, and Corrections does not say "carried to NOT CARRIED".
- Asking for an advance releases its lock before the redirect. Until now the connection's end released it.

**The lab** (`tests/money_atomic_lab.php`, on the engine `tests/atomic_lab.php`, which leave uses too): 26 ways of saving, 1,255 tries, none wrong (every setting is read by its own statement there, so losing each of those reads is tried too). The same lab on 3.31.229: 272 of 1,180 tries wrong, in all 26. Leave: 49 ways, 3,116 tries, none wrong. The engine found the same 1,138 wrong tries in the leave code of 3.31.226 before and after it was moved.

**SQL of a normal save** (compared with `LAB_SQL=1`): the same statements in the same order for every save of an advance, a bonus and a salary, and for closing a month. Reopening looks for what was carried (one read; with a corrections table, two more, and one for the closed months when something was found), clears the notes with one update when there is one, and sends one `DELETE` for each difference taken back.

**Not done here**
- `cx_payroll_carry()` still runs after the approval's COMMIT. A connection lost between the two leaves an approved correction whose difference was not carried, with no note. It belongs to the release of the corrections.
- HyperDB, LudicrousDB and SQLite as in section 8. (The payroll rules: section 13.)
- A switch that is the very first read of a request (Leave files, Leave limits), lost with the connection, still looks like "off" for that request, and with a persistent object cache until the cache forgets it. Every read after it is covered.
- MySQL 5.6 holds one named lock per connection, so there an offline press does not wait for a month that is being closed. Everything else takes its payroll lock last.

**The review** (read-only, on `b7a084da`): no way to half of a save, no permission check lost. Nine findings, all fixed: closed months that could not be read counted as closed and would have closed waiting schedule changes for good (brought in by this release, before it went out); a bonus could be sent twice when the connection closed after it was done; "The instalment moved" said of one that did not, and nothing said on the Payroll page; refused payroll rules called saved; a refused read said "decided"; a row by hand left behind without a word; a table asked for twice; an uncertain bonus written down without saying whose; a busy payroll lock given to the manager as "the month is closed", and a lock wait that the server cut short taken for "no locks here". The one on MySQL 5.6 is only noted above.

**The second pass**, on the fixes (`d7d93531`): the nine are fixed, nothing found that makes a payment wrong. Six small ones, all fixed: an offline press sent again after a busy lock had its own face called a replay; a request that ends inside `one()` left WordPress unable to reconnect for what runs at the end; a payroll rule with more than four decimals; removing a bonus or a salary whose read was refused said "does not exist"; the advance settings were read outside the watched read; MariaDB's own number for a deadlock of locks.

**Found by CI after that:** "Employee is back at work" (HR) noted its connection only after it had read the clock. With the time zone read by its own statement (`timezone_string` not autoloaded) and lost, the return was saved with the hour of UTC, and the time zone was taken for never set. The page now notes the connection first, as the others do. The lab reads the clock's settings by their own statements on every site: leave 3,221 tries, money 1,296, none wrong.

## 13. Closed before the merge (the owner's outside review, 31 December 2026)

Three points, found by reading the code; none was seen on a site.

**1. A table that is gone.** `CompleteRead` took "no such table" for "nothing was ever saved there", so a month could be closed on what was left after a table with data was lost (a partly restored database, a crashed table).
- None of the tables behind a payslip is lazy: the update makes them on every site, whatever is switched on. So one that is not there is gone. `SchemaCheck::MONEY` lists the nineteen, and `MONEY_MADE` the journeys, which are read only once their option says that they were made. Any other missing table is still no failure.
- Closing, reopening and the export answer `gone` ("ask to restore it", not "try again"), the page of the month says it and offers no closing, `payroll_closed_months()` answers "not known", an advance answers `save`, and a correction of a closed month is not approved. The Audit Log names the table, once a day (`table_gone`). Closing sends no statement more. Reopening works the month out first, inside the complete read: it deletes the payslips, and with a table gone they are the only right figures left.
- **Made again, empty.** An update, switching the plugin off and on, and opening Corrections make missing tables again; after that nothing looks wrong. Now they are noted before anything is made (`lost_tables()`, option `ews_tables_remade`), and afterwards the ones that are there again, empty, are said (`lost_tables_remade()`): one row in the Audit Log, a notice for administrators for 60 days, and one on Payroll above every month that is not later than that day (a closed one: do not reopen it). One that could not be made, or that was restored, is not called "made again". It warns, it does not block. Deleting the option ends the warning. The tables of the journey are noted too, where they had been made. A shift with early minutes no longer makes a lost shift history again (it would have said that today's shifts were always the ones).
- **Not covered:** the option `ews_schema_version` lost together with the table (it looks like a new site); a table restored with fewer rows. **Way out for a site with no backup:** delete the option `ews_schema_version`; the tables are made again, empty, with nothing noted.
- Six tables that the update made without looking whether it worked are now in `SchemaCheck::TABLES`. The schema version is not raised for that: raising it would make a table that is gone today again, empty, on every such site.

**2. The ten payroll rules** were ten `update_option()` in a row. They are saved in one `WholeSave::run()` under the payroll lock: all ten or none, also when the database refuses one. In an options table without transactions (MyISAM) the old ones are put back by hand, under the lock (taken again when it went with the connection) and only when nobody else saved others meanwhile; if that fails too, the page says that they may be saved in part (`rules_mixed`). Closing, the export and the difference of a correction read the rules again, in one statement on WordPress 6.4 and later: until now a closing that had waited for the lock used the ones it had read before it. The ten options stay as they are, for the pages that read them.
- Not covered: a month closed by somebody who waited, in the moment between a lost connection and the putting back, on MyISAM; a PHP process killed before COMMIT with an object cache, which may show the new rules on the pages until the cache forgets them (closing reads the table). The working hours, shifts and schedule types that pay is worked out from are saved in options of their own, without the payroll lock.

**3. The limit of moves** of an instalment was counted before the lock. It is counted again inside it, with the month and "taken" of the instalment. It is of moves in all, as its label says: `moved` counts them, where until now one instalment moved five times counted once. The button sends the month it was shown with, so the same one pressed twice moves it once and says "moved", also when the first press had finished. No other limit of this release is decided before its lock.

**Tests.** The lab: two more ways, 28 in all (the first save of the rules, and changing all of them). `e2e_payroll_reads.py`: every one of the tables renamed away in turn. `e2e_money_atomic.py`: the rules cut at three places and at COMMIT, one refused, on MyISAM, saved while a closing waits; the moves at the same moment. `e2e_schema.py`: a table made again.

**The review** (read-only, on `7bfd8095`): nothing that makes a normal site's pay wrong, no permission check lost. Nine findings. Fixed: reopening looked at three of the tables only and would have deleted the payslips of a month that could not be closed again; the count of moves; the second press after the first had finished; the putting back of rules over somebody else's; "made again" said of tables that were not, and once every 10 minutes when the database refuses to make them; the journey's tables; a refused read of the rules remembered as "never saved". Said, not solved: a site that never had one of the tables (an old update that failed without a word) cannot close a month until the option `ews_schema_version` is deleted; the Audit Log says so. Left: the object cache of a killed process, above.

**The second pass**, on those fixes (`641d23a5`): one that mattered, fixed: on Payroll the button of a late instalment sent the month of the page, so it was not moved and the page said that it was (now each button has its instalment's own month). Three small ones, fixed: a table that gets rows as it is made taken for a restored one when the update was cut; a lost table made again on purpose announced at a later update; rules that were saved said to be not, when the answer to COMMIT was lost and could not be looked up. Left: on MyISAM, somebody else's rules that are each equal to the old or the new ones of a lost save are put back with it.

**Still for the owner:** whether a table made again empty should stop closing until an administrator confirms (with a button that also ends the warning); months reopened before this version whose carried difference is still in a later month (found and removed at closing, or not); the one-time list of old damage (10.2).
