# Leave limit and closed days (idea, not approved for building)

Mockup: `docs/mockups/leave-limit/index.html` (pictures of the real screens with the new parts placed on them). No design yet; nothing is built.

The owner asked (2026-12-29) what similar products have that this one does not, then chose this one to be drawn.

- **The most people away on one day**, by department or for the whole company, as a number or a share of them, all year or between two dates.
- Over the limit, per rule: the request is stopped, or the approver is only warned.
- **Closed days**: days on which planned leave cannot be asked, with the reason shown.
- The employee sees which day is full or closed before sending, with the nearest free days, and not who is away.
- The approver sees who is away on those days, by name, and the count with this request in it.
- Off by default. Unplanned leave (sick, emergency) is never stopped. Leaves already approved stay.

What exists already: the office minimum warns the approver when a leave takes a day below the people needed in the office
(`templates/app/om-leave-note.php`). It counts people in the office; this counts people on leave, and can stop the request.

## Open questions for the owner

1. Who is counted: the department, or the people under the same manager?
2. Does a leave still waiting for approval take a place?
3. Does the employee see who is away, or only that the day is full?
4. May a manager or HR go over a limit that stops the request?
