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

---

# Technical design: 3.31.213' in t and 'Critical Files' in t: best=t
s=best[best.index('# Technical design: 3.31.213'):]
s=s.split('
