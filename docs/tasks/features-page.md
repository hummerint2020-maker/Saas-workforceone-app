# Feature Configuration: tabs, search and a Save per section (owner, 2026-12-10)

## The problem (owner)
The Feature Configuration page has grown to 36 sections in one form with one Save:
- it is hard to find a feature;
- one Save checks and writes every section: a wrong value in one section stops all the others, saving is slow (some sections
  call outside services when switched on, e.g. WhatsApp), and a small change rewrites settings it did not touch.

## Owner's decisions (cards, 2026-12-10) — binding
- **Layout C:** tabs by topic, with a search across all features above them; a result opens its tab at that feature.
  Mockups: `docs/mockups/features-layout/` (layout-c chosen; A and B kept for reference).
- **A Save per section:** each feature saves and checks only itself. An error in one section saves nothing in that section and
  touches no other.
- **A summary on top:** how many features are on, and what needs attention (e.g. WhatsApp disconnected, offline mode stopped),
  each linking to its section.
- **When:** a separate release (3.31.184) after PR #82 (offline mode) is merged. No feature changes behaviour: only the page and
  the way it saves.

## Tabs (proposal, from the mockups)
Attendance · Requests & approvals · Schedules · The app · People & messages · Reports & AI. Each tab shows "on / total" and a red dot
when one of its features needs attention.

## To design (architect, before implementing)
- Every section's save must be gated by its own `*_present` fields: today some options are written on every Save without a check
  (e.g. tasks, recognition, presence), so a per-section post would turn them off. List each option, its section and its guard.
- Dependencies between sections (offline mode needs the Offline Screen and Corrections; schedule change needs My approvals; week
  lock permissions): a section saved alone must read the others' saved state, not the form.
- Saving a section without a page reload (fetch) or with a reload to the same tab and section (#anchor): choose; keep a no-JS path.
- Audit rows stay as today (one per changed setting).
- Golden: the Features page changes on purpose; the save action traces must write the same options for the same input.

## Audit: what a per-section save would break (Opus, high effort, read-only, 2026-12-10)
Traced on 3.31.183: `features_save_handler` (`includes/trait-features.php:109-370`), every helper it calls, `templates/admin/features.php`,
`templates/admin/features-whatsapp.php`. All items CONFIRMED in code unless marked PLAUSIBLE.

### 1. Unguarded writes: reset by any post without their fields (18)
A post that carries only one section silently resets these. It already happens in tests: `tests/e2e_hub_reports.py:131` posts only
`hub_reports_present`, so each run switches tasks, recognition, face, breaks and the rest off in the test site, unchecked.
| Option(s) | Card | Line | Reset to |
|---|---|---|---|
| ews_pwa_splash_settings | PWA Splash Screen | :164 | enabled 0, default texts, empty logo |
| ews_presence_qr_signin, ews_presence_verification | Presence Layer | :165-166 | off |
| ews_location_retention_days, ews_face_delete_inactive, ews_delete_data_on_uninstall | Privacy (`trait-privacy.php:83-90`, reads raw `$_POST`) | :169 | retention 0 = keep forever (cleanup stops); face_delete_inactive 0 |
| ews_feature_recognition, _allow_kudos, _weekly_limit_mode, _weekly_limit | Recognition & Kudos | :170-173 | off (default on), limited, 5 |
| ews_feature_tasks | Tasks | :174 | off |
| ews_feature_overtime | Overtime Requests | :296 | off |
| ews_feature_face_signin, ews_face_signin_settings | Face Verification | :297-298 | off, default thresholds |
| ews_feature_breaks, ews_breaks_per_day, ews_break_duration_minutes, ews_break_manager_alert_minutes | Break Management | :299-302 | off, 3/30/45 |
| ews_early_leave_max_minutes, _monthly_minutes, _office_only | Early Leave | :303-305 | 120/240, office_only 0 (default 1) |
| ews_confirm_global | Confirmation Dialogs | :307 | 0 (default 1) |
| ews_confirmation_actions | Confirmation Dialogs | :358 | every confirmation off |
Guarded today (a `*_present` field or equivalent): corrections, my approvals (+ leave in My requests, return, holidays, balance),
hub reports, attendance cards, leave type, attendance page cards, app API, advances, HR letters, occasions, schedule planner, AI,
leave files, WhatsApp (+ approvals, hidden numbers), offline mode, health, skeleton, system messages, substitutes, sign-in evidence,
offline screen, org chart, daily workers, branches, office minimum, week lock, schedule change, presence minutes, early-leave self.
18 `*_present` fields sit together at the top of the form (`features.php:75-92`), outside their cards.

### 2. Shared options and nested sections
- `ews_signin_evidence` is written by two cards (Refused Sign In Attempts, and the photo part inside Face Verification) under one
  guard: saving one resets the other's part.
- The Gemini key (card ews-gemini) is saved only under the Schedule planner's guard (`trait-schedule-planner.php:693-727`).
- The My approvals card has 6 switches and 5 guards; the Leave page switch (:181) has none of its own and depends on "Leave in My
  requests" in the same post.
- Schedule change is nested inside Week lock (same disabled fieldset, :441-488). WhatsApp approvals and hidden numbers are nested in
  WhatsApp and read its switch from the same post. Office minimum department tabs merge into one option; its switch is posted from
  every tab.

### 3. Dependencies between sections
- Offline mode reads the Offline Screen and Corrections (`trait-offline-mode.php:66-67`): saved alone it falls back to the saved
  options (correct). **The reverse breaks:** saving Corrections or the Offline Screen off alone would not turn offline mode off nor
  run its switch-off (waiting presses → attempts); it would come back by itself later (against the owner's 3.31.183 rule).
- Schedule change reads My approvals (:140), falls back correctly. Closing waiting change requests (`sc_close_all`, :357) depends on
  writes from My approvals, Week lock and Schedule change in the same request: it must run after each of those saves.
- PLAUSIBLE: if one form still posts every field and only the writes are gated, cross-reads see unsaved toggles of other cards.
  Strip the post to the section's own fields before validating.

### 4. Side effects on save
Leave files: loopback check, table, private folder, roles (during validation). WhatsApp: outside HTTP call, tables (validation);
cron, voiding tokens, approval scan (save). Offline mode: table (validation), switch-off conversion. AI: cron, roles. Planner:
schema. Health: schema, cron, audit. Evidence and daily workers: schema. Substitutes: deletes a due-time option. Week lock: notified
option. `sc_close_all` on My approvals / Week lock / Schedule change off. **The `feature_update` audit row is always written** from
ungated flags (:361-368): a per-section post would log tasks, face, breaks as "disabled".

### 5. Permissions
Page: `ews_manage_settings`. Week lock + schedule change: `ews_week_lock_override` (silently ignored otherwise). `manage_options`:
planner, Gemini, AI, leave files, WhatsApp, offline mode (silently ignored otherwise). Health: super admin on multisite.
Inconsistency: the Offline mode switch is shown to every `ews_manage_settings` user, but only `manage_options` saves it (no error).

### 6. Errors that block the whole page today
Validation fails even while its own feature is off: office minimum (min, statuses, time), week lock (day, time), early leave
(monthly ≥ max), AI (limits, hour), planner (days), leave files (months), offline mode (numbers), occasions (dates). No error says
which section failed (only `om_dept` keeps context).

### 7. Other hazards
Order inside one request (`sc_close_all` and the audit row read options written earlier; offline mode saves before evidence).
Privacy reads raw `$_POST`. Golden has no Features-save action trace: one is needed to pin the legacy full post.

### Recommended approach (auditor)
1. Each Save posts `section=<key>`; a SECTIONS map (key → guard, validator, saver, field whitelist); the post is stripped to that
   section's fields, then only that section is validated and saved.
2. A guard for every unguarded group (splash, presence, privacy, recognition, tasks, overtime, face, breaks, early leave, confirm),
   for the Gemini card and for the Leave page; evidence split into attempts and photo parts, each merged over the saved value.
3. Move the 18 top `*_present` fields into their cards.
4. "After save" hooks: request closing (My approvals, Week lock, Schedule change) and the offline-mode switch-off (Corrections,
   Offline Screen).
5. The `feature_update` audit row only with the posted section's keys (or only for the full post): **owner to decide**.
6. The full post without `section` keeps working as today.

### Tests to add
Table-driven "saving section X changes only X" (snapshot every option above, save each section, only its options and audit rows
differ); one per unguarded group; evidence attempts vs photo; Gemini key alone; Leave page alone; Corrections or Offline Screen
off → offline mode off with its switch-off; My approvals or Week lock off closes change requests; an error in X writes nothing;
a non-admin's offline-mode or WhatsApp post changes nothing; a department tab leaves the company and other departments unchanged;
a Golden trace for the legacy full post. Existing e2e files that post the Features form (36) keep passing.

## Proposed solution (2026-12-10)
- **One section registry** (a single file): for each of the 36 sections its tab, Arabic and English names and keywords (search), its
  fields, its validator and saver, what runs after it is saved, and whether it needs attention (summary). The page and the save
  handler both read it, so a new feature is one entry and cannot be left unguarded.
- **Every Save posts its section key**; the handler strips the post to that section's fields, validates and saves that section only.
  The legacy full post (no key) keeps working as today.
- **Shared and nested:** sign-in evidence split into the attempts part and the photo part (each merged over the saved value); the
  Gemini key moves into the Schedule planner card; the Leave page gets its own guard; schedule change becomes its own section inside
  the Week lock card (same permission).
- **Dependencies:** switching on a feature that needs another shows the reason in its card with a link to that card; switching off a
  feature another one needs runs the dependent's switch-off (offline mode) and the request closing (schedule change) after the save.
- **Errors** show inside the card, with the field marked; a feature that is off never blocks its save because of its own fields.
- **Summary** ("25 of 36 on" + what needs attention, each linking to its card) and **search** (in the browser, Arabic and English,
  with keywords) come from the registry.
- **Unsaved changes:** a warning when leaving the tab or the page.

## Owner's decisions on the solution (cards, 2026-12-10) — binding
- **Dependent feature switched off** (e.g. Corrections off while offline mode is on): **a confirmation first**, naming what else
  goes off and what is pending ("offline mode too: 3 presses waiting"); on yes both go off and both are audited.
- **Audit:** **one row per setting that actually changed**: section, setting, before → after. Nothing changed: no row.
- **Saving a section:** **without a reload**; "Saved ✓" beside its button and the summary updates. Without JavaScript: a normal post
  that comes back to the same tab and card.
- **Rollout: two releases, replacing the old page:**
  - **3.31.184 (safety, nothing visible changes):** the registry, a guard for every section, per-section saving on the server,
    the dependency and request-closing hooks, the per-change audit, one test per section ("saving X changes only X"), a Golden
    trace for the full post, and the e2e that resets settings fixed.
  - **3.31.185 (the page):** tabs + search (layout C), a Save per card, the summary, the confirmation and the unsaved-changes warning.
