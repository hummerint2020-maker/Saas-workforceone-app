# Feature Configuration, release 3.31.184: safety with no visible change (design)

Architect design, read-only. Sources: `docs/tasks/features-page.md` (owner decisions and audit), `includes/trait-features.php` (3.31.183) and the other files named below. Release 3.31.185 (tabs, search, a Save per card, summary, confirmation UI) is out of scope. This document only prepares what 185 needs.

## 0. Principles
- **The page does not change in 184.** `templates/admin/features.php` and `templates/admin/features-whatsapp.php` stay byte-identical. The page still sends one full post with no `section`, and that post goes down the **legacy path**, which writes exactly the same options, audit rows, cron entries and redirect as 3.31.183 for the same input. The Golden harness pins this (§6).
- **The section path is new and server-only.** It runs when a post carries `section=<key>`. In 184 only tests send it.
- **No new admin-post action**, no new option, no schema change. The existing action `ews31_features_save` is reused, so Golden's hook inventory and the upgrade path stay as they are.

## 1. Data model

### 1.1 `src/Settings/FeatureSections.php` (new, pure, no WordPress calls)
```php
final class FeatureSections {
  public const TABS = ['attendance'=>'Attendance','requests'=>'Requests & approvals','schedules'=>'Schedules',
                       'app'=>'The app','people'=>'People & messages','reports'=>'Reports & AI'];   // 185
  public const CAPS = ['settings','admin','week_lock','network'];  // ews_manage_settings | manage_options | ews_week_lock_override | super admin on multisite
  public const FORM = ['_wpnonce','_wp_http_referer','action','section','format','confirm_dependents'];
  private const ALL = [ 'tasks' => ['card'=>'ews-tasks','tab'=>'people','label'=>'Tasks',
       'fields'=>['tasks_enabled'],'required'=>[],'legacy_guard'=>null,'cap'=>'settings',
       'check'=>null,'save'=>['tasks'],'after'=>[],'dependents'=>[],
       'options'=>['ews_feature_tasks'],'internal'=>[]], /* … */ ];
  public const LEGACY_CHECK_ORDER = ['office_minimum','week_lock','occasions','schedule_planner','ai_reports','early_leave','leave_files','whatsapp','offline_mode'];
  public const LEGACY_SAVE_ORDER = ['splash','presence','privacy','recognition','tasks','corrections','my_approvals','hub_reports',
     'attendance_cards','leave_type','att_page_cards','app_api','advances','hr_letters','occasions','schedule_planner','ai_reports',
     'leave_files','whatsapp','offline_mode','health','skeleton','system_messages','substitutes','evidence' /*legacy only*/,
     'offline_screen','org_chart','daily_workers','overtime','face','breaks','early_leave','confirm_global','branches',
     'office_minimum','week_lock','schedule_change','confirm_actions'];
  public const ERROR_FIELDS = ['om_min'=>['office_minimum','om_min'], 'wl_time'=>['week_lock','wl_cutoff_time'],
     'early_leave_monthly'=>['early_leave','early_leave_monthly'], 'sp_key'=>['schedule_planner','sp_gemini_key'] /* every errorMessage() code */];
  public static function all(): array; public static function get(string $k): ?array; public static function ownerOf(string $field): ?string;
  public static function strip(array $post, string $k): array;    // keeps only the section's fields (array fields by base name before '[')
  public static function missing(array $post, string $k): array;  // required fields that are absent
  public static function errorField(string $code): ?array;
  public static function changes(string $k, array $before, array $after): array; // §4
}
```
- `fields`: every POST name the section owns. Arrays are listed by their base name (`occ_text`, `om_days`, `face_signin_settings`, `pwa_splash`, `confirm_actions`, `offline_texts`, `att_page_cards`, …). Each field has exactly one owner. Names are explicit (no prefixes), because prefixes collide: `offline_` / `offline_mode_`, `face_signin_` / `face_delete_inactive`, `evidence_attempt*` / `evidence_photo*`. WhatsApp's `wa_<k>` names are listed from `WhatsAppSettings::BOUNDS`, plus the quiet hours and the link switch.
- `required`: value fields whose absence the step would turn into a default, which would silently reset a setting (for example `Advances::settings()` with null gives default money limits). A section post without one of them gets a 400 and saves nothing. Checkboxes are never required, because absent means off.
- `legacy_guard`: the field today's code tests with `isset()`, or `null` for the 10 unguarded groups. On the section path, the section key plus `required` act as the guard.
- `save`: step names, run on the section path in the order they appear in `LEGACY_SAVE_ORDER`.
- `options`: the options the section owns, audited and compared. Ownership can be by sub-key: `ews_signin_evidence#attempts,attempt_days,alert` versus `#photo,photo_days,photo_viewers`. `internal`: bookkeeping options the section writes but never audits (those marked `internal` in `Options`).
- Labels in 184 are the card titles in English, used in audit rows and JSON. Arabic names and search keywords are added in 185.

### 1.2 The sections (36 cards with a Save; schedule change is a 37th section inside the Week lock card; "Vacation Requests" has no fields and no section)
Line numbers refer to `trait-features.php` unless another file is named. Caps: S = settings, A = admin, W = week_lock, N = network.

| key · card · tab | fields (req = required) | legacy guard | check / save (lines) | cap | after | options |
|---|---|---|---|---|---|---|
| tasks · ews-tasks* · people | tasks_enabled | none | save :174 | S | – | ews_feature_tasks |
| corrections · ews-corrections · attendance | corrections_present (req), corrections_enabled | corrections_present | :176 | S | offline_mode_stop | ews_feature_corrections |
| attendance_cards · ews-attendance-cards · attendance | attendance_cards_present (req), _enabled | yes | :206 | S | – | ews_feature_attendance_cards |
| leave_type · ews-leave-type · attendance | leave_type_present (req), _enabled | yes | :208-211 | S | – | ews_feature_leave_type |
| att_page_cards · ews-attendance-page-cards · attendance | att_page_cards_present (req), att_page_cards | yes | :212-218 | S | – | ews_attendance_page_cards (deleted when none hidden) |
| my_approvals · ews-my-approvals · requests | my_approvals_present, my_requests_leave_present, leave_return_present, leave_holidays_present, my_requests_cx_balance_present (all req); the 5 *_enabled; leave_page_enabled | 5 guards | :178-199 | S | sc_close | ews_feature_my_approvals, _my_requests_leave, _leave_page, _leave_return, _leave_holidays, _my_requests_cx_balance |
| hub_reports · ews-hub-reports · requests | hub_reports_present (req), _enabled | yes | :201-204 | S | – | ews_feature_hub_reports |
| advances · ews-advances · requests | advances_present, advance_months_salary, advance_max_amount, advance_max_instalments, advance_min_service, advance_max_moves (req); advances_enabled, advance_one_open | yes | :222-226 | S | – | ews_feature_advances, ews_advance_settings **(money)** |
| hr_letters · ews-hr-letters · requests | hr_letters_present, hl_addressee_ar/en, hl_currency_ar/en (req); hr_letters_enabled, hl_languages, hl_other, hl_one_open | yes | :228-233 | S | – | ews_feature_hr_letters, ews_hr_letters |
| occasions · ews-occasions · people | occasions_present, occ_mode (req); occasions_enabled, occ_active, occ_until, occ_founded, occ_kiosk, occ_birthdays, occ_people, occ_cake_self, occ_cake_everyone, occ_text | yes | check :145 / `trait-occasions.php:233-249` | S | – | ews_feature_occasions, ews_occasions |
| app_api · ews-app-api · app | app_api_present (req), app_api_enabled, api_refresh_safe | yes | :219-220 | S | – | ews_feature_app_api, ews_feature_api_refresh_safe |
| health · ews-system-health · reports | health_present, health_sample_rate, health_retention_days (req); health_enabled | yes | :241-254 (+`trait-system-health.php:144`) | N | – | ews_feature_health, ews_health_sample_rate, ews_health_retention_days |
| skeleton · ews-skeleton · app | skeleton_present (req), _enabled | yes | :256-259 | S | – | ews_feature_skeleton |
| system_messages · ews-system-messages · reports | system_messages_present (req), _enabled | yes | :261-264 | S | – | ews_feature_system_messages |
| substitutes · ews-substitutes · requests | substitutes_present, substitute_on_return, substitute_who, substitute_ask (req); substitutes_enabled, substitute_manager_decides | yes | :266-271 | S | – | ews_feature_substitutes, ews_substitute_settings; internal ews_substitutes_due_at |
| signin_attempts · ews-signin-attempts · attendance | evidence_present, evidence_attempt_days, evidence_alert (req); evidence_attempts | evidence_present | step evidence_attempts (from :273-278) | S | – | ews_signin_evidence#attempts,attempt_days,alert |
| office_minimum · ews-office-minimum · schedules | office_minimum_present, om_min, om_reminder_day, om_reminder_time (req); office_minimum_enabled, om_days, om_statuses, om_teams, om_reminder, om_mgr_present, om_mgr, om_mgr_min, om_mgr_days, om_dept_present, om_dept, om_dept_own | office_minimum_present | check :116-127 / save :314-333 | S | – | ews_office_minimum, ews_feature_office_minimum |
| ai_reports · ews-ai-reports · reports | ai_reports_present, ai_per_user_day, ai_site_day, ai_summary_hour (req); ai_report_provider, ai_groq_key, ai_groq_remove, ai_reports_enabled, ai_requests_enabled, ai_schedule_enabled, ai_summary_enabled | yes | `trait-ai.php:166-219` | A | – | ews_ai_groq_key (secret), ews_ai_report_provider, ews_feature_ai_reports, ews_feature_ai_summary, ews_ai_reports |
| leave_files · ews-leave-files · requests | leave_files_present, lf_months (req); leave_files_enabled | yes | `trait-leave-files.php:517-550` | A | – | ews_feature_leave_files, ews_leave_files; internal ews_leave_files_table |
| whatsapp · wfo-wa · people | whatsapp_present + wa_<BOUNDS keys>, wa_quiet_from, wa_quiet_until (req); whatsapp_enabled, wa_key, wa_key_remove, wa_account, wa_include_link, wa_approve_present, wa_approve_leave, wa_approve_max_days, wa_approve_daily, wa_approve_hours, wa_lid_present, wa_lid | yes, plus the two sub-guards | `trait-whatsapp.php:880-957`, `trait-whatsapp-approvals.php:258-279`, `trait-whatsapp-lid.php:93-127` | A | – | ews_whatsapp_key (secret), ews_whatsapp_gateway, ews_whatsapp_settings, ews_whatsapp_approvals, ews_whatsapp_lid, ews_feature_whatsapp; internal ews_whatsapp_tables, ews_whatsapp_poll, ews_whatsapp_health |
| schedule_planner · ews-schedule-planner (+ ews-gemini) · schedules | schedule_planner_present, sp_office_days (req); schedule_planner_enabled, sp_prefs, sp_rotation, planner_gemini_enabled, sp_gemini_key, sp_gemini_remove | yes | `trait-schedule-planner.php:693-728` | A | – | ews_feature_schedule_planner, ews_schedule_planner, ews_feature_planner_gemini, ews_planner_gemini_key (secret); internal ews_planner_gemini_model |
| week_lock · ews-week-lock · schedules | week_lock_present, wl_cutoff_day, wl_cutoff_time (req); week_lock_enabled, wl_notify, wl_banner_title_ar/en, wl_banner_text_ar/en | yes | check :131-133 / save :334-346 | W | sc_close | ews_week_lock, ews_feature_week_lock; internal ews_week_lock_notified |
| schedule_change · ews-schedule-change (inside week lock card) · schedules | sc_present, sc_reason_min, sc_max_days, sc_past_days, sc_expire_days, sc_changed_day (req); sc_enabled, sc_statuses, sc_allow_leave, sc_import, sc_notify_on_request | sc_present **and** week_lock_present | check :135-143 / save :347-355 | W | sc_close | ews_schedule_change, ews_feature_schedule_change |
| daily_workers · ews-daily-workers · schedules | daily_workers_present (req), _enabled | yes | :292-295 | S | – | ews_feature_daily_workers |
| presence · ews-presence* · attendance | presence_qr_signin, presence_verification, presence_request_minutes | none (minutes: isset) | :165-168 | S | – | ews_presence_qr_signin, ews_presence_verification, ews_presence_request_minutes |
| breaks · ews-breaks* · attendance | breaks_per_day, break_duration, break_escalation (req); break_enabled | none | :161, :299-302 | S | – | ews_feature_breaks, ews_breaks_per_day, ews_break_duration_minutes, ews_break_manager_alert_minutes |
| early_leave · ews-early-leave* · attendance | early_leave_max, early_leave_monthly (req); early_leave_office_only, early_leave_self_shown, early_leave_self | none (self: isset) | check :148-149 / :303-306 | S | – | ews_early_leave_max_minutes, _monthly_minutes, _office_only, ews_early_leave_self |
| face · ews-face* · attendance | face_signin_settings[every FACE_DEFAULTS key], evidence_photo_days, evidence_photo_viewers (req); face_signin_enabled, evidence_photo | none | :297-298 + step evidence_photo | S | – | ews_feature_face_signin, ews_face_signin_settings, ews_signin_evidence#photo,photo_days,photo_viewers |
| offline_screen · ews-offline-screen · app | offline_present, offline_timeout, offline_texts[every TEXTS key] (req); offline_enabled, offline_schedule, offline_keep_note | yes | :280-285 | S | offline_mode_stop | ews_offline_screen |
| offline_mode · ews-offline-mode · app | offline_mode_present (req), offline_mode_enabled, offline_mode_delay, offline_mode_cap | yes | `trait-offline-mode.php:61-87` | A | – | ews_offline_mode |
| org_chart · ews-org-chart · people | org_present, org_audience, org_employee_view, org_wide_span (req); org_enabled, org_title_required | yes | :287-291 | S | – | ews_org_chart |
| splash · ews-pwa-splash* · app | pwa_splash[duration_ms,title,subtitle,background,accent,logo] (req), pwa_splash[enabled] | none | :157-160, :164 | S | – | ews_pwa_splash_settings |
| recognition · ews-recognition* · people | recognition_weekly_limit_mode, recognition_weekly_limit (req); recognition_enabled, recognition_allow_kudos | none | :162, :170-173 | S | – | ews_feature_recognition, ews_recognition_allow_kudos, _weekly_limit_mode, _weekly_limit |
| branches · ews-branches · schedules | branch_mode (req), branch_allow_others, branch_kiosk_any, branch_show_branch, branch_manager_scope | branch_mode | :309-313 | S | – | ews_branch_settings |
| overtime · ews-overtime* · requests | overtime_enabled | none | :296 | S | – | ews_feature_overtime |
| confirm · ews-confirm* · app | confirm_global, confirm_actions | none | :307 + :358 (two steps) | S | – | ews_confirm_global, ews_confirmation_actions |
| privacy · ews-privacy* · reports | location_retention_days (req), face_delete_inactive, delete_data_on_uninstall | none | :169 → `trait-privacy.php:83-90` | S | – | ews_location_retention_days, ews_face_delete_inactive, ews_delete_data_on_uninstall |

\* These cards have no id today. The registry proposes the id, and 185 adds it to the page. In 184 a redirect anchor to such an id simply points nowhere. Proposed tab counts: Attendance 9 · Requests 7 · Schedules 5 (+ schedule change) · App 6 · People 5 · Reports 4 = 36. They are for 185 to confirm against the mockup.

### 1.3 Shared and nested cases, resolved
- **Sign-in evidence.** `SignInEvidence` (pure) gains `ATTEMPT_KEYS`, `PHOTO_KEYS` and `mergePart(array $saved, array $post, string $part): array`. This returns `config($saved)` with only that part's keys replaced from `fromPost($post)`. Step `evidence_attempts` (signin_attempts section) and step `evidence_photo` (face section) each merge over the saved value, call `ensure_evidence_schema()` when either part is on, and write the existing `signin_evidence_update` audit row when the value changed. The legacy path keeps the combined step `evidence` (:273-278) unchanged.
- **Gemini key.** It belongs to `schedule_planner` (the server already saves it under that guard and the `sp_admin` cap, `trait-schedule-planner.php:693`). Its card is listed as a second card of that section; 185 moves the field into the planner card. (Question 7)
- **Leave page.** It stays inside `my_approvals`. On the section path the whole card is posted, so `:181` reads "Leave in My requests" from the card's own post. It only needs its own guard if 185 gives each switch row its own Save. (Question 6)
- **Schedule change inside week lock.** On the section path its check runs on `sc_present` plus the W cap, with no need for `week_lock_present`. It reads My approvals from the saved state, because the stripped post has no `my_approvals_present` (fallback at :140). The legacy path keeps the nesting at :131-144.
- **Office minimum department tabs.** Same steps. `om_dept_present`/`om_dept` pass through, and a department tab merges into `ews_office_minimum` exactly as today (`departmentFromPost`). The company switch posted from a department tab is still written (today's behaviour, Question 13).
- **WhatsApp sub-blocks.** Approvals and hidden numbers are part of the `whatsapp` section. Their `wa_approve_present` and `wa_lid_present` are optional sub-guards, because they are rendered only while WhatsApp is on. They read WhatsApp's switch from the same section post, as today.

## 2. Handler flow (`trait-features.php`)
```
features_save_handler():
  if !can('ews_manage_settings') → wp_die (as today) | JSON 403
  key = sanitize_key($_POST['section'] ?? '')
  key === '' ? features_save_legacy() : features_save_section(key)
```
**Legacy (no `section`)** behaves exactly as today. It runs `check_admin_referer`, then `$post=wp_unslash($_POST)`, then the checks in `LEGACY_CHECK_ORDER` (with the week lock → schedule change nesting), then the pure precomputes (splash, breaks, recognition), then each step of `LEGACY_SAVE_ORDER` through one dispatcher `fs_run($step,$post,&$ctx)`. The dispatcher is a literal `switch`, so phpstan sees every call. After `schedule_change` it runs the `$sc_was` close (:357), then `confirm_actions`, then the `feature_update` row (:361-368), then the redirect. Each step method holds today's block verbatim, including its `isset` guard. `privacy_settings_save(?array $post=null)` falls back to `$_POST` when no post is given; the legacy path passes none. `features_redirect` is unchanged while no section is active.

**Section path** `features_save_section($key)`:
1. `$json = ($_POST['format'] ?? '') === 'json'`. Nonce: in JSON mode `check_ajax_referer('ews_features_save','_wpnonce',false)` and a JSON 403 on failure; otherwise `check_admin_referer`.
2. If `FeatureSections::get($key)` is null → `section_unknown` (400).
3. Cap check before anything is read or written: S = can('ews_manage_settings'), A = `current_user_can('manage_options')`, W = `week_lock_can_override()`, N = `!is_multisite() || is_super_admin()`. Failure → `section_forbidden` (403). On the legacy path these posts are silently ignored; on the section path they get an error.
4. `$post = strip(wp_unslash($_POST), $key)`. If `missing($post,$key)` is not empty → `section_missing` (400, listing the fields).
5. `$this->ews_features_section = ['key'=>$key,'json'=>$json]`, so `features_redirect` turns every validator's exit into the section-aware error of §5. No validator changes.
6. Run only this section's check. Validation is unchanged: an off feature with a wrong field still refuses, but only this section (Question 9).
7. **Dependents check** (§3). If a dependent would go off and `confirm_dependents` is not `1` → `section_confirm` (409) and nothing is written.
8. `$before` = the section's owned options, read raw. `$sc_was = sc_enabled()` when `after` contains sc_close.
9. Run the section's save steps in legacy relative order.
10. Reset the memoised readers: `$this->ews_offline_mode=null`, `ews_offline_stopped_by=''`; the WhatsApp savers already reset `ews_wa_on`, `ews_wa_approvals` and `ews_wa_lid*`.
11. Run the after hooks (§3), then write the per-change audit rows (§4), then respond (§5).

Cross-section reads always see the **saved** state, because the post has been stripped. Offline mode reads the Offline Screen and Corrections (`trait-offline-mode.php:66-67`); schedule change reads My approvals (:140); HR letters reads `new_type_delivery`; the evidence parts merge over the saved option. No section ever reads another card's unsaved form value.

## 3. After-save hooks and the confirmation
- **`offline_mode_stop`** (corrections, offline_screen). A new method `offline_mode_requirements_changed()` in `trait-offline-mode.php`, added to the attendance module's `api` in `modules.json`. If the `ews_offline_mode` option is enabled and, after the save, `!offline_enabled() || !corrections_enabled()`, it writes `enabled=0` and the same audit as `offline_mode_features_save` (`offline_mode_update … (turned off because X was turned off)`), then calls `offline_mode_switched_off()`. While offline mode is off it does nothing. (Question 4: a non-admin triggering it.)
- **`sc_close`** (my_approvals, week_lock, schedule_change): `if($sc_was && !sc_enabled()) sc_close_all('off')`, which matches :357.
- **The confirmation is enforced on the server in 184** and shown by 185. Registry `dependents`: corrections → offline_mode (`corrections_enabled`), offline_screen → offline_mode (`offline_enabled`), my_approvals → schedule_change (`my_approvals_enabled`), week_lock → schedule_change (`week_lock_enabled`). A dependent is in play when its field is off in the post and the dependent is on (offline mode's option is on; `sc_enabled()` is true). The 409 body names the dependent and what is pending: offline mode's `waiting`/`phones` from `offline_mode_feature_view()`, and the change requests' `open` from `sc_admin_view()`. Both are already module api. With `confirm_dependents=1` the save goes ahead, and both changes are audited. The legacy path has no confirmation, as today. (Question 5: whether the schedule-change cases are covered by the owner's rule.)

## 4. Per-change audit
- On the section path the `feature_update` row (:361-368) is **never** written.
- `changes($key,$before,$after)` compares *effective* values: plain options through `Options::exportValue`/`defaultOf`, grouped options through their normaliser (`SignInEvidence::config`, `OfflineScreen::config`, `OfficeMinimumSettings::config`, `WeekLockSettings::config`, `OrgChartSettings::config`, `FeatureSettings::face/splash/confirmState`, `Advances::settings`, …), then flattened to dot paths (`ews_occasions.text.ramadan.card_title.ar`). An untouched card that only writes out its defaults therefore logs nothing.
- One row per changed setting: action `feature_setting_update`, entity `settings`, details `section=<key>; setting=<option[.path]>; <label>: <before> → <after>`. Values use `Options::display()` (On/Off, units, text cut to 120 characters). Lists are shown sorted and comma-joined, or as "N items" when over 10.
- **Secrets are never logged.** For `kind=secret` the row says `Not set → Set`, `Set → Not set` or `replaced` (the sealed value changed). For the WhatsApp gateway phone, `PhoneNumber::mask`. Internal options are skipped.
- **The existing specific rows are kept** (week_lock_update, whatsapp_key_saved, offline_mode_update, …): they are written by the unchanged steps, and other pages and the tests read them. Proposed default: write generic rows only for settings that have no specific row of their own (registry flag `audited`), so no change is logged twice. This is Question 1.
- **Legacy full post:** unchanged (the `feature_update` row plus today's specific rows; Golden pins it). Question 2.

## 5. Responses
- **JSON** (`format=json`): `nocache_headers(); wp_send_json($body,$status)`.
  - 200 `{ok:true, section, changed:[{setting,label,before,after}], also_off:[{section,label}], closed:N}` (secrets masked as above).
  - Errors: `{ok:false, section, error:<code>, field:<name|null>, message:FeatureSettings::errorMessage(code)}`. Statuses: 422 validation (field from `ERROR_FIELDS`), 400 `section_unknown`/`section_missing` (+ `missing:[…]`), 403 `nonce`/`section_forbidden`, 409 `section_confirm` (+ `dependents:[{section,label,pending:{…}}]`).
- **No JavaScript** (a section post without `format`): redirect to `admin.php?page=ews31-features&features_saved=1&section=<key>[&om_dept=n]#<card>`. On error: `&features_error=<code>&section=<key>#<card>`. On a needed confirmation: `&features_confirm=<key>`, which 185 renders. In 184 the page ignores these parameters.
- `FeatureSettings::errorMessage` gains `section_unknown`, `section_forbidden`, `section_missing`, `section_confirm` and `nonce` (plain English, like the existing codes).

## 6. Code changes, file by file
- **New** `src/Settings/FeatureSections.php` (§1).
- `src/Settings/SignInEvidence.php`: `ATTEMPT_KEYS`, `PHOTO_KEYS`, `mergePart()`.
- `src/Settings/FeatureSettings.php`: the new error codes.
- `includes/trait-features.php`:
  - `features_save_handler` becomes the router.
  - New: `features_save_legacy`, `features_save_section`, `fs_run` (the dispatcher), `fs_check_*` (office_minimum, week_lock, schedule_change, early_leave; the others call the existing validators), `fs_save_*` (one per step, today's blocks moved verbatim), `features_section_can`, `features_section_dependents`, `features_section_audit`, `features_section_respond`.
  - `features_redirect` becomes section- and JSON-aware.
  - No cross-module call is duplicated: `sc_enabled`/`sc_close_all` each stay at one call site per path helper, and any new cross-module callee goes into its module's `api`. `tests/check_modules.py` must not report "MORE THAN BEFORE", and the baseline is never `--update`d upward.
- `includes/trait-privacy.php:83`: `privacy_settings_save(?array $post=null)`.
- `includes/trait-offline-mode.php`: `offline_mode_requirements_changed()`.
- `docs/architecture/modules.json`: add that method to the attendance api.
- Templates: **none.** Version 3.31.184 and the changelog.
- **Golden:**
  - New `tests/golden/actions_features.php` (legacy posts only; the base 3.31.183 does not know `section`). It builds the default form by rendering `admin_features()` into a buffer and parsing the `ews31_features_save` form with DOMDocument, then runs each case through `golden_post($o,'features_save_handler',$fields,'ews_features_save')`. Between cases it restores a saved copy of every `ews_%` option.
  - Each case records where it redirected, every option that changed (secrets as `SET`), the new audit rows (times as `T`), the cron hooks (`ews_ai_summary_tick`, `ews_health_rollup`) and the schedule-change request statuses.
  - Cases:
    1. The untouched page.
    2. Everything on with distinctive values (WhatsApp and leave files stay off, to avoid outside calls).
    3. Everything off.
    4. `hub_reports_present` only (pins today's reset).
    5. Five validation errors (early leave, om_min, wl_time, an occasion date, offline_mode_numbers): nothing written.
    6. Corrections off while offline mode is on, posted by an admin.
    7. My approvals off while schedule change is on.
    8. A user with `ews_manage_settings` but not `manage_options` (cap added, then removed at the end) posting admin-only fields: those are ignored.
    9. A department tab.
  - `expected.json`: `release` becomes 3.31.184 with empty `pages`, `actions` and `hooks_added`. Nothing changes on purpose.

## 7. Edge cases and risks
- **Byte-identity of the legacy post** is the main risk of the refactor. It is covered by: the Golden cases (option values, audit order, cron), the unchanged `tests/e2e_features.py`, and the 25 e2e files that post the form.
- **Money** (advances, HR letter currency): `required` stops a partial section post from resetting the limits. Advances changes are audited for the first time through generic rows (today they have no row).
- **Permissions:** caps are checked before stripping or reading anything. A non-admin's admin-only section → 403 with nothing written. Health on multisite → super admin only. Week lock and schedule change → W. `delete_data_on_uninstall` stays under S (Question 10).
- **Concurrency:**
  - Two admins saving different sections each write only their own options. Today, any full save overwrites everything.
  - Remaining read-modify-write races: the two evidence parts on one option, and office minimum department tabs (as today). The window is milliseconds; no lock proposed.
  - A stale legacy full post (an old tab) still overwrites every section, as today. In 185 the page no longer posts it.
  - My approvals off and schedule change on, saved at the same moment: sc ends with its option on but not effective, and no request is left open. Acceptable.
- **A section saved while another section is invalid** saves, because the other section is neither posted nor validated. Tested.
- **Validation side effects** (making tables, the WhatsApp HTTP check, the leave files loopback) happen only for the posted section and are idempotent, as today.
- **Upgrade and rollback:** nothing is stored in a new shape. Rolling back to 3.31.183 leaves only readable `feature_setting_update` rows behind.
- **Off by default:** the section path is reachable only by a post that carries `section`. While nobody sends one, every request takes the legacy code.

## 8. Tests
- **Unit** `tests/unit/FeatureSectionsTest.php`:
  - Every section has a card, a tab in TABS, a cap in CAPS and a label, and its step methods exist (scan of `trait-features.php`).
  - No field is owned twice. Every `name=` in both templates and in `privacy_settings_section()` (array names reduced to their base; `wa_<k>` expanded from `WhatsAppSettings::BOUNDS`) is owned, or is in FORM.
  - Every `update_/add_/delete_option('ews_…')` inside a step method or its helper savers belongs to exactly one section's `options`/`internal`, with evidence ownership by disjoint sub-keys that together cover `SignInEvidence::DEFAULTS`. Every owned option is listed in `Options::all()`.
  - `LEGACY_SAVE_ORDER` runs every save step once, with `evidence` standing for the two split steps.
  - `strip`/`missing`; `changes()` (no row when nothing changed, no row for defaults written out, a secret never appears in the output, flattening); `mergePart`.
  - Every `errorMessage` code maps through `ERROR_FIELDS` to a field of that section. The tab counts total 36.
- **e2e** new `tests/e2e_features_sections.py`, table-driven over `FeatureSections::all()` (read with `wp eval`):
  - Set every option to a known state that is not the default. For each section, post its card fields (taken from the live form) with changed values: only that section's options and audit rows change. Posting a section without its required fields → 400 and nothing changes.
  - One test per unguarded group. Evidence attempts and photo saved separately. The Gemini key alone. Leave page alone. Corrections or Offline Screen off → 409, then with the confirmation offline mode goes off and its switch-off runs. My approvals or Week lock off closes the change requests.
  - An error in X writes nothing. Saving X succeeds while Y's posted field is invalid. A non-admin posting offline mode or WhatsApp → 403. Health on multisite (where a network is available). A department tab leaves the company and the other departments as they were. JSON and redirect shapes. A bad nonce in JSON mode.
- **e2e files that reset settings** (partial legacy posts): `e2e_hub_reports.py:131`, `e2e_leave_holidays.py:64`, `e2e_leave_requests.py:72`, `e2e_leave_return.py:54`, `e2e_corrections_balance.py:54`, `e2e_leave_files.py:117`, `e2e_signin_evidence.py:239`, `e2e_schedule_planner.py:111-115`, `e2e_ai_groq.py:91`, `e2e_ai_reports.py:93`, `e2e_ai_reports_2.py:140`, `e2e_whatsapp.py:81`, `e2e_whatsapp_leave.py:109`, `e2e_whatsapp_lid.py:116`, `e2e_leave_type.py:155`, `e2e_branches.py:58`, `e2e_system_health.py:67`.
  - Add `features_section(sess, key, **over)` to `tests/e2e_support.py`. It harvests the card's fields from the live page and posts `section=key`.
  - Move these files to it. Posts that span two cards (`e2e_corrections_balance`, `e2e_signin_evidence`) become two calls.
  - Tests that deliberately cover legacy behaviour (`e2e_features.py`, the "older form" cases in `e2e_attendance_cards.py`) stay as they are.
- **Checks:** unit, phpstan, phpcs, `check_modules.py`, `check_layers.py`, translations, Golden, and every e2e that posts the form.

## 9. Open questions for the owner
1. **Audit on a section save:** keep today's specific rows (some cover several settings, e.g. `week_lock_update`) and add "section, setting, before → after" rows only for settings that have none? Or write the generic row for every setting and drop the specific ones on section saves? The second changes what the Audit Log shows for those features.
2. **Legacy full post:** keep its `feature_update` row as today (proposed)? After 185, should the no-`section` post stay for old open tabs and scripts, or be removed in a later release?
3. Should a partial post without `section` (scripts, a stale tab) keep resetting the 18 unguarded settings, which is today's behaviour pinned by Golden? Or should guards be added to it too? That would change what such posts do.
4. When someone who may not change offline mode (`ews_manage_settings` without administrator) switches Corrections or the Offline Screen off, should offline mode go off with its switch-off? Or should the save be refused, or offline mode left "stopped" as in 3.31.183?
5. Does "confirmation first" also cover My approvals or Week lock off, which closes N waiting change requests? And should schedule change then stay off (like offline mode), instead of coming back when My approvals is switched on again (today)?
6. My approvals card: one Save for its 6 switches (proposed), or one per switch row?
7. Should the Gemini key live in the Schedule planner section (proposed), even though AI on reports uses it too?
8. Should change requests to HR have their own Save inside the Week lock card (two Saves in one card)?
9. Should a feature that is off stop refusing its own save because of its own fields (e.g. office minimum, occasions)? 184 keeps today's checks.
10. "Delete all data when the plugin is deleted" can be set today by any `ews_manage_settings` user. Should it need a site administrator?
11. Are the tab assignments in §1.2 right (for 185)?
12. Should WhatsApp approvals and hidden numbers be saved with the WhatsApp card (proposed)?
13. Should an office minimum department tab keep writing the company-wide switch (today)?

## 10. Owner's answers (cards, 2026-12-11) — binding
- **Q1 Audit:** keep today's specific rows (week_lock_update, whatsapp_key_saved, offline_mode_update, …) and add the generic
  "section · setting: before → after" row only for settings that have none (registry flag `audited`). Nothing is logged twice.
- **Q4 Non-admin and offline mode:** someone who may not change offline mode (no `manage_options`) switching Corrections or the
  Offline Screen off while offline mode is on: **the save is refused** ("offline mode is on; only a site administrator can turn this
  off"), nothing changes.
- **Q5 Change requests:** switching My approvals or Week lock off while schedule change has requests waiting **needs the
  confirmation too** (409 naming the requests to be closed). Schedule change keeps today's behaviour when they come back on (it does
  not stay off).
- **Q9 Off features with a wrong field:** unchanged in 184 (they still refuse their own save); revisited with the page in 185.
- **The other questions keep the design's proposals** (no visible change in 184): Q2 the legacy full post keeps its `feature_update`
  row and stays for now; Q3 a partial post without `section` behaves as today; Q6 one Save for the My approvals card; Q7 the Gemini
  key belongs to the Schedule planner section; Q8 schedule change is its own section inside the Week lock card; Q10
  `delete_data_on_uninstall` unchanged (open for 185); Q11 the tabs as in §1.2, confirmed with the page in 185; Q12 WhatsApp
  approvals and hidden numbers save with the WhatsApp card; Q13 department tabs keep writing the company switch.
