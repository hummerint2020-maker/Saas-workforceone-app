# What System health found (owner's screenshot, 2026-12-24) → 3.31.215

Two kinds of change, kept apart: less work or a shorter wait, and what is only counted another way.

## Less work, shorter waits

Trial site, the same data and script for both (one employee with 35 leaves, every third with a refused change; an announcement to 61 people; the
PHP server restarted between them): `main` (3.31.214) against this release.

| | Cause | 3.31.214 | 3.31.215 |
|---|---|---|---|
| My requests: the same query 32 times (`WordPressLeaveReturnStore::changes()`) | one read per leave, with Leave return on | 57 queries, 45 to 61 ms | 38 queries, 49 to 56 ms |
| Sending an announcement: 25 times (`WordPressAnnouncementQuery::done()`) | one read per person | 190 queries, 66 ms | 141 queries, 69 ms |

Fewer queries, but **no shorter load on the trial site**: its database is on the same machine and answers in under 0.1 ms. The gain grows with the
distance to the database; on the owner's site it is not measured.

A question to the AI over 55 s: Google did not answer, 45 s were waited, then the same model was asked again. A usual answer takes as long as
before (two calls, 3 to 8 s). What changed is the wait when Google is silent. Budget: 60 s. Really measured, with a made-up provider that keeps
us waiting:

| | Asked | Real duration | What the person gets |
|---|---|---|---|
| the usual model silent, another answers | 25 s silent, another, its words | 31.4 s | the full answer |
| the pick answers, the words never | 3 s, 25 s silent, another 25 s silent | 53.4 s | the table |
| everything silent | 25 s and 25 s | 50.4 s | "Google could not be reached in time" |

## Counted another way (nobody waits less for that)

- **Opening an announcement's file** (over 5 s, worst 15 s): the clock ran until the reader's phone had the whole file. With a slow reader and a 4 MB
  file: 10,030 ms before. Now 19 ms of preparation, and the sending in a row of its own. The download itself is as long as it was, and the PHP
  process may stay busy until it is sent (it depends on the hosting).
- **What waits for an AI** has the limit of heavy operations, 20 s (`Routes::WAITS`). The limit changed, not the wait.
- **"The same query N times"** counts reads only: a notification needs its own row and id for each person.

## Open

- **Sign In / Out over 2.8 s.** Not solved, and the cause is not known. The page took 33 queries and about 40 ms on the trial site; that does not
  explain a slow load on the owner's site. Needed before anything is changed: the split of the slow loads (database, outside services, PHP and
  the server) from System health with "Detailed query data" at 100% for some days, and the hosting's own figures for those times.
- **The schedule planner's question to the AI** has no such budget: when Google is silent it can wait about two and a half minutes (as before this
  release). The weekly summary waits up to 60 s a call, in the background.

# Second review (Codex, passed on by the owner), point by point

1. **The 60 s were not strict: right.** The list of models had its own 15 s, a call at least 5 s, and the clock started after the first
   preparations. Now `src/Ai/ModelLadder.php` holds one deadline, counted from the start of the page request, over every call, pause and the list
   of models; nothing starts with less than 5 s left, no other try with 15 s or less. Groq and the words use the same deadline. When only the
   words fail, the table is shown (as before). `tests/unit/AiModelLadderTest.php` drives it with a clock of its own: another model answers, both
   silent, the list eats the time, 429, 503, 404, a refused key, no other model, a whole question, the weekly summary. The real duration of
   each question the AI was asked is in the Audit Log. This is AI on reports only: the planner has its own order of tries (Open, above). Not in the budget: waiting for a free PHP process before the request starts, and drawing the page after.
2. **A file's time: right.** It is named preparation time on its page, the sending is a row of its own (`send:<route>`, no new column), and times
   from before 3.31.215 are left out of the findings and of the comparison with earlier days; the page says so. The CSV exports of
   Requests, Reports, the Sign In / Out report, Polls and Settings are counted the same way now (`Download::starting()`). Still both together: the
   WhatsApp log, written while it is sent, and the Attendance sample, a few lines.
3. **Limits.** Agreed that a limit is not a cure; see the two lists above. "Many queries" and "slow query" still count writes. The window is 7
   days, tested on both edges. No comparison with earlier days uses the limit. Reads and writes as two indicators: a later release.
4. **Leave changes.** The same row as one by one (tested leave by leave, with several rounds, none, and by page). The list's copy never decides:
   with a newer round added in the same request the older form is refused (tested). It uses the index `leave_round(leave_request_id,id)`: on
   200,000 changes of 60,000 leaves, 0.21 ms for 20 leaves, against 1.50 ms for 20 reads. Leave return off: nothing is read (tested).
5. **Announcements.** Tested: four announcements in one batch, an earlier round, an important one only opened, a withdrawn one, a refused write
   and the next run, someone reading from another connection while the batch runs, and the reminder after it. Someone who reads in that instant
   may still get the notice, once, as before this release.
6. **Sign In / Out: right,** it was worded as if solved. It is open (above), and nothing of attendance is changed here.

## First review (read-only): six findings

Fixed: a caller with two slow queries showed the smaller time (a regression of this release); the second call of a question went back to the
model that had not answered; `leave_round_has_approval()` still read one leave at a time; the second try of the pick needed more time than it
uses; with no other model, the same one is asked once more. The sixth (CSV exports) is in point 2.

## Third review (read-only), of the second round: six findings, all fixed

The budget was claimed for the planner too; the duration was missing from the Audit Log when nothing was answered; leaving out a file's old times
also hid its old fatal errors; the page called old times preparation time; one export counted its Excel and its CSV differently; the pick asked
again had 14 s, now 19, and is one request by rule, not by the time left.

# Fourth review (Codex, final, of 4ea97e6; passed on by the owner)

1. **The failure rate lost its old loads: right.** A file's rows from before 3.31.215 were left out whole but for their PHP fatals, so an HTTP 500
   without one was not counted. Now every load and every failure of the 7 days counts for the failure rate, both over the same loads (`n`,
   `failed`); the times have a count of their own (`timed_n`), of the loads whose time can be compared. "Slow" asks for enough of those, and is
   ranked by them. The stored rows are only read. Tests: 6 failures with HTTP 500 among 50 old slow loads, then 60 healthy ones on 3.31.215: the
   failure rate is found and nothing is said of the time; the same 6 among 1,050: no finding; the old row is as it was.
2. **Golden on main (run 51580045924, 21 pages): the clock, not the code or the data.** The run read its pages from 11:57 to 12:05 UTC. WordPress
   changes every form's security code (nonce) at 00:00 and 12:00 UTC, and that fell inside the second reading of the *old*
   code, so its last 21 pages differed from the first reading. Shown on a test site with the clock moved over 12:00: the harness as it was fails the same way, and the two readings are the same once
   those codes are masked. Now, when 00:00 or 12:00 UTC passed while the pages were read, all the readings are thrown away and every page
   is read again on every side, once, then judged as in any other run. Nothing is masked and no page is excused: with the clock over 12:00, a page
   that is different on every load and a page the new code really changes both still fail. (The first version read only the differing pages again; the
   review below showed that a page that changes by the minute could pass that way.)
3. **Attendance:** nothing changed here; the cause of Sign In / Out stays a separate question (Open, above).

## Review of this round (read-only)

The failure rate: no bug found. Fixed: Golden reads everything again, not only the differing pages (above); a sentence here that was not true; a
unit test for the number and the rank of "slow".

## Notes

- The photo of an announcement stays `no-store` (3.31.91: private photos are never kept by the browser), so each opening downloads it again.
- The findings look back 7 days, so the old ones stay on the screen until those days are out, or the health data is deleted.
