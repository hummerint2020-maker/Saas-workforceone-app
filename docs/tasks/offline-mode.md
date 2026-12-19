# Design: Offline mode for the installed app (Phase 1 read offline + Phase 2 offline Sign In / Out)

Architect: read-only, on branch `claude/offline-reconnect` (3.31.182, PR #81 not merged yet). The main session should save this as `docs/tasks/offline-mode.md`. The release should go out after #81 is merged, because it builds on the reconnect code in `templates/pwa/service-worker.php` and `templates/pwa/offline.php`.

## 0. What exists today (the facts this design relies on)

- **The app is server-rendered.** It is one `[employee_app]` page with `?ews_view=` views (`trait-app-layout.php:52-90`). Sign In and Sign Out are forms posted to `admin-post.php` (`templates/app/time.php:106`). `time_event()` checks the nonce, then `record_time_event()` (`trait-attendance.php:57-95`), then `AttendanceService::record()`.
- **`AttendanceService` always decides for "now".** It reads the time only through `AttendanceContext` (`localTime`, `localMysql`, `unixTime`, `attendanceDay`, `windowOpen`, `windowBounds`, `schedule`, `events`). The helpers behind those call `current_time()` themselves: `attendance_day()` in `trait-attendance.php:37`, and `sign_in_window_bounds()`, `sign_in_window_open()` and `today_schedule_for_employee()` in `trait-work-time.php:38,177,194`. `working_hours($eid,$date)` and `sign_in_classification($at)` already take a date.
- **What `recordUnlocked()` already does.** It locks per employee, verifies after the insert ("first row wins"), supports an optional idempotency key (`ews_api_idempotency`), and hard-codes `source` as `app` or `qr` (`AttendanceService.php:166-170`).
- **Offline note (3.31.92) and its trust gap.** The `ewsPendingAttempt` note is kept in localStorage (`footer.php:117-145`). Its time is `serverMs` (page-load time) plus `performance.now()` elapsed, worked out by `SignInEvidence::offlineTime()`. `serverMs` is not signed, so a client can forge it. The note becomes an attempt with `not_reached`, never attendance.
- **The service worker today.** It precaches five static files. It serves the offline page for app navigations and for `admin-post` POSTs, and only when the offline screen is on (`service-worker.php`). Plugin asset fetches are served from the cache when they are there, but nothing new is put into the cache.
- **Face check: feasible offline, as a deferred server-side match.** face-api 0.22.2 and its models (about 7.4 MB under `assets/vendor/face-api/models`) run entirely in the browser (`workforce-one.js:203-210`). Only `/face/challenge` and `/face/verify` need the network. The match itself is server-side (`FaceMatch::matches` plus the `isReplay` check against recent descriptors, in `trait-frontend.php:50-90`). The enrolled template never leaves the server. Today the models are not precached, so the face check does not work offline.
- **Corrections.** These are their own switch (`ews_feature_corrections`). `cx_create` goes to `CorrectionRequests::create()` and then into the approval engine. `cx_finalize_rows` (`trait-corrections.php:495`) adds `ews_time_logs` rows with `source='correction'`. A closed payroll month is carried as an adjustment (`cx_payroll_carry`). The corrections table's `source` column is VARCHAR(10) and holds `employee` or `hr`.
- **Week lock does not lock attendance** (`trait-week-lock.php:9-13`).
- **Schema and Golden harness.** The `ensure_*_schema_once()` helpers skip when `ews_schema_is_current()`. So a feature that is switched on must call its `ensure_*_schema()` directly in the Features save, as Sign In Evidence does (`trait-features.php:272`). The Golden harness is in `tests/golden` (`expected.json` and `pages.json`).

## 1. Flows: what the employee and the manager see

### Phase 1: read offline
1. While online, every visit to a cacheable view stores a copy on the phone. The cacheable views are: Sign In/Out (`time`), Schedule, My requests, Leave (`vacation`, which shows the balance), My Profile and Notifications.
2. Offline, or when the server does not answer (same timeout as today), the app opens the saved copy. A top bar shows a grey "Offline · last updated Tue 9 Dec, 14:32".
3. Everything that sends is disabled and labelled "Needs internet": forms, buttons and request sheets. The only exceptions are Sign In and Sign Out, which follow Phase 2. A link to a view that has no saved copy opens the existing offline screen.
4. When the connection returns, the bar turns green ("Back online") and the page reloads live.
5. On Log out, everything saved on the phone is removed. Unsent presses are handled as in §5.6.

### Phase 2: Sign In / Out offline
1. **Pressing offline.** The employee presses Sign In. The app gets a GPS fix (high accuracy, up to 20 s, no cached position). If face sign-in is on and the models are on the phone, it runs the camera check (descriptor plus a small photo, with no server call). It then saves the press, signed with the device key.
   - Sheet shown: "Sign In saved on this phone at 08:55. It will be sent when you are back online. It is not recorded yet."
   - The Time page shows a "1 waiting to send" chip. The Sign Out button stays available and is queued the same way.
2. **Back online.** The phone sends the queue: on the `online` event, on app open, when the app becomes visible, every 60 s while the page is open, and through the service worker's Background Sync on Android. The server answers each press with an outcome, and the employee sees a toast or notification:
   - **Accepted:** "Your Sign In at 08:55 was recorded (offline)."
   - **To manager:** "Your Sign In at 08:55 was sent to your manager for approval: *location accuracy too low*." This creates a correction request in My requests, with the usual status.
   - **Refused:** "Not recorded: 6 Dec is not a working day for you." This is the same rule and wording as online. It is kept as an attempt.
   - **Duplicate:** nothing is shown. The press is removed silently.
3. **The manager.**
   - Presses that are accepted automatically appear in the time report, the CSV export and the day timeline with Source **"Offline"**, plus a details link: press time, arrival time, delay, each check passed, the map point and accuracy.
   - Presses sent to the manager arrive as an ordinary correction in My approvals and the Requests hub. They carry an "Offline" badge and an evidence panel showing the failed check(s) in plain words, the press time, delay, location, distance, accuracy, the face result and photo (when face photos are on), and the device.
   - The notification is the existing correction notice, with the title "Offline Sign In to review".
   - Approving adds the event with Source "Offline" and keeps the `correction_id`.

## 2. Data model and upgrade path

All tables and columns below are created only by `ensure_offline_mode_schema()`. It is called from the Features save when the switch turns on, and from `maybe_upgrade_schema()` when the option is on. While the switch is off, nothing is created.

**`{prefix}ews_offline_devices`** (one per browser install and user)
- `id`, `user_id`, `employee_id`, `device_uuid CHAR(36)`
- `public_key TEXT` (SPKI, base64), `alg VARCHAR(10)` (`ES256`)
- `label VARCHAR(190)` (from `DeviceLabel`)
- `created_at`, `last_contact_at DATETIME`, `last_contact_doc CHAR(36)`, `last_contact_perf BIGINT`
- `revoked_at DATETIME NULL`, `revoked_reason VARCHAR(30)`
- `UNIQUE(user_id, device_uuid)`, `KEY(employee_id)`

**`{prefix}ews_offline_presses`** (one row per press: the evidence and the decision)
- **Identity:** `id`, `user_id`, `employee_id`, `device_id`, `press_uuid CHAR(36)`, `event_type VARCHAR(20)`
- **Time:** `press_at DATETIME` (site-local, computed), `press_unix BIGINT`, `work_date DATE`, `received_at DATETIME`, `delay_s INT`
- **Clock evidence:** `anchor_server_ms BIGINT`, `anchor_doc CHAR(36)`, `press_doc CHAR(36)`, `mono_ms BIGINT`, `wall_ms BIGINT`, `phone_press_ms BIGINT`, `phone_upload_ms BIGINT`, `skew_anchor INT`, `skew_upload INT`
- **Location:** `latitude DECIMAL(10,7)`, `longitude`, `accuracy FLOAT`, `location_ts BIGINT`, `distance_meters FLOAT`, `location_status VARCHAR(20)`, `integrity_status`, `integrity_reason`
- **Face:** `face VARCHAR(20)` (`not_required|matched|failed|replay|missing`), `photo_key VARCHAR(64)`
- **Checks:** `checks TEXT` (JSON: each check with its value, limit and pass)
- **Outcome:** `decision VARCHAR(20)` (`processing|auto|manager|waiting|refused|duplicate|invalid`), `reason VARCHAR(40)`
- **Links:** `time_log_id`, `correction_id`, `depends_on` (press id)
- **Request:** `ip_address`, `device VARCHAR(190)`, `created_at`
- `UNIQUE(user_id, press_uuid)`, `KEY employee_month(employee_id, decision, work_date)`, `KEY(decision, created_at)`

**`ews_time_logs`**
- No new column. `source` is added if it is missing; the same ALTER as `ensure_corrections_schema`.
- New value: `source='offline'`, for both automatic presses and approved offline corrections. The latter also keep `correction_id`.

**`ews_attendance_corrections`**
- No new column. New value: `source='offline'`.

**Retention.** Presses are kept like sign-in attempts: the `attempt_days` setting, or 90 days when attempts are off. Photos follow the face-photo days. Cleanup is a new step in the existing daily evidence cleanup, and it runs only when the switch is on.

### On the phone (IndexedDB database `wfo-offline`, plus Cache Storage)
- **`keys`**
  - The device's ECDSA P-256 private key, as a non-extractable `CryptoKey`.
  - An AES-GCM key, also non-extractable, used to encrypt the face descriptor and photo at rest.
  - `device_uuid` and `device_id`.
- **`anchor`**: the latest signed anchor (§5.2) and the `doc_id` it was taken in.
- **`queue`**: presses, at most 20. Each press holds its payload, signature and status (`saved|sending|sent|failed`) and is removed once the server has answered.
- **`session`**: `{user, rendered_at}`, for the service worker's user check.
- **Cache Storage**
  - `wfo-pages-u{uid}`: the page copies.
  - `wfo-face-v{ver}`: face-api and the models. This cache exists only when face sign-in and offline mode are both on.

### Upgrade and downgrade
- Turning the switch off keeps the tables and the data. New presses then fall back to the 3.31.92 behaviour (§5.9).
- Uninstall drops both tables (`uninstall.php`).

## 3. Settings and the Features block

One option, `ews_offline_mode`. It is written only when it changes, and audited as `offline_mode_update` with a summary.

| key | default | bounds | meaning |
|---|---|---|---|
| `enabled` | 0 | 0/1 | the one switch for Phase 1 and Phase 2 |
| `max_delay_hours` | 12 | 1–72 | the longest allowed time between press and arrival for automatic acceptance |
| `monthly_cap` | 8 | 0–31 (0 = never automatic) | automatic offline acceptances per employee per work-date month |

Engineering constants live in `OfflinePressRules`. They are listed in the open questions in case the owner wants them as settings:
- accuracy ≤ 100 m (`LocationAssessment::MAX_ACCURACY_METERS`)
- clock drift tolerance: max(90 s, 1% of the elapsed time)
- GPS fix age ≤ 120 s
- queue ≤ 20 presses
- page copies older than 14 days are dropped

**Features block** (Features → Installed App, below Offline screen). Mockup required.
- Switch "Offline mode (read offline + Sign In / Out offline)", with the two number fields and a help text.
- Dependency note: "Needs the Offline screen and Attendance Corrections on."
- The validate step `offline_mode_features_validate($post)` refuses to turn the switch on, with `features_error=offline_mode_needs`, while either of those is off. (Whether that dependency is right is open question Q1.)
- `offline_mode_features_save($v)` calls `ensure_offline_mode_schema()` when the switch turns on.

## 4. Phase 1: how the caching works

**Server (only while on).** `render_app_view()` sets the response headers below. While off, it sends nothing new.
- `X-WFO-Offline-User: <uid>` on every app response. It is `0` on the login and logged-out page.
- `X-WFO-Offline-Copy: 1` only for the whitelisted views: `time, schedule, requests, vacation, profile, notifications`, and `dashboard` if the owner wants it (Q9). The whitelist is `OfflineMode::PAGES`.
- In the page: `<!--wfo-offline-copy-->` and `data-wfo-rendered="<ISO server time>"`.
- Never on any money page: `pay`, `payout`, advances, approvals or admin views.

**Service worker.** These additions are inside `<?php if ($offline_mode): ?>`, so while off the output is byte-identical.
- **Navigations to `APP_PATHS`** use network-first with the existing `OFFLINE_WAIT`.
  - On a 200 that carries `X-WFO-Offline-Copy: 1`, the worker stores a clone in `wfo-pages-u{uid}`. The key is normalised to the path plus `ews_view` only; `time_success`, `time_error` and other parameters are stripped.
  - If `X-WFO-Offline-User` differs from the stored session user, every `wfo-pages-*` cache is deleted first. If it is `0`, they are deleted and nothing is stored.
  - On a network failure, a 5xx or a timeout, the worker serves the saved copy for that view, if one exists for the current session user. It replaces `<!--wfo-offline-copy-->` with `<script>window.WFO_OFFLINE_COPY=1</script>` and keeps all headers. If there is no copy, it serves the offline page, as today.
- **POST to `admin-post.php`** keeps today's behaviour. Phase 2 presses never reach it, because the page intercepts them.
- **Precache.** The precache adds `offline-mode.js` and `time.js`. When face sign-in is on, it also adds face-api and the models into `wfo-face-v{ver}`. That fetch is done in `install`, and its failure never blocks the install.
- **`message` handler**: `{type:'wfo-purge'}` deletes the page caches. The footer sends it on logout.
- **`sync` handler** (`wfo-presses`): sends the queue from IndexedDB (§5.7).

**Page (`assets/js/offline-mode.js`, enqueued only while on).**
- When `WFO_OFFLINE_COPY` is set, the script shows the "last updated" bar, built from `data-wfo-rendered`.
- It disables every `form`, `button[type=submit]` and `[data-wfo-sends]`, except the Sign In and Sign Out forms, and adds "Needs internet".
- It intercepts link clicks to views that are not saved and shows the offline screen.
- On `online`, it reloads.

**Size and privacy.**
- At most 7 page copies for one user. Each is typically 50–250 KB, so about 2 MB.
- The face cache is about 8 MB.
- The app calls `navigator.storage.persist()` and shows the storage state on My Profile → This device (mockup).
- Copies are per user and cleared on user switch, on deliberate logout and on session-expired detection.
- Offline, on a shared phone, the last user's copies are visible to whoever holds the phone. That is open question Q7, including a per-user opt-out ("Don't keep my pages on this phone").
- Nothing from the admin area or about money is cached.

## 5. Phase 2: offline Sign In / Out

### 5.1 Device key (replaces nonces for the queued press)
- On the first online app page while the switch is on, `offline-mode.js` creates the key pair with `crypto.subtle.generateKey({name:'ECDSA',namedCurve:'P-256'}, false, ['sign'])` and keeps it in IndexedDB.
- It sends the public key to `admin-post.php?action=ews_offline_device` (cookie, nonce `ews_offline_device`). The server stores it and returns `device_id`. Audit: `offline_device_registered`.
- **Revocation.**
  - On deliberate logout, the logout link first calls `ews_offline_device_revoke`.
  - On password change, reset or user deletion, through hooks next to `api_on_password_set` and the others in `trait-api-auth.php:686-701`.
  - When the employee is made inactive.
  - When another device registers, if one device per employee is chosen (Q4).
  - Audit: `offline_device_revoked`.
- **If WebCrypto ECDSA is not available** (very old iOS), the device cannot queue presses. The Sign In button offline shows "Needs internet on this phone", and the 3.31.92 attempt note is used as today.
- **What the signature proves.** It binds a press to an enrolled install of that user, and it stops forgery from another device, a replay, or a cross-site request. It does **not** prove the payload is honest: any script on the page can use the key. See §8.

### 5.2 Trusted time (the server anchor)
- **The anchor.** Every online app page carries a server-signed anchor:
  - `{uid, device_id, server_ms, doc_id, exp}` plus `sig = HMAC-SHA256(wp_salt('auth').'|wfo-offline', …)`
  - `doc_id` is a random UUID created by the page script at load. The anchor is fetched by POST from the page, so that it is bound to that document.
- **Refresh.** While the page is open and online, the script refreshes the anchor every 5 minutes and on `visibilitychange` to visible, through `ews_offline_anchor` (cookie auth, signed by the device key).
  - Each refresh sends `(doc_id, performance.now(), Date.now())`. The server stores them as `last_contact_*` on the device.
- **At the press**, the phone records `{anchor, press_doc=doc_id, mono_ms = performance.now() at press − performance.now() at anchor, wall_ms = Date.now() at press − Date.now() at anchor, phone_press_ms}`.
- **At upload**, the phone adds `phone_upload_ms`.

**On arrival, the server computes the following (pure, `OfflinePressRules::time()`).**
- The anchor's HMAC is valid, `uid` matches, `device_id` matches. If not → `invalid`, nothing is recorded, audit `offline_press_invalid`.
- `T = anchor.server_ms + mono_ms` (Unix). T must fall within `[anchor.server_ms, received]`; otherwise `time_unproven`.
- **"Time consistent"** means all of the following hold:
  - (a) `press_doc == anchor.doc_id`. This is the same page life: no restart, no reload, the app not killed.
  - (b) `|wall_ms − mono_ms| ≤ max(90 000, 0.01·mono_ms)`. The phone clock was not moved, and the phone did not deep-sleep long enough to stop the monotonic clock.
  - (c) `|skew_upload − skew_anchor| ≤ 120 s`, where `skew = phone_ms − server_ms`. The clock was not moved and moved back.
  - (d) `mono_ms ≤ max_delay`.
  - (e) The device had no server contact after T, apart from contacts within 5 minutes before this upload. Otherwise `was_online`: the device was not really offline. It is checked with `last_contact_at`.
- **Conservative pick.** With (a)–(c) true, the time kept is the less favourable of the two clocks: for a Sign In, the later of `anchor+mono` and `anchor+wall`; for a Sign Out, the earlier.
- If any of (a)–(e) fails, the reason is `time_unproven`, `clock_changed`, `restarted` or `was_online`, and the press goes to the manager. For the manager, the time shown is `anchor+mono` with a clear "time not proven" note, and `phone_press_ms` is shown as well.

**Device restart.** Browsers cannot read the boot time. A restart, a crash, the app being swiped away or a reload always gives a new `doc_id`, so (a) catches it. A long deep sleep is caught by (b). Both are sent to the manager, never refused.

### 5.3 Location rules (reuse)
- `LocationAssessment::integrity()` is called with `nowTs = T`, and its timestamp check is against T instead of now.
- The geofence and branch choice are the same code in `recordUnlocked()` (`geofence`, `BranchRules::pick`), as of T.
- Impossible movement is checked against the last located event before T.
- **Location sound** means:
  - integrity is `verified`, so accuracy ≤ 100 m and the fix is fresh (`|location_ts − phone_press_ms| ≤ 120 s`);
  - and, when the day's status requires a location and a site applies, `location_status == inside`.
  - This applies to both Sign In and Sign Out. That is stricter than online Sign Out, which does not require inside. Owner check: Q5.
- No position at all goes to the manager.

### 5.4 Face check offline (feasible)
- If face sign-in is on, the press holds the descriptor and the small photo, encrypted at rest with the AES key and deleted after sending.
- On arrival, the server:
  - matches with `FaceMatch::matches(threshold)`;
  - checks `isReplay` against the enrolled template and the recent descriptors;
  - on a match, calls `face_remember()` and keeps the photo with the event (`setPhoto`);
  - on a mismatch or replay, goes to the manager. It does not count toward the 5-in-10-minutes lockout, which applies to live tries only. It keeps a `face_failed` attempt when attempts are on, and audits `face_replay` as today.
- If the models are not on the phone (evicted, or a first install offline), the face result is `missing` and the press goes to the manager.
- There is no challenge offline. The replay check plus the single-use `press_uuid` cover replay.
- A tampered client can submit any descriptor, but online has the same limit, so nothing is lost compared with today.

### 5.5 The server's decision
This is `OfflinePressService::receive()`. It runs under `ews_with_lock('offline_press_'.$eid)`, and then `AttendanceService` takes its own employee lock.

1. **Validate.**
   - The user is logged in.
   - The device exists and is not revoked; the signature verifies with `openssl_verify` on the SPKI. WebCrypto's raw r||s signature is converted to DER.
   - The anchor is valid.
   - Failure → `invalid` (HTTP 200 so the phone drops it), audit.
2. **Idempotency.** `INSERT … decision='processing'` on `UNIQUE(user_id, press_uuid)`.
   - If the row exists, return its stored outcome. If it is still `processing` and less than 60 s old, answer 409 `in_progress` and the phone retries.
   - One press is one row, whatever the number of retries or channels (page plus Background Sync).
3. **Order.** Within one upload, presses are processed sorted by `press_unix`.
4. **Rules as of T.** These go through `AttendanceService::recordAt()` (§6). They are the same `SignInRules` as online, with the day, window, schedule, events, holiday and attendance switch all taken at T.
   - **`refused`** (kept as an attempt; the employee is told the online message): `attendance_disabled`, `no_employee`, `general_leave`, `not_working_day`.
   - **`refused`, only when the time is proven** (as online): `too_early` and `too_late`. When the time is not proven, these go to the manager.
   - **Sign In when a Sign In already exists:**
     - the press is later → `duplicate`;
     - the press is earlier → `manager`, as a correction of type `time`, target `sign_in`. `earlier_needs_hr` applies as usual.
   - **Sign Out when a Sign Out already exists:**
     - the press is earlier → `duplicate`;
     - the press is later → `manager`, as a correction of type `time`, target `sign_out`.
   - **Sign Out with no Sign In:**
     - if an offline Sign In press of that day is `manager` or `waiting` → `waiting`, with `depends_on`;
     - if there is no Sign In at all → `waiting` until `T + max_delay`, in case the Sign In arrives (for example from a second device). At expiry, a cron step (in the existing 5-minute corrections tick) turns it into the manager path, as a correction that has only a Sign Out (Q6).
   - **Sign Out while a break is open** at T → `manager`.
5. **Automatic acceptance** requires all of the following:
   - time consistent (§5.2);
   - location sound (§5.3);
   - face `matched` or `not_required`;
   - `delay_s ≤ max_delay_hours`;
   - the count of `auto` presses this work-date month is below `monthly_cap`, counted under the lock;
   - the work-date month is not closed in Payroll (`payroll_closed_months`);
   - no pending correction for that day and event;
   - the device is not revoked.

   If all hold: insert through `recordAt()` with `source='offline'`. Then `decision=auto`, `time_log_id`, and audit `offline_press_auto`, with the evidence summary in the same style as `time_sign_in`.
6. **Otherwise, the manager path.** `CorrectionRequests::create($emp, $in, 'offline', null, $uid)` is called with:
   - type `in`, `out`, `day` (when a Sign In and a Sign Out of the same day both fail in one upload, or when the Sign In was waiting) or `time`;
   - time H:i from the press time;
   - an automatic reason text, for example "Offline Sign In 08:55, arrived 10:12. Not accepted automatically: location accuracy 240 m (limit 100 m)."
   - The press then gets `decision=manager` and `correction_id`, with audit `offline_press_manager`.
   - The notification and approval engine are unchanged. The title is "Offline Sign In to review".
7. **After a correction is decided.** A hook at the end of `cx_finalize_after` and `cx_after_rejected` re-runs the `waiting` presses that `depends_on` it:
   - approved → each waiting Sign Out is decided again, automatically if it is sound;
   - rejected → each waiting Sign Out goes to the manager as an `out` correction only if a Sign In now exists; otherwise it is kept as `refused` with reason `no_sign_in`, and the employee is told.
8. **The answer** to the phone, per press: `{press_uuid, outcome, message, at}`. The phone shows it and removes the press.

**What `source='offline'` does to `CorrectionRules`.** This is a new branch, kept small:
- It bypasses `type` enabled, `deadline`, `pending`, `photo` and `reason`, which is generated.
- It counts toward the employee's correction `monthly_limit` or not, depending on Q3. The default proposal is not to count it: `monthCount` gets `AND source<>'offline'` only when the switch is on.
- `no_work` cannot occur, because those cases are refused in step 4.
- `cx_finalize_rows` writes `source = $c->source==='offline' ? 'offline' : 'correction'`.
- With the switch off, no offline corrections exist, so the output is identical.

### 5.6 Ordering and state edge cases
- **Payroll month closed for that day** → manager. The existing `cx_payroll_carry` moves the difference to the next open month.
- **A day already corrected** → the corrected events are live and step 4 applies (duplicate, or a `time` correction).
- **A pending employee correction for that day** → manager (`pending_correction`). The manager sees both.
- **Week locked** → not relevant, because attendance is not locked.
- **The day became a leave or holiday after the press, before arrival** → refused at T, as `not_working_day` or `general_leave`. If it changes later, while the correction is pending, the existing `cx_should_close` rule closes the correction.
- **Overnight shift** → `attendance_day` is resolved as of T with the shift open on the day before, the same `ShiftDay::resolve`.
- **Log out with unsent presses** → the logout link first tries to send for 3 s. If presses are still unsent, a confirm dialog appears: "1 Sign In not sent yet. If you log out now it is lost. Stay / Log out anyway" (mockup). After logout: purge the page caches, clear the IndexedDB `queue`, `anchor` and `session`, and revoke the device.
- **Session expired** (not a deliberate logout) → the queue is kept and sent after the same user logs in again, as in 3.31.118. A different user logging in clears the queue and audits `offline_press_dropped_user_switch`.

### 5.7 Platform limits
- **Android (Chrome, installed PWA).** Background Sync (`registration.sync.register('wfo-presses')`) sends the queue when connectivity returns, even with the app closed. The service worker reads IndexedDB and POSTs with cookies. The server needs no nonce, because the device signature plus an `Origin` check plus the `X-WFO-Offline: 1` header (which forces a CORS preflight) cover cross-site requests. Retries are limited by Chrome; the page flush is the backup.
- **iOS (installed PWA).**
  - There is no Background Sync and no periodic sync. Presses go only when the app is opened. Within 12 hours, an employee who never reopens the app ends up on the manager path through the delay check.
  - The page says so in the saved sheet: "Open the app when you are back online."
  - Home-screen apps are exempt from Safari's 7-day storage deletion, but Cache and IndexedDB can still be evicted under storage pressure. The app calls `persist()` (best effort). A lost queue means nothing reaches the server, as today.
  - Storage in Safari and in the installed app is separate.
- **GPS offline** works (GNSS). A cold fix without assisted GPS is slower and often less accurate than 100 m, which leads to manager reviews. This is expected in the first weeks; see risks.
- **`performance.now()`** may stop during deep sleep (monotonic clocks without suspend time). The design never trusts mono alone: check (b) catches the difference and sends the press to the manager. Real-device behaviour must be checked on at least one Android and one iPhone before release (in the test list).

### 5.8 Kiosk / QR
Out of scope. `presence_qr_signin` and kiosk forms are disabled offline with "Needs internet". Breaks (start and resume) are also "Needs internet".

### 5.9 Switch off while phones hold presses
- `offline-mode.js` is no longer served, but an old copy may still run and send.
- The receive endpoint answers `{outcome:'off'}` and turns the press into a 3.31.92 `not_reached` attempt when attempts are on, and drops it otherwise. The phone clears it either way.
- The SW update (the revision changes) removes the page caches and the face cache.

## 6. Files and functions

**New (pure / src)**
- `src/Settings/OfflineMode.php`: `config()`, `fromPost()`, `summary()`, `PAGES`, `revision()`.
- `src/Attendance/OfflinePressRules.php` (pure):
  - `time(array $p, int $received, int $maxDelay): array` (at, sure, reasons[])
  - `locationSound(...)`, `faceState(...)`
  - `decide(array $facts): array{decision,reason,checks}`
  - `correctionInput(...)`, which maps presses to correction type and times
  - `reasonText()`
- `src/Attendance/OfflinePressService.php`: `receive()`, `resolveWaiting()`, `expireWaiting()`, with ports `OfflinePressSite` (anchor verify, signature verify, face verify, payroll closed, notify, audit).
- `src/Attendance/Data/OfflinePressStore.php`, `WordPressOfflinePressStore.php` (`claim`, `find`, `finish`, `autoCount`, `waitingFor`, `expiredWaiting`, `deleteBefore`).
- `src/Attendance/Data/OfflineDeviceStore.php`, `WordPressOfflineDeviceStore.php`.
- `src/Support/EcdsaVerify.php`: raw-to-DER conversion and `openssl_verify`.
- `Services` and `trait-services.php`: `offlinePresses()`, `offlineDevices()`, `offlinePressService()`. Register these in `modules.json` and `check_layers`.

**New (WordPress)**
- `includes/trait-offline-mode.php`:
  - `offline_mode_settings()`, `offline_mode_enabled()`, `ensure_offline_mode_schema()`
  - endpoints `offline_device_register` / `_revoke`, `offline_anchor`, `offline_press_receive`
  - `offline_mode_app_config()` for the footer, `offline_mode_headers($view)`
  - `offline_mode_features_validate()` / `_save()`, `offline_mode_cleanup()`
  - hooks for password changes and logout
- Register in `employee-schedule-manager.php`: `admin_post_ews_offline_device`, `admin_post_ews_offline_device_revoke`, `admin_post_ews_offline_anchor`, and `admin_post_ews_offline_press` plus its `nopriv` variant. The `nopriv` variant only answers 401 so the phone keeps the press.
- `assets/js/offline-mode.js`: IndexedDB, keys, anchor refresh, intercepting the Sign In / Out submit when offline or when the request fails before reaching the server, the GPS and face capture call (reusing the face module's capture through an exported helper in `workforce-one.js`), the queue, flush, UI states, read-only mode for saved copies, and the logout guard.

**Changed (each change does nothing while off)**
- `AttendanceCommand`: `?int $at` (local timestamp) and `?string $source`. `fingerprint()` is unchanged when both are null.
- `AttendanceService`:
  - `recordAt(AttendanceCommand)`, which uses a context built with `attendance_site_at($at)`.
  - `recordUnlocked`: `'source' => $cmd->source ?? ($cmd->qrKiosk ? 'qr' : 'app')`. The audit text gets `/ offline` only when `source` is offline.
  - The parity test must stay green.
- `trait-attendance.php`: `attendance_site_at($at)`, which overrides `localTime`, `localMysql`, `unixTime`, `attendanceDay`, `schedule`, `events`, `windowOpen`, `windowBounds` and `generalLeave`. Also `attendance_day($eid,$at=null)`, with the cache key including `$at`.
- `trait-work-time.php`: `sign_in_window_bounds($eid,$at=null)`, `sign_in_window_open($eid,$at=null)`, `today_schedule_for_employee($eid,$at=null)`. The default `null` gives today's behaviour.
- `LocationAssessment::integrity`: no change; it is called with `nowTs = T`.
- `CorrectionRules::check` and `plan`: the `offline` source branch. `CorrectionRequests::create`: accepts `'offline'`, which takes the employee path through the approval engine.
- `trait-corrections.php`:
  - `cx_finalize_rows`: the `source` line.
  - `cx_finalize_after` and `cx_after_rejected`: call `offline_press_after_correction($c, $approved)` only when on.
  - `cx_evidence`: adds `offline` (the press rows) when on.
  - `cx_month_count`: Q3.
  - The card and sheet templates get the "Offline" badge and evidence panel.
- `trait-time-report.php:232`: `time_source_label` gets `'offline'=>'Offline'`, plus the press-details link in the report, the CSV and `evidence_timeline`.
- `trait-signin-evidence.php`: `evidence_offline_report()` delegates to the press service when on. `evidence_app_config()` and the footer's 3.31.92 note are skipped when on, so there is no double record. Cleanup gets the press step.
- `trait-pwa.php` `pwa_sw_route` and `pwa_footer`: pass `offline_mode` config. Only when it is non-empty does `templates/pwa/service-worker.php` get the new block (§4), and the footer add `<script src=offline-mode.js>` plus `window.WFO_OFFLINE`.
- `src/Pwa/Manifest::serviceWorker`: unchanged signature. The offline-mode additions to the precache list are passed separately, so the cache name and the list are identical while off.
- `trait-app-layout.php` `render_app_view`: `offline_mode_headers($view)`, plus a marker in `templates/app/layout.php`, only when on.
- `templates/admin/features.php`: the block. `trait-features.php`: validate and save calls.
- `trait-schema.php` `maybe_upgrade_schema`: `if(offline_mode_enabled()) ensure_offline_mode_schema()`.
- `uninstall.php`: drop the two tables and delete the option.

**Audit rows**
- `offline_mode_update`
- `offline_device_registered`, `offline_device_revoked`
- `offline_press_auto`, `offline_press_manager`, `offline_press_refused`, `offline_press_duplicate`, `offline_press_invalid`, `offline_press_waiting_expired`
- `offline_press_dropped_user_switch`
- `offline_cap_reached` (once per employee per month)

**Notifications**
- To the manager: the existing correction notice, with the offline title.
- To the employee, one per press outcome when it was not seen live:
  - "Sign In 08:55 recorded (offline)"
  - "… sent to your manager: {reason}"
  - "… not recorded: {rule}"
- Through `notify()` with the `attendance` type. Push follows the existing settings.

## 7. Abuse scenarios and how each is handled

| Scenario | Handling |
|---|---|
| Changing the phone clock | Time is taken from the server anchor plus monotonic elapsed. A moved clock fails (b) or (c) → manager. The phone clock is never the recorded time. |
| Forging `server_ms` | The anchor is HMAC-signed by the server → `invalid`. This fixes today's gap. |
| Modified client claiming a smaller elapsed (earlier Sign In) | **Cannot be fully prevented.** The time is bounded to `[latest server contact, arrival]` by the signed anchor and the `last_contact` check (e). The monotonic chain is checked up to the last 5-minute refresh. The conservative clock pick, the 12 h delay, the cap of 8 per month, the "Offline" mark in every report and the details panel leave the rest visible to the manager. See Q2. |
| Fake GPS (mock location) | Not detectable in a browser, the same as online. Accuracy, fix age and impossible movement are still checked, the cap applies, and the map is in the details. |
| Replay of a captured press | The signature covers `press_uuid`, and `UNIQUE(user, press_uuid)` → stored outcome. |
| Airplane mode on purpose to dodge the geofence | GPS works in airplane mode; the location is still required. |
| Airplane mode on purpose to dodge the time window | The window is evaluated at the proven T. Unproven → manager, never automatic. |
| Airplane mode on purpose to dodge the face check | Deferred server match, or manager if the face check is missing. |
| Pressing offline at home, sending later | Location fails → manager. |
| Online briefly after the press but holding the press | (e) `was_online` → manager. |
| Two phones | Each must be a registered device of that user (Q4: one or several). Conflicting presses: the earliest Sign In wins (first-row-wins plus the duplicate rules); others are duplicates or `time` corrections. |
| Colleague with the password on their own phone | They must register a device, which is audited and visible. This is the same trust as online. |
| Shared phone, other user | The press belongs to `user`, the server checks the session user, and on a user switch the queue is cleared and audited. |
| Flooding | The queue holds at most 20 presses. The server applies the cap per month. Presses refused as `invalid` cost one row each and are rate-limited by the existing `ews_api_rate_limits` (30/hour per user). |
| Turning off the monotonic chain by reloading | That gives a new `doc_id` → manager, never automatic. |

## 8. Risks
1. **The time is bounded and cross-checked, not proven.** A determined user with a modified client can choose a press time within the offline window. The owner must accept this or tighten it (Q2).
2. **Automatic rate may be low on iPhone.** The app being killed in the background or restarted gives a new `doc_id`, which goes to the manager. This could make manager load higher than expected. A pilot is advised (Q8).
3. **Biometric data on the phone.** The descriptor and photo are kept, encrypted, until they are sent. This is a legal/privacy point (Q10).
4. **The `AttendanceService` change touches the core attendance path.** The `$at` defaults must keep `e2e_attendance_parity` and Golden identical.
5. **Service worker bugs can break the app for everyone while on.** All new handlers are wrapped in try/fallback-to-network. Turning the switch off changes the revision, so phones fetch a clean worker.
6. **About 8 MB of face models on the phone.** Precaching can fail on weak networks; the result is "face missing" → manager.
7. **Cached HTML contains stale nonces and content.** Forms are disabled; a copy older than 14 days is not shown.
8. **Dependency on PR #81 (3.31.182).** Merge it first.
9. **The ECDSA signature format differs between WebCrypto and OpenSSL.** It needs unit tests with known vectors.

## 9. Tests
**Unit (`tests/unit`)**
- `OfflineMode` config, bounds and fromPost.
- `OfflinePressRules::time`: same document, drift at the boundary (89/91 s, 1%), clock moved back or forward, a restart, an anchor in the future or past, delay at 12 h ± 1 s, `was_online`, the conservative pick for in and out.
- `OfflinePressRules::decide`: every refusal and manager reason, the cap at 7, 8 and 9, cap 0, a closed month, a pending correction, Sign Out waiting.
- `locationSound`: accuracy 100/101, fix age, not inside, no site, status without location.
- `faceState`.
- `correctionInput` mapping to `in`, `out`, `day` and `time`.
- `EcdsaVerify` vectors.
- `CorrectionRules` `offline` source branch.
- `AttendanceCommand::fingerprint` unchanged when `at` and `source` are null.

**e2e (Python)**
- New `tests/e2e_offline_mode.py`:
  - switch off: no tables, no headers, the SW and footer byte-identical, the endpoints answer `off`;
  - validate refuses when the dependencies are off;
  - device register and revoke (logout, password change);
  - anchor HMAC;
  - automatic Sign In, then automatic Sign Out → two `source=offline` rows, classification correct for T;
  - each manager reason creates a correction with `source=offline`; approval writes `source=offline` and the payroll carry for a closed month;
  - rejection and the waiting Sign Out resolution;
  - the same press twice in parallel → one row;
  - Sign Out arriving before Sign In;
  - press earlier than an online Sign In → a `time` correction with HR when `earlier_needs_hr`;
  - not working day → refused attempt;
  - cap under concurrency (two uploads at once at count 7 → exactly one automatic);
  - user switch drops the queue;
  - switch off with a press in flight → `not_reached` attempt.
- Extend `e2e_corrections.py` (`offline` source excluded from the limit per Q3), `e2e_time_report.py` (Offline label and CSV), `e2e_signin_evidence.py` (no double record while on), `e2e_attendance_parity.py` (`recordAt` with `at = now` equals `record`), `e2e_features.py`, `e2e_pwa.py`, `e2e_offline_screen.py`, `e2e_schema.py` and `e2e_timezone.py` (T across midnight in a +03:00 site, overnight shift).
- Face: a deferred match, a replay of the enrolled template → manager, and no lockout counter change.

**Chromium browser tests** (`tests/offline_mode_browser.js`, Playwright with `context.setOffline(true)`; geolocation and fake camera with `--use-fake-device-for-media-stream`)
- Saved copies open offline with the "last updated" bar; forms are disabled; an unsaved view shows the offline screen; logout purges the caches and IndexedDB; a user switch purges.
- Offline press: the queue holds one signed press; going online flushes it; the toast appears; the server has an `offline` row.
- `page.clock`: install a fake clock and move `Date` while `performance.now` keeps running → manager.
- Reload offline, then press → manager (`restarted`).
- Background Sync: the service worker `sync` event fires with the page closed, in Chromium.
- No new console errors with the switch off (`browser_smoke.js`).

**Golden**: run `tests/golden/run.py` with the switch off → `expected.json` unchanged (no new pages, options, SQL or output).

**Manual on real devices** before release: one Android/Chrome and one iPhone, installed PWA. Check the monotonic behaviour across screen lock, 30 minutes and 2 hours; GPS accuracy offline; and storage persistence.

**Checks**: phpstan, phpcs, `check_modules`, `check_layers`, `check_translations`, `check_message_catalog`.

## 10. Implementation order inside the release
1. Settings class, Features block (behind the mockup), validate and save, schema, uninstall, and the Golden-off test first.
2. The `$at` plumbing in the work-time and attendance helpers, `AttendanceCommand` `at` and `source`, `recordAt`, plus the parity tests.
3. Pure `OfflinePressRules` and `EcdsaVerify`, with unit tests.
4. Stores, `OfflinePressService`, device and anchor endpoints, the receive endpoint, the corrections `offline` source, finalize hooks, waiting-press expiry in the tick, notifications and audits.
5. Reports: label, CSV, timeline, the correction evidence panel and badge.
6. Service worker block (Phase 1 pages and purge, then the face precache and `sync`).
7. `offline-mode.js` (read-only mode, then the queue, keys, anchor, flush, logout guard), plus the footer wiring and switching off the 3.31.92 note while on.
8. Browser tests, a real-device check, then the review brief (money: payroll carry and the cap; permissions: devices and the correction routing; concurrency: idempotency and the cap lock; upgrade: schema on, then off).

## 11. Mockups needed (`docs/mockups/offline-mode/`)
1. Features → Installed App → Offline mode block, including the dependency error.
2. A saved page offline (Schedule) with the "last updated" bar and "Needs internet" buttons. A variant for My requests, Leave balance, My Profile and Notifications.
3. The Time page offline: the Sign In flow sheets (getting location, face check, "Saved on this phone, not recorded yet"), the "1 waiting to send" chip, and "face check not available offline".
4. The Time page back online: the sending state and the three outcome toasts (recorded, sent to manager with reason, not recorded).
5. The logout guard dialog with unsent presses.
6. My Profile → This device: offline storage, the device registered, persistence state.
7. Manager: the correction card in My approvals and the Requests hub with the Offline badge and evidence panel (checks list, map, delay, face photo).
8. wp-admin Sign In/Out report: the Offline source, the press details modal, the day timeline entry.
9. Employee notification texts (in-app and push).

## 12. Open questions for the owner
- **Q1.** Offline mode needs Attendance Corrections (the manager path) and the Offline screen. Should turning it on require both (the proposal), or turn them on with it?
- **Q2.** A modified app can choose a press time between its last server contact and its arrival; this cannot be fully proven in a browser. Is that acceptable with the cap and the "Offline" mark? Or should automatic acceptance also need the press to be within N hours of the last server contact (for example 2 h)?
- **Q3.** Does an offline press sent to the manager count toward the employee's monthly correction limit (default 3)? Proposal: no, it has its own cap.
- **Q4.** One phone per employee for offline presses, where a new phone replaces the old one, or several?
- **Q5.** Online, Sign Out does not need to be inside the work location. Offline automatic acceptance is proposed to require inside for both Sign In and Sign Out, per "location inside the place". Confirm. Also: for days whose status needs no location (for example remote work), is location ignored, as online?
- **Q6.** A Sign Out pressed offline with no Sign In for that day and none arriving within 12 hours: send it to the manager as a Sign-Out-only correction, or keep it only as an attempt and ask the employee to request a full-day correction?
- **Q7.** On shared phones, the last user's saved pages are visible offline to anyone holding the phone. Is that acceptable? Should employees be able to say "don't keep my pages on this phone"? Should saved copies expire sooner than 14 days?
- **Q8.** A press after the app was restarted or reloaded offline cannot have a proven time, so it always goes to the manager. Accept this, or allow automatic acceptance when the phone clock agrees with the server at both ends, which is weaker? Do you want a pilot with a few employees first?
- **Q9.** Which pages are saved: the list in decision 2, plus the Sign In page? Should the Dashboard be saved too?
- **Q10.** With face sign-in, the face data and the small photo stay on the phone (encrypted) until sent. Is that acceptable for your privacy policy?
- **Q11.** Should the manager also get a notice for presses accepted automatically (for example a daily digest), or only see them in reports?
- **Q12.** Should accuracy (100 m), drift tolerance (90 s) and GPS fix age (2 min) be settings, or fixed?
- **Q13.** The native app's REST API (`trait-api-*.php`) is not covered here; this release is the installed web app only. Confirm.
- **Q14.** Should presses accepted automatically be marked "Offline" to the employee too (in their history), or only to managers and in reports?
- **Q15.** Monthly cap: count by the month of the work date (proposal) or by the calendar month of arrival? And does a press later approved by the manager count toward the next automatic ones? Proposal: no.
## 13. Owner's answers (cards, 2026-12-10) — binding
- **Q1:** turning offline mode on **requires** the Offline screen and Attendance Corrections to be on (refused with `offline_mode_needs` otherwise).
- **Q2:** automatic acceptance also needs the press to be **within 2 hours of the device's last server contact** (anchor or refresh). Otherwise → manager.
- **Q3:** an offline press sent to the manager does **not** count toward the employee's monthly correction limit; it has its own cap.
- **Q4:** **one phone** per employee for offline presses; registering a new one revokes the old (audited).
- **Q5:** same as online: Sign In must be inside the place; **Sign Out does not**; days whose status needs no location ignore location.
- **Q6:** a Sign Out with no Sign In that day and none arriving within the max delay is **kept as an attempt only** (not attendance, no correction); the employee is told to ask for a full-day correction.
- **Q7:** saved pages: a per-person **"don't keep my pages on this phone"** choice on My Profile; copies expire after 14 days and on logout.
- **Q8:** after a restart / reload offline (new `doc_id`), **automatic acceptance is allowed when the phone clock agreed with the server**: `|skew_upload − skew_anchor| ≤ 120 s` and the wall-clock time is used (with Q2's 2-hour rule, the delay and the cap). Otherwise → manager.
- **Q9:** saved pages: Sign In (`time`), schedule, requests, leave (`vacation`), profile, notifications **and the Dashboard**. Never pay/advances/approvals/admin.
- **Q10:** face data and the small photo kept encrypted on the phone until sent: **accepted**; deleted once sent; the match stays on the server.
- **Q11:** automatic acceptances are visible to the manager **in reports only** ("Offline" source), no extra notice.
- **Q15:** the monthly cap counts by the **work date's month**; presses later approved by the manager do not count toward it.
- Not asked separately (proposal kept, the owner may change): Q12 the accuracy (100 m), drift (90 s) and fix age (2 min) stay fixed constants; Q13 this release covers the installed web app only, not the native API; Q14 the employee also sees "Offline" on such records in their own history.

## 14. Owner's answers after the review (cards, 2026-12-10) — binding
- **Restart offline (replaces Q8's automatic case):** a press made after the app was opened again offline always goes to the manager,
  with the phone's time shown. Reason: the phone clock can be moved back before the app is reopened. A press on a page left open
  (same document, the elapsed-time clock) stays automatic when every check passes.
- **"No approval" workflow:** an offline press that failed a check is always decided by a person. With the Attendance Correction
  workflow on "No approval", it waits for HR (needs_hr). Other corrections are unchanged.
- From the same review, without a product change: Sign Out offline is judged as online (a position only, Q5 read literally);
  presses kept by a replaced or logged-out phone still arrive when their anchor is older than the change; only the installed app
  holds a key; Log out revokes that phone only, a new password every phone.

## 15. Owner's answers: turning it off after it was on (cards, 2026-12-10) — binding
- A press that arrives after the switch-off is checked (signature, anchor) and kept as a 3.31.92 Sign In attempt, not attendance.
- At the switch-off: Features warns before saving (waiting Sign Outs, phones set up); waiting Sign Outs become attempts.
- The cleanup of old presses goes on while off.
- The Offline Screen or Corrections turned off: offline mode is turned off with them (audited) and does not come back by itself; a
  "Stopped" note shows when the saved switch is on but it cannot run.
- Phones remove the saved pages, face files and the offline database after sending what they hold. The service worker carries this
  only on a site where offline mode was on before (never on: byte-for-byte as before).

## 16. The offline mark (owner, 2026-12-10)
The grey strip above the header looked bad on a real phone. Of three looks (docs/mockups/offline-mode/look-a/b/c), the owner chose
**C**: a dark chip floating above the tab bar ("Offline · last updated 8:23 PM"), green "Back online" when the network returns.

