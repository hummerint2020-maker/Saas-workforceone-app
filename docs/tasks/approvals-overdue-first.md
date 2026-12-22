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
9. A person who decides without being a manager or in an approval path keeps the page while they decided something in the last two months.
10. The employee's own reason is not shown in the last decisions: dates, the decision and the decider's own note only.
11. A switch in Features, off by default (the project's convention); off = the page as before.

## Design (architect, 2026-12-22)
**Switch.** `ews_feature_approvals_overdue_first` (bool, off), section `approvals_overdue_first`, card `ews-approvals-overdue-first`, Requests tab (39 → 40
sections). `approvals_overdue_on()` = My approvals on && the option; read for `view=approvals` (render_app_view, the style
enqueue) and, in the menu, for someone with a deciding permission but no reports and no level; never in `my_approvals_items()` or a provider (golden action traces). `render_app_view` builds the items memo in the permission check, so the
flag is set there first; the memo is rebuilt when it was made without faces. `$approvals_face` is true only around the card loops of a full build.

**Card face.** One nested key `face` = kind, big, line, signals `[code,text,tone]`, quote; from variables each provider already has, no extra query.
Leave: days / range; balance after, others away, office minimum. Cancellation: days back / from; balance, payroll closed, round. Overtime and early
leave: duration / day. Correction: change / day. Swap: day / who works what. Schedule change: days / range, people, pills. Advance: amount / months.
Letter: title / language, addressee; "Shows the salary". Face reset: no action, "Decide it on its page". The template adds moved_from, for, with, admins,
legacy. `admins_hint` and the files stay visible; the full office note, the schedule days and the job go to Details. No `face`: `kind` and `what`.

**Your last decisions.** Pure `src/Approvals/LastDecisions.php` (merge, dedupe, page, outcome); port `DecisionQuery` + `Data/WordPressDecisionQuery.php`.
- A, engine steps (APPROVED, REJECTED): `acted_by = me`, and `acted_by IN (my substitutes' users) AND for_employee_id = me AND acted_by = approver`,
  both on the index `acted_by(acted_by_wp_user_id,acted_at)`. Automatic and skipped levels have no `acted_by`.
- B, decisions with no engine step: leave, overtime, early leave `reviewed_by=me`; cancellations `cancelled_by=me` or `ews_leave_changes.decided_by=me`;
  corrections `decided_by=me` or `manager_by=me`; swap answers `responded_by=me` and the target; face reset `handled_by`. Kept only when there is no
  engine request or it was CANCELLED (an automatic approval stores the requester as reviewer), except HR's step of a correction. Dropped: leaves an
  administrator only recorded, days HR recorded, corrections the system closed.
- First view: 30 keys a source, no date limit, cut to 5. Show older: from `WaitingFirst::cutoff()`, 500 keys a source, pages of 20. One row per request
  and round, the newest decision. Only the rows shown are read in full, in batches per type.
- Where it is now: "Now with X"; "Later rejected"; "Withdrawn by the employee". `approval_paths()` has the newest round only: another id, no path.
- Shown: dates or amount, the decider's own note, the path, who decided when a substitute did. Never: balance, files, letter download, salary,
  another level's note.
- Not recoverable: cancellations rejected with no levels and Leave return off; earlier face resets; an accepted swap withdrawn later; the old
  vacation requests table.
- No index is added on the reviewer columns: a schema change would reach sites with the switch off.

**Page.** New `templates/app/approvals-overdue.php`, `app-approvals-overdue.css` (+ rtl), `approvals-overdue.js`; `approvals.php` and `approvals.js`
untouched. Reject opens a panel in the card: the note field is disabled until opened (one active `name="note"`), required by `note_required` and
always for corrections (`cx_decide` refuses an empty reason); types that keep no note ask "Reject this request?". The panel replaces the "Are you
sure?" dialog. Without JavaScript Reject posts directly and the server refuses an empty required note.

**Tests.** Unit `LastDecisionsTest`, `e2e_approvals_overdue.py`, `approvals_overdue_browser.js`, golden pages with it on, and the old approval suites
with it off.

**Risks.** The memo built before the flag; automatic decisions shown as personal; two note fields; table scans in B on large sites.

## Review (2026-12-22, read-only)
Found sound: off, the cards and assets are as before; whose decisions are listed; what stays private; amounts; the SQL; the guard against a second press.
Fixed: a swap accepted where swaps have no level (`Accepted`) was not listed; a reason written under Reject and then kept back could be sent as the
note of Approve; an approved round of a cancellation was called "Rejected later" because of a later round; a correction the system closed was
listed as the person's rejection when the closing note was in another language (now every language shipped, and the level's own mark); a request
the employee withdrew while the next level had it said "Cancelled later"; "in the last 7 days" counted some decisions twice and stopped at 30;
a face reset decided at a level was read twice; the menu's question for people without levels is kept (an hour for yes, five minutes for no);
a reload in Firefox with the question open. Tests now cover each of these and every other way a decision is stored.
Kept: with the switch off, someone with a deciding permission but no reports, no level and nothing waiting costs one read of the setting a page.
