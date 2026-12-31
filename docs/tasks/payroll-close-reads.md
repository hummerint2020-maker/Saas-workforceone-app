# A month is closed on complete figures only (3.31.228)

Asked for by the owner on 2026-12-30 ("ابدأ بخلل القفل"), found while designing `money-atomic.md` (section 9). No switch, no schema change.

## The two bugs, reproduced on the test site

1. **A read that fails closes a wrong month.** When the database refuses the read of the sign-ins (a time limit, a storage error), the list is empty, everyone is absent, and
   the month closes at 2,800.00 instead of 10,141.25 with no warning. The same for salaries (the employee is left out), approved leave, early leave, adjustments, instalments and
   the payroll rules (the default ones are used).
2. **A bonus added while the month is closing is lost.** It is saved after the figures were read and before the month is closed: "saved", and on no payslip.

**The same mistake, next to them:**
- A correction on a day of a closed month carries the difference to the next open month. The two nets are worked out by the same reads, so one that fails carries a wrong amount.
- The Excel export of an open month can be used to pay people. It shows the same wrong figures.
- An instalment can be "moved" after the closing month has taken it (`money-atomic.md`, 9.3).

## The answer

- **`Platform\Data\CompleteRead`** runs a piece of reading and says whether any statement in it failed. It watches `$wpdb->last_error` between statements (a `query` filter),
  so no read is forgotten and none has to change. A table that does not exist is not a failure where nothing was ever saved there; one that every site has is (3.31.231, money-atomic.md §13). It sends no SQL.
- **Closing:** everything the month is worked out from is read inside it. A failure answers `unread`: nothing is closed, "try again", and the Audit Log has the database's
  own words, so a site where it always happens can be helped. WordPress may have remembered that an option does not exist; that memory is dropped.
- **The page of an open month** says so above its figures and does not offer to close. **The export** refuses.
- **The payroll lock** (the one of closing and reopening) is also taken to add or remove a bonus or a deduction, to carry a correction, and to move an instalment. Each checks
  again under it that the month is open (that the instalment is not taken), and says when it was not saved. If the lock is busy: "try again in a moment".
- **A correction of a past month** is approved under the same lock: either before the figures are read, and it is in the payslip, or after the month was closed, and its
  difference is carried. The net before cannot be read: it is not approved, "could not be saved" (with no approval needed it waits for HR). The net after cannot be read: the correction stays approved, and the note says
  NOT CARRIED, as it already does when the adjustment cannot be saved.

**Not here:** My Pay shows an estimate of the current month to the employee; a wrong one is gone with the next load and pays nobody. A lost connection is `money-atomic.md`. The salary form still ignores a refused insert,
and `payroll_closed_months()` (leave return, offline presses) reads a failed query as "no closed month": both go with `money-atomic.md`.

## Tests

`tests/e2e_payroll_reads.py`: each kind of read refused in turn, none may close the month or export it; the right net afterwards; a table of no site does not block; the file of a closed month; settings
whose read failed; a bonus, a
removal, a carry, a correction of the closing month and a moved instalment while another session is closing; the lock held too long; refused writes are said. `tests/unit`: the new messages.

## The review (2026-12-30)

Read-only, nine findings, all fixed:
1. A correction approved for the very month being closed was still lost: not in the payslip, not carried, and nobody told. It is approved under the lock now.
2. When the one read that loads every setting was refused, all of them were remembered as never saved, and the page and the export used the default rules. That memory is
   dropped at once, for the whole plugin.
3. The export and the page of a *closed* month worked it out again when the read of the month was refused. The month and its payslips are read inside the same check.
4. With no approval needed, a correction that could not be applied stayed pending with nobody to decide it. It waits for HR.
5. The NOT CARRIED notes named a month that may be closed itself. They say why, and what to do.
6. Words: a busy lock when moving an instalment; this document; a comment.
7. A statement that fails without a word (no connection) counts as failed.
8. Only reads are looked at: a table change that a site can never finish does not stop its payroll.
9. The suite cleans up when it stops midway, and covers all of the above.

## The second review (2026-12-30), of the fixes above

Fixed:
1. `SHOW TABLES` is a read too: refused, it looks like "no such table", and the month would close without the shift history, or a correction would be approved with nothing
   carried. It counts again (point 8 above ignored it); a table being changed still does not.
2. A correction withdrawn or rejected while its approval waited for the lock was approved all the same. It stays as it is now. HR's direct one that somebody else decided
   meanwhile is not deleted (one that is still waiting is, as before: Golden caught the first version of this, which left it behind).
3. What a correction carries is worked out and saved under the same lock as its approval, straight after it. In two pieces, a reopening or a second correction in between could pay the
   difference twice. So a carry never finds the lock busy any more.
4. A manager who finds the lock busy (or the pay unreadable) tries again. Only a request that nobody has to decide goes to HR.
5. A request that needs HR too does not wait for the lock at the manager's level: no pay changes there.
6. Closing, the export and a correction's two nets forget what the request remembered about settings and shifts before they were watched.

Not changed, and why:
- The first of two levels still waits while a month is closing: only the decision itself says whether it is the last one.
- The payroll page reads its rules outside the check. It shows figures; closing and the export read them again.
- `prime_options()` with no connection at all: WordPress stops the page before that.
- MySQL 5.6 holds one lock per connection. An offline press from a past month that needs no approval gives up its own lock when it takes this one; at worst a second
  request, which is refused as already done.

Older, found next to it, **not part of this release**:
- **Reopening a month after a correction was carried:** the adjustment stays in the next month, and the month closed again has the correction in its figures too: paid twice. A
  decision for the owner.
- An offline press recorded by itself checks that its month is open without the lock: `money-atomic.md`.
