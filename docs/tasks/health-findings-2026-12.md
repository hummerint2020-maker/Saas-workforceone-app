# What System health found (owner's screenshot, 2026-12-24) → 3.31.215

Measured on the trial site (one employee with 35 leaves, an announcement to 61 people), before and after.

| Finding | Cause | Before | After |
|---|---|---|---|
| My requests: the same query 32 times (`WordPressLeaveReturnStore::changes()`) | one read per leave, with Leave return on | 56 queries, 20 of them this one | 37 queries, 1 |
| `ews_announce_send`: 25 times (`WordPressAnnouncementQuery::done()`) | one read per person | 192 queries | 142 |
| `ews_ai_ask` over 55 s | Google did not answer: 45 s waited, then the same model again | up to about 100 s | 25 s for one call, then another model; 60 s in all |
| `ews_announce_file` over 5 s (worst 15 s) | the clock ran until the reader's phone had the whole file | 10,030 ms with a slow reader | 19 ms (the server's part) |
| Sign In / Out over 2.8 s | not in the page: 33 queries, about 40 ms. The worst load is also the 1-in-20 figure, so it is a few loads, most likely the server busy or just updated | - | not changed |

## Decisions

- A normal AI answer takes 3 to 8 s for its two calls, so it was always over the 2 s limit of a page. `Routes::WAITS` gives those actions the
  limit of heavy operations (20 s): a Google that hangs is still a finding.
- "The same query N times" counts reads only. A notification needs its own row and id for each person; "one query for all rows" is wrong advice
  there. Many queries in one load (150) is still a finding, whatever they are.
- The photo of an announcement stays `no-store` (3.31.91: private photos are never kept by the browser), so each opening downloads it again.
- Files sent without `Support\Download` (some CSV exports) still count the reader's connection.
- The findings look back 7 days, so the five stay on the screen until the old days are out, or the health data is deleted.

## Review (read-only): six findings

Fixed: a caller with two slow queries showed the smaller time (a regression of this release); the second call of a question went back to the
model that had not answered; `leave_round_has_approval()` still read one leave at a time; the second try of the pick needed more time than it
uses; with no other model, the same one is asked once more. Not fixed: the CSV exports above.
