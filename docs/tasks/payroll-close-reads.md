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
  so no read is forgotten and none has to change. A table that does not exist is not a failure: nothing was ever saved there. It sends no SQL.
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

`tests/e2e_payroll_reads.py`: each kind of read refused in turn, none may close the month or export it; the right net afterwards; a missing table does not block; the file of a closed month; settings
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
