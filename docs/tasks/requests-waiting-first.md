# My requests: waiting first (owner, 2026-12-22)

The owner chose "المنتظر أولًا" out of five proposals for the employee app's My requests page, then saw its details.
Mockup: `docs/mockups/requests-waiting-first/` (real page of the app; names and numbers are samples; `mock.js` holds the markup and CSS).

## Decisions (owner)
1. Order: the balances, "Waiting for a decision" (each: with whom, since when, step n of m, a progress bar),
   "Ready for you" (an HR letter to download), then "History" by month.
2. Tapping a request opens it in place: the whole path, when it was sent, and its action (Withdraw, or Change the leave).
   Withdraw asks once more inside the same card.
3. On a laptop the balances are a side column; on a phone they are on top, in one row.
4. A request waiting longer than the limit set in Approval Workflows is shown late: red bar and the word "Late".
5. History shows the last two months and a "Show older" button.
6. A ready HR letter stays in "Ready for you" 14 days, then it is in History, still downloadable.
7. Nothing is removed: filters (with Leave, which notification links use), notes, attachments, schedule change days, messages, paging.
8. New request is a floating button at the bottom (idea 3 of four, `p-fab.jpg`), above the tab bar; it shrinks to its "+" while scrolling down.
9. An HR letter to collect on paper is in "Ready for you" for the same 14 days, with where to collect it.
10. "Late" follows the same rule as My approvals, also for a type with no limit typed.
11. A switch in Features, off by default (the project's convention); off = the page as before.

## Design (architect, 2026-12-22)
**Switch:** `ews_feature_requests_waiting_first` (bool, off), section `requests_waiting_first` (card `ews-requests-waiting-first`, Requests tab; the
Features count goes 38 → 39). In effect only while My approvals is on (`requests_waiting_on()`); the save compares the raw option. No schema change.

**Data.** New item keys are added only while on (`name`, `line`, `since`, `done_at`, `ready_at`, `hr_step`), because the providers' output is pinned by
`e2e_query_batching.py` and the golden action traces. `approval_paths($keys,$now,$times=false)`: with `$times` a step also has `at` (raw time). No
extra query. Pure class `src/Requests/WaitingFirst.php`: `progress()`, `waitDays()`, `isReady()` (14 days), `activity()`, `group()`, `cutoff()`.
- With whom: the `now` step's `who`, else its label. Since: its `at`, else the item's `since`. Step n of m: from the visible steps, without skipped
  ones (`path.level` ignores the colleague's answer on a swap). Late: `path.overdue`, the same rule as My approvals.
- No path (early leave, approvals off): "Waiting for an answer", one segment, never late. A correction with HR gets a last "HR" step. A
  cancellation says "Leave sent …" (its `when` is the leave's date). A swap lists every level that comes after the colleague.

**History.** Shown: items whose last activity is in this calendar month or the one before (not the sent date: one sent in September and decided today
must show); month headings by sent date. No cut to 40 before grouping, so an old waiting request is never lost. `?req_older=1#wfo-rw-older` opens the
whole history in pages of 40 (existing merge and `req_page`). Filters act on History only; `req_kind=leave`, `req_state=waiting`, `?new=1` and the
notice keys keep working.

**Template.** `templates/app/requests-waiting.php`; the withdraw form, the change form and the path become partials shared with `requests.php`
(off must stay byte for byte; golden pages prove it). `<details>`/`<summary>` with text only in the summary, the action inside. New
`app-requests-waiting.css` (+ rtl) and `requests-waiting.js` ("Keep it", focus), loaded only while on.

**Tests.** `tests/unit/WaitingFirstTest.php`, `tests/e2e_requests_waiting.py`, `tests/requests_waiting_browser.js`, golden pages (on, and off with
Leave in My requests on), and with the switch off: my_approvals, leave_requests, leave_return, leave_files, corrections_balance, hr_letters (2),
swap_inbox, schedule_change, advances, substitutes, query_batching, and the my_approvals, leave_change and hr_letters browsers.

**Risks.** Extracting the forms changes the off page by a space; new keys leaking while off; "late" counts working hours while the card says days.

## Review (2026-12-22, read-only)
Fixed: a correction, advance or schedule change asked long ago and closed today left the page (`done_at` was missing); the "Add to Home Screen"
banner covered New request (hidden on this page only); with Leave in My requests off a cancellation looked like a new leave; an approved leave
still to come was behind "Show older"; a waiting request came again on a later page; a ready letter's number and path were not shown (Details);
a request with no levels was never Late although My approvals counts it; the tests now put the leave types and balances back.
Not fixed: "however old" holds within what is read of each type (40 leaves, 60 overtime, early leave, corrections and swaps, 20 advances and
letters, 40 schedule changes; "Show older" has the rest); letters HR is still making are left out after the limit, so with more than 20 letters
"Show older" may be missing or a page may shift by those.
