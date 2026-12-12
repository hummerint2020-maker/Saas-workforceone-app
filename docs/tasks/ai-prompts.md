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

## Design (architect, 2026-12-12; read-only, condensed)

### 0. Facts
- Call 1 never sees employee names (only department/team refs, today, periods, catalogue, last 5 Q&A, the question:
  `air_pick_data`). "Which Ahmed?" is found by the plugin (`air_run`, `$hits` already limited to the viewer's scope), so the name
  question is written by the plugin from in-scope matches, never by the model: no permission leak by construction.
- Language is detected locally (`ReportQueries::language()`: any Arabic letter → ar), used only in `air_explain_data`; Franco → en.
- `ReportAnswer::allowed()` takes numbers from strings anywhere in the data sent, so plugin-written labels need no change there.
- Groq only lowercases top-level schema types: new fields must be flat strings/enums.
- `AiReports2Test` pins the instruction and schema when the sub-switches are off; part of the existing feature ⇒ updated on purpose.
- Ramadan: `ramadan_state()` (alloptions, no query), `working_hours`, `working_days` are in the schedule module's api.
- The weekly summary already sends department names (company scope); "no names" has meant no person names.

### 1. Items
- **(1)(3) Call 2:** add "Start with one sentence that answers the question directly with its main number (given in "headline" when
  present). If nothing matches or the main number is 0, say so plainly in one sentence (for example "Nobody was late this week.") and
  add nothing else." Data: `headline` from a new `air_headline($res)` (people/list/groups: rows_total; totals: the metric's value and
  its text; trend: none).
- **(2) Labels:** new pure `src/Ai/Wording.php` (no WordPress, no .mo): `period()` ("1–12 December 2026" / "1–12 ديسمبر 2026",
  across months/years, single day with weekday), `day()`, `dateTime()`, `duration()` ("2 h 15 min"; >24 h stays in hours; 0 →
  "0 min"). Call 2 data gains `period_label`, `compare_period_label`, `<key>_text` beside every minutes value (totals, previous,
  change.diff, rows), `date_label`/`since_label`/`at_label` on rows, overdue `hours_text`. Instruction: copy them exactly; never
  write a date or duration; never convert minutes. The plugin's own table is unchanged.
- **(4) Ramadan:** pure `ReportAnswer::ramadanDays($years,$working,$s,$e)`; trait `air_ramadan()` (no query; one person: that
  person's days via `working_hours(..)['ramadan']`); families attendance/trend/vs only. Data `"ramadan":{"days":N,"working_days":M}`
  only when N>0 (trend rows `"ramadan":true`). Sentence appended only with the block. Proposed plugin-written note under the table
  (mockup).
- **(5) Language:** call 1 schema `language` enum ar|en (required); instruction covers Franco-Arabic, English words inside Arabic,
  digits alone not Franco. Invalid/missing ⇒ local detection. Stored as `plan['lang']`, passed to `air_explain_data` and Wording.
- **(6) Examples:** structured `ReportQueries::EXAMPLES` rendered into call 1 (Egyptian + one Franco; admin-only, requests and
  schedule ones only when on); a unit test validates every example pick. No real names.
- **(7) Suggestion:** schema `suggestion` (≤150 chars) with reason out_of_scope / not_a_report_question / future; UI "Try:" chip
  (`data-ai-example`, fills the box); kept in `earlier` so "yes" resolves.
- **(8) Clarify:** (a) model `clarify` for an unclear period/meaning, reason "unclear", never two in a row, never a name;
  (b) name choice by the plugin: 2–5 in-scope matches ⇒ buttons "name · department"; pending plan + candidate ids kept server-side
  in the user's transient; the button posts `ews_ai_ask` with `choice=<index>` (no new hook); the id is taken by index from the
  server copy, re-checked against a fresh scope; call 2 only. >5 ⇒ "write the full name". Names never sent to the provider.
  Mockups: ask-clarify-period, ask-clarify-name, ask-suggestion, ask-ramadan, ask-phone (ar + en).
- **(9) Weekly summary:** order: `biggest_change` first, then absence, then lateness; `notable` false ⇒ one sentence; `week_label`
  and `_text` copied. Pure `WeeklySummary::headline($stats)`.

### 2. Validation
Pure `ReportQueries::followUp()`: a valid query wins; none+unclear+clarify ⇒ clarify; other none+suggestion ⇒ suggest; a clarify
after a clarify is dropped. Texts: `Gemini::cleanText(…,150)`, one line; rejected with "@", "www.", a number not in `allowed()`,
a language mismatch, equal to the question; clarify also rejected if it holds the full name of an active employee outside the
viewer's scope. Printed with esc_html/esc_attr; the chip fills the input via textContent; a clicked suggestion is a new question.
Audit: outcome clarify / clarify_person / suggested with the question, never the text.

### 3. Off by default / compatibility
Behind the existing AI switches (recommended part of the feature, like Groq decision 1: owner Q1). AI off ⇒ nothing read; Golden
expected stays empty, `hooks_added: []`. No options, no migration; old chat entries read as before. Flat schema fields for Groq.
Cost: call 1 +500–650 tokens (+20–35%), call 2 +200–400; request counts unchanged.

### 4. Evaluation set (10)
`tests/ai_eval/` (outside the zip): `questions.json` (~50: 15 Egyptian, 10 MSA, 10 Franco, 10 English, 5 typos; ~5 clarify, ~5
suggest; follow-ups), `run.php` (CLI, pure classes, no WordPress/DB/site; synthetic context, today 2026-12-10, fictional names),
`baseline.json`, `results/` (gitignored). Needs a pure `ReportQueries::pickData()` so the eval sends what production sends.
`--dry` (no network) in normal CI; real runs via `.github/workflows/ai-eval.yml` (`workflow_dispatch` only) with repository secrets
`AI_EVAL_GEMINI_KEY` / `AI_EVAL_GROQ_KEY` set by the owner in GitHub settings (never in chat or the repo; env only; never printed).
Measures route/language accuracy per style, clarify/suggest behaviour, failures, latency, tokens; report in the step summary.
Proposed pass: routes ≥45/50, language ≥48/50, false clarifies ≤2, ≤2 items worse than baseline. ~50 requests, ~150k input tokens
per run.

### 5. Risks
Prompt injection via names/answers (cleanText, @/www/number checks, escaping, fills input only); query+clarify (query wins);
over-asking (eval + no two in a row); Franco false positives ("2nd", "Q3"); Arabic-Indic digits (normalised); Ramadan partial
periods, switch-off, moved dates, exceptions; durations >24 h; label digits widen `allowed()` (accepted SMALL weakness); name choice
after archive/scope change/clear/expiry/tampered index ⇒ refused.

### 6. Tests
Unit `AiPromptsTest` (+ AiReportsTest/AiReports2Test pins): Wording, schema/Groq body, validate/fallback, followUp rows and
rejections, EXAMPLES validate, Ramadan sentence only with the block, ramadanDays cases, WeeklySummary::headline, pickData shape.
E2E with the fake gateway (e2e_ai_prompts.py): bodies carry the new fields; Ramadan block; Latin question ⇒ ar; clarify/suggest
escaping and one-clarify rule; the name choice shows only in-scope people, never sends names, refuses a tampered index or a choice
after Clear; audit has no texts; Groq variant; weekly summary fields. Regression suites, phpstan, phpcs, modules, layers,
translations, eval `--dry`; Golden: AI off ⇒ identical.

### 7. Open questions for the owner
1. Part of the existing AI switches (recommended) or a new sub-switch, off by default?
2. Answers in Egyptian or standard Arabic? The weekly summary too?
3. Western or Arabic-Indic digits in Arabic labels and answers?
4. Arabic durations: words with plural rules ("ساعتين و15 دقيقة") or short ("2 س 15 د")?
5. Name clarify: list matching names (your scope only, ≤5, with department) or only "write the full name"? Limit 5?
6. Does a name choice count toward the daily limit?
7. No period in the question: answer for this month (proposed) or ask?
8. Suggestion chip: fill the box (proposed) or send at once?
9. Weekly summary: "notable" threshold (proposed ±2 points of attendance rate, or absent/late change ≥ max(2, 20%))? Mention
   Ramadan days? Keep department names in the company summary?
10. A plugin-written Ramadan note under the table (proposed) or only the AI sentence?
11. Eval: provider and model, a separate eval key, budget per run, pass threshold, include requests/schedule questions?
12. Show formatted durations in the plugin's table too? (Outside the decisions; proposed no.)

### Release split (recommended)
- **A:** the eval set and harness first (baseline on today's instructions), then (1)(3)(6)(9), (2), (4), (5); UI: the Ramadan note
  mockup only.
- **B:** (7) suggestion and (8) clarify (new chat entry types, the choice flow, the name list; mockups for those screens).

## 10. The owner's answers (cards, 2026-12-12) — binding
- **One release** (not split).
- **Part of the existing AI switches** (no new switch): any site with AI on gets it; AI off changes nothing.
- **Egyptian Arabic** in Arabic answers ("محدش اتأخر الأسبوع ده"); the weekly summary too.
- **Arabic-Indic digits** (١٢) in Arabic labels and answers (English answers keep Western digits).
- **Durations in words** in Arabic: "ساعتين و١٥ دقيقة", "٣ ساعات", "نص ساعة"; English "2 h 15 min".
- **Name clarify: buttons** with the matching names (in the manager's scope only, at most 5, each with the department); more than 5
  ⇒ "write the full name".
- **No period in the question ⇒ this month** (or the period of the earlier question), and the answer says so.
- **A suggestion fills the question box**; it is sent only when the manager sends it.
- **A name choice does not count** toward the daily limit (one AI call only).
- **A Ramadan note under the table** too (shown even when the AI words are withheld).
- **Weekly summary "notable":** attendance rate changed by 2 points or more, or absence/lateness changed by at least max(2, 20%).
  It mentions Ramadan days in the week; department names stay.
- **Eval on both providers** (Gemini and Groq, chosen per run); a **separate eval key** the owner puts in the repository's GitHub
  Actions secrets himself; pass threshold as proposed (routes ≥ 45/50, language ≥ 48/50, false clarifies ≤ 2, ≤ 2 items worse than
  the baseline).
- **The results table shows durations written too** ("ساعتين و١٥ دقيقة" / "2 h 15 min") instead of raw minutes (beyond the
  architect's proposal: the CSV and other reports keep minutes).
