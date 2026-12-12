# AI reports: better instructions (owner, 2026-12-12)

The "Ask AI about reports" layer and the weekly summary (docs/tasks/ai-reports.md, ai-reports-2.md, ai-groq.md) answer from three
fixed instructions in `workforce-one/src/Ai/`:

- **Call 1, route:** `ReportQueries::INSTRUCTION` (+ `INSTRUCTION_MORE` with requests/schedule). It picks one query from a fixed
  catalogue; the plugin runs it.
- **Call 2, explain:** `ReportAnswer::INSTRUCTION` (+ `INSTRUCTION_LISTS`). It writes at most 4 sentences from the numbers given.
- **Weekly summary:** `WeeklySummary::INSTRUCTION`. Totals only, no names (owner, 2026-11-29).

## The owner's decisions (card, 2026-12-12): all four groups

1. **Wording only** (no data-shape change):
   - (1) The first sentence answers the question directly with the main number.
   - (3) A zero result is said plainly in one sentence ("Nobody was late this week").
   - (6) A few short examples of Egyptian-Arabic questions with the right query, in call 1.
   - (9) The weekly summary gets an order: the biggest change from last week first, then absence, then lateness; "no notable
     change" in one sentence when there is none.
2. **Dates, durations, Ramadan:**
   - (2) The plugin sends dates and durations already written for people ("1–12 December", "2 h 15 min", in the answer's
     language), so the AI copies them and never computes.
   - (4) When the period includes Ramadan days (docs/tasks/ramadan-hours.md), the AI is told how many, and the answer says lateness
     is counted from Ramadan hours.
3. **Understanding the question:**
   - (5) Franco-Arabic (Arabic in Latin letters) is answered in Arabic: call 1 decides the language, not only the letters used.
   - (7) A question the reports cannot answer gets a close question they can answer, as a suggestion.
   - (8) An unclear question (a name matching several people, an unclear period) gets one short clarifying question instead of a
     guess.
4. **(10) A set of about 50 real-style questions** (Egyptian, standard Arabic, Franco, English, with typos), each with the expected
   query, to measure any change to the instructions. It uses the real API, so each run has a small cost.

Not changed: the AI still never sees the database, never writes SQL, never gets numbers it must compute; names and questions stay
data, never instructions; the weekly summary stays totals only.

## Design

(The architect's design goes here before implementation.)
