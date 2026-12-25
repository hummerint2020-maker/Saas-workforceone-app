=== Workforce One ===
Tags: attendance, schedule, employees, hr, payroll
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.31.202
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

= 3.31.202 =
* AI on reports and the AI weekly summary: the day, the month or the year of the report is accepted in the AI's words only where it is written as a date. A wrong number that happened to equal it ("late 17 times" on a report for the 17th) was shown; it is now withheld like any other wrong number.

= 3.31.201 =
* AI on reports: better answers. The direct answer first, then up to three short points: who or what stands out, the lowest department and day, and how it compares with before. When the AI's words cannot be used, the plugin writes the explanation itself from the same numbers.

= 3.31.200 =
* Employees: a new switch (off by default) makes the account when you add an employee: an email invitation to set their own password, a password you give, an existing user, or none yet; the list shows each account and can send the invitation again.

= 3.31.199 =
* Breaks: a new switch (off by default) sends the long-break alert to the company admin too; on a site we host it then no longer reaches the support account.

= 3.31.198 =
* Subscription (SaaS), phase 5: the site can apply the mode the subscription is in (limited mode keeps sign in/out, breaks and exports and pauses changes; suspended keeps the data downloads), the plan's employee and daily-worker limits and its features. Off unless WFO_HQ_URL and WFO_HQ_ENFORCE are set in wp-config.php.

= 3.31.197 =
* Subscription (SaaS): the site can check in with Workforce One HQ every 12 hours and show its plan on a new Subscription page (Settings). Off unless WFO_HQ_URL is set in wp-config.php; nothing is enforced yet.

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
