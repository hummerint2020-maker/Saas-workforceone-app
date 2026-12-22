# Company announcements (owner, 2026-12-22)

A new feature the owner chose. Mockup: `docs/mockups/announcements/` (drawn in the real app; names and numbers are samples; `mock.js` holds the markup and CSS).

## Decisions (owner)
1. **Who writes:** HR (or whoever has the permission) to anyone; a manager to the people under them only. Employees read.
2. **Read:** an ordinary announcement is read when it is opened. An important one needs "I have read and understood it"; the writer chooses.
3. **Delivery:** a notification for every one; WhatsApp for important ones only, to linked numbers.
4. **Content:** text, with a photo or a PDF.
5. A switch in Features, off by default (the project's convention); off changes nothing.

6. **Governed by permissions** the owner gives from Roles & Permissions, to whoever they choose (second round, same day).

## Permissions (approved with mockup v2: "ابدأ ابني الإعلانات")
- `ews_announce_all` "Announcements: to anyone": everyone, departments, branches or people; sees every announcement and who read it.
- `ews_announce_team` "Announcements: to their own team": only the people under them; sees the reads of their own announcements.
- Ticked by default: EWS Administrator (both), EWS Manager (team, as in decision 1). The owner can untick either.
- "Give announcements to one person" under the table: the same two permissions for a named person, whatever their role is.
- Shown on the page only while the feature is on; ticks are kept while it is off.
- For the architect: `has_ews_admin_access()` is true for any `ews_*` capability. These two must not open wp-admin or the management
  dashboard by themselves.

## Added in the review of the mockup (approved)
- **Show until:** then it leaves the list; the record of who read it stays.
- **New employees too:** whoever joins before that day gets it, and confirms an important one.
- **Who gets it:** departments, branches and people together; one person gets it once.
- **Check, then send:** how many people, how many by WhatsApp, and who has no app account and will not get it.
- **Edit after sending,** with "Ask everyone to confirm again" (the earlier confirmations stay in the record); **Withdraw.**
- No reminder to someone on leave until they are back; the export carries the time of each confirmation.
- Writers get the tabs "For you" and "Sent by you"; everyone else sees neither the tabs nor the button.

## From the first mockup (approved)
The card on the Dashboard until it is confirmed; sending later; a date to confirm by, with a reminder the day before; who has read it,
by department, with "Remind them" and an export; the employee does not see who has read it.
