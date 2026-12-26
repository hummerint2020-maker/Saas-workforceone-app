# Office days report (idea, not approved for building)

Mockup: `docs/mockups/office-days/index.html` (https://claude.ai/artifact/LzBx5M4PtBqVAs43v3MTN5). No design yet; nothing is built.

## The owner's words so far (2026-12-25)
- People come to the office two days a week. A missed day, or a day late past the grace, is owed as an extra office day. Today it is simply forgotten.
- A report run on request, behind a permission the owner gives to whom they choose: any period, press Run. Nothing runs by itself, no
  forgiving of a day and no notice.
- A result is gone when the page is closed, unless someone presses Save result: kept under a name with who saved it, when and the rule, as it was that
  day; it can be opened again and deleted.
- The day need not be made up in the very next week: four weeks. No days in advance.
- The first late day of a month is let go.
- A day in the office is a day planned as office with a Sign In: the app already stops a Sign In from elsewhere on such a day.

## Assumed in the mockup, to be confirmed
- The rule's numbers (days a week, weeks to make up, the first late day) are chosen before each run; 2, 4 and on by default.
- The late day still counts as one of the days asked for. Any day above them pays the oldest day owed.
- Leave lowers the number asked for, and a week on leave adds a week to the time left.
- Whole weeks only: a period from the middle of a week counts from its start, a week still running is left out. Each run starts from zero, so what
  was owed before the period is not in it.
- Two permissions on the Roles page, shown only while the feature is on: their own team, the whole company; and a box to give either to one person,
  as for the announcements. At first the administrators only. Off by default.
- A saved result is seen by those who have the permission, within its level: a team's manager sees the ones about their team only. Who may delete
  one that someone else saved is open.

## To look at in the design
- `Schedule planner` already keeps each person's number of office days a week.
