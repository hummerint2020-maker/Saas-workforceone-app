# My requests: waiting first (owner, 2026-12-22)

The owner chose "المنتظر أولًا" out of five proposals for the employee app's My requests page, then saw its details.
Mockup: `docs/mockups/requests-waiting-first/` (real page of the app; names and numbers are samples; `mock.js` holds the markup and CSS).

## Decisions (owner)
1. Order: New request and the balances, "Waiting for a decision" (each: with whom, since when, step n of m, a progress bar),
   "Ready for you" (an HR letter to download), then "History" by month.
2. Tapping a request opens it in place: the whole path, when it was sent, and its action (Withdraw, or Change the leave).
   Withdraw asks once more inside the same card.
3. On a laptop the balances and New request are a side column; on a phone they are on top, the balances in one row.
4. A request waiting longer than the limit set in Approval Workflows is shown late: red bar and the word "Late".
5. History shows the last two months and a "Show older" button.
6. A ready HR letter stays in "Ready for you" 14 days, then it is in History, still downloadable.
7. Nothing is removed: filters (with Leave, which notification links use), notes, attachments, schedule change days, messages, paging.
8. A switch in Features, off by default (the project's convention); off = the page as before.
