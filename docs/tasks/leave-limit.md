# Leave limit and closed days (3.31.226)

Mockup: `docs/mockups/leave-limit/index.html` (pictures of the real screens with the new parts placed on them). The owner approved it on 2026-12-29.

The owner asked (2026-12-29) what similar products have that this one does not, then chose this one to be drawn.

- **The most people away on one day**, by department or for the whole company, as a number or a share of them, all year or between two dates.
- Over the limit, per rule: the request is stopped, or the approver is only warned.
- **Closed days**: days on which planned leave cannot be asked, with the reason shown.
- The employee sees which day is full or closed before sending, with the nearest free days, and not who is away.
- The approver sees who is away on those days, by name, and the count with this request in it.
- Off by default. Unplanned leave (sick, emergency) is never stopped. Leaves already approved stay.

What exists already: the office minimum warns the approver when a leave takes a day below the people needed in the office
(`templates/app/om-leave-note.php`). It counts people in the office; this counts people on leave, and can stop the request.

## The owner's answers (2026-12-29)

1. **Who is counted:** the whole department (or the whole company), whoever their managers are.
2. **A leave still waiting takes a place.** Refused or cancelled, its place is free again.
3. **The employee sees only that the day is full**, never the names. Names are for the approver.
4. **Only HR may go over a limit that stops the request**: HR records the leave from the Leaves page, is warned that the number is exceeded, and it is
   kept in the Audit Log under their name.
