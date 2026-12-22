# My approvals: overdue first (owner, 2026-12-22)

The owner chose "المتأخر أولًا" out of five proposals for the employee app's My approvals page, then saw its details.
Mockup: `docs/mockups/approvals-overdue-first/` (real page of the app; names and numbers are samples; `mock.js` and `base.js` hold the markup and CSS).

## Decisions (owner)
1. Order: Overdue, Asked of you (a swap a colleague asked for), Waiting, then the person's last decisions.
2. What a decision needs is on the card itself (balance after, others away, the office minimum), not inside Details.
3. "Your last decisions": at least the last five requests the person decided, and "Show older".

4. Reject opens the reason inside the same card, with "Keep it". The reason is required only for the types set so today (`approval_reject_note_required`).
5. The last decisions list approvals and rejections, each in its colour, with where the request is now when it is not finished. Read only.
6. What a substitute decided for the manager while away is listed too, with who decided it.
7. "Show older" goes back two months, as History in My requests.
8. Nothing is removed: filters, Select (several at once), files, schedule change days, notes, notices, the substitute bar, the link to a request's page.
9. A switch in Features, off by default (the project's convention); off = the page as before.
