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
- **A correction:** the net before cannot be read: it is not approved, "could not be saved". The net after cannot be read: the correction stays approved, and the note says
  NOT CARRIED, as it already does when the adjustment cannot be saved.

**Not here:** My Pay shows an estimate of the current month to the employee; a wrong one is gone with the next load and pays nobody. A lost connection is `money-atomic.md`.

## Tests

`tests/e2e_payroll_reads.py`: each kind of read refused in turn, none may close the month or export it; the right net afterwards; a missing table does not block; a bonus, a
removal, a carry and a moved instalment while another session is closing; refused writes are said. `tests/unit`: the new messages.
