# Occasions (seasonal overlay): the owner's request and decisions

## The request (owner, 2026-11-09)
"في فيتشر عايز اعملها تكون بتتقفل و تتفتح و يكون في اختيارات خاص بالمناسبات .. زي مثلا عيد ميلاد او عيد حب الابلكيشن كله يبقى في overlay
الوان و انميشن ليها علاقه بالحدث"

A switchable feature (off by default) with a choice of occasions; while one is on, the whole app gets an overlay of colours and an animation
that belong to the occasion.

## Owner decisions (2026-11-09)
1. **How an occasion starts:** the administrator only. Nothing starts by itself on a date; the administrator turns an occasion on and off.
2. **Birthday:** both — the employee's own birthday and the company's birthday (its founding day).
3. **Occasions available from the start:** Valentine's Day; Ramadan and the two Eids (Eid al-Fitr, Eid al-Adha); New Year; national days.
4. **Where the overlay shows:** the employee app and the kiosk (kiosk and QR screens), not wp-admin.

## Not decided yet (for the design's open questions)
- How the employee's birthday is "turned on" when the administrator starts every occasion by hand (a switch that celebrates each employee on
  their own birthday from then on?), where the birth date comes from (a new employee field: who enters it, optional, hidden year), and what
  colleagues see on someone's birthday.
- One occasion at a time or several; an end date or only on/off; whether the employee can hide the overlay.
- Reduced motion, battery and low-end phones; no overlay over buttons or the Sign In / Sign Out action.

---

# Design (architect, read-only, 2026-11-09)

## 0. What exists today
- Birthdays are already stored: wp-admin → Engagement → Employee Moments (`ews31-moments`), option `ews_employee_moments`
  (`[id => ['birthday'=>Y-m-d,'join_date'=>Y-m-d]]`), rules in `src/Settings/Moments.php` (no future birthday; 29 Feb on 28 Feb);
  switch `ews_employee_moments_enabled` (default 1); colleagues already see "Happy birthday, X!" in the Dashboard's Today's Moments card.
- `prime_options()` loads every key in `Options::ALL` in one query: a new listed option costs no query, even unsaved.
- App frame: `trait-app-layout.php:layout()` → `templates/app/layout.php`; login `login_page()` → `templates/app/login.php`; theme from
  `Appearance::cssVars()` (4 presets, dark headers); QR scan is a view inside the layout.
- Kiosk: `presence_kiosk_route` → `templates/kiosk.php` (standalone, never reloaded); `kiosk.js` fetches the next code every slot.
- Service worker precaches only `workforce-one.css/js` and icons; other assets come from the network: a new CSS file needs no SW change.
- Golden harness compares app pages byte for byte, query counts, action traces and the hook inventory.
- z-index: tab bar 9990 (the Sign In / Out button), modals 9999–100000, content ≤100. Module: shell (no tables).

## 1. Data model (recommended: options only, no schema change)
- `ews_feature_occasions` (bool, default false) and `ews_occasions` (grouped), both in `Options::ALL`.
- `ews_occasions`: `active` (''|valentine|ramadan|eid_fitr|eid_adha|new_year|national|company_birthday), `country`, `until` (optional last
  day), `started` (set when `active` changes; the instance key), `message` (≤120), `birthdays` (0|1), `founded`, `kiosk` (0|1).
- Per-employee hide: user meta `ews_occasion_hidden` = the hidden instance key.
- Uninstall: `ews_%` options and user meta are already removed (a test proves it). Upgrade: none; `ews_schema_target()` unchanged.
- Birth date: `ews_employee_moments[id]['birthday']`, read only when `birthdays=1`; month and day only are used.
- Alternative (Q1-B): `birth_date DATE NULL` on `ews_employees` as HL2 did (schema bump, one-time copy from Moments, Moments reads the
  column, EmployeeDetailsRules / import / export / audit, never in directory, org chart, API or public profile).
- Audit: `occasions_update`, only when `Occasions::summary()` changes.

## 2. Code
- Module shell; `modules.json`: trait `occasions`, api `occasion_now`.
- New: `src/Settings/Occasions.php` (CATALOG of palette / motif / greeting; COUNTRIES colours only; `config`, `fromPost` with
  bad_key / bad_country / bad_date / until_past / founded_future / message_long; `instance`; `resolve`; `cssVars` from catalog colours only;
  `summary`); `includes/trait-occasions.php` (`occasion_settings`, `occasions_enabled`, `occasion_now($where)` memoised and null first
  when off, preview `?wfo_occasion_preview=` for `ews_manage_settings`; `occasion_view`; `occasion_assets`; admin-post `occasion_hide`);
  `templates/app/occasion.php` (aria-hidden layer, ≤14 particles, optional greeting, no script); `assets/css/occasions(-rtl).css`
  (pure CSS, inline SVG data URIs, ≤14 KB raw / 5 KB gzip).
- Changed: `trait-app-layout.php` (layout and login pass `occasion_class` / `occasion_html`, '' when off); `templates/app/layout.php`,
  `login.php`; `trait-frontend.php:enqueue_frontend_assets` (enqueue only when on); `trait-presence.php` (kiosk variables; payload route
  sends `X-WFO-Occasion` only when on); `templates/kiosk.php`; `assets/js/kiosk.js` (reload when the header differs from `data-occasion`);
  `trait-features.php` + `templates/admin/features.php` (the Occasions card, validation, `started`, audit); profile menu "Hide decorations";
  `employee-schedule-manager.php` (trait, `admin_post_ews31_occasion_hide`); Options, translations, CHANGELOG, version, expected.json, CI.
- CSS rules: the layer is behind the content (`pointer-events:none; position:absolute; inset:0; z-index:0` inside `.wfo-shell`), never over
  the tab bar, Sign In / Out, modals or the QR; a header tint over the brand colours; only transform / opacity animated, a finite run
  (~2 × 8 s) then static; nothing flashes more than 3 times a second; `prefers-reduced-motion` → no animation; ≤7 particles under 600px;
  no blur or shadows; symmetric motifs with logical insets for RTL; the offline page gets no overlay.

## 3. Off by default
`occasion_now()` returns null first when off: no CSS, empty template variables (byte-identical HTML), no header, no user meta read, no
query, no menu link. Only the Features card differs (declared in expected.json). Never in wp-admin. On with nothing chosen → null.

## 4. Edge cases
- `resolve()`: off → null; admin → null; `until` < today (site time zone) → ended; a birthday today with `birthdays=1` and not kiosk /
  login → the birthday for that employee only; else the company occasion; a hidden instance → null.
- One company occasion at a time (radio); the end date only ends, never starts. No birth date → company occasion; admin without an
  employee record → company occasion. The site time zone decides the day; kiosks follow within one QR slot.
- Kiosk and login: company occasion only, never names; the QR card stays opaque and uncovered.
- Hide: per user and per instance; a birthday hide lasts that year. Preview: admins only, works while off, saves nothing.
- National days: colours only, never a flag or emblem; default Egypt. Custom message escaped, never in CSS. Mobile API out of scope.

## 5. Tests
Unit `OccasionsTest` (catalog, contrast ≥ `Appearance::MIN_CONTRAST`, config, fromPost errors, resolve cases incl. 29 Feb, kiosk/login,
hidden, re-activation, preview); OptionsTest. E2E `tests/e2e_occasions.py` (off: no class / CSS / header and the same query count;
turning on through the Features form, audit once; each occasion in English and Arabic; kiosk header; wp-admin none; end date; birthdays;
hide; access; escaping). Browser `tests/occasions_browser.js` (phone 390×844 ar/en: `elementFromPoint` on Sign In and the tab bar,
`pointer-events:none`, no sideways scroll; reduced motion; finite animation; kiosk QR corners uncovered and reload on switch-off; same
origin only; no console errors; CSS size). Golden, upgrade, uninstall; re-run features, layout, appearance, presence, PWA, offline,
engagement, smoke, translations, modules, layers, phpstan, phpcs, RTL.

## 6. Mockups (`docs/mockups/occasions/`, ar and en)
1 Features card (off; Ramadan with an end date; National day with countries; birthdays with "N of M saved"; errors) · 2 Dashboard on a
phone per occasion · 3 the employee's birthday and a colleague's view · 4 Time view (Sign In / Out uncovered) · 5 QR scan view ·
6 login · 7 kiosk (landscape) · 8 desktop frame · 9 profile menu "Hide decorations" and the static look · 10 only if Q1-B: the field.

## 7. Risks
Byte-identity when off; covering taps or the QR (highest impact on a kiosk); battery; seizures (no flashing); cultural and religious
sensitivity (no religious text, no flags, no people); birthday privacy (no names on kiosk / login / API, no year); two birthday sources if
Q1-B; cached login pages; natural Arabic greetings; contrast on the four presets.

## 8. Open questions for the owner (★ recommended)
1. Birthdays from: ★A Employee Moments (exists) · B a new employee field · C the employee types it in My Profile.
2. Employee birthdays started by: ★A one standing switch · B none, company birthday only.
3. On a birthday: ★A only the person sees decorations, colleagues the existing Today's Moments card · B small decorations on that card · C nothing.
4. Year of birth: ★A stored, never shown · B day and month only.
5. ★A one occasion at a time · B several together.
6. A birthday during a company occasion: ★A the person sees the birthday, others the occasion · B both mixed.
7. End: A only when switched off · ★B switched off, or an optional last day.
8. Movement: ★A a few seconds per page, then still colours · B always moving · C colours only.
9. Placement: ★A top bar and background only, never over buttons, cards, Sign In / Out or the QR; brand colours kept · B falling over the screen.
10. Kiosks: ★A company occasion only, slow and continuous, no names · B birthdays with names · C none.
11. Hide: ★A "Hide decorations" until the next occasion · B no.
12. National days: A Egypt only · ★B Egypt plus SA, AE, KW, QA, BH, OM, JO, MA (colours only) · C admin picks colours.
13. Greeting: ★A a built-in greeting per occasion, replaceable · B none.
14. Company birthday: ★A founding date, "N years together" · B no number.
15. Login page: ★A shows the company occasion · B unchanged.
16. Native phone apps: ★A later · B this release.
17. A notification when switched on: ★A no · B yes.

## Owner decisions on the open questions (2026-11-09)
1. (A) Birthdays from Employee Moments.
2. (A) One standing switch "Celebrate each employee on their birthday".
3. Only the birthday person sees the decorations, **plus** an option for the administrator to pick certain people whose birthday everyone
   sees decorated (e.g. the manager). [Owner's own answer: "صاحب عيد الميلاد بس يشوف الزينه وفي اختيار اخلي الكل يشوف الزينه لاشخاص معينه"]
4. (A) The year is stored, never shown.
5. (A) One company occasion at a time.
6. (A) On their birthday the person sees the birthday; others see the company occasion.
7. (B) Switched off, or an optional last day.
8. (A) A few seconds of movement, then quiet colours.
9. **The administrator chooses** for each occasion: top bar and background only, or falling over the whole screen for a few seconds.
   [Owner: "على حسب ما اختار"] Either way the layer never takes a tap (pointer-events none) and never stays over Sign In / Out or the QR.
10. (A) Kiosks: the company occasion only, slow and continuous, no names.
11. (A) "Hide decorations" until the next occasion.
12. **Egypt only** for national days.
13. (A) A built-in greeting per occasion, replaceable.
14. (A) Company birthday with "N years together".
15. (A) The login page shows the company occasion.
16. (A) Native apps later. 17. (A) No notification.
- **Added by the owner:** Halloween is one of the occasions ("عايزين نعمل الهالوين كمان ضيفها").

## Mockups approved (owner, 2026-11-09)
`docs/mockups/occasions/` after two rounds: the decorations made stronger ("حاسس الزينه قليله") and a new greeting card ("الكارت … تصميمه
وحش"). The owner said "موافق ابدا بعد دمج الخطابات": implementation starts after the HR letters release (HL3) is merged.

## Addition asked by the owner (2026-11-09): the birthday cake moment
"في عيد الميلاد تظهر تورته وشمعه و تطفي ويظهر HAPPY BIRTH DAY". Mockup `occasions/birthday-cake`: on the employee's birthday the app
shows, once, a cake with a lit candle (it flickers), the candle is blown out (smoke, confetti), then "HAPPY BIRTHDAY" letter by letter and
"Happy birthday, Omar!" in the page's language; about 5 seconds, then it fades into the decorated page. It never takes a tap (a tap goes
to the page under it) and stays under the tab bar; with reduced motion it shows the cake and the words still for 3 seconds. Pure CSS/SVG.
Open: once a day (proposed) or on every page; also for the picked people's birthday (everyone sees it) and the company's birthday.

## Addition asked by the owner (2026-11-09): a Halloween moment ("عايز فكره زيها للهالوين")
Mockup `occasions/halloween-moment`: night with a full moon; a carved pumpkin appears, its face lights up and glows like a candle inside;
bats fly out from it across the moon; "HAPPY HALLOWEEN" drops in letter by letter; "Happy Halloween from all of us at Nile" under it;
about 5 seconds, once a day for each employee while Halloween is the occasion on; never a tap; reduced motion = the lit pumpkin and the
words, still, for 3 seconds. Awaiting the owner's approval.

Owner approved the cake and the Halloween moments (2026-11-09: "موافق") and asked for one for Ramadan ("واعمل واحده زيها لرمضان").

## Addition asked by the owner (2026-11-09): the Ramadan moment
Mockup `occasions/ramadan-moment`: a starry night (the stars twinkle), the crescent rises and glows, a golden lantern comes down on its
chain and swings, its glass lights up; "رمضان كريم" is written in gold from right to left with a light sweep; "كل سنة وانتم طيبين · من
أسرة شركة النيل" under it. About 6 seconds, once a day for each employee while Ramadan is the occasion on; never a tap; reduced motion =
the lit lantern and the words, still, for 3 seconds. Awaiting the owner's approval.

Owner approved the Ramadan moment and asked for the rest ("موافق اعمل باقي المناسبات", 2026-11-09). Mockups
`occasions/<key>-moment` (once a day, about 6 seconds, never a tap, reduced motion = the final picture still):
- Valentine's Day: an empty heart fills with colour from the bottom and beats twice, small hearts rise, "HAPPY VALENTINE'S DAY" letter by letter.
- Eid al-Fitr: a garland of crescents and stars comes down and swings, the big crescent glows and its star spins in, confetti, "عيد فطر مبارك" in gold.
- Eid al-Adha: the same in warm brown and gold with small lanterns, "عيد أضحى مبارك".
- New Year: 3, 2, 1, then the year in gold, soft fireworks (no strobe), "HAPPY NEW YEAR".
- National day (Egypt): bands in the flag's colours wave across (no emblem), fireworks in red, white and gold, "كل سنة ومصر بخير".
Not for the company's birthday (owner, on the cake). Awaiting the owner's approval.

Owner approved all the moments ("تمام", 2026-11-09) and asked to write the words himself, per occasion ("اقدر اكتب الكلام اللي انا
عايزه ك كونفيجرشن لكل مناسبة"). Features → Occasions → "The words for each occasion": pick an occasion (the employee's birthday
included), then four texts in Arabic and in English: the greeting card title (60), the line under it (120), the big words of the moment
(40), the line under the moment (120). An empty box uses the built-in words (shown as its placeholder); a live preview of the card.
`{name}` = the employee's first name (birthday), `{years}` = the company's years. This replaces the single "Greeting" field. Stored in
`ews_occasions['texts'][key][field][lang]`, plain text, escaped on output, never in CSS. Awaiting the owner's approval of the screen.

Owner (2026-11-09): "مين اسره النيل ده .. من فريق Work Force One". "Nile Contracting" was only the mockups' sample company. The built-in
signature line is now "من فريق Workforce One" / "From the Workforce One team" everywhere (cards and moments); in the code it uses the
app's name from Appearance (default "Workforce One"), so a site that renamed the app shows its own name. The administrator can still
replace any line in "The words for each occasion".
Owner approved "The words for each occasion" and the whole design ("موافق", 2026-11-09). Implementation starts after HL3 is merged.

## Implementation notes (where the code differs from the design)

- The greeting card shows on the Dashboard only (the other pages keep the top-bar layer and the full-screen layer); the moment shows on the first page of the day.
- Picked people work without the birthdays switch (that switch is about everyone's own birthday). The Features card says so.
- "Hide decorations" is kept per kind: hiding a birthday leaves the company occasion, and the other way round. It never applies to kiosks.
- The kiosk reloads when the code's `X-WFO-Occasion` header differs from the page, at most once every five minutes.

## Review (independent, read-only)

Fixed:
1. Hide decorations never saved (the admin-post request is `is_admin()`). The guard moved to the frame and the login page.
2. The layers covered the top bar's menu and the page's windows (`isolation` on the page and the bar). The app is now the stacking context; the bar's layer sits at 0 under its own children. The browser suite probes with the layers taking taps, and checks that a sign-in window is above them.
3. The stylesheet was enqueued in the footer. It now loads in the head.
4. Hidden applied to the kiosk. The kiosk ignores it; kiosk.js no longer reloads in a loop.
5. The e2e "kiosks off" save sent `None`. It now drops the field.
6. The occasion did not start again when switched back on or given a new last day.
7. One hide for every kind. Now per kind.
8. The browser probes could not see a layer on top (`pointer-events:none`). Fixed as in 2.
9. The e2e left an extra user and the moments behind on failure. Cleanup now runs at exit and restores the moments.
10. An unknown preview key was used. It is ignored.
11. Picked people hung on the birthdays switch, and the desktop menu had no Hide. Both fixed.
12. Reduced motion left the greeting's shine moving. Fixed.

Not fixed:
- The stylesheet is larger than the design's budget (about 23 KB): the owner approved the richer art. It loads only while an occasion shows.
- The Features page lists every active employee for the picked people. The list is one query, only on that page.

## Addition asked by the owner (2026-12-19): Christmas ("عايز اضيف حاجه بمناسبه الكريسميس"), 3.31.196
Owner's answers (cards): **one card for both** Dec 25 and Jan 7 (Coptic Christmas), called "Christmas" (عيد الميلاد المجيد), switched
on and off by the administrator with the optional last day like the other occasions (nothing starts by itself); the moment is **snow
and a tree**. Mockups `occasions/christmas-moment`, `occasions/dash-christmas`, and the card in `occasions/features`; the owner approved
them ("موافق ابدأ ابني").
- Card before the New Year; colours red, green and gold on a deep pine; motifs a snowflake, a tree and a bauble.
- Greeting card: "Merry Christmas" (عيد ميلاد مجيد), from the team. Moment: a night sky, snow falls, the tree's lights come on one by
  one, the star lights up, then "MERRY CHRISTMAS" and "From the … team"; once a day for each employee; never a tap; reduced motion =
  the lit tree and the words, still. The snow stays white in dark mode.
- Review fix: the Christmas, New Year and Valentine moments now carry the gold text colour, so an Arabic moment title written in the
  occasion's texts shows (it was transparent before).
- Improvements asked by the owner after the first build ("هل ممكن يبقى في تحسين في الانميشن"; all four picked): the tree builds
  itself (trunk, three tiers, the garland drawing), deeper softer snow (three layers, side-to-side drift, snow settling), a shooting
  star landing on top with slow rays and twinkling sky stars, gifts under the tree and a snowflake burst. The tree was kept at
  min(52vw, 210px) so the words stay above the phone's install banner.
