# Licensing, phase 5: enforce modes and limits (design)

Issue #5 (HQ repo, PLAN.md phase 5, items 5.1–5.6) · base 3.31.197 · release **3.31.198**.
Written by the architect (read-only) on Dec 21 2026, saved before implementation.

Inputs:
- The owner's decisions of Dec 21 2026: Ahmed approved all 22 leans, except Paymob, which stays manual. In limited mode attendance, breaks and viewing stay on; admin edits and new requests are locked, leave requests included. Daily workers have their own limit, 10 / 50 / 150. If HQ is down more than 7 days the site goes limited and attendance keeps working. The current company stays without HQ.
- The HQ plan (Gate, limited mode, cron, capacity lock, offline policy).
- Phase 4's design, `docs/tasks/licensing-observe.md`.
- HQ's `wfo-hq/src/Licensing/Domain/ModePolicy.php` and `CheckRequest.php`.

PHP 7.4 applies to everything under `workforce-one/` and `tests/`: no enums, readonly, match, constructor promotion, union types, `never`, or `str_starts_with` in unit-tested code.

---

## 1. Summary, and how it stays off

Phase 5 turns the observe-only licence into enforcement:

- **Effective mode** (5.2): a pure function works out, per request, which mode applies: `full`, `limited`, `blocked` or `setup`.
- **Gate** (5.1): deny by default at four places: admin-post (via `admin_init`), REST in `workforce-one/v1`, the app and kiosk pages (`template_redirect`), and scheduled jobs (a cron policy).
- **In-service checks** (defence in depth) for the writes that matter most.
- **Capacity lock** for employees and daily workers (5.3), **plan feature locks** (5.4), a **notice bar** (5.5) and **script flags** (5.6).

**Off means no change at all.** This is the case without `WFO_HQ_URL` (Phase 4's switch, `ConstantsConfig::switchedOn()`):
- `license_boot()` returns after one `defined()` check.
- Nothing new is registered: no Gate hook, filter, seat lock, notice or option write.
- Calls added inside existing code (the seat port in `EmployeeService`, the guards in `whatsapp_on()` / `ramadan_on()` and `tasks_tick_maybe()`) return at once. They read no option and run no query.
- Golden must show the same pages and writes. Only `expected.json`'s static hook inventory gains the new names.

**Sites that run Phase 4 only (open question 1).** A second constant, **`WFO_HQ_ENFORCE`** (true means enforce), decides between observing and enforcing:

| `WFO_HQ_URL` | `WFO_HQ_ENFORCE` | Behaviour |
|---|---|---|
| unset | any | Module absent, as today. |
| set | unset or false | **Observe**, exactly as Phase 4. `mode_applied` stays `"none"`. The Subscription page adds "Would apply: limited, because …". |
| set | true | **Enforce**: `mode_applied` is the effective mode. |

Why a second switch:
- An existing Phase 4 site that upgrades is never locked by surprise.
- The owner can turn enforcement on one site at a time.
- It costs no security: the company admin cannot edit `wp-config.php`.
- `new_company.sh --hq-url` sets it for new companies.

**With no usable trusted key, nothing is enforced.** This covers the shipped placeholder and an empty `WFO_HQ_TRUSTED_KEYS`. The mode is `full`, the reason `no_trusted_keys`, and the page shows a red line.

## 2. Data model and upgrade path

There is no new table and no new option. Everything is computed from `ews_license_state`, which `prime_options()` already loads at the start of each request.

New keys in `ews_license_state` (additive; `STATE_VERSION` stays 1):
- `since` (int): the time of this site's first attempt, set by `Client::check()` when it is missing. Used for the first-wait window.
- `applied` `{mode, reason, at}`: the last reported `mode_applied` and when it changed. Only the check writes it. It drives "Limited since …" and the Audit Log line.

New constants:
- `WFO_HQ_ENFORCE`: true only.
- `WFO_HQ_START_MODE`: `'setup'`, or else `'full'`.

`Config` gains `enforce(): bool` and `startMode(): string`.

`CheckBody::build(..., string $modeApplied)` takes a new last argument, `Effective::reported()`: `"none"` while observing, the mode when enforcing.

Version 3.31.198 is set in the header, `EWS_VERSION`, readme, CHANGELOG, Golden `expected.json`, ARCHITECTURE.md, and `modules.json` (new slice `enforce` under `licensing`).

Upgrading from 3.31.197 migrates nothing. Without `WFO_HQ_ENFORCE`, a site behaves exactly as on 3.31.197.

## 3. Effective mode (5.2)

The decision lives in `src/Licensing/EffectiveMode.php`:

```php
final class EffectiveMode
{
    public const FIRST_WAIT = 604800; // 7 days
    public static function decide(Config $config, array $state, int $now): Effective;
}
```

`Effective` carries these values:
- `mode` and `reason`. Reasons: `observe`, `no_trusted_keys`, `licence`, `scheduled`, `unconfirmed`, `unverified`, `first_wait`, `first_overdue`, `awaiting_setup`.
- `detail`, `enforced`, `licence` (verified, or null), `changesAt`, `nextMode`, `nextAt`, `expired`.
- `applied()`: the mode when enforced, else `'full'`.
- `reported()`: the mode when enforced, else `'none'`.

**Never trust `state['payload']`.** The stored token is checked again with `Token::verifyStored($token, $keys, $site, $storedNonce)`. It runs the same checks as `verify()` except `iat` and `exp`, then `Licence::fromArray()`. The result is memoized per request.

Rules, first match wins:

| # | Condition | mode | reason |
|---|---|---|---|
| 0 | Module off | — | `decide()` is never called. |
| 1 | `!enforce` | rows 2–9 computed | `observe`, with `enforced=false` |
| 2 | No trusted key | full | `no_trusted_keys`, with `enforced=false` |
| 3 | No token, `startMode=='setup'` | setup | `awaiting_setup` |
| 4 | No token, `now < (since ?? now) + FIRST_WAIT` | full | `first_wait` |
| 5 | No token, the wait is over | limited | `first_overdue` |
| 6 | The token fails `verifyStored` or `fromArray` | limited | `unverified` (+detail); never blocked |
| 7 | Verified licence L. `base = L.mode`, or `L.next_mode` once `now >= L.next_at` | base | `licence` / `scheduled` |
| 8 | L, `now >= L.exp`, base is full | limited | `unconfirmed` |
| 9 | L, `now >= L.exp`, base is not full | base | (same), with `expired=true` |

- `changesAt` is the earliest of: `next_at` if it is still ahead, `exp` if it is still ahead and the base is full, and the end of the first wait.
- Limits and features come from the verified licence, also after `exp`.
- All boundaries use `>=`.

**Extra checks**, scheduled in `license_tick`:
- While the applied mode is not full, or `next_at` is within 12 hours: one `['soon']` check an hour later.
- One check at `changesAt + 60`.

## 4. The Gate (5.1)

Glue code lives in `includes/trait-licensing.php` and is registered only when `enforce` is on. The rules are data, in `src/Licensing/Policy.php` and `src/Licensing/CronPolicy.php`.

**Boot order:** move `license_boot()` to just after `prime_options()`, before `health_boot()` and `system_messages_boot()`, because both read plan features.

### 4.1 Hooks

| Entry | Hook / priority | What it does |
|---|---|---|
| admin-post | `admin_init` 0, only on admin-post.php, not in WP-CLI | Judges only the plugin's own actions (`ews_` / `ews31_`). An action that is not a string counts as denied. |
| admin-ajax | `admin_init` 0 | Own prefix: denied unless listed. None exist today. |
| wp-admin plugin pages, in blocked or setup | `admin_init` 0 | Any `page=ews31*` except `ews31-subscription` redirects to the Subscription page. A user without `ews_manage_settings` gets a 403 notice page. |
| REST | `rest_request_before_callbacks` 0 | `Routes::register` adds `wfo_route` to the route's args. The Gate matches `METHOD path`, which also covers batch requests and `_method`. |
| App and kiosk pages | `template_redirect` 0 | Blocked or setup: the kiosk page shows a full-screen panel, the kiosk payload answers 403 `subscription`, and the employee app prints the full-screen panel. The manifest, service worker and offline routes stay open. |
| Shortcodes | `app()`, `app_forced_view()`, `dw_worker_page()` | Blocked or setup: they return the same panel. |
| Cron | Each `CRON_HOOKS` entry, priority PHP_INT_MIN | `remove_all_actions($hook)` for this request when `CronPolicy::runs()` says no. |
| Page-triggered job | `tasks_tick_maybe()` | `if(!$this->license_job_runs('ews_tasks_tick'))return;` |
| Features | `pre_option_` / `pre_update_option_ews_feature_<name>` | See §7. |

### 4.2 Allow-lists

Anything not listed is denied in limited, blocked and setup. Unit tests fail if a listed name is registered nowhere, or if a registered plugin action lacks the own prefix.

**ALWAYS** (every mode): `ews_license_refresh`.

**LIMITED** adds these actions.

Attendance:
- `ews31_time_event`, `ews_break_start`, `ews_break_resume`.
- `ews_offline_press`, `ews_offline_anchor`, `ews_offline_device`, `ews_signin_offline`.
- `ews_presence_qr_signin`, `ews_presence_verify`, `ews_presence_request`.
- `ews_dw_worker_login`, `ews_dw_worker_logout`, `ews_dw_self`, `ews_dw_sheet`.

Planning the schedule (added in 3.32.5, `docs/tasks/limited-schedule.md`; only from today on, never a leave):
- `ews31_att_grid_save`, `ews31_att_preview`, `ews31_att_import`.
- `ews_sp_plan`, `ews_sp_edit`, `ews_sp_refresh`, `ews_sp_discard`, `ews_sp_apply`.

Exports:
- `ews31_report_download`, `ews31_report_xlsx`, `ews31_time_csv`, `ews31_att_sample`.
- `ews31_employee_details_export`, `ews_org_export`, `ews31_requests_export`, `ews_settings_export`.
- `ews_payroll_export`, `ews_payroll_pdf`, `ews_payslip_pdf`.
- `ews_corrections_export`, `ews_dw_export`, `ews_dw_payout_pdf`, `ews_poll_export`, `ews_whatsapp_log_export`, `ews_schedule_pdf`.

Viewing:
- Files: `ews_face_photo`, `ews_leave_file`, `ews_task_file`, `ews_dw_file`, `ews_correction_photo`, `ews_hr_letter_file`, `ews31_hr_letter_image`, `ews31_hr_letter_preview`.
- Data: `ews_att_cards`, `ews_insights_today`.
- Notifications: `ews_notification_open`, `ews_notification_read`, `ews_notification_read_all`.
- Own views and checks: `ews_smart_nudge_dismiss`, `ews31_occasion_hide`, `ews_report_view_save`, `ews_report_view_delete`, `ews_private_files_check`.

Own account and devices:
- `ews_profile_password_change`, `ews_profile_theme_save`.
- `ews_push_subscribe`, `ews_push_unsubscribe`, `ews_push_resubscribe`, `ews_offline_device_revoke`.

Denied on purpose:
- Every save, delete, decision and import, apart from planning the schedule above.
- Every new request.
- `ews31_att_single`, `ews_dw_admin_day`, `ews_auto_attendance_*`, `ews_dw_worker_add`.
- `ews31_report_email`, `ews_profile_photo_save`, `ews_poll_vote`, `ews_kudos_submit`.
- `ews_ai_*`, `ews_sp_ask`, `ews_sp_undo`, `ews_sp_chat_reset`, `ews_sp_prefs_save`, `ews_sp_employee_save`, `ews_health_*`, `ews_whatsapp_*` (the log export is allowed).

**BLOCKED** adds the export list; the handlers still check capabilities.

**SETUP** adds nothing.

**REST:**
- full: everything.
- limited: every GET, HEAD and OPTIONS, plus:
  - `POST /auth/login`, `POST /auth/refresh`, `POST /auth/logout`.
  - `POST /face/verify`, `POST /face/enroll`.
  - `DELETE /me/devices/{id}`.
  - `POST /daily-workers/sites/{id}/day`.
- blocked and setup: `GET /meta` and `POST /auth/logout` only.

**App views** render as today in limited. A form whose action is denied is refused when it is submitted.

### 4.3 Refusals

| Where | Response |
|---|---|
| admin-post form | 303 to the referer with `wfo_sub=<mode>`. Without a referer: the Subscription page for admins, otherwise the app home. |
| admin-post from a JSON caller | 403 `{"ok":false,"error":"subscription_limited"\|"subscription_blocked"}`. `ews_offline_press` in blocked or setup answers in its own format, with outcome `subscription` and the message "Not recorded: …". |
| nopriv daily-worker actions (blocked, setup) | Redirect to the worker page, which shows the panel. |
| REST, native routes | 403 `SUBSCRIPTION_LIMITED` / `SUBSCRIPTION_BLOCKED` (new `ErrorMap` codes, also in the OpenAPI document). |
| REST, face routes | 403 WP_Error `subscription_limited` / `subscription_blocked`. |
| Kiosk payload | 403 `text/plain` `subscription`. |

### 4.4 In-service checks

These return at once while off or observing.
- `EmployeeService::create()` and `update()` (reactivation only), through the seat port.
- `AttendanceService::record()` / `startBreak()` / `resumeBreak()` and `AutoAttendanceService::event()`: refused in blocked and setup.
- `ManualRecordService::save()` / `reset()` and `CorrectionRequests::create()` (plus the direct insert in `trait-corrections.php`): full mode only.
- `org_import_apply()`, `employee_details_import_apply()`: a guard at the top of each. `att_import()`: refused in blocked and setup; in limited it plans (3.32.5).

### 4.5 Bypass paths searched

- Admin page callbacks that handle POST: none. Two have viewing side effects only.
- `wp_ajax_*`: none.
- Shortcodes or the app handling POST: none. The login posts to `wp-login.php` and always works.
- `init` writers (org moves, substitutes sync, shift history, Ramadan upkeep): run in every mode, because they apply decisions admins made earlier (question 7).
- `template_redirect` and `admin_init` writers (kiosk heartbeat, notification landing, private-files check): viewing, so allowed.
- Daily-worker nopriv login and offline presses: covered by the Gate.
- REST outside the namespace: none.
- WP-CLI: no plugin commands. Cron run from WP-CLI follows the cron policy. Seat and service checks apply in WP-CLI too.
- WhatsApp inbound approvals: skipped outside full.
- The company admin editing options in `options.php`: the state option is serialized, so it cannot be edited there. Signatures are re-verified (§3). Features have a write lock (§7).

Users:
- `can()` passes for `manage_options`, so a WordPress or company admin counts as a plugin admin.
- Users without `ews_manage_settings` get a 403 notice page in blocked and setup.
- Settings → Subscription and "Ask HQ now" stay reachable in every mode.

## 5. Cron policy

| Hook | full | limited | blocked | setup | Why |
|---|---|---|---|---|---|
| `ews_license_tick` | ✓ | ✓ | ✓ | ✓ | It is the way back. |
| `ews_notifications_cleanup` | ✓ | ✓ | ✓ | ✓ | Clean-up. |
| `ews_privacy_cleanup` | ✓ | ✓ | ✓ | ✓ | Retention and clean-up. |
| `ews_health_rollup` | ✓ | ✓ | ✓ | ✓ | Local monitoring. |
| `ews_push_deliver` | ✓ | ✓ | ✓ | ✓ | Delivers only what allowed actions queued. |
| `ews_auto_attendance_tick` | ✓ | ✓ | ✗ | ✗ | Attendance. |
| `ews_break_duration_reminder` | ✓ | ✓ | ✗ | ✗ | Breaks. |
| `ews_break_manager_escalation` | ✓ | ✓ | ✗ | ✗ | Breaks. |
| `ews_corrections_tick` | ✓ | ✓ | ✗ | ✗ | Offline sign-outs and the sign-out reminder. |
| `ews_smart_nudges_tick` | ✓ | ✓ | ✗ | ✗ | Mostly attendance nudges. |
| `ews_whatsapp_send` | ✓ | ✓ | ✗ | ✗ | Sends what allowed events queued. |
| `ews_tasks_tick` | ✓ | ✗ | ✗ | ✗ | Creates tasks, an admin write. |
| `ews_approvals_tick` | ✓ | ✗ | ✗ | ✗ | Request decisions are frozen. |
| `ews_office_minimum_tick` | ✓ | ✗ | ✗ | ✗ | Admin policy. |
| `ews_week_lock_tick` | ✓ | ✗ | ✗ | ✗ | Schedule admin. |
| `ews_ai_summary_tick` | ✓ | ✗ | ✗ | ✗ | A plan feature that costs money. |
| `ews_whatsapp_tick` | ✓ | ✗ | ✗ | ✗ | Inbound approvals. |
| any other hook | ✓ | ✗ | ✗ | ✗ | Deny by default. A test requires a row for every `CRON_HOOKS` entry. |

## 6. Capacity (5.3)

What counts:
- Employees: `active=1`, through `people()->activeCount()`, as Phase 4 reports.
- Daily workers: `dw_active_count()`.

The limit is `Capacity::limitFor(?Licence, key)`. No licence or no key means no limit; 0 means none may be added. The rule is `Capacity::allows($active, $adding, $limit)`.

The lock:
- Name: MySQL `GET_LOCK` `wfo_<md5(DB_NAME|prefix):12>_capacity_employees` or `_daily_workers`, waiting 10 s.
- Busy: refuse with `busy`.
- SQLite or a NULL answer: go ahead unlocked, as `ews_with_lock()` does.

The port is `People\Seats::within(string $limitKey, int $adding, callable $write)`, implemented by `Licensing\Data\LicensedSeats`:
- Off or observing: it calls `$write()` directly.
- Otherwise: check the mode, lock, count, write, and unlock in `finally`.

Where it is used:
- `EmployeeService::create()`.
- `EmployeeService::update()`, only when active goes from 0 to 1.
- `dw_save_worker()`, the single choke point for new and reactivated workers. That covers the admin, foreman, quick-add and API paths.

Count and insert happen inside one lock, with autocommit. With 49 of 50 seats taken and two admins adding at once, exactly one passes.

No import reservation is needed: the org and details imports never add or reactivate employees. `within()` takes a count, so a future bulk add can reserve it in one step.

Over the limit (after a plan change): existing rows stay, adding and reactivation are refused, and a notice is shown.

Messages:
- `seat_limit`: "Your plan allows %d active employees. Archive an employee, or ask to upgrade the plan."
- `busy`: "Someone else is adding an employee right now. Try again."
- `subscription`: "Adding employees is paused while the subscription is in limited mode."
- Daily workers: `worker_limit` and `busy`.

## 7. Plan features (5.4)

`FeatureLocks::forcedOff(?Licence, known)` returns the names the verified licence sends as `false` that also exist as `ews_feature_<name>`:
- `true` never forces a feature on.
- Names the licence does not send are untouched.
- The local-only switches (`dark_mode`, `features_tabs`, `insights_pulse`, `ramadan`) are never touched.

The hooks:
- Read: `pre_option_ews_feature_<name>` returns `'0'` when the feature is locked (memoized per request).
- Write: `pre_update_option_ews_feature_<name>` returns the old value, so the stored choice is kept and comes back when the plan allows the feature again.

Reads that bypass `get_option` are `whatsapp_on()` and `ramadan_on()`. Each gets `&& !$this->license_feature_locked(...)`. The `alloptions` filter is not used.

When the plan turns WhatsApp off, its normal "while off" clean-up runs.

The features page (classic and tabs layouts) shows the switch disabled, with "Not included in your plan". Settings Overview and its export mark locked features.

The Subscription page compares with the **stored** choice, and reads only the verified licence.

## 8. Notice bar (5.5)

A pure presenter, `src/Licensing/Notices.php`, does `build(Effective, counts, now, isAdmin)` and returns codes. The templates hold the words.

Codes:
- `due_soon`, `trial_ending`: admins only, within 7 days.
- `limited_unpaid`: admins and employees, with different texts.
- `suspend_soon`.
- `unconfirmed`, `unverified` / `first_overdue`, `first_wait`.
- `over_employees`, `over_workers`.
- The refusal one-liner (`wfo_sub`).
- Full-screen blocked and setup panels.

Where it shows:
- wp-admin: `all_admin_notices` priority 0 on plugin pages, plus the Dashboard for admins when the mode is not full or a warning applies.
- /app/: next to the existing notice.

There is no bar while observing.

**Mockups before UI** (`docs/mockups/subscription-enforce/`, Arabic and English):
1. wp-admin bars.
2. /app/ bars.
3. Blocked and setup panels.
4. Kiosk blocked.
5. Subscription page additions.
6. The features page lock.
7. The seat-limit messages.
8. The refusal one-liner.

## 9. `tools/new_company.sh` (5.6)

The flags are `--hq-url URL` and `--license-key-file PATH`, both or neither. Both are validated; the key file must hold 43 base64url characters.

What the script does:
- Installs the key as `$PRIVATE_DIR/hq-licence.key`, mode 600.
- Writes `WFO_HQ_URL` and `WFO_HQ_LICENSE_KEY_FILE`, plus `WFO_HQ_ENFORCE` and `WFO_HQ_START_MODE=setup` if questions 1 and 2 are approved.
- Runs one `ews_license_tick` and prints the result, never the key.

It lands after the scripts thread's PR, as three small hunks.

## 10. Pull requests (one branch, in order)

| # | Contents |
|---|---|
| 0 | This design and the mockups. |
| A | 5.2 + 5.1: effective mode, switches, Gate, cron policy, in-service checks, panels, refusal line, Subscription "applied" card, `ErrorMap` + OpenAPI, the boot-order move, version 3.31.198, and e2e for the four modes. |
| B | 5.3: capacity. |
| C | 5.4: feature locks. |
| D | 5.5: notice bars. |
| E | 5.6: script flags. |

Each PR is safe alone. A+B+C+D can be one PR if the owner prefers. E stays separate.

## 11. Edge cases and tests

**Edge cases:**
- `next_at == now`, `exp == now`, and `next_mode` equal to `mode`.
- Expiry before `next_at`.
- An outage while limited, full or blocked.
- Setup that never connects.
- Rotating the signing key id.
- `home` changed, payload edited, token corrupted.
- `since` missing, clock ahead.
- An action sent as an array, `_method`, batch requests, HEAD and OPTIONS.
- A limit of 0, a missing limit key, reactivation, archive.
- Daily-worker tables missing.
- The lock busy, SQLite.
- Offline presses arriving while blocked.
- Page caches.

**Unit tests:** EffectiveMode, Token stored, Policy (static scan of registrations and REST against `Routes::table()`), CronPolicy, Capacity, FeatureLocks, Notices, CheckBody `mode_applied`, EmployeeService with a fake seat port. Plus modules, layers, translations and OpenAPI.

**e2e** (`tests/e2e_licensing_enforce.py`, with the fake HQ mu-plugin extended):
- off; observe; full;
- limited: admin, app, REST, kiosk, daily workers, imports, cron;
- blocked; setup;
- `next_at` reached offline; `exp` passed;
- tampering; the first wait;
- capacity, with the parallel last-seat test and the lock-held test;
- features; notices.

## 12. Risks

1. Allowing too little breaks attendance. Mitigation: e2e per path, and the lists are data.
2. Allowing too much lets writes through. Mitigation: deny by default, plus the policy test.
3. Locking ourselves out. Verification failures go to limited, never blocked; the operator can remove the constants.
4. Shipping the placeholder key means nothing is enforced.
5. One Ed25519 check per request (memoized).
6. Request clocks frozen in limited catch up later.
7. Nested `GET_LOCK` needs MySQL 5.7 or later.
8. Future code that reads `alloptions` bypasses the feature lock. Mitigation: a grep test.
9. `remove_all_actions` on a gated hook.
10. Version clash with WFplugin.
11. Edit conflict in `new_company.sh`.
12. A corrupted token leaves a blocked site limited, not blocked (accepted).
13. Server clock errors.

## 13. Open questions for Ahmed (proposed defaults in brackets)

1. Separate switch `WFO_HQ_ENFORCE`, observe-only without it? [yes; new_company.sh sets it]
2. New company starts in setup; an existing company switched on with no licence gets full for 7 days, then limited? [yes]
3. Placeholder signing key means no enforcement, and a red warning? [yes]
4. Limited-mode calls:
   - Allow: manager presence check, face enrolment, offline device, password and theme, saved report views, foreman day sheet.
   - Deny: profile photo, emailing a report, admin day edit for daily workers, poll vote and kudos.
5. Blocked admin sees the Subscription page with an export card. [yes]
6. Blocked or setup REST refuses GETs too, except `/meta` and logout? [yes]
7. In limited:
   - Smart nudges and the sign-out reminder run.
   - The init upkeep runs in every mode.
   - Approval deadlines pause and catch up afterwards.
8. Employees see a neutral limited bar; the due-soon and trial bars go to admins only? [yes]
9. Warn 7 days ahead of the next mode? [7]
10. Audit Log row when the applied mode changes? [yes]
11. Hourly checks while not full, plus a check at `next_at`? [yes]
12. Employee limit applies to WP-CLI too? [yes]
13. Offline presses while blocked are not recorded, with a message? [yes]
14. Plan-locked features keep the admin's stored choice? [yes]
15. One version, 3.31.198, and one zip after the last merge? [yes]
16. An unverifiable saved licence goes limited, not blocked? [yes]
17. The Subscription page shows only the verified licence? [yes]
