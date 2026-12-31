=== Workforce One ===
Tags: attendance, schedule, employees, hr, payroll
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.32.9
License: Proprietary (commercial, see LICENSE.txt)

Workforce management for schedules, attendance, leave, requests, reports and payroll, with an employee app.

== Description ==

Workforce One runs a company's daily people operations inside WordPress.

* Weekly schedules and shift planning, with office, work-from-home and leave days.
* Sign in and out from the employee app, with work locations, QR kiosks and face sign in.
* Leave, overtime, corrections, swaps and HR letters, each with its own approval steps.
* Attendance, time and payroll reports, with CSV and Excel exports.
* An installable employee app (PWA) with push notifications and an offline mode.
* Arabic and English.

Workforce One is commercial software. See LICENSE.txt for the terms.

== Installation ==

1. Upload the `workforce-one` folder to `/wp-content/plugins/`, or upload the zip from Plugins > Add New > Upload Plugin.
2. Activate Workforce One from the Plugins screen.
3. Open Workforce One in wp-admin and turn on the features you need.

== Frequently Asked Questions ==

= Does it need anything besides WordPress? =

PHP 7.4 or newer. Push notifications need HTTPS and the PHP cURL and OpenSSL extensions. Excel exports need the PHP Zip extension; without it, the employee and organization exports download as CSV.

= Where are the changes listed? =

In CHANGELOG.md, in the plugin folder.

== Changelog ==

= 3.32.9 =
* The main version's 3.31.228 to 3.31.232: a payroll month closes on complete figures only, updates leave the leave types alone, an archived employee's account opens nothing, advances and payroll are saved whole or not at all, and nobody changes their own attendance or records their own leave (the Company Admin may; the Audit Log says so).

= 3.32.8 =
* The main version's 3.31.226 and 3.31.227: leave limits and closed days (off by default), and a leave is saved whole or not at all when the database connection is lost.

= 3.32.7 =
* Add all your new employees at once from an Excel or CSV file: a template to fill, then a preview of who will be added and which rows need a correction, before anything is saved. Within the plan's employee limit; invitation emails go only when you ask for them. Off by default (Features).

= 3.32.6 =
* The main version's 3.31.225: signing in before the shift starts, as many minutes as each shift says. Off until it is set.

= 3.32.5 =
* A company in limited mode can still plan the work schedule, so its employees can keep signing in. Past days, leave and every other change wait until the subscription is paid.

= 3.32.4 =
* The main version's 3.31.224: the employee journey's leaving (a last day, who knows of it, the steps of each, the archiving) and simpler pages. Off by default.

= 3.32.3 =
* The main version's 3.31.221 to 3.31.223: saved results in the office days report, the employee journey (off by default), and Reject asks first on My approvals.

= 3.32.2 =
* Company sites we host: what the Company Admin changes on Roles & Permissions now takes effect. Before, the page said "saved" and nothing changed. If a site refuses a change, the page says which one.

= 3.32.1 =
* The main version's 3.31.219 and 3.31.220: the full month badge and the office days report, both off by default.

= 3.32.0 =
* The main version's updates since 19 December (3.31.197 to 3.31.218) in the SaaS version, with the subscription work kept. Company announcements, the compact attendance page, "waiting first" and "overdue first" lists, files that open safely on an iPhone, better answers in AI on reports, and the achievements' yearly season, progress and drawn badges are all here. The entries marked "(SaaS)" below are this version's own; the others are the main version's.
* In limited mode an announcement can still be read, confirmed and its list downloaded; writing a new one waits until the subscription is active.

= 3.31.202 (SaaS) =
* AI on reports and the AI weekly summary: the day, the month or the year of the report is accepted in the AI's words only where it is written as a date. A wrong number that happened to equal it ("late 17 times" on a report for the 17th) was shown; it is now withheld like any other wrong number.

= 3.31.201 (SaaS) =
* AI on reports: better answers. The direct answer first, then up to three short points: who or what stands out, the lowest department and day, and how it compares with before. When the AI's words cannot be used, the plugin writes the explanation itself from the same numbers.

= 3.31.200 (SaaS) =
* Employees: a new switch (off by default) makes the account when you add an employee: an email invitation to set their own password, a password you give, an existing user, or none yet; the list shows each account and can send the invitation again.

= 3.31.199 (SaaS) =
* Breaks: a new switch (off by default) sends the long-break alert to the company admin too; on a site we host it then no longer reaches the support account.

= 3.31.198 (SaaS) =
* Subscription (SaaS), phase 5: the site can apply the mode the subscription is in (limited mode keeps sign in/out, breaks and exports and pauses changes; suspended keeps the data downloads), the plan's employee and daily-worker limits and its features. Off unless WFO_HQ_URL and WFO_HQ_ENFORCE are set in wp-config.php.

= 3.31.197 (SaaS) =
* Subscription (SaaS): the site can check in with Workforce One HQ every 12 hours and show its plan on a new Subscription page (Settings). Off unless WFO_HQ_URL is set in wp-config.php; nothing is enforced yet.

= 3.31.232 =
* Nobody changes their own attendance any more: a manager, a supervisor or HR can no longer add, edit or reset their own day in the Sign In / Out Report, give themselves an automatic attendance rule, correct their own attendance directly, or record an approved leave for themselves. Somebody else has to do it. A WordPress administrator still can, and the Audit Log marks it as their own.
* Auto Attendance is limited to the person's department, as the Sign In / Out Report is: its rules, its employees and the bulk Sign Out. Somebody with this permission and no department no longer sees or signs out anyone there; add them to a department, or let a WordPress administrator do it.

= 3.31.231 =
* Salary advances and payroll are saved whole or not at all, also when the database connection is lost on the way. Until now an advance could be recorded as paid without all of its instalments, or a month be closed without the instalments its payslips had taken.
* Reopening a closed month takes back the difference that its attendance corrections carried to a later month, so it is not paid or deducted twice. When that later month is closed too, the month is not reopened, and the page says which one to reopen first.
* A bonus, a salary, a moved instalment or the payroll rules that could not be saved are no longer said to be saved.

= 3.31.230 =
* Archiving an employee, or making them inactive, now closes Workforce One to their WordPress user: their role no longer opens wp-admin pages, and the app says that their access has ended. This includes people archived before the update, and the HR or Finance user of the approval workflows. Made active again, their role works again. A WordPress administrator keeps their access.

= 3.31.229 =
* Updating the plugin no longer changes the leave types. Until now an update could add a second "Annual Leave" (21 days) on a site that had renamed its own, and turn off "Deduct balance" of "General Leave". What earlier updates changed is not put back: check Leaves, Leave Types once, and the balances of General Leave if it should deduct.

= 3.31.228 =
* Payroll: a month is not closed, and an open month is not exported, when some of its records could not be read; until now it could close with wrong payslips and no warning. A bonus added while the month is being closed is no longer lost.

= 3.31.227 =
* A leave request, its reserved days, its approval and its files are saved together or not at all, also when the database connection is lost on the way; the same for every decision, withdrawal, cancellation and return. Until now days could stay reserved without a request, or an approval without a leave.

= 3.31.226 =
* Leave limits: the most people who may be away on one day, for a department or the whole company, as a number or a share of them (Features, Requests & approvals; off by default). A full day stops the request, or only warns the approver. The employee sees that the day is full and the nearest free days, never who is away; the approver sees the names.
* Closed days: days on which planned leave cannot be asked for, with the reason. Sick leave is never stopped.

= 3.31.225 =
* Signing in before the shift starts. Each shift, and the company working hours, has a new number: how many minutes before the start Sign In opens. 0, the default, is as before. The time before the start is not counted; the real Sign In time is kept.
* Approved overtime before the shift can open Sign In at its start (Features, Overtime Requests; off by default).

= 3.31.224 =
* Employee journey: the leaving. HR writes a last day; HR, the manager, IT, payroll and the person each see their own steps. Until HR says that the person was told, only HR and the manager know. HR presses the archiving on the last day.
* Employee journey: simpler pages. The one thing to do now is on top; the rest is folded.

= 3.31.223 =
* My approvals: rejecting a leave, a correction, a letter or an advance asks first, as overtime and early leave did.
* Employee journey: what HR typed for someone new stays when something has to be corrected, a manager typed by their whole name is found, and a newcomer's name, job title, department and manager can be changed before they are in Employees.

= 3.31.222 =
* New, off by default (Features → People): the employee journey. The first days of someone new: one list, written once, that says what, who and when; HR, IT, payroll, their manager and the new colleague each see their own steps and are reminded on the day.

= 3.31.221 =
* The office days report: save a result under a name, open it again as it was that day, export it, delete it.

= 3.31.220 =
* New, off by default: the office days report. In the app's Reports, for any period and only when you press Run: who owes office days, since when, and why. With two permissions, for their own team or the whole company.

= 3.31.219 =
* New, off by default (Achievements): the full month badge, for a month with no late day, no absence and at least 10 worked days. The full months of a year share one card in My Profile.

= 3.31.218 =
* New, three switches, off by default (Achievements): progress to the next badge in My Profile; Beat your best, the person's own longest streak of the year before as a number to beat; and drawn badges in place of the emoji.

= 3.31.217 =
* New, off by default: Year in review. From 1 to 31 January My Profile opens with a card about the year that ended, and a button on the Dashboard points to it once.

= 3.31.216 =
* Achievements: a yearly season (off by default), and from 1 January 2027 leaves and holidays no longer end a streak while a late Sign In does.

= 3.31.215 =
* Fewer database reads on My requests and when an announcement is sent. A question in AI on reports ends within a minute even when Google does not answer. System health: a file's preparation and its sending are counted apart, and what waits for the AI has its own limit (another way of counting, not a faster download).

= 3.31.214 =
* On a phone, the page behind an open window no longer moves, and the window with its close button and its field stays above the keyboard. In every window of the app.

= 3.31.213 =
* AI on reports: the questions open in their own sheet, so the report is no longer pushed down. The answer shows the figure or the name first, with simple bars; everything else is under "All the figures". Buttons after an answer ("And last month?") are free and at once.

= 3.31.212 =
* AI on reports: ask who is the most or the least committed (days on time out of the days they had to come), and who worked the most hours; more ready questions about attendance.

= 3.31.211 =
* AI on reports understands questions much better: it answers the measure, the day and the department you asked about, or asks, and no longer answers another question. "Who was late the most" names the person. Under each answer you see how the question was read.
* Comparing a week or a month now uses the matching days of the week or month before.

= 3.31.210 =
* On an iPhone or iPad, every exported file (Excel, CSV, PDF) opens in the share sheet over the page, so the app no longer has to be closed to come back.

= 3.31.209 =
* Announcements: choosing a department and someone in it says that the whole department gets it, with a button for only the people named. The writer's profile picture is shown.

= 3.31.208 =
* Announcements: a new permission lets an administrator, or whoever you give it to, change the times of any announcement, pause it and show it again, or cancel it. The writer is told what someone else did with theirs.

= 3.31.207 =
* Every button and link in the employee app answers when it is pressed, and one that takes a while shows it is working.

= 3.31.206 =
* Announcements: a tall photo is shown whole, the bell clears when an announcement is read, numbers read the right way in Arabic, and a draft can be deleted.

= 3.31.205 =
* Announcements in the employee app (Features → Announcements), off by default: HR writes to anyone and a manager to the people under them, with a photo or a PDF, now or at a chosen time. An important one asks everyone to confirm they read it. The writer sees who has. Who may write is on Roles & Permissions, by role or for one person.

= 3.31.204 =
* My approvals, overdue first: a tall photo stays inside its square.

= 3.31.203 =
* My approvals: a new look, overdue first, with what each decision needs on its card and your last decisions under them (Features, off by default).

= 3.31.202 =
* My requests: a new look (Features → My requests: waiting first), off by default. The requests waiting for a decision are on top, each with whom it is, since when and which step; then an HR letter that is ready; then the last two months, with "Show older". "New request" is a button that stays on the screen.

= 3.31.201 =
* Attendance: the Team and Branch filters, "Set…" and "Branch…" show an arrow on an iPhone too.

= 3.31.200 =
* Attendance on a phone, with the row of days hidden: the office minimum counters of the whole week fit in one short row, with no sideways scroll.

= 3.31.199 =
* Attendance: the row of days ("Set…" and "Branch…" above each day) can be hidden (Features → Attendance page: hide the row of days). Off by default, so it shows as today. The search and the filters stay.

= 3.31.198 =
* Attendance: a compact layout (Features → Attendance page: compact layout), off by default. The same page and features in less space, so the employees start much higher, on a computer and on a phone.

= 3.31.197 =
* Attendance: "Set…" above a day changes only the people on the screen. People hidden by the team filter or the search keep their day.
* Attendance: the save bar stays at the bottom of the screen once there is a change to save, and on a computer the days' names stay at the top while you scroll.

= 3.31.196 =
* Occasions: a Christmas card (Features → Occasions), for Dec 25 or Jan 7 (Coptic Christmas). You switch it on and off like the others. Its moment: snow drifts down, the tree builds itself and lights up, a shooting star lands on top, gifts pop up, then "Merry Christmas".

= 3.31.195 =
* Attendance Insights in the app has a new look (off by default; Features → App): a ring for the day, when people arrived, the week as a heat map, and every number opens the people behind it. Today refreshes with a button and when you come back to the app. The wp-admin page does not change.

= 3.31.194 =
* Dark mode for the employee app (off by default; Features → App → Dark mode). It follows the phone, each employee can choose Light, Dark or Same as phone in My Profile, and the dark colours are set in Appearance. Nothing changes while it is off.

= 3.31.193 =
* Offline mode on the installed app: Sign In / Sign Out pressed online within 15 seconds of opening the page did nothing (not sent, not kept, no message). It is sent at once now. A line under the buttons now says what a press is doing (sending, checking the connection, sending saved presses first, slow connection), and presses kept on the phone are sent first.

= 3.31.192 =
* Sign In: the buttons now show they are working; a press with no answer (weak network, stuck location or storage on the phone) no longer leaves them dead until the phone restarts. After 25 seconds the buttons work again with a clear message; the location screen gives up after 20 seconds with Try again.

= 3.31.191 =
* AI reports: clearer answers in Egyptian Arabic, durations in words, a question back when a name or a period is unclear, a suggestion when a question is out of scope, a Ramadan note, a sharper weekly summary, and an evaluation set. Part of the existing AI switches; nothing changes when they are off.

= 3.31.190 =
* Plugin Check, batch 4: the remaining errors. Nothing changes in what the plugin shows, counts or saves.

= 3.31.189 =
* Plugin Check, batch 3: escaping when printing, table names through %i, nonce checks in helpers. Requires WordPress 6.2.

= 3.31.188 =
* Plugin Check, batch 1: sanitized input, signed notes on the Time page.

= 3.31.187 =
* Plugin Check, batch 2.
