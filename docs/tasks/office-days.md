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

## Design (the architect's, 2026-12-26, base 3.31.219, shortened)

**The rule: `src/Reports/OfficeDays.php`, pure.**
- Weeks start on the first configured working day (`WeekLock::weekStart()`). The start snaps back to its week; a week counts once its last working
  day has passed and is inside the period.
- A day, the first that fits: an office type (attendance rule and a location asked for) with a Sign In = came, also on a holiday, but never late
  there; a holiday or a leave = away; a trip or training = away (Q1); an office day without a Sign In, Absent, home, other types = not came; a day off
  = ignored. A missing Sign Out still counts.
- Asked for: `floor(need × (days − away) / days + 0.5)`, the planner's own formula, taken out as `WeekPlanner::share()`.
- Late and its minutes come from `DayMetrics`: shift history, Ramadan, the grace and corrections apply.
- In each week: late days become debts (but the first of a calendar month), then missing days, dated the week's last working day, then the extra days
  pay the oldest debt. What is left over is dropped.
- Deadline: the last working day of the Nth week after. A later week with nothing asked adds a week. Overdue once that week was counted unpaid.
- Active people with attendance on. Joined: earlier days are away. A week with no plan: Q2.

**Reading.** `report_days_each()` in batches of 5,000 employee-days; holidays first. At most 53 weeks a run and about 150,000 employee-days (to be
measured). A failed read is an error, never a partial result.

**Saved results.** Two tables made when the feature is turned on: the result (name, period, rule, who, when, scope) and one row a person. Worked out
again on the server when saved. Whole company sees all; own team sees team-level copies, only the people under them now.

**Access.** `ews_office_days_team`, `ews_office_days_all`, administrators by default, hidden while off; the one-person box is taken out of the
announcements (`src/Settings/PersonGrants.php`) and used by both. The Reports page opens for either permission; someone with only this one sees this
tab alone, and no other report or export. Own team = everyone under them in the organization chart.

**Screens.** A tab on Reports with its own form; Run is a GET, nothing is worked out without it; works without JavaScript; 50 people a page. Excel:
a sheet of people and a sheet of days.

**Off:** no tab, permission, box, table or query; only the switch on the Features page is new.

**Risks.** A Sign In from elsewhere is refused only where the location's enforcement is on, which is not the default: the screen says so when an
active location has it off. Working days have no history. The grants code moves: its own commit.

**Split:** 3.31.220 the rule, the screen, Excel and the permissions; 3.31.221 saving.

### The owner's answers (2026-12-26)
1. Trips, training and holidays lower the days asked for, as leave does.
2. A week nobody planned is left out and shown as "no plan".
3. An extra day in the same week pays the late day of that week.
4. A person with their own number of office days is measured by it, shown beside the name; 0 = nothing asked.
5. The first late day of a month is the first of the calendar month, also when it is before the chosen period.
6. A saved result is deleted by whoever saved it or by someone with the whole-company permission; audited.
7. Two releases: 3.31.220 the report, Excel and the permissions; 3.31.221 saving.

Saved results are kept until someone deletes them, at most 50 a person (the architect's proposal, to confirm with 3.31.221).
