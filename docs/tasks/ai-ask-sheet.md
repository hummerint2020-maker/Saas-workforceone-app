# The AI question box as a chat sheet (owner, 2026-12-24)

Owner: "I want to fix the UI/UX" of the AI box in Reports. Three designs were shown beside today's (`docs/mockups/ai-ask/index.html`,
https://claude.ai/artifact/6stzmcDQhz9dxSv76cTYeU). **Chosen: B, the chat.**

- In the Reports page: one slim bar ("اسأل عن التقارير…") and one row of ready questions that scrolls sideways; the report follows at once.
- It opens a sheet: on a phone from the bottom, nearly full height; on a computer a panel at the side. Header with Clear and Close, the
  conversation, and the question field fixed at the bottom.
- The conversation opens at the latest answer.
- An answer: the figure or the name large, one or two sentences, simple bars, how it was read, "All the figures" closed, then follow-up buttons.
- While waiting: a skeleton in the answer's place.
- Ready questions all in Egyptian Arabic in the Arabic interface.

Found on today's screen (screenshots of the trial site): 11 ready questions stacked before the field on a phone; the comparison table is cut;
one measure asked, 8 shown; the conversation opens at its oldest question; the report starts after all of it.

Owner, 2026-12-24: use a UI skill as well. No skill by the name given ("ui sdk") exists; Anthropic's `frontend-design` was read and applied to B:
one memorable thing per answer (the figure or the name) and the rest quiet; how the question was read is a sentence, not labels joined by
dots; no card inside a card; motion only when the sheet opens; buttons say what they do ("Clear the conversation"); an empty sheet starts with
questions to press.

**Owner's answers (2026-12-24), all as recommended:** follow-up buttons are instant and free (no AI sentence); a ready question is asked at once;
the new look replaces the old one, without its own switch (AI on reports is itself off by default); "what is sent" is a small link that
opens the full sentence.

---

# Technical design: 3.31.213, the AI box as a chat sheet

Read-only design: nothing was edited or run. Existing owner decisions are kept: Arabic-Indic digits in Arabic labels and answers, durations in words, name choices are free (ai-prompts.md §10).

## 1. Files and markup

| File | Change |
|---|---|
| `src/Ai/AnswerCard.php` (new, pure) | `make(array $entry): array` (§2). `headline()` is moved **verbatim** out of `air_labels()`, so the card and the AI use one rule. |
| `src/Ai/AskButtons.php` (new, pure) | `ready($ctx)`, `follow($plan,$result,$ctx)`, `apply($key,$plan,$result,$ctx)` |
| `templates/app/report-ask.php` | Bar, row, sheet frame |
| `templates/app/report-ask-answer.php` (new) | One chat entry: card, text, reading line, details, buttons |
| `templates/app/report-ask-table.php` (new) | Today's `$labels/$fmt/$list/$table`, moved |
| `trait-ai-reports.php` | `air_run`, `air_rows`, `air_answer`, `air_explain_data`, `air_ask_handler`, new `air_follow()`, `air_done`, `air_box`, `air_section` |
| `app-ai.css` + `-rtl`, `report-ask.js`, `ar.po` + generated files | `.wfo-ai-sum*` and the shared classes stay (the Dashboard card uses them) |

Reuse the existing sheet, as Pulse does: `<dialog class="wfo-sheet">`, `sheet.js`, and the frame in `app-requests.css`. `air_section()` also enqueues `workforce-one-requests` (a dependency of `workforce-one-ai` here only) and `workforce-one-sheet`.

```html
<section class="wfo-ai-ask" data-ai-ask>
  <a class="wfo-ai-bar" href="#wfo-ai-sheet" data-ai-open>icon + "Ask about the reports…"</a>
  <form class="wfo-ai-quick" data-ai-quick method="post">action, nonce,
    <button name="text" value="…" class="wfo-ai-chip" data-ai-example>…</button> … <a href="#wfo-ai-sheet" data-ai-more>More</a></form>
  <dialog class="wfo-sheet wfo-ai-sheet" id="wfo-ai-sheet" aria-labelledby="wfo-ai-title">
    <header data-ai-part="head">h2, reset form, close (data-wfo-sheet-close)</header>
    <div class="wfo-ai-chat" data-ai-chat data-ai-part="log" tabindex="-1">entries, then <details data-ai-ready></div>
    <footer class="wfo-ai-ft"><div data-ai-part="msg"></div><form data-ai-form>…</form><div data-ai-part="count"></div></footer>
    <p class="screen-reader-text" data-ai-status role="status"></p>
    <template data-ai-wait>skeleton</template>
  </dialog>
</section>
```

**Without JavaScript**
- `.wfo-ai-ask:not(.is-js) .wfo-ai-sheet:target:not([open])` is shown inline (`position:static`). This also covers a script that failed to load.
- Ready questions are real submit buttons.
- `air_done()` appends `#wfo-ai-sheet` to the redirect, so `?ai_msg` lands on the open box.
- `.is-js` matters because `:target` does not update after `replaceState`.

**With JavaScript**
- The sheet opens on load when the hash is `#wfo-ai-sheet` or there is a message.
- The ajax contract is unchanged: the whole box comes back. The script swaps **only the `data-ai-part` contents** and never the dialog or the input, so the sheet stays open and the iPhone keyboard is not disturbed.
- It then updates the input's `disabled` and the nonces. One delegated listener replaces rebinding. Append the pressed button's `name/value` to `FormData` by hand.

**On send**
- Append the question bubble (`textContent`) and the skeleton, and scroll to them.
- On a refusal or failure, remove the bubble, put the text back in the field, and show the message above the field (`role=alert`).

**After an answer**
- Scroll so the last question is at the top (not `scrollHeight`).
- The hidden status region reads the figure, title and text once. The log itself is not `aria-live`, because swapping it would read everything.
- Focus stays in the field on a computer. On touch the field is blurred before sending. If the pressed button is gone, focus the last answer (`tabindex=-1`).

## 2. The answer card

```
make() → { fig:{metric,value}|{word:'nobody'}, title:{names[],more}|{label}|{count,cond}, sub:[tokens],
           viz:{type:bars|columns|lines|none, metric, max, rows:[{name,value}], soft}, notes:[], defs:[] }
```

It returns keys and numbers only; the partial turns them into words. An unknown kind or a missing field means no card, only text and table.

Two values are added to **new** results, from rows already computed, and are unset in `air_explain_data()` beside `_person`:
- `_people`: how many are in scope, for "of 12".
- `_after`: for a people ranking, up to 4 `{name,value}` past the limit, never zeros for "the most". Without it "the most" stores one row and there is nothing to draw.

What the AI is sent stays identical.

| Kind | Large figure · title · sub | Bars (max 5) |
|---|---|---|
| Totals | `totals[metric]` · measure · period | Present/late/absent, or request statuses above 0; none for leave, minutes, sign-outs |
| Comparison | The same · ▲/▼ stored `diff` against the earlier period | Two: now, before |
| People with a condition | `rows_total` · "employees" + condition · of `_people` | First 5 by the asked measure |
| People, no condition | `rows_total` · "employees" | First 5 |
| Ranking | First value · name(s), 3 then "+N" · "N with the same figure"; commitment: on time/late/absent | First, then the rest and `_after`; `soft` when lowest first |
| Ranking, "nobody" | The word "محدش" · measure | None |
| Groups | As ranking, group name | Up to 5 |
| Trend | Last stored day with a value · its date | Columns, one a day, first and last date labelled, null = gap |
| Requests totals / people | As totals / people | As above |
| Overdue | `totals[metric]` · overdue or waiting · waiting with no deadline | Lines, first 5: name, kind, with whom, hours |
| Day, counts | `totals[metric]` · category · date, of `totals.people` | Categories above 0, max = `people` |
| Day, names | `rows_total` · category · date | Lines: first 8 names, "+N" |
| Schedule, people | As people | Max = `working_days` |
| Versus | `totals[metric]` · measure | List: lines (name, date); else the three totals |
| Changes | `rows_total` · changes · people, by requests, by edits | Lines: name, day, from → to |
| One person | `totals[metric]` (**not** "1 employee") · name · condition | None. For a day: their category is the figure |
| Empty | "محدش", or "nothing" for lists | None |

- **Scale:** rates are out of 100, others out of the largest value shown. Bars are `aria-hidden`; the value is text beside them.
- **Colour:** change colour only where the direction is clear (late, absent, minutes, missing sign-out: down is good; the three rates: up is good). Otherwise neutral.
- **A rate with no attendance days** keeps its 0% (the AI is told 0) with the sub "No attendance days in this period".
- **Order in an answer:** figure, text, bars, reading line, notes, details, buttons.
- **Withheld, failed or late:** same card, today's label in place of the text.
- **Clarify / suggest / choose:** no card, as today.
- **Notes always visible:** Ramadan, `until_today`, `near_place`, `no_condition`, `own_department`.
- **Closed "All the figures" (`<details>`):** today's full table, definition notes, and the Open link. The asked measure comes first after name and department. In the sheet, list tables always use the one-card-a-row layout and the comparison table wraps, so nothing is cut.
- **Bug found:** requests grouped by kind print the raw key (`early_leave`). Map it through `$kinds` in both the card and the table.

## 3. Follow-up buttons

Three at most, on the last answer only. Labels are the plugin's.

| Key | When | Change |
|---|---|---|
| `prev` / `now` | This or last week/month (today → yesterday) | Period from `ctx['ranges'/'weeks']` |
| `compare` | Totals without a comparison | `comparePeriod()` |
| `who` | Totals of late, absent, missing sign-out; a day's counts | People with `gt 0`; day + category |
| `flip` | Ranking by commitment or attendance rate | Sort reversed |
| `minutes` | People by `late` | `late_minutes` |
| `by_dept` | Administrator, totals or people | `group_by=department` |
| `in_top` | Groups by department | People in the first department |
| `all_waiting` | Overdue | `metric=waiting` |
| `next_week` | Schedule people, this week | Next week |

| | Ordinary question through the AI | **Changed plan, no AI (recommended)** |
|---|---|---|
| Daily count | 1 | 0: no provider call |
| Time | Two provider calls | One report query |
| Correct reading | Can be misread | Exact |
| Scope | As a question | `air_scope()` run again, `air_run()` filters |
| Tampering | Free text | A key from the fixed set only |
| Words | AI sentence | Figure, title, bars, reading line |

This matches ai-understanding.md §4 E. The page posts `follow=<key>` and `ref=<hash of the entry>` to `ews_ai_ask`. `air_follow()`, under the person's lock:
1. Takes the last entry and checks `ref`.
2. Recomputes `AskButtons::follow()` and refuses any key not in it (`ai_choice`, 409).
3. Applies the change. The department must be in the scope now; the person comes from `result._person`.
4. Runs `air_run`, appends an entry with status `plain` (no "withheld" warning), and audits `follow | key | params`.

The stored plan gains `period, compare, limit, display_limit, all_expected_on_time`. Entries without `period` show no buttons. `air_pick_data()` lists its fields by name, so nothing new is sent.

"In Sales only" from the mockup is not included: the plugin cannot know which department is meant. `by_dept` then `in_top` covers it.

## 4. Ready questions

One list in this order. The row shows the first 5 allowed, then "More". All are in `<details data-ai-ready>` at the end of the log, open when the chat is empty. English msgids stay (tests pin them).

| # | Arabic | Shown when |
|---|---|---|
| 1 | مين أكتر واحد مش ملتزم الشهر ده؟ | always |
| 2 | مين اتأخر أكتر من ٣ مرات الشهر ده؟ | always |
| 3 | نسبة الحضور الشهر ده مقارنة بالشهر اللي فات | always |
| 4 | إيه الطلبات المتأخرة، وواقفة عند مين؟ | requests |
| 5 | مين في المكتب يوم الأحد؟ | schedule, Sunday a working day |
| 6 | مين أكتر واحد ملتزم الشهر ده؟ | always |
| 7 | أنهي قسم غيابه أكتر الشهر ده؟ (new) | administrator |
| 8 | مين أكتر واحد غاب الشهر اللي فات؟ | always |
| 9 | مين اشتغل ساعات أكتر الأسبوع اللي فات؟ | always |
| 10 | مين عنده طلبات إجازة لسه متوافقش عليها؟ | always |
| 11 | مين عنده أكتر من ٣ طلبات أوفر تايم الشهر ده؟ | requests **and overtime on** (today it shows with overtime off, then is refused) |
| 12 | مين عنده أقل من ٣ أيام في المكتب الأسبوع الجاي؟ | schedule |
| 13 | إيه اللي اتغير في الأسبوع ده بعد ما بقى نهائي؟ | week lock |

## 5. Phone and computer

- **Phone frame:** bottom sheet, `height:calc(100dvh - max(44px, env(safe-area-inset-top) + 12px))` with a `vh` fallback. The dialog is a flex column with `overflow:hidden`; only the log scrolls.
- **Keyboard:** `dvh` does not shrink for it. While open, listen to `visualViewport` resize/scroll (one update a frame, ignored when `scale≠1`) and set `--wfo-ai-h` = `vv.height − 12px` and `--wfo-ai-b` = `innerHeight − vv.height − vv.offsetTop`.
- **Safe area:** footer padding `max(14px, env(safe-area-inset-bottom))`, 10px with the keyboard open. The tab bar needs nothing: a modal dialog is in the top layer.
- **Back:** the app has no pattern for this yet. Opening does `pushState` with `#wfo-ai-sheet`; `popstate` closes. Closing by X, Esc or outside calls `history.back()` only if we pushed, else strips the hash. Android may close the dialog itself; its `close` event takes the same path, once.
- **Page behind:** locked by `app-shell.css:195`. Copy the Pulse `!important` rule for phones.
- **Field:** 16px, `enterkeyhint="send"`, `autocomplete="off"`, 44px targets.
- **Computer (from 701px):** `width:min(460px,100vw)`, full height, at the inline end, like Pulse. Modal with a dimmed page, as in the mockup; the page behind is not usable while it is open.
- **Look:** existing tokens only. The skeleton rules are copied into `app-ai.css`, since `app-skeleton.css` loads only with its own switch. No animation with reduced motion. The box is hidden in print.

## 6. Digits and dates

- Labels follow the interface language, the AI's text follows the answer's language.
- Everything in the answer, including its table, uses Arabic-Indic digits when **both** are Arabic, otherwise Western.
- One helper `$num($key,$value,$indic)` replaces `$fmt`, with `Wording::duration/period/day` for durations and dates.
- Figures come from the same stored values and the shared `headline()`, so they cannot differ from the numbers the AI was given.
- `dir="auto"` on questions, names and text; `lang` on the text.

## 7. Off and on

`air_section()` still returns `''` before anything is read or enqueued, so Golden is identical with AI off. A separate switch is question 3.

## 8. Performance

- No new query on page load. `by_dept` is offered from the role alone; department ids are resolved on the press.
- Budgets: `app-ai.css` ≤ 14 KB (now 7.7), `report-ask.js` ≤ 11 KB (now 4.9).
- `app-requests.css` (30 KB) and `sheet.js` (2.6 KB) are shared and cached, and load only when the box shows.
- The transient gains a few hundred bytes an answer.

## 9. Tests

**Unit**
- `AiAnswerCardTest`: every row of §2, ties over 3 and over 20, zeros, nulls, old entries without `_after/_people/period`, unknown kind. `headline()` output equals fixtures captured before the move.
- `AiAskButtonsTest`: the set per plan, every `apply()` stays inside `validate()`'s limits (dates, days, administrator), ready order per switch and role.

**E2E pins.** Reading the four suites, none has to break if these stay:
- `class="wfo-ai-text"` before the table.
- `<td>name</td><td>department</td>`.
- `wfo-ai-foot"><span>` and the reading line.
- `Commitment</th>`, `N of N`, `data-label=`, `wfo-ai-rm-note`, `data-ai-choice` once a button.
- "Written by Groq" in the reply, "questions left today", "Sent to Groq".
- `class="wfo-ai-me"` once per question. The skeleton template must not contain it, or the counts at `e2e_ai_reports.py:166` and `:273` fail.

**E2E to add**
- Follow-ups: no provider request, count unchanged, wrong key, stale `ref`, a manager held to their department, after Clear.
- `_after/_people` absent from what is sent; redirect with the hash.

**New `tests/ai_ask_browser.js`** (fake provider, added to CI)
- Phone and desktop, RTL, dark, reduced motion.
- Opens at the last answer; back closes and keeps the page; Esc returns focus.
- Reduced `visualViewport` keeps the field visible; no sideways scroll.
- Input node unchanged after an answer; status text announced once.
- No-JavaScript ask and result; script blocked; no console errors.

A real iPhone (Safari and installed app) needs a manual check of keyboard and back swipe.

**Checks:** Golden, phpstan, phpcs, modules, translations, dark-mode suite.

## 10. Risks, ranked

1. **iPhone keyboard and back swipe** cannot be proved in Chromium. Trial on a phone before delivery.
2. **History handling:** a double back could leave Reports. One `pushed` flag, tested for each way to close.
3. **Follow-up scope:** a stored plan rerun after a role change. Entries are dropped on a scope change, and scope is recomputed on the press.
4. **`headline()` move** changes what the AI gets. Fixture test before and after.
5. **`app-requests.css` on Reports** could restyle something. Compare screenshots with the box on.
6. **A long answer hides the buttons.** The log scrolls and the last question is on top.

## Open questions for the owner

1. **Follow-up buttons:** (a) free and instant, with the plugin's figure and bars but no AI sentence; (b) with an AI sentence, slower, and counted as a question. *Recommend (a).*
2. **Pressing a ready question or a suggestion:** (a) asks at once, as in the mockup, and uses one question; (b) fills the field to edit first, as today. *Recommend (a).*
3. **Switch:** (a) the new look replaces the old wherever AI on reports is on; (b) its own switch, off by default, with both looks kept and tested. *Recommend (a): the feature itself is already off by default. It is an exception to the usual rule, so it needs your yes.*
4. **"What is sent to Google/Groq":** the mockup shows only "Gemini can be wrong" under the field. (a) Add a small "What is sent?" there that opens the full sentence; (b) keep the full sentence always visible. *Recommend (a).*

### Critical Files for Implementation
- /home/user/WFplugin/workforce-one/includes/trait-ai-reports.php
- /home/user/WFplugin/workforce-one/templates/app/report-ask.php
- /home/user/WFplugin/workforce-one/assets/js/report-ask.js
- /home/user/WFplugin/workforce-one/assets/css/app-ai.css
- /home/user/WFplugin/workforce-one/src/Ai/AnswerCard.php (new)

---

# What was built (3.31.213)

As designed, with these differences:

- `headline()` stays inside `air_labels()`. The card reads the values already stored with the answer, so what the AI is sent does not change.
- Digits follow the page's language alone, not the question's.
- A ranking where nobody had a day on time says "Never on time", not "0 days".
- The no-JavaScript path uses `:target` (`#wfo-ai-sheet`), as designed; the redirect after a question lands there.

Not proved here: the keyboard and the Back swipe on a real iPhone.

## Review (read-only, 3.31.213)

Eleven findings, all fixed, each with a test unless said:

1. The Dashboard's weekly card shares `app-ai.css`: its button had become purple on purple. The link rules are now inside the sheet only.
2. "And last month?" after "on time every working day" lost the condition. It is stored, kept for the other period, and said in the reading line.
3. "How long were they late in all?" answered about other people after "never late" or "more than 3 times". It is offered only when "they" are everyone who was late.
4. Compared with a period with no attendance days, the card showed "up 88%". It now says there were no attendance days before.
5. A list of nobody at home could be named "Office". It names its own category.
6. "Nobody · Late · Late": the measure is said once.
7. "Who, in X?" was offered when no department had any.
8. A button's waiting state showed a lone icon (CSS; no test).
9. The reading line for schedule changes did not say "Changes" (no test).
10. "This is its own figure" stayed on a list of names; a guessed department lost its warning.
11. The keyboard's focus was lost after Clear or a refused button.

Found on the way: `tests/e2e_ai_reports.py` was never run by CI, and one of its checks looked for a sentence the Features page no longer has. The check is corrected and the suite is in CI.

# 3.31.214: windows on an iPhone (owner's screenshot, 2026-12-24)

"If I scroll, the page behind moves", then: "it happens in other places too, we want a solution from the root."

- **Cause.** `html:has(dialog[open]){overflow:hidden}` (2026-11-30) holds the page only until the keyboard is up: an iPhone then slides what is
  seen down the page, by touch or by itself. And 3.31.213 took "the page ends where what is seen ends" for "no keyboard", so the sheet kept its
  full height and its head went off the top.
- **Fix, one place for every window** (`assets/js/workforce-one.js`): sheets, the More menu, My Profile's windows, confirmations, photos, files.
  While one is open on a touch screen the page is fixed in place and put back after; a finger moves only what can scroll that way; the part that
  is seen goes to `app-shell.css` as `--wfo-kb-t/-h/-b` and the window stays in it. A new window needs nothing if it is a `<dialog>`; any other
  kind is added to `OVER` there.
- Not in scope: windows of wp-admin.
- Review: six findings. Fixed: the height with Safari's bar hidden; the Attendance day picker closed by that bar coming back; a long text box
  hid its own field; a first wobble of the finger stopped the swipe; the dimmed part around a sheet. Known, not fixed: a link pressed inside a
  window, then Back, shows the page from its top.
- `tests/windows_browser.js` acts the iPhone out in Chromium; the phone itself is the owner's trial.
