# WhatsApp: notifications and approvals

## Owner's request (2026-12-05)
"I want to add an unlimited WhatsApp message API, so some notifications reach me on WhatsApp, and so I can approve some requests."

## Owner's decisions (cards, 2026-12-05) — binding
| # | Decision |
|---|---|
| 1 | **Provider: an unofficial WhatsApp gateway the owner names** (not Meta's Cloud API). The owner was told the risks: the number can be banned at any time, messages pass through a third party, buttons and signed replies are not guaranteed. The app and My approvals keep working whatever happens to WhatsApp. |
| 2 | **Everyone** may receive WhatsApp messages: each person opts in and confirms their own number. |
| 3 | **Notifications and approvals in one release.** Approvals from WhatsApp: leave (and leave cancellation), attendance corrections, shift swaps. |
| 4 | Off by default; nothing changes for the current company until it is turned on (standing rule). |

## Open (waiting for the owner)
- The gateway's name and API documentation: how to send, whether it has buttons, and whether its webhook calls are signed or carry a shared secret. Without a way to know a reply came from the gateway, approving from WhatsApp is weak; the design must say what protects it then.

## Owner's answers to the design's questions (cards, 2026-12-05) — binding
| Design Q | Answer |
|---|---|
| Q1 | **W0 first, as its own release**: the decision cores are extracted (no behaviour change), then WhatsApp on top. (The owner asked why at all; explained: three of the four paths are form handlers that redirect and exit, so a WhatsApp reply cannot call them; simulating a form post in production is fragile; calling the engine directly would skip the module's side effects. Corrections already has `cx_decide()`.) |
| Q3/Q4 | Only the level's approver **or their substitute** decides from WhatsApp. Administrator-only levels and the manager away: in the app only. |
| Q6 | The approval message includes the requester's name, the kind, the dates/days **and the leave type**. |
| Q10 | Leave of **up to 3 days**, **20 decisions a day** per approver, code valid **24 hours**, approve and reject both allowed (all settings). |
| Q2 | Still open: the gateway's name and API. |

## Design (read-only architect, 2026-12-05)
Binding: the owner's decisions above. Product questions are in §11, not settled here.


Version base: 3.31.176. Owner decisions: docs/tasks/whatsapp.md (unofficial gateway; anyone can opt in; notifications and approvals in one release; off by default).

### 0. Summary and staging

A new switchable module, **whatsapp**, does four jobs:
- It reuses `notify()` to send WhatsApp messages from an outbound queue.
- It sends approval prompts that carry one-time reply codes.
- It reads replies through an inbound webhook.
- It makes each decision through the **same decision functions the web forms use**, run as the approver.

Today three of the four decision paths are admin-post handlers that read `$_POST`, check a nonce and call `exit` (`leave_request_respond`, `leave_cancel_respond`, `swap_manager_decide`, `swap_request_respond`). Only corrections already has a reusable core, `cx_decide()`, which the REST route `api_corrections_decide` already uses. So the work has two steps:

- **W0 (prerequisite, no behaviour change):** extract one "decision core" per handler. Each core returns a code. The handler becomes a thin adapter that keeps the same redirects and `wp_die`s. The golden harness and the existing e2e tests pin it: `e2e_leave_requests`, `e2e_leave_return`, `e2e_swap`, `e2e_swap_inbox`, `e2e_my_approvals`, `e2e_level_guard`, `e2e_substitutes`, and golden `actions_swap`, `actions_approvals`, `actions_leave_return`.
- **W1:** the WhatsApp feature.

CLAUDE.md says "one release per approval type", but the owner asked for one release. Whether W0 ships separately is an open question for the owner (Q1).

---

### 1. Data model and upgrade path

**Repo convention for off-by-default tables:** the table is made by the slice's Store the first time the feature is switched on, inside the Features validate step, before anything is saved. See `leave_files_features_validate()` → `LeaveFileStore::ensureSchema()`, plus an internal option `ews_leave_files_table`. Nothing is created while the feature is off, and `ews_schema_target()` is **not** bumped. Follow the same pattern:
- `WhatsAppStore::ensureSchema()` runs in `whatsapp_features_validate()`; a failure gives the error `wa_table`.
- The internal option `ews_whatsapp_tables=1` is set.
- Future column changes go through the Store's own versioned `ensureSchema()`, with an internal option holding the version.

All tables have prefix `ews_wa_`.

**`ews_wa_contacts`** (one row per WordPress user; administrators without an employee record can approve too):
`user_id PK, number_sealed TEXT, number_hash CHAR(64), number_last2 CHAR(2), state VARCHAR(12) (pending|confirmed|off|reconfirm), version INT UNSIGNED, code_hash CHAR(64) NULL, code_expires DATETIME NULL, code_tries TINYINT, code_sends TINYINT, code_window DATETIME NULL, confirmed_at DATETIME NULL, reconfirm_due DATETIME NULL, prefs TEXT (JSON: categories[], approvals 0|1), bad_codes TINYINT, bad_window DATETIME NULL, locked_until DATETIME NULL, updated_at DATETIME`.
Keys: `UNIQUE number_hash` (at most one user per number; Q8), `KEY state`.
- `number_sealed` uses `SecretBox::seal` with a key derived like `ai_groq_secret()` (`hash_hmac('sha256','whatsapp-number-v1', ai_key_secret())`).
- `number_hash` is an HMAC of the E.164 number under the same derived secret. It is the lookup key for inbound messages.
- `version` goes up on every number change, opt-out or re-confirm. Tokens carry it, so a bump invalidates all of them.

**`ews_wa_outbox`:**
`id, user_id, kind VARCHAR(10) (confirm|notify|approval|reply|digest), category VARCHAR(30), body TEXT NULL, token_id BIGINT NULL, contact_version INT, status VARCHAR(10) (queued|sending|sent|failed|cancelled|expired), tries TINYINT, next_try_at DATETIME, provider_id VARCHAR(100) NULL, last_error VARCHAR(160) NULL, created_at, sent_at NULL`.
Keys: `due(status,next_try_at)`, `user_created(user_id,created_at)`, `provider_id(provider_id)`.
- The number is **not** stored. It is resolved at send time from contacts. A row whose `contact_version` no longer matches is cancelled, so a number change cancels everything still queued.

**`ews_wa_tokens`** (one-time approval codes):
`id, user_id, code_hash CHAR(64), bind_key VARCHAR(80), kind VARCHAR(16) (engine|cx_hr|swap_peer), workflow_key VARCHAR(40), entity_type VARCHAR(40), entity_id BIGINT, approval_request_id BIGINT NULL, step_id BIGINT NULL, round_id BIGINT NULL, stage VARCHAR(12) NULL, contact_version INT, state VARCHAR(10) (open|claimed|used|void), outcome VARCHAR(20) NULL, reason_until DATETIME NULL, expires_at, created_at, used_at NULL`.
Keys: `UNIQUE(user_id,code_hash)`, `UNIQUE(user_id,bind_key)` (no duplicate prompts), `KEY expires_at`.
- `code_hash` = HMAC(secret, user_id|code).
- `bind_key` is the binding, e.g. `step:123`, `cx_hr:45:pending_hr`, `swap_peer:9`. The token is therefore tied to request key + step id + approver user + expiry, and the action is chosen in the reply.

**`ews_wa_inbound`** (deduplication and log, **no message text**):
`id, dedup_key CHAR(64) UNIQUE, from_hash CHAR(64) NULL, user_id BIGINT NULL, kind VARCHAR(12) (command|status|ignored|bad), result VARCHAR(20), token_id NULL, received_at`.
Key: `from_time(from_hash,received_at)`.
- `dedup_key` = sha256 of the provider message id, or of from|timestamp|text when the gateway gives no id.
- The table also supplies the inbound rate-limit counts, so the app module's `api_rate_limits` is not used and no module crossing is added.

**Other changes:**
- `uninstall.php`: add the four tables to `$tables`.
- `Support\Lifecycle::CRON_HOOKS`: add `ews_whatsapp_tick` and `ews_whatsapp_send`.
- Employee archive and user deletion: next to `api_revoke_user_sessions()` (trait-services.php:85, Api\Hooks `deleted_user`), call `whatsapp_forget_user($uid)`. It sets contacts to off, bumps the version, voids tokens and cancels the outbox.

### 2. Provider adapter

Pure classes in `src/WhatsApp/`, which may not call WordPress (layer rule L2):
- `Gateway` (interface):
  - `name(): string`
  - `capabilities(): array{buttons:bool, signed_webhook:bool, header_secret:bool, delivery_status:bool, message_ids:bool}`
  - `sendRequest(Outgoing $m, GatewayConfig $c): HttpCall` (pure: returns url, method, headers, body)
  - `sendResult(int $status, string $body): SendResult` (provider id, or an error with a `retryable` flag)
  - `parseInbound(string $rawBody, array $headers, string $contentType): list<Inbound>`
  - `verify(string $rawBody, array $headers, GatewayConfig $c): ?bool` (null = the gateway offers no verification)
- `Outgoing{to, text, buttons?: list<{id,title}>}`
- `Inbound{providerId, from, text, buttonId, timestamp, fromMe, isGroup, isStatus, statusOf, status}`
- `GenericGateway`: the first implementation, written once the owner names the gateway (Q2). Until then build a configurable "generic JSON" adapter: send URL template, token header, and JSON paths for the inbound fields. A second gateway is then one more class plus one entry in `Gateways::all()`.

The pure business rules also live in `src/WhatsApp/`:
- `PhoneNumber` (E.164 normalising with a default country code, Arabic-Indic digits, masking)
- `ReplyParser` (§5)
- `Codes` (alphabet, generation helper that takes random bytes in, comparison)
- `MessageText` (templates and length limits, §4)
- `ConfirmRules` (code expiry, tries, resend limits, re-confirm due)
- `ApprovalLimits` (allowed kinds, days cap, daily cap)
- `Backoff` (retry delays)
- `WhatsAppSettings` (fromPost, config, errors; same style as `AiSettings` and `LeaveFileSettings`)

WordPress adapters in `src/WhatsApp/Data/`:
- `WordPressWhatsAppStore` (owns all SQL on the four tables)
- `WordPressGatewayTransport`: `wp_remote_request` with `redirection=>0`, `sslverify=>true`, `timeout=>10`, `limit_response_size=>65536`. Before each call the host is checked as public HTTPS, like `PushEndpoint`.

Services (no SQL, no globals; layer rule L2):
- `ContactService` (opt-in, confirm, change, off)
- `OutboxService` (enqueue, pick due, mark, backoff, collapse)
- `TokenService` (issue, find, claim, release, void)
- `InboundService` (dedup, rate limits, resolve sender, route command)

They take `Clock`, `AuditLog` and a `RandomSource` port, so tests are deterministic.

### 3. Opt-in and number confirmation

1. **My Profile → WhatsApp card.** Shown only while the feature is on. The person enters a number (default country code from the settings) and ticks a consent line naming the third-party gateway. Posted to admin-post `ews_whatsapp_number`, nonce `ews_whatsapp_number`.
   - `PhoneNumber::normalise`; the error `wa_number` if it is invalid.
   - If the number is confirmed by another user: `wa_taken`. The message is generic and does not reveal who (Q8).
   - The row becomes `state=pending` and `version++`. A 6-digit code is generated; its HMAC is stored with `code_expires = +10 min`, `code_tries = 0`.
   - The code message is queued as a `confirm` row and sent at once (single cron event plus `spawn_cron`, like `push_flush`).
   - Limits: 3 sends per user per hour, 5 per number per day, counted from the outbox (`kind=confirm`).
2. **Entering the code.** The person types it in the app (admin-post `ews_whatsapp_confirm`). At most 5 tries; after that a new code is needed.
   - On success: `confirmed`, `confirmed_at`, `reconfirm_due = now + setting` (0 = never), `version++`.
   - Audit: `whatsapp_confirmed`, with the number masked to its last 2 digits.
3. **Re-confirm.** When `reconfirm_due` has passed, `state=reconfirm`: nothing is sent and replies are refused with "confirm your number again in the app". The card shows "Confirm again", which sends a new code to the same number.
4. **Number change or turning it off.** Changing goes back to `pending` with a new version. Every open token is voided and every queued outbox row cancelled. Turning off works from the app or by replying `STOP`/`إيقاف`.
5. **Administrators** see on the card how many people opted in. They can turn a person off through a user list with masked numbers, which is written to the Audit Log. They never see the full number (Q9).

### 4. Notifications

**Hook point.** At the end of `notify()` (trait-notifications.php:138), after the push queue:
`if($this->whatsapp_on()) $this->whatsapp_queue($user_id,$category,$title,$link_with_nid,$entity,$entity_id);`
- `whatsapp_queue()` only appends to a static in-memory queue and registers `shutdown → whatsapp_flush` once, the same pattern as `$ews_push_queue`. Nothing is written inside the caller's transaction.
- The flush is wrapped in `try{}catch(\Throwable)` with suppressed DB errors, and any failure is recorded in `ews_whatsapp_last_delivery`. A WhatsApp failure can therefore never break or undo the action that caused it.

**Who receives a message.** The admin per-category switch AND the person's own preference AND a confirmed contact AND the person's state is not off.
- The admin per-category switch: proposal is a new "WhatsApp" column on Notification Settings, beside In-app / Push, stored as `ews_notification_policy[cat]['whatsapp']`. `NotificationSettings::policy()` gains the key. The column is rendered and saved only while the feature is on. Alternatively it could sit on the Feature card (Q5).
- Proposed defaults, which the owner should confirm (Q5):
  - on: leave, vacation, correction, swap, schedule, and system (approval needed)
  - off: smart_nudge, achievement, recognition, poll, break, task, presence, payroll, office_minimum, signout_reminder, attendance, daily_workers, face_reset, early_leave, overtime
- The person's preference is a checkbox per admin-enabled category, stored in `contacts.prefs`.

**Message content.** Rules in `MessageText`, pure and unit-tested:
- **Never the `notify()` message text.** It can name a sick-leave type, a reason, pay or a location.
- Template: `"Workforce One · {category label}: {neutral title}. Open: {link}"`. `{neutral title}` comes from a per-category table, e.g. "a leave request was decided", "your schedule changed".
- At most 300 characters. The text is in the recipient's locale (`switch_to_locale(get_user_locale($uid))`).
- The link is the notification's own link with `ews_nid`, opened through the normal login. **No login or one-click action links**, because link previews and scanners would follow them.
- Whether to include the real text for chosen categories is an open question (Q6).

**Queue, retry and rate limiting:**
- `whatsapp_flush()` inserts the outbox rows (and the approval tokens, §5), then `wp_schedule_single_event(time(),'ews_whatsapp_send',[uuid])` plus `spawn_cron`. In cron it sends directly, like `push_flush`.
- `whatsapp_send()` claims due rows one at a time (`UPDATE … SET status='sending' WHERE id=? AND status='queued'`), stays within a time budget of 20 seconds, and keeps to a global rate (setting, default 20 per minute, to limit the ban risk) and a per-user cap (default 10 per hour).
- **Collapsing:** if more than 3 notify rows for one user are due within 5 minutes, they become one "digest" message.
- **Backoff:** retries after 1, 5, 15, 60 and 240 minutes, then `failed`. An approval prompt not sent within its token lifetime becomes `expired`. HTTP 4xx other than 429 is not retried.
- **Delivery status** callbacks from the webhook update rows by `provider_id`.
- `ews_whatsapp_tick` runs every 5 minutes and **only while the feature is on**: it is scheduled on switch-on and cleared on switch-off, like `ews_ai_summary_tick` in `ai_features_save()`. It handles retries, the approval safety-net scan (§5), expiry and retention cleanup.

### 5. Approvals

**Issuing prompts.**
- `whatsapp_flush()` remembers the users who received a `notify()` in categories leave, vacation, correction, swap or system during this request. For each such user with approvals on, it runs `whatsapp_approval_scan($uid)`. The tick runs the same scan for steps opened by cron, such as escalations from `approval_deadlines_tick`. The scan reads exactly what My approvals reads:
  - **Engine levels:** `services()->approvalReads()->inboxRows($uid, $admin, $away)` (ApprovalReads::inboxRows → `WordPressApprovalRequestStore::inboxRows`). Keep the rows whose `entity_type` is in {`leave`, `leave_cancellation`, `attendance_correction`, `schedule_swap`} and that are allowed by the settings.
    - Administrator-only levels (`rerouted=1`, approver NULL) are excluded unless the setting allows them (Q4).
    - The manager away (`$away`, `substitute_settings()['manager_decides']`) is included only if the setting allows it (Q3). By default only `approver_wp_user_id` (the substitute, "A for B") receives the prompt.
  - **Correction HR stage** (`pending_hr`; this is not an engine level): requests decided by `cx_is_hr()` users. Add a correction-module read `cx_hr_waiting_ids()` to the attendance api list.
  - **Swap peer answer** (not an engine level): `swap_peer_cards($employee_id)` gives the swap ids. Only if the setting allows it (Q7).
- **Limits** (`ApprovalLimits`): leave and leave cancellation up to N days (`requested_days`, default 3, Q10). Rows over the limit get a notify-only message: "decide it in the app: link".
- For each row without a token (`UNIQUE(user_id,bind_key)`): generate the code, insert the token with `expires_at = now + lifetime` (default 24 h; Q10), `step_id = row.step_id`, `round_id = leave_round_token($id)` for leave cancellations, and the contact version. Queue an `approval` outbox row with the summary. Each prompt is one message.
- **Message:** `"Leave request · Sara Ali · 3 days · 12–14 Dec · level 1 of 2 (for Mona). Reply 1 K7Q2M to approve, 2 K7Q2M and the reason to reject. Open: {My approvals link}. Valid 24 h."`
  - The summary comes from the module's existing approval card in light mode (`leave_approval_card`, `cx_approval_card`, `swap_approval_card`), reduced by `MessageText` to name, kind, dates or days, and level.
  - The leave type is shown only if Q6 allows it.
  - Buttons (Approve / Reject / Open, button id = `a:CODE` / `r:CODE`) only if `capabilities()['buttons']`; the text codes always work.

**Reply grammar** (`ReplyParser`, pure):
- Accepted: `1 CODE` / `approve CODE` / `موافق CODE` / `نعم CODE`; `2 CODE [reason]` / `reject CODE …` / `رفض CODE …`; a button id; `STOP`/`إيقاف`; `HELP`/`مساعدة`.
- Arabic-Indic digits are normalised, case is ignored, and the code alphabet has no 0, O, 1, I or L.
- A message with no recognised command is a reason only when it comes while `reason_until` is set (below). Otherwise it gets the help text, at most once per hour.

**Inbound pipeline** (REST `POST /workforce-one/v1/whatsapp/hook/(?P<key>[A-Za-z0-9_-]{43})`, kind `webhook`; see §6 and §9):
1. Feature on; `hash_equals` on the path key; optional IP allow-list (`ClientIp::resolve` behind trusted proxies, the same as `api_client_ip()`); optional header secret or signature through `Gateway::verify()` when the gateway supports it; body up to 32 KB.
2. Parse with `parseInbound`. Ignore groups, `fromMe` messages and non-text. Status callbacks update the outbox and stop there.
3. Dedup: insert into `ews_wa_inbound` against the unique `dedup_key`. A duplicate gets 200 and nothing else happens.
4. Freshness: if the gateway sends a timestamp, refuse messages older than 15 minutes (replay protection).
5. Rate limits from `ews_wa_inbound`: 30 messages per hour per `from_hash`, 500 per hour overall. Over the limit: 200, recorded as `ignored`, no reply. This stops "reply flood" bans and enumeration.
6. Sender: contacts by `number_hash`, `state=confirmed`, `locked_until` passed. Account gate: active employee or an EWS administrator, with the same rule as `api_account_gate()`. Extract it to People or Platform as `people_account_ok($uid)` and add it to the api list.
7. Token: by `(user_id, HMAC(code))`, `state=open`, `expires_at>now`, `contact_version==contacts.version`. Not found: `bad_codes++`; 5 in an hour locks the number for 1 hour (`whatsapp_locked` in the Audit Log). Reply "not recognised or expired".
8. Daily cap: decisions made from WhatsApp by this user today (`tokens.used_at`). Default 20 (Q10).
9. Claim: `UPDATE tokens SET state='claimed' WHERE id=? AND state='open'`. One winner only, so replay or a double tap cannot decide twice.
10. **Decide as the approver:**
    ```php
    $prev=get_current_user_id(); wp_set_current_user($uid); $this->my_approvals_memo=null;
    $this->audit_channel=' · from WhatsApp';
    try { $code = <core call below>; } finally { $this->audit_channel=''; wp_set_current_user($prev); }
    ```
    This is the same pattern the native API uses: `api_authenticate()` calls `wp_set_current_user`, and `api_after_callbacks` puts the user back. `current_employee()` caches per user id, so it is safe. **Only one command is processed per inbound request**, so request memos such as `my_approvals_memo` and `ews_current_employee_cache` cannot leak between users.
11. The token becomes `used` with its outcome. Exception: for `note`, the token goes back to `open` with `reason_until = now + 15 min` and the reply asks for the reason.
12. The reply is queued (`kind=reply`) and sent right after.

**Core called for each type.** Each core runs every check it runs today: LevelGuard through the posted step, `approval_can_act` / `mayDecide` (substitutes, self rule), the leave balance, the round, the reject-note rule, locks and transactions. So the outcome is identical to My approvals.

| Kind | Core (W0 extraction unless noted) | Arguments from the token |
|---|---|---|
| Leave | new `leave_decide($id,$decision,$note,$posted_step)`. Body of `leave_request_respond()` (trait-leave.php:504): `leave_transaction` becomes a variant that returns codes, `wp_die('Access denied')` returns `'access'`, and the notifications and audit stay inside the core | `entity_id`, `step_id` |
| Leave cancellation | new `leave_cancel_decide($id,$decision,$note,$posted_step,$round)`. Body of `leave_cancel_respond()` (trait-leave.php:679); `leave_round_matches($id,$round=null)` takes the round as a parameter instead of `$_POST['round']` | `entity_id`, `step_id`, `round_id` |
| Correction, manager or engine level | existing `cx_decide($id,$decision,$note,false,$step,'pending')` (trait-corrections.php:313), as `api_corrections_decide` already calls it | `entity_id`, `step_id` |
| Correction, HR stage | `cx_decide($id,$decision,$note,false,0,'pending_hr')`; `cx_can_decide` → `cx_is_hr()` | `entity_id`, stage |
| Swap, approver level | new `swap_approver_decide($id,$decision,$note,$posted_step)`. Body of `swap_manager_decide()` (trait-swap.php:443), including `swap_manager_decision`, `swap_approved_after`, `swap_rejected_after`, `swap_notify_approver` | `entity_id`, `step_id` |
| Swap, peer answer (if allowed) | new `swap_peer_answer($id,$decision)` (accept/reject). Body of `swap_request_respond()` (trait-swap.php:237), including the `ews_with_lock` and the achievement | `entity_id` |

Notes on the cores:
- `approval_posted_note()` and `approval_posted_step()` stay in the web adapters. The cores receive `$note` and `$posted` as parameters.
- The decision is mapped `1` → approve (accept for a peer) and `2` → reject.
- A token is only ever made for an engine step, so a request with no engine level always fails the LevelGuard (posted id ≠ 0 → `moved`). WhatsApp therefore cannot decide the legacy no-workflow path, which needs `ews_manage_settings`.

**Reject reason.**
- Corrections always need a note (`cx_decide` returns `note`). Other workflows need one when `approval_reject_note_required()` says so; the engine returns `approval_note_required`.
- An inline reason is used when present (`2 CODE reason`, trimmed, at most 500 characters, through `sanitize_textarea_field`).
- Otherwise the core returns `note`, and the reply says: "Write the reason in your next message (within 15 minutes) or reply 2 CODE and the reason."
- The next plain message from that number, while one token of that user has `reason_until` set, is used as the reason. Only one reason can be pending per user; a newer one replaces the older.

**Replies, mapped from the codes:**

| Code | Reply |
|---|---|
| approved, APPROVED, accepted | "Done: approved." |
| advanced, pending_hr | "Approved; it moved to the next level." |
| rejected | "Done: rejected." |
| closed | "Closed automatically: the day is now a leave or a day off." |
| done, decided, not_found | "Already decided." |
| moved | "This request moved to another level; nothing was changed." |
| expired or unknown token | "This code has expired or is not recognised. Open the app: link" |
| access, own, self, approval_not_authorized | "You can no longer decide this one. Open the app." |
| limit | "Decide this one in the app: link" |
| note | asks for the reason (above) |
| balance, save, approval, busy, changed, past_date | "Not saved: open the app to see why: link" |

**Audit Log:**
- The module's own rows are written as the approver (`audit()` uses `get_current_user_id()`), with **" · from WhatsApp"** appended through a request-scoped `$this->audit_channel` that `audit()` adds (trait-core.php:242, a one-line change; empty when off).
- Also a `whatsapp_decision` row: entity `approval_request` / id, details `"{kind} #{id} · level {n} · {decision} · token #{tid}"`, never the number or the code.
- Refusals are logged as `whatsapp_refused` with a reason code only.
- The approver is also told in the app (`notify`, category `system`): "You approved X from WhatsApp", as a tamper alarm (Q11).

### 6. Security without a gateway signature

Layers:
1. **Secret path key** in the webhook URL: 32 random bytes, base64url. Stored sealed (kind `secret`) so it can be shown to administrators, compared with `hash_equals`, and regenerated with a button. The route exists **only while the feature is on**.
2. **Optional IP allow-list** for the gateway's sending addresses (CIDR list), resolved through the trusted-proxy rule.
3. **Optional header secret or HMAC verification**, used automatically when `capabilities()` says the gateway supports it.
4. **Number binding:** a command is accepted only from the confirmed number of the token's own user. The token lookup is scoped to that user, so a code is useless from any other number.
5. **One-time codes:** 5 characters from a 28-character alphabet (≈1.7×10⁷), per message, per approver. Hashed at rest, with an expiry, claimed atomically, and voided by a number change or re-confirm. Wrong-code lockout: 5 per hour per number.
6. **Replay and duplicates:** unique `dedup_key`, a timestamp freshness window, single-winner claim, and the LevelGuard step id. A replayed approve on a decided step answers "already decided" or "moved".
7. **Scope limits** (settings): which kinds may be decided from WhatsApp; leave of at most N days; administrator-only levels off; manager-away off; swap peer off; a daily cap per approver; optionally "approve only, reject in the app" (Q10).
8. **Rate limits** per sender and overall (§5), plus the outbound global rate.
9. **No action links.** Links only open the app behind the normal login.
10. **Logging:** no numbers (hash, or the last 2 digits), no codes, no inbound text, no gateway token. Gateway errors are cut to 160 characters and have the token stripped (`str_replace` of the token before saving).
11. **Gateway token** sealed with SecretBox (derived key `whatsapp-gateway-v1`). Without sodium the token cannot be saved (`wa_storage`), as with the Groq key. The gateway URL is limited to public HTTPS hosts (SSRF check, as `PushEndpoint`), with no redirects.

**Residual risk, plainly:** the gateway operator, or anyone who compromises the gateway account or the server hosting it, sees every outgoing code and can fake inbound messages "from" any number. Such a person **can approve or reject any open prompt until it expires**. The secret path and IP checks do not help against the gateway itself. The same is true of anyone who takes over an approver's WhatsApp (a stolen phone, or an unlocked WhatsApp Web session). The layers above limit how much can be done (kinds, days, caps), make it visible (Audit Log row and in-app alert to the approver) and keep it short (expiry). They cannot remove it. An unauthenticated outsider who knows neither the webhook path nor a live code cannot approve anything.

### 7. Settings UI and app UI

**Feature Configuration card "WhatsApp (unofficial gateway)"** (`templates/admin/features.php`, rendered from `whatsapp_features_view()`; changed only by `manage_options`, like the AI keys):
- Switch, with a risk warning: a ban can happen at any time, a third party sees the messages, and My approvals keeps working.
- Gateway: type (one entry for now), base URL, instance or sender id, token (password field, blank keeps the saved one, plus a remove box), the "send test to my confirmed number" button, and the last delivery result plus queue counts (`ews_whatsapp_last_delivery`).
- Webhook: the URL shown read-only with Copy, "Generate a new address", optional IP allow-list, and an optional header secret (shown only if the gateway supports it).
- Notifications: a link to Notification Settings for the WhatsApp column (or checkboxes here, Q5). Global rate per minute; per-user cap per hour.
- Approvals: checkboxes for leave, leave cancellation, corrections (manager level, HR stage), swap approver level, swap peer answer; administrator levels; manager away; max leave days; daily cap; code lifetime in hours; approve-only option.
- People: default country code, re-confirm period in days, the number opted in and a link to the list.
- Validation follows `ai_features_validate` / `ai_features_save`: validate everything, `features_redirect(['features_error'=>…])`, write and audit only what changed.
- New `FeatureSettings::errorMessage` codes: `wa_url`, `wa_token`, `wa_storage`, `wa_required` (turning on without a working gateway), `wa_table`, `wa_days`, `wa_cap`, `wa_rate`, `wa_ip`, `wa_cc`.

**Options** (`src/Settings/Options.php`, group `features`, page `ews31-features`):

| Option | Kind |
|---|---|
| `ews_feature_whatsapp` | bool, false |
| `ews_whatsapp_gateway` | grouped: type, url, instance, sender |
| `ews_whatsapp_token` | secret |
| `ews_whatsapp_hook_key` | secret |
| `ews_whatsapp_hook_secret` | secret |
| `ews_whatsapp_settings` | grouped: limits, kinds, rates, country code, re-confirm |
| `ews_whatsapp_tables` | bool, internal |
| `ews_whatsapp_last_delivery` | data, internal |

`OptionsTest` must pass.

**App, My Profile** (`templates/app/my-profile.php`, data from `my_profile_content()` through `whatsapp_profile_view($uid)`, null while off). The card has these states:
- not set (number field + consent)
- code sent (code field, resend, change number)
- confirmed (masked number, the person's categories, an "Approve from WhatsApp" toggle shown only to people who approve, Change, Turn off)
- re-confirm needed
- turned off by an administrator

New stylesheet `app-whatsapp.css` plus a generated `-rtl.css`. Strings are translated. admin-post actions: `ews_whatsapp_number`, `ews_whatsapp_confirm`, `ews_whatsapp_prefs`, `ews_whatsapp_off`.

**Mockups** (`docs/mockups/whatsapp/`, `_kit/screens_whatsapp.py`, every screen `.ar` and `.en`, `whatsapp.css` with logical properties):
1. features-off, features-on (filled), features-error
2. notification-settings (the WhatsApp column)
3. profile-not-set, profile-code-sent, profile-code-wrong, profile-confirmed (approver), profile-reconfirm, profile-off-by-admin
4. admin-people-list (masked numbers)
5. phone chat screens (mock.css lock and chat look): notification message, approval prompt (text codes; a buttons variant), the replies (done, moved, expired, reason asked, limit), confirmation code message
6. audit-log rows "from WhatsApp"

### 8. Privacy

- **Sent to the gateway:** the recipient's number; message text (category label, neutral title, a link; for approval prompts the requester's name, the kind, dates or day count, level, the substitute's "for" name, and the code); the confirmation code.
- **Never sent:** notification bodies, reasons or notes, leave type (unless Q6), balances, pay, locations, photos, attachments, emails, employee ids, other people's numbers.
- **Inbound:** the reply text is used in memory and never stored. A reject reason is stored only where it is today, in the approval step comment or the correction note.
- **Retention:** the cleanup runs in `ews_whatsapp_tick`, once daily (Q12 for the periods).
  - outbox `body` is set to NULL 1 day after a final status; rows are deleted after 30 days
  - inbound rows: 30 days
  - tokens: 7 days after expiry or use
  - contacts: until turned off, the user is deleted, or the employee is archived
  - tables dropped on uninstall with data deletion
- Settings Overview lists the secrets as "set / not set" only.
- Suggested privacy-policy text for the owner: Q13.

### 9. Files, functions, modules.json

**New module `whatsapp`** (in modules.json):
- trait `whatsapp`
- tables `wa_contacts`, `wa_outbox`, `wa_tokens`, `wa_inbound`
- layered slice `messages`, store `src/WhatsApp/Data/WordPressWhatsAppStore.php`, services `ContactService`, `OutboxService`, `TokenService`, `InboundService`
- api: `whatsapp_on`, `whatsapp_queue`, `whatsapp_forget_user`, `whatsapp_profile_view`, `whatsapp_features_view`, `whatsapp_features_validate`, `whatsapp_features_save`, `whatsapp_policy_column`

**New files:**
- `workforce-one/includes/trait-whatsapp.php`: controllers only, with no SQL so it qualifies for `traits_clean`. Contains `whatsapp_on`, `whatsapp_queue`, `whatsapp_flush`, `whatsapp_send`, `whatsapp_tick`, `whatsapp_approval_scan`, `whatsapp_hook` (REST), `whatsapp_decide`, `whatsapp_number_save`, `whatsapp_confirm`, `whatsapp_prefs_save`, `whatsapp_off`, `whatsapp_forget_user`, `whatsapp_test_send`, and the features view/validate/save functions.
- `src/WhatsApp/{Gateway, GatewayConfig, Outgoing, Inbound, SendResult, HttpCall, Gateways, GenericGateway, PhoneNumber, ReplyParser, Codes, MessageText, ConfirmRules, ApprovalLimits, Backoff, WhatsAppSettings, ContactService, OutboxService, TokenService, InboundService, Hooks}.php`
- `src/WhatsApp/Data/{WhatsAppStore, WordPressWhatsAppStore, WordPressGatewayTransport}.php`
- `templates/app/whatsapp-card.php`; the admin card goes in features.php (or a partial `templates/admin/features-whatsapp.php`)
- `assets/css/app-whatsapp(.css|-rtl.css)`, `assets/js/whatsapp-profile.js`

**Changed:**
- `employee-schedule-manager.php`: `use` the trait. Register `WhatsApp\Hooks::register($this)`, which registers admin-post actions, `ews_whatsapp_send`, `ews_whatsapp_tick` and the REST route **only when the switch is on**.
  - Read the switch so that a site that never saved it runs **no extra query** (the golden harness requires no more queries per page). Store `ews_feature_whatsapp` with autoload yes when turned on, and test `isset(wp_load_alloptions()['ews_feature_whatsapp'])` before `option()`. Verify with golden.
  - List the new hook names in `tests/golden/expected.json` `hooks_added` (the inventory is source-text based).
- `src/Api/Routes.php`: a new route kind `webhook` with access `whatsapp_hook_access` (feature on + path key + IP + verify). The route `['path'=>'/whatsapp/hook/(?P<key>[A-Za-z0-9_-]{43})','methods'=>'POST','handler'=>'whatsapp_hook','access'=>'webhook','kind'=>'webhook']` is added to the table only when on. It is not a `native` route, so `check_openapi.py` does not require it in the spec. Document it in `docs/api/whatsapp-webhook.md`.
- `includes/trait-notifications.php` `notify()`: one guarded line (§4). `notification_policy()` and the template get the `whatsapp` key only while on.
- `src/Settings/NotificationSettings.php` `policy()`: keep `whatsapp` when posted.
- `includes/trait-core.php` `audit()`: append `$this->audit_channel`.
- `includes/trait-leave.php`: add `leave_decide()`, `leave_cancel_decide()`, a code-returning `leave_transaction_codes()`, and `leave_round_matches($id,$round=null)`. `leave_request_respond()` and `leave_cancel_respond()` become adapters.
- `includes/trait-swap.php`: add `swap_approver_decide()` and `swap_peer_answer()`; the adapters are `swap_manager_decide()` and `swap_request_respond()`.
- `includes/trait-corrections.php`: add `cx_hr_waiting_ids()`.
- `includes/trait-my-profile.php`: pass `whatsapp_profile_view`.
- `includes/trait-features.php` `admin_features()` / `features_save_handler()`: call `whatsapp_features_view/validate/save` (validate before saving, like `$ai` and `$lf`).
- `includes/trait-services.php`: on archive, `whatsapp_forget_user`. `Api\Hooks` user deletion likewise.
- `src/Platform/Services.php`: `whatsapp()` store and services.
- `src/Settings/Options.php`, `src/Settings/FeatureSettings.php`, `src/Support/Lifecycle.php`, `uninstall.php`.

**modules.json api additions:**
- leave: `leave_decide`, `leave_cancel_decide`, `leave_round_token` (present)
- attendance: `cx_decide`, `cx_hr_waiting_ids`
- schedule: `swap_approver_decide`, `swap_peer_answer`, `swap_peer_cards` (present)
- approvals: `approval_reject_note_required`
- people: `people_account_ok`
- notifications → whatsapp: `whatsapp_queue`, `whatsapp_on`

Run `check_modules.py`; the baseline may only go down, and no new crossings appear because every call goes through api functions. Run `check_layers.py` for the new slice (L1–L5).

### 10. Tests

**Unit** (tests/unit):
- `PhoneNumberTest`: E.164, country code, Arabic-Indic digits, masking, rejects.
- `ReplyParserTest`: en/ar keywords, button ids, inline reason, noise, STOP/HELP, codes without ambiguous letters.
- `CodesTest`
- `MessageTextTest`: no notify body leaks, length, locale templates, leave-type hiding.
- `ConfirmRulesTest`: expiry, tries, resend windows, re-confirm due.
- `ApprovalLimitsTest`
- `BackoffTest`
- `WhatsAppSettingsTest`: fromPost and errors.
- `GenericGatewayTest`: sendRequest, sendResult, parseInbound with fixtures, verify.
- `TokenServiceTest` / `InboundServiceTest` with fake stores: claim single winner, version mismatch, lockout, dedup, freshness.
- `OptionsTest` and `LifecycleTest` updated.

**E2E** `tests/e2e_whatsapp.py` + `tests/e2e_whatsapp_mu.php`. The mu-plugin intercepts `pre_http_request` for the gateway host like `e2e_ai_groq_mu.php`: it logs `{url, headers, body}` to `ews_e2e_wa_log` and answers from `ews_e2e_wa_queue`. The test posts to the webhook route itself to act as the gateway.
- **Off:** no tables, no route (404), no cron event, `notify()` writes nothing, My Profile has no card.
- **Switching on:** errors (no sodium, bad URL, no token), the tables are made, the tick is scheduled; switching off clears it.
- **Opt-in:** code sent (log), wrong code ×5, expiry, resend limits, confirm, number taken, change voids tokens and cancels the queue, STOP.
- **Notifications:** category policy × preference, content has no body text, retry after 500 and 429, failed after max tries, digest, gateway timeout does not break the leave request (the request is still saved and redirects as before).
- **Approvals:** for each of leave, leave cancellation (with a round), correction manager level, correction HR stage, swap approver level and swap peer (when allowed), approve and reject, compared with the same decision through the web form on a twin request (same rows, notifications and audit except the " · from WhatsApp" suffix). Also:
  - multi-level leads to "moved to next level"
  - a second reply "already decided"
  - a stale token after another approver decided gives "moved"
  - substitute "A for B" decides; the manager away is refused unless allowed
  - administrator level refused by default
  - reject without a reason: asked, then the next message is used
  - wrong sender number, unknown number, wrong path key (404/403), IP not allowed, duplicate provider id ignored, old timestamp ignored
  - code-guess lockout, daily cap, days limit, archived approver refused
  - the Audit Log rows have no number or code
- Existing suites rerun for W0: `e2e_leave_requests`, `e2e_leave_return`, `e2e_swap`, `e2e_swap_inbox`, `e2e_my_approvals`, `e2e_my_approvals_legacy`, `e2e_level_guard`, `e2e_substitutes`, `e2e_corrections`, `e2e_self_approval`, `e2e_request_races`, `e2e_features`, `e2e_settings_overview`, `e2e_notification_links`, `e2e_push`.
- **Golden:** pages identical and query counts not higher when off; action traces identical (W0 must be trace-identical); `hooks_added` lists the new hooks.
- **Browser:** `my_profile_whatsapp_browser.js` for the card states, RTL included.

### 11. Risks and open questions

**Risks:**
- **Ban:** the sending number can be banned. Mitigations: the global send rate, digests, no unsolicited messages (opt-in only), and STOP.
- **Gateway compromise** gives the power to approve within the limits (§6 residual).
- **W0 refactor of money and leave paths.** The leave handlers redirect from inside transactions, so the code-returning variant must keep the ROLLBACK and COMMIT order exactly. The golden harness and `e2e_request_races` / `e2e_leave_lock` are mandatory.
- **Acting as another user** inside a public request. It must always be reset in `finally`, and only one command is handled per request. Other plugins' `set_current_user` hooks will run.
- **Prompt fan-out:** `notify()` is called for many users in bulk jobs (week lock, polls). The scan runs only for users with WhatsApp approvals on and only for the approval categories.
- **Golden query count:** the switch read must not cost a query (§9).
- **Inbound format unknown** until the gateway is named. The generic adapter may need a dedicated class.
- **Cron reliability** (DISABLE_WP_CRON): messages wait for the 5-minute tick. Status is shown on the card.

**Open questions for the owner:**
1. Ship the W0 refactor of the decision paths as its own release first, given the CLAUDE.md "one release per approval type" rule, or together with W1 as you asked?
2. The gateway's name and documentation. Needed: the send endpoint and auth; whether interactive buttons are supported and reliable; the webhook payload format; whether webhooks are signed, carry a shared secret header or come from fixed IPs; whether message ids and timestamps are included; delivery-status callbacks; rate limits; numbers in E.164 or `…@c.us`.
3. Can a manager who is away (with a substitute) also approve from WhatsApp, or only the substitute?
4. Can administrator-only levels (no approver found) be approved from WhatsApp, and by which administrators?
5. Which notification categories go to WhatsApp by default? Should the per-category switch sit on Notification Settings (a new column) or on the Feature card?
6. How much detail may messages carry: the requester's name, dates, the leave type (e.g. sick leave)? Should some categories include the full notification text?
7. Does "shift swaps" include a colleague accepting a swap from WhatsApp, or only the approver's decision?
8. Can two people share one number (e.g. a family phone)? The proposal is no.
9. Should administrators see full numbers? The proposal is masked only.
10. Limits: maximum leave days decidable from WhatsApp, daily cap per approver, code lifetime, approve-only (reject in the app)?
11. Should every WhatsApp decision also notify the approver in the app (tamper alarm)? The requester?
12. Retention periods for the message queue and log (proposed 30 days; message text cleared after 1 day).
13. Privacy notice and consent text shown when someone opts in, and whether HR must approve opt-ins.
14. Quiet hours (no messages at night, except approval prompts)?
15. Re-confirm period (proposed 180 days, or never).
16. Should the mobile app API (native) also get the opt-in endpoints in this release?

### Critical Files for Implementation
- workforce-one/includes/trait-notifications.php
- workforce-one/includes/trait-leave.php
- workforce-one/includes/trait-swap.php
- workforce-one/includes/trait-corrections.php
- workforce-one/includes/trait-features.php
- workforce-one/src/Api/Routes.php
- workforce-one/src/Approvals/ApprovalEngine.php
- workforce-one/src/Settings/Options.php
- docs/architecture/modules.json

## 12. The gateway: Unlimited Messaging (owner, 2026-12-05)

The owner chose https://unlimitedmessaging.app/. Read from its site and its published OpenAPI spec
(github.com/UnlimitedMessaging/unlimited-messaging-sdk, `openapi.yaml`) on 2026-12-05:

- **What it is:** an unofficial WhatsApp link. A number is linked by QR code, like WhatsApp Web (a Baileys-style multi-device
  session). It is not Meta's Business API. EU-hosted. Plans: Free (a "Sent with UnlimitedMessaging.app" line is added to every
  text), Medium €13/month (no watermark), Max €19/month (webhooks). Messages are unlimited on every plan.
- **API:** `https://api.unlimitedmessaging.app`, `Authorization: Bearer um_live_…`.
- **Send:** `POST /message`, JSON `{"recipient":"+20…","text":"…"}` (E.164). The response is `{"id":"msg_…","status":"PENDING",…}`.
  - WhatsApp text is limited to 1,600 characters.
  - With more than one WhatsApp account, send `accountId`.
  - `replyToMessageId` answers in the same chat.
- **Incoming replies (webhook):** `POST /webhooks` with `url` and `eventTypes`. The secret `whsec_…` is returned once. **Webhooks
  need the Max plan.**
  - Events: `message.received`, `message.status`, `account.status_changed`.
  - Signed per Standard Webhooks, with headers `webhook-id`, `webhook-timestamp` and `webhook-signature`. The signature is
    `v1,base64(HMAC-SHA256(base64decode(secret without "whsec_"), "id.timestamp.rawBody"))`. Timestamps more than 5 minutes off are
    rejected.
  - The handler answers 2xx within 10 s. Delivery is at least once: 8 attempts over about 3 days, deduplicated on `eventId`.
  - Payload fields: `data.message.{id, direction:"IN", content, sender:"+E164", sentAt, replyTo{externalId}}` and
    `data.channel.{type:"WHATSAPP", account{id}, conversation{id, isGroup, address}}`.
- **Without Max:** `GET /message?direction=IN&channel=WHATSAPP&after=…` lists received messages on every plan, so replies could be
  read by polling on a schedule instead of a webhook. This is slower (up to the poll interval) but needs no public endpoint.
- **Ban risk (the gateway's own advice):** let the person write first (click-to-chat, "START"). Avoid cold messages, identical
  texts sent in bulk, and a sudden volume on a new number. WhatsApp can cut the session at any time. This matches the design's
  opt-in (the employee sends the code first), its per-person daily limits, and showing the connection status
  (`account.status_changed`).

**Owner's answer (2026-12-05): Free + polling.** Replies are read with `GET /message` on a schedule, with no webhook. Every text
ends with the gateway's "Sent with UnlimitedMessaging.app" line (the Free plan's watermark), and messages are kept 30 days on
their side.

## 13. Design delta: Unlimited Messaging, Free plan, polling, no webhook (read-only architect, 2026-12-05)

Anything not mentioned here stays as in §0–11. The spec facts come from the gateway's `openapi.yaml`.

### 13.0 Spec facts that differ from §12
1. `GET /message` items have no `sender`. The other party is `interlocutor`, which in a group is the participant who posted, so
   always filter with `isGroup=false`.
2. Items have no `replyTo{}` object. They have flat fields: `replyToExternalId`, `replyToMessageId`, `replyToContent`,
   `replyToParticipant` and `conversationId`.
3. Fields we use: `id, content, direction, fromMe, sentViaUm, interlocutor, isGroup, messagingAccountId, channel, status, sentAt,
   createdAt, deletedAt, attachments, watermarked, replyToMessageId`. Envelope: `{data[], total, page, limit, totalPages}`.
4. `after` is inclusive and filters by `sentAt`. `sort=asc|desc`; `limit` 1–100; `page` starts at 1.
5. `POST /message` returns 201 with the full message object. Documented errors: 400, 401, 403, 404, 409, 422. 429 is not
   documented, but we handle it anyway. There is no idempotency key.
6. `priority:"transactional"` puts a message ahead in the gateway's queue. The gateway's own gap between sends is
   `sendIntervalSeconds`: 5 s by default, 2–120 s allowed.
7. `GET /account/{id}`:
   - `status`: PENDING, ACTIVE, INACTIVE, LINKING, BLOCKED or DUPLICATE;
   - other fields: `phone`, `blockedUntil`, `sendIntervalSeconds`, `syncExternalMessages`.
   - With `syncExternalMessages=false`, received messages are not stored and polling sees nothing. This becomes a health check.
8. `GET /message/{id}` `status`: PENDING, SENDING, SENT, DELIVERED, READ, FAILED, UNDELIVERABLE or CANCELLED.
9. The API has no interactive buttons, so text codes only.
10. The watermark is part of `content`, flagged `watermarked:true`.
11. An `interlocutor` like `…@lid` (a hidden number) cannot be matched to anyone.

### 13.1 Gateway
**Pure classes in `src/WhatsApp/`:**
- **`UmGateway`.** The base URL is a constant and not editable, so the URL/SSRF check drops out.
  - `sendRequest`: `POST /message` with `{recipient, text, accountId, priority}`, Bearer key, `Accept: application/json`.
    Approval prompts, replies and confirmations are transactional; notifications are normal.
  - `sendResult`:
    - 2xx with an id → ok;
    - 2xx without an id → unknown;
    - 400, 409, 422 → final;
    - 401, 403, 404 → stop for the whole site;
    - 429 → retry after Retry-After (or 60 s), and pause the site;
    - 5xx → retry.
  - Error text is masked and has the key removed, cut to 160 characters.
  - `listInboundRequest`: `GET /message?direction=IN&channel=WHATSAPP&messagingAccountId&isGroup=false&hasMedia=false&after&sort=asc&limit=100&page`.
  - `parseInbound` checks again and drops anything that is OUT, fromMe, sentViaUm, a group, deleted, has media, or belongs to
    another account or channel.
  - `listOutbound` / `parseOutbound` read our own sent messages, for the status sync and for reconciling.
  - `accountRequest` / `parseAccount` read the number's connection state.
  - The webhook `verify()` and its capabilities are removed.
- **`PhoneNumber::normalise($raw, '20')`**:
  1. Map Arabic-Indic and Persian digits to ASCII.
  2. Strip spaces and `-().`, and the `@s.whatsapp.net` / `@c.us` suffixes. Any other `@…` gives null.
  3. Change a leading `00` to `+`.
  4. Egyptian forms: `01[0125]\d{8}`, `201…`, `+2001…` (drop the trunk 0) and `1[0125]\d{8}`.
  5. Anything else must match `^\+[1-9]\d{7,14}$`.

  It also has `mask()`. Inbound numbers go through the same function, so the hashes match.
- `ReplyParser` adds `START <code>` / `ابدأ <code>` and the echo guard. `Pacing` and `PollWindow` are new.

**WordPress adapter `Data/WordPressGatewayTransport`:**
- `wp_remote_request` with no redirects, `sslverify` on, and a response size limit.
- Timeouts: send 10 s, list 15 s, account 8 s, each capped by the time left in the run.
- A `WP_Error` on a send means **unknown**, not failed.

**The key:**
- `ews_whatsapp_key` (secret) is sealed with SecretBox under `whatsapp_secret('gateway')`, the module's own HMAC derivation
  from AUTH_SALT, the same pattern as the AI keys.
- The same base derives `number` (sealing phone numbers) and `hash` (`number_hash`, `code_hash`).
- `whatsapp_key_state()` reports the key's state.
- Without sodium the key is refused: `wa_storage`.
- Accepted: 20–512 printable characters with no spaces.
- A blank field keeps the saved key; a box removes it.
- Audit rows: `whatsapp_key_saved` / `_removed`.
- The key is never shown and never stored inside an error.

### 13.2 Inbound by polling
**Cron:**
- The schedule `ews_wa_minute` (60 s) is added to the unconditional `cron_schedules` filter (employee-schedule-manager.php:301).
- `ews_whatsapp_tick` runs every minute. It is scheduled on switch-on, cleared on switch-off, and self-heals only while the
  feature is on.
- Order inside a 25 s budget: health check (every 5 min, or at once after an error), poll, send, status sync (every 5 min),
  approval scan (from W2, every 5 min), cleanup (hourly).
- `ews_whatsapp_send` stays a single event plus `spawn_cron`.
- Both hooks are added to `Lifecycle::CRON_HOOKS` and `Health\Routes::CRON_HOOKS`, and `ews_whatsapp_send` to `QUEUE_HOOKS`.

**When WP-Cron runs only on page visits:**
- A WhatsApp reply does not load a page, so on a quiet site it waits for the next visit.
- A server cron every minute is needed for prompt replies.
- Feature Configuration says nothing about cron today. The WhatsApp card adds a line about it, with an example, plus "Last
  read: {time}", which turns into a warning after 5 minutes. System Health already flags an overdue tick.

**Cursor (`PollWindow`), option `ews_whatsapp_poll` (autoload no):**
- `after = max(cursor − 10 min, now − catchup_hours (24 h))`. The 10-minute overlap catches messages that reach the gateway
  late with an older `sentAt`.
- The cursor moves only over processed items: `max(sentAt ?? createdAt)`. An empty page does not move it.
- Items older than `catchup_hours` are recorded `ignored/old`. Items older than 2 hours get a reply only if they are a command
  with an open token.

**Deduplication:**
- `inbound.dedup_key = sha256('um|account|id')`, UNIQUE. The INSERT is the claim, so two overlapping runs never handle the same
  message.
- A run lock `ews_with_lock('wa_poll', …, 'busy', 0)`. On SQLite, an `add_option` lease of 90 s instead.

**Limits per run:** 3 pages × 100 items, 30 commands or opt-ins, and the 25 s budget. The rest waits for the next run
(`pages_left`).

**Sender:**
- `number_hash(normalise(interlocutor))` identifies the contact.
- null (a hidden number) → `ignored/hidden`. An unknown hash → `ignored/unknown`, **no reply**, counted for rate limiting.

**Opt-in: the employee writes first:**
1. On My Profile, the person types their number and ticks the consent line.
2. The contact becomes `pending`. A 6-character code is made and its HMAC kept for 30 minutes.
3. The card shows the code and a `https://wa.me/{linked number}?text=START%20CODE` link (`ابدأ` in Arabic). **We send nothing.**
4. The poller sees START from that number; the code is checked with `hash_equals` and must be unexpired.
   - On success: `confirmed`, the audit row `whatsapp_confirmed`, and a reply "Linked … reply STOP to turn off".
   - A mismatch counts towards a lockout: 5 tries an hour.
5. The card refreshes every 10 s until the contact is confirmed.

**Reply grammar (W2 on):**
- Anchored: `(1|approve|موافق|نعم) CODE`, `(2|reject|رفض) CODE [reason]`, `START CODE`, `STOP|إيقاف`, `HELP|مساعدة`.
- The echo guard ignores any message containing `UnlimitedMessaging.app` or `Workforce One ·`.
- A swipe-reply does not stand in for the code (Q-N4).

**Several decisions in one cron run:** `whatsapp_decide_one()`:
1. `wp_set_current_user`, then `whatsapp_reset_request_state()`, which clears the per-user memos.
2. Call the decision function.
3. In `finally`, restore the user and reset again.

Then `whatsapp_flush()` at the end of the tick.

### 13.3 What drops out
- **The webhook is gone:** its REST route, path and header secrets, IP allow-list, `verify()`, the `wa_ip`/`wa_url` errors and
  the webhook doc. There is no public endpoint any more.
- **"Is this data from the gateway?"** We call the gateway ourselves over verified TLS with our key.
- **The freshness window becomes** deduplication, single-use expiring codes, `catchup_hours` and the LevelGuard step.
- **Delivery callbacks become** the status sync. **Buttons become** text codes.

**Controls on who can reach us:**
1. The number must be a confirmed contact.
2. 1:1 chats only, checked twice.
3. The code belongs to that user's own tokens, with the wrong-code lockout.
4. Unknown numbers get no reply.
5. The existing scope limits, daily cap, audit and alarm.

**Residual risk:**
- A stolen key cannot approve, because it can only create OUT messages. It can read the codes and send phishing as the
  company's number, so treat it as a password.
- The gateway, or someone controlling the linked session, can still inject IN messages until the codes expire. This is
  unchanged from §6.

### 13.4 The Free-plan watermark
- `MessageText::MAX = 1500` leaves room for the watermark. The real caps are much lower: notifications 300, prompts 500,
  replies 300.
- Our own messages are OUT and filtered out. The quoted prompt is in `replyToContent`, which is never read. The echo guard
  covers a prompt pasted back in.
- Reconciling compares `body_hash` with the watermark removed (`MessageText::stripWatermark()`).

### 13.5 Connection health and the outbox
**Health:**
- `ews_whatsapp_health` comes from `GET /account/{id}` every 5 minutes and after any error.
- The card shows: Connected, Disconnected (scan the QR again), Not linked, Blocked until…, Linked twice, Key refused, Missing
  scope, Account not found, or Received messages are not stored.
- "Test connection" lists the WhatsApp accounts: one is picked automatically, otherwise the admin chooses. The choice is
  stored in `ews_whatsapp_gateway.account_id` and sent with every call.
- `wa_required`: switching on needs a key, an account, and ACTIVE.
- When the number leaves ACTIVE, administrators get an in-app alarm (never on WhatsApp), at most every 6 hours, with the audit
  rows `whatsapp_disconnected` / `_reconnected`.

**Outbox while not ACTIVE, or after 401/403/404/429:**
- Nothing is sent. Rows stay `queued` and their tries are not used up.
- Each kind expires: confirm and reply 30 min; approval with its token; notify and digest after `notify_ttl_hours` (12).
- On reconnect, each person's waiting notifications become one digest, sent at the paced rate.

**Sending a row:**
1. Claim it: `sending`, `claimed_at`.
2. Map the result:
   - ok → `sent`, with `provider_id`;
   - final → `failed`;
   - retry → `queued`, with a backoff;
   - `WP_Error`, or 2xx without an id → `unknown`.

**Reconciling `unknown`:** look up OUT messages to that number since `claimed_at − 60s` with the same `content_hash`.
- Found → `sent`.
- Not found after 2 checks → `queued` again.

**Status sync, every 5 minutes, over OUT messages of the last 2 hours:**
- FAILED → `failed`.
- UNDELIVERABLE → `failed`, and the contact's `undeliverable` count goes up. At 3 the contact is `paused` and the person gets
  an in-app note.

### 13.6 Ban-risk measures (owner decides the defaults, Q-N3)
1. Employees write first. We never message a number that has not written to us.
2. Per person: 8 notifications a day and 4 an hour. Approval prompts have their own cap, 20 a day. Past the cap, messages fold
   into a digest, or one "N approvals are waiting" message.
3. Site-wide: 200 a day and 4 a minute. Warm-up: 50 a day for the first 14 days the number is ACTIVE.
4. Jitter of 4–12 s between our sends. We advise setting the gateway's `sendIntervalSeconds` to 10–15, but never change it
   ourselves.
5. No identical bulk text: every message names the person, templates come in 2–3 variants, and the link differs per message.
   More than 3 identical bodies within 10 minutes are spread at least 60 s apart.
6. STOP takes effect at once. UNDELIVERABLE pauses a contact. Quiet hours if the owner wants them (Q14).
7. The app link is a setting, `include_link`, on by default (Q-N5).

### 13.7 Data, files, tests
**Tables:**
- `contacts`: add `last_in_at`, `undeliverable` and the state `paused`. The code columns now hold the START code.
- `outbox`: add `claimed_at`, `expires_at`, `body_hash`, `gw_status`, the status `unknown`, and `KEY body_time`.
- `inbound`: add `sent_at`, and the kinds optin, echo, hidden, unknown and old. **No message text is stored.**
- `tokens` comes in W2 (schema 2). W1 creates contacts, outbox and inbound (schema 1).
- `uninstall.php` drops all four tables and deletes the `ews_whatsapp_*` options.

**Options:**
- `ews_feature_whatsapp`, `ews_whatsapp_gateway{account_id}`, and `ews_whatsapp_key` (secret).
- `ews_whatsapp_settings`: `person_daily`, `person_hourly`, `prompts_daily`, `site_daily`, `site_per_minute`, `warmup_days`,
  `notify_ttl_hours`, `catchup_hours`, `include_link`, `cc`, `reconfirm_days`. W2 adds the approval keys.
- Internal: `tables`, `schema`, `poll`, `health`, `last_delivery`.
- Removed: the hook key and hook secret, and `ews_whatsapp_token`.
- Errors: `wa_key`, `wa_storage`, `wa_account`, `wa_required`, `wa_table`, `wa_limits`, `wa_cc`. W2 adds `wa_days` and `wa_cap`.

**Files:**
- `src/WhatsApp/`: `Gateway`, `GatewayConfig`, `UmGateway`, `HttpCall`, `SendResult`, `Inbound`, `InboundPage`,
  `OutboundStatus`, `AccountState`, `PhoneNumber`, `Codes`, `MessageText`, `ReplyParser`, `ConfirmRules`, `Pacing`,
  `PollWindow`, `Backoff`, `WhatsAppSettings`, `ContactService`, `OutboxService`, `InboundService`, `Hooks`.
  W2 adds `TokenService` and `ApprovalLimits`.
- `src/WhatsApp/Data/`: `WhatsAppStore`, `WordPressWhatsAppStore`, `WordPressGatewayTransport`.
- `includes/trait-whatsapp.php`: controllers only, no SQL.
- Templates: `templates/app/whatsapp-card.php`, `templates/admin/features-whatsapp.php`.
- Assets: `app-whatsapp(-rtl).css`, `whatsapp-profile.js`.
- Changed: as in §9, without the REST route and without in-app code entry. Plus the `cron_schedules` filter,
  `Health\Routes`, `Lifecycle`, golden `hooks_added`, and the `whatsapp` module in modules.json.

**Unit tests:**
- `PhoneNumber`: every Egyptian form, Arabic and Persian digits, `@lid`, other countries, masking.
- `UmGateway`, against the spec's fixtures: every status, the query string, the parser's drops, `parseAccount`, the key
  removed from errors.
- `PollWindow`, `ReplyParser` (with the echo guard), `MessageText`, `Pacing`, `Backoff`, `ConfirmRules`, `WhatsAppSettings`.
- `OutboxService`: unknown and reconcile, holding while disconnected, expiry, the digest.
- `InboundService`: the dedup claim, unknown senders, the lockout.
- `Options`, `Lifecycle`, `Health\Routes`.

**E2E: `tests/e2e_whatsapp.py` + `e2e_whatsapp_mu.php`:**
- The fake gateway uses `pre_http_request`. It keeps a log and a send queue, answers 201 with an OUT store (watermark
  included), and serves an IN mailbox applying every filter, the account state and timeouts. The tick is run with
  `wp cron event run`.
- **Off:** no tables, no cron, no HTTP calls, golden unchanged.
- **Switching on:** each error, account choice, the minute tick, cleared on switch-off.
- **Opt-in:**
  - the right number is confirmed; the right code from another number is refused;
  - a wrong code, the lockout, an expired code;
  - `wa_taken`, STOP;
  - the same message in two polls is handled once;
  - a group message, our own echo, and a pasted prompt are all ignored.
- **Polling:**
  - a late message is read thanks to the overlap;
  - catch-up after downtime, within 24 h, older ones ignored;
  - more than 300 items continue next run;
  - lock busy;
  - 401, 404 and 429 leave the cursor where it is.
- **Notifications:**
  - policy × preference;
  - the body never leaks;
  - pacing and caps, warm-up, identical-body spacing;
  - retry on 500 and 429; 400 is final;
  - a timeout reconciles without a duplicate;
  - INACTIVE holds, expires, then a digest;
  - the alarm; UNDELIVERABLE ×3 pauses the contact;
  - a gateway timeout never breaks a leave request.
- **W2–W4:** the §10 approval matrix, two approvers in one poll, and a late command still inside its token's life.
- **Reruns:** e2e_features, settings_overview, notification_links, push, golden. Browser: the card states, in RTL too.

### 13.8 Risks (changes to §11)
- Replies are only as prompt as cron: without a server cron, they wait for a page visit.
- Hidden numbers (LID) cannot link.
- A personal number linked to the gateway exposes all of its messages through the API, so a dedicated number is advised.
- Duplicate sends are possible after a timeout. Reconciliation mitigates this.
- The gateway's polling limits are not documented: about 1,440 list calls a day, with a backoff on 429.
- Request memos can leak between decisions in one cron run; handled by `whatsapp_reset_request_state`, with a test.
- The W0 return codes must be mapped exactly: leave returns `done`, not `approved`. Unit-test the map.
- The Free plan means a watermark, 30-day retention and EU hosting. The privacy text names the gateway.

### 13.9 Release split (one release per approval type)
- **W1 — platform and notifications, no approvals:**
  - module, tables (schema 1), settings card (key, account, test, health, cron note, limits);
  - opt-in by START, STOP and HELP;
  - minute tick, outbox (pacing, caps, TTL, reconcile, digest);
  - WhatsApp column in Notification Settings, the My Profile card, a masked list for admins, privacy text, uninstall;
  - approval notifications go out as neutral notification texts;
  - off by default.
- **W2 — leave and leave cancellation by reply:**
  - `tokens` (schema 2), `TokenService`, `ApprovalLimits` (≤ 3 days, 20 a day, 24 h);
  - the approval scan: approver or substitute only;
  - the prompt shows the leave type;
  - reply grammar and the reason flow;
  - `whatsapp_decide_one` with `leave_decide` and `leave_cancel_decide`;
  - audit with the channel.
- **W3 — attendance corrections:** `cx_decide(…,'pending')`, the HR stage, and the new `cx_hr_waiting_ids()`.
- **W4 — shift swaps:** `swap_approver_decide`, plus `swap_peer_answer` only if Q7 says yes.
- Each of W2–W4 has its own switch, off by default.

### 13.10 Open questions for the owner
Still open from §11: Q5, Q7, Q8, Q9, Q11, Q12, Q13, Q14, Q15, Q16.

New:
- **N1:** Is the gateway's number a dedicated one?
- **N2:** A server cron every minute: is it possible? Is a 1–5 minute delay acceptable?
- **N3:** The limit defaults, and the advice on the gateway's send interval.
- **N4:** Does a swipe-reply count without typing the code?
- **N5:** Include the app link in messages?
- **N6:** How long do notifications wait while the number is disconnected (12 h)?
- **N7:** Who is told about a disconnect: the app only, or also by email?
- **N8:** Are the watermark line and the gateway's 30-day retention acceptable?
- **N9:** Opt-in: the person types their number and sends START (proposal), or sends START only?
- **N10:** Messages from unknown numbers: silence (proposal), or a single reply?
- **N11:** Is it acceptable that a hidden number (LID) cannot link? → answered in 3.31.181: they link by the code alone, behind a switch (docs/tasks/whatsapp-lid.md).

## Owner's answers to §13 (cards, 2026-12-05) — binding
- **N1:** a dedicated company number.
- **N2:** "both". Polling works with visits alone, and the owner will also add a server cron. The card shows the cron note and
  "Last read".
- **N9:** the person types their number on My Profile and sends `START code` from it; both must match.
- **N8:** the Free plan's watermark line and the gateway's 30-day EU retention are acceptable. The privacy text names them.
- **N3:** the proposed limits: 8 a day and 4 an hour per person; 200 a day and 4 a minute site-wide; 50 a day for the first
  14 days; 4–12 s between sends.
- **N5:** include the link, with a setting to turn it off.
- **N6:** notifications wait 12 hours while disconnected, then one summary per person on reconnect.
- **N10:** unknown numbers are ignored silently; only a count is kept.
- Still open for later releases: Q5, Q7, Q8, Q9, Q11–Q16, N4, N7, N11.
- **Q5:** a new "WhatsApp" column on Notification Settings, with the proposed defaults.
  - On: leave, vacation, correction, swap, schedule, and system/approval-needed.
  - Everything else off.
- **Q14:** quiet hours from 10 pm to 7 am, configurable. Notifications wait until morning; approval prompts go at any time.
- **Q13:** consent is enough; HR does not approve linking. The consent line and privacy text name the gateway, its 30-day EU
  retention, and the watermark.
- **Q16:** the mobile app API is not part of W1.
- **Q8:** one person per number. `wa_taken` gives a generic message.
- **Q9:** **administrators see full numbers.** The list is shown to settings managers only, and each view of it is written to the
  Audit Log. Numbers stay sealed at rest.
- **Q12:** the outbox and the inbound log are kept 30 days. No message text is stored.
- **Q15:** people re-confirm every 180 days by sending START again.

- **Owner, after testing W1 (2026-12-05):** a schedule notification carries the change itself ("Your schedule for Sunday is now
  Office"), not the neutral line. The schedule holds nothing private. Every other kind keeps the neutral line
  (`WhatsAppSettings::FULL_TEXT = ['schedule']`).
- **Owner, after testing W1:** the My Profile card works in place (AJAX), with no page load.

## 14. Sign In and Sign Out reminders on WhatsApp (owner, 2026-12-06)

What was there:
- **Sign In reminder:** a Smart Nudge ("Your workday started at 9:00 AM. You are not signed in yet."). It went as a phone push only, never through `notify()`, so it never reached WhatsApp, even when "Smart Nudges" was ticked.
- **Sign Out reminder:** "You did not sign out today", category `signout_reminder`. It went through `notify()`, so WhatsApp could send it. But it went as the neutral line "you have a new notification", and quiet hours held it until the next morning.

Owner's answers:
- **Sign In:** send it on WhatsApp when the administrator ticks it: the reminder's own text, within minutes, dropped if not sent within an hour, never held by quiet hours.
- **Sign Out:** send the reminder's own text (the signed-in time, nothing private). Quiet hours do not hold it, and it is dropped at midnight if it could not go the same day.

How:
- **Text and timing:**
  - `WhatsAppSettings::FULL_TEXT` gains `signout_reminder` and `smart_nudge`.
  - `TIMELY = ['smart_nudge' => 'hour', 'signout_reminder' => 'day']`.
  - `expiry()` gives at most an hour for the Sign In reminder, and local midnight (or the TTL, if sooner) for the Sign Out reminder.
- **Sending (`send_due`):** a timely row skips quiet hours. It is never merged into a summary, and other rows never merge it in. A daily limit retries it each minute, never tomorrow, until it expires. The site's per-minute and daily limits and the person's limits still apply.
- **The Sign In reminder:** `whatsapp_nudge($uid, $message, $url)` (whatsapp api) is called by the Smart Nudges cron for the **first** Sign In reminder of the day only (the repeats stay push only). It queues only for a person who is eligible (`Eligibility::why`, kind `smart_nudge`).
  - When it queues, the nudge counts as sent, so a person with WhatsApp and no push subscription is not sent it again every run.
  - Off: `whatsapp_on()` is false, nothing is read, nothing changes.
- **Labels and defaults:**
  - On WhatsApp the kind `smart_nudge` is labelled "Sign-in reminder".
  - The Notification Settings row says "On WhatsApp: the Sign In reminder only".
- **On for the employee to choose (owner, 2026-12-06):**
  - Both kinds are on in the administrator's WhatsApp column by default (inside a feature that is itself off by default), so they appear on My Profile and each person can untick them.
  - A column saved before them gets them on once (`WhatsAppSettings::ADDED_LATER`). A column saved since carries the `_reminders` mark and keeps the administrator's choice.

- **Outside the daily limits (owner, 2026-12-06: "no relation to the daily quota"):**
  - Neither the person's daily limit nor the site's (with the slow start) holds a Sign In / Out reminder (`Pacing::decide(..., $timely)`), and the reminders are not counted in those limits for other messages (`sentCounts`).
  - The site's per-minute limit and the person's per-hour limit still apply, to protect the number.

Review (Opus, read-only), fixed:
- (Before the owner took the reminders out of the daily limits; kept as a safety net.) A reminder over a daily limit is dropped at once, with the limit as its reason. Those counts reset only at midnight, so it could never go in time, and retrying it every minute held the 20 rows of each run.
- One Sign In reminder a day on WhatsApp (the `wa-<day>` mark in the nudge state), even when a schedule edit changes the reminder's identity.
- A misleading unit-test message.

Not changed:
- Two Smart Nudges runs at once could both send. This race already existed for push; the cron has no lock, and adding one would add a query while WhatsApp is off.
- A Sign In reminder not sent (kind off, not linked) is not counted in the log. Counting it would count every person who has not linked WhatsApp, every day.
- **Known gap:** the Smart Nudges reminder text is English in the plugin, so it goes in English, as the push does.
