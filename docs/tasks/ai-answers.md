# AI on reports: answers that say what stands out (3.31.201)

## Owner's request (2026-12-23)
"عايزك كمان تشتغل على تحسين رد الـ AI اللي في الريبورتات عشان ضعيف جدا": the AI's answer on the reports is very weak.

## Why it was weak (read from the code)
1. **It had nothing to say.** The AI may not calculate (binding, docs/tasks/ai-reports.md) and was sent only the table's own numbers, so
   the best it could do was read the table out. Nobody worked out who leads, how concentrated it is, which department is low, or
   whether the number is better or worse than before.
2. **The instruction asked for little:** "a short paragraph", with no word about what matters to a manager.
3. **One wrong number threw the whole explanation away**, and then only the table and a notice were shown.
4. **The answer could be cut before it was written:** the limit was 1,024 tokens, and for models that think first Google counts the
   thinking in it (ai.google.dev, "Gemini thinking"). An answer cut that way was "not explained this time".
5. **Temperature 0 on Gemini 3 and later,** which Google asks not to set (ai.google.dev, "Gemini 3 developer guide").
6. **A follow-up was explained without the question before it,** and the AI saw field names (`late_minutes`) instead of words.
7. **Right picks refused for their form** ("Try naming a measure and a period"): `attendance_rate` for the daily trend (there it is
   `rate`), a number written as text, this month written as 1 to 31.
8. **The model** (not changed here, see below): once the key's model is out of quota or not available to it, the plugin keeps the
   newest "flash-lite", the smallest of Google's models, for every later question.

## What changed
- `src/Ai/ReportFacts.php` (pure): `build()` writes what stands out in a result as sentences in the answer's language, the answer
  first. Names come only from the rows that are sent (20); shares and counts only when the result has every row. Never a reason.
- `air_context()`: for attendance totals, from the days already computed: the lowest and highest department and the lowest day; and,
  for a week or a month with no comparison asked for, the rates of the same days before (`ReportFacts::before()`), one more report
  read. Groups of 3 people or more only (the owner's smallest group). One day or a free range is not compared.
- Call 2 answers `{answer, points[]}` (at most 3 points). `answer` is checked as before; each point alone: a number that was not sent,
  or beside a person whose row does not have it, leaves out that point only. The owner's decision of 2026-11-29 to keep the number
  check as it is still holds for the main sentence.
- The AI's words not usable: the plugin's own sentences are shown, labelled as the plugin's.
- `Gemini::body()`: 4,096 tokens (as Groq already had), no temperature for Gemini 3 and later. The weekly summary uses it too, and
  gets `facts` for its week.
- The box: the answer in bold, the points as a short list, each in its own direction (Arabic answer on an English page).

## What is sent (call 2), new
The earlier rates, the lowest/highest department's rate, the lowest day's rate, the number of people in scope, how many share the
first figure, the sentences built from all this, the measures' names, and the question before (the provider had it in call 1). Nothing
new about a person.

## Review (read-only, 2026-12-23): 15 findings, all fixed
The main ones: a department or a period with nothing recorded read as "0%" (now left out); the smallest group counted people on leave
(now those with a day to attend); "nobody" said without the department, person or kind of request it was about; "who is the most late?"
answered without the name; shares worked out from the matching rows only; ties shown as a first three; the question before a follow-up
loosened the number check (its numbers are not allowed). The plugin's own sentences are not sent back as "earlier answers".

## Left to the owner
1. **The model.** A stronger one for the explanation (for example `gemini-3.8-flash` in place of a flash-lite) reads better and costs
   more, with fewer free requests a day.
2. **"Compared with their colleagues" for one employee,** and naming who is behind a total ("Attendance is 91%: most of it is Ali and
   Sara"): both would send more about people than today, so they are not done.

## Not tried
No key was available: the instructions were not run against Gemini or Groq. `tests/ai_eval/answers.php` runs 13 questions over a
made-up company; the owner can run it from the Actions tab ("AI evaluation", answers = yes) with the evaluation key in the
repository's secrets.

## 3.31.202: a date's numbers count only as a date
Found 2026-12-24 by a test; the owner, the same day: "وجهّز الإصدار". The check allowed the parts of the dates sent, so a wrong figure equal to the
report's day, month or year passed: on a report for 17 December, "late 17 times" was shown. In the main sentence this was as old as the
check (the owner, 2026-11-29: "سيبها حاليا"); since 3.31.201 also in a point beside a name. The table was always right.

- `WrittenDates` (pure): the dates sent (ISO, and those written by `Wording` in labels and facts), and a text without them. Read as
  dates: ISO; day(s) then month, with or without the year, Arabic or English, ranges too; the month first in English only where the
  number cannot be a count ("on December 17", "December 17th", "December 17, 2026", never "in December 17 people"); 17/12; "يوم ١٧",
  "the 17th", "in 2026", "شهر ١٢" when no counted word follows ("كل يوم ١٧ موظف" is a count).
- `ReportAnswer::figures()` and `figuresOk()`: the numbers sent without the dates' parts. Used by `read()` (the main sentence and the
  weekly summary), each point and `namedNumbersOk()` (dates of the period, the person's row and facts only).
- `allowed()` stays for call 1's clarifying question and suggestion: a question about a date states no figure.
- A date taken out leaves a mark, not a space, and the days of a range must go up: "يوم ١٧ ديسمبر ١٧ اتأخروا" and "17 – 17 December" keep
  their count (review).
- A date the patterns do not know has its numbers checked as figures: the words are then withheld and the plugin's own are shown. It
  fails on the safe side.
- Not changed: 0 to 10 are always allowed in the main sentence and in a point that names nobody ("two of them"), so a wrong small
  number there is not caught.
- Known limit: a count written straight after a date word, with no counted word after it ("يوم ١٧ اتأخروا" for 17 people), reads as the
  date. A sentence cannot be told apart there.

**Review (read-only, 2026-12-24):** 6 findings. Fixed: the count after a removed date (1), month-first English dates (2), other date
forms (3), a count read as the start of a range (4), more counted words (5). Not changed: a number in a name beside a month word (6),
which is taken out of the data and of the text alike.
