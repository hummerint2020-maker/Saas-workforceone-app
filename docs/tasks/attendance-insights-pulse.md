# Attendance Insights: the "Pulse" look (owner, 2026-12-16)

**Mockup:** `docs/mockups/attendance-insights/direction-a.html`, chosen out of four looks:
- the first new look, `index.html`;
- three directions, `direction-a/b/c.html`.

**Status:** owner's decisions recorded. The architect's design comes next.

## Owner's decisions
1. **Direction A, "Pulse".** It has three parts:
   - a ring for today with the statuses beside it;
   - a "When people arrived" chart;
   - the week as a heat map.
2. **Scope: the employee app page only** (`?ews_view=attendance-insights`). The wp-admin Attendance Insights page stays as it is.
3. **The ring's total is everyone expected to sign in:** Office and WFH, that is, any day whose type needs a sign-in. Leave, trips and days off stay outside it, as today (`expected_focus`).
4. **Arrival chart:**
   - one bar every **30 minutes**, Office and WFH together;
   - on time in green and late in orange, judged by each person's own shift (`sign_in_classification`);
   - a striped bar for who is still expected.
5. **Refresh:** the owner asked what is best for performance and architecture. Recommended, and shown in the mockup:
   - **no timer**;
   - a ↻ Refresh button;
   - today updates by itself when the viewer comes back to the tab or the app after more than 5 minutes away;
   - only today's numbers are fetched (the ring and the chart), not the week.
6. **Statuses are clickable** (owner asked). Everything that shows a number opens the people behind it:
   - each status;
   - each part of the ring;
   - each chart bar (the striped one lists who is still expected);
   - each week cell.

   It opens as a side panel on a computer and a bottom sheet on a phone; each name opens that employee's day; only people the viewer may see, as today.

## From the two UI/UX reviews (kept in every look)
**Dates and colour**
- One date control: the day with ‹ ›, its week under it, and Today.
- One colour per meaning on the whole page.

**Zeros**
- Zeros are faded, or listed in one "none" line.

**Week view**
- On a computer, the week has category colours and a weekly total, hides empty rows, and notes the days off.
- On a phone, the week is a list of days with coloured bars and no sideways scroll, and the date bar stays at the top.

**Drill-down**
- Every number opens the people behind it: a panel on a computer, a sheet from the bottom on a phone.

## Conventions
- New look behind a Features switch, off by default.
- English first; Arabic (right to left) must work.
