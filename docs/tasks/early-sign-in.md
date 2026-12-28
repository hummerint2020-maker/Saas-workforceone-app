# Signing in before the shift (3.31.225)

## The owner's answers (2026-12-28)
Until 3.31.224 the Sign In button opens at the minute the shift starts (`sign_in_window_bounds()`), so whoever arrives at 8:45 for 9:00 waits.

1. **How early:** a number of minutes on each shift, beside its grace period (30 for the morning, 15 for the night). Zero, the default, is as today.
2. **What the time before the shift counts for:** nothing. Signed in at 8:40 for a shift of 9:00, the hours worked start at 9:00. The real time of the
   Sign In stays visible. No overtime without an approved request.
3. **Who:** everybody on that shift. No permission.
4. **Approved overtime before the shift** (7:00 to 9:00): the button opens at its start, on that day, and the time counts as the overtime that was
   approved. Today such overtime can never be worked, because nobody can sign in before the shift.
