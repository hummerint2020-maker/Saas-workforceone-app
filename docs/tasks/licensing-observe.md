# Licensing, phase 4: check in with HQ (observe only)

Issue #4 (HQ repo, PLAN.md phase 4) · base 3.31.196 · release 3.31.197. Inputs: HQ `docs/tasks/phase-3-licences.md`, HQ `Token.php` and `tools/verify-licence.php`. Design by the architect (read-only), saved before implementation as CLAUDE.md asks.

## 0. Summary

Module **licensing**: every 12 hours (and from a button) the site posts one check to `POST {WFO_HQ_URL}/wp-json/wfo-hq/v1/license/check`, verifies the signed token exactly as `tools/verify-licence.php` does, stores the result and shows it on a new wp-admin page «الاشتراك / Subscription». **Nothing is enforced**; the site reports `mode_applied: "none"`. Without `WFO_HQ_URL`: no hook, cron, menu, option write or HTTP, so Golden and every e2e test stay unchanged.

The plugin still supports **PHP 7.4** (CI lint, phpcs `7.4-`): no readonly, enums, match, never, constructor promotion; literal byte counts instead of `SODIUM_*` constants (sodium_compat ships with WordPress ≥ 5.2).

## 1. Data model

No schema change.

| Constant (wp-config.php) | Meaning |
|---|---|
| `WFO_HQ_URL` | HQ base URL; **the switch** (on when a non-empty string and not multisite). `https://` only, no userinfo/query/fragment. Endpoint = URL + `/wp-json/wfo-hq/v1/license/check`. |
| `WFO_HQ_LICENSE_KEY` | The 43-character key (canonical base64url of 32 bytes). |
| `WFO_HQ_LICENSE_KEY_FILE` | Absolute path to a file with the key (≤ 256 bytes, trimmed), recommended in `WFO_PRIVATE_DIR`. Both key constants → problem `key_twice`. |
| `WFO_HQ_TRUSTED_KEYS` | Optional `kid => public key` array that **replaces** the shipped list (tests, dropping a leaked kid). |
| `WFO_HQ_ALLOW_HTTP` | Test only: allows `http://`; the page shows a warning. |

The key never reaches an option, log, Audit Log or Settings Overview; the page shows its first 8 characters (as HQ does).

Option **`ews_license_state`** (listed in `Options.php`, internal, default `[]`, autoload no), versioned array: `v, attempt_at, trigger (cron|retry|button), result, reason, http, hq_code, retry_until, failures, skew, sent{employees, daily_workers, plugin_version}, ok_at, token, nonce, payload`.
- `result`: ok, unverified, unauthorized, site_mismatch, https_required, rejected, rate_limited, unavailable, network, redirect, bad_response, config, internal.
- `token/nonce/payload` = the last **verified** licence; replaced only by a newer verified one (`iat` ≥ stored); a failure never clears them.

Upgrade creates nothing; removing `WFO_HQ_URL` unschedules the event on the next request and hides the page (state kept); `ews_license_tick` joins `Lifecycle::CRON_HOOKS`.

## 2. Files

Pure rules in `workforce-one/src/Licensing/` (no WordPress): `Base64Url` (strict, as HQ), `SiteHost` (as HQ), `TrustedKeys` (`SHIPPED` placeholder, override replaces, bad entries dropped), `Token` (port of HQ `Token::verify`, same order and reason codes; `payload()` shape check → `bad_payload`), `Licence` (value object, unknown keys ignored), `Config` (problems: bad_url, http_url, no_key, key_twice, bad_key, key_file_unreadable, bad_site_host, no_sodium block HTTP; no_trusted_keys only warns), `CheckBody` (exact keys, `mode_applied: "none"`, clean PHP version `MAJOR.MINOR.RELEASE`, `wp` only when it matches HQ's regex, plugin version checked locally), ports `Http`, `StateStore`, `Clock`, `Random`, service `Client` (config → claim attempt → POST → map → re-load + merge + save; `Outcome` with `retryAt` only on the first network/5xx failure in a row, clamp(Retry-After, 1800, 21600)), `SubscriptionView` (presenter).

WordPress glue: `src/Licensing/Hooks.php`, `src/Licensing/Data/{ConstantsConfig, WordPressHttp, WordPressStateStore, SystemClock, SystemRandom}` (raw `get_option('home')`, not `home_url()`; `wp_remote_post` timeout 10, redirection 0, sslverify, 16 KB cap; only WP error codes kept), `includes/trait-licensing.php` (`license_enabled`, `license_boot`, `license_tick`, `license_facts`, `admin_subscription`, `license_refresh`), `dw_active_count()` in the daily-workers trait (no table creation), menu + nav entries, `templates/admin/subscription.php`, `assets/css/admin-subscription{,-rtl}.css`. Cron: built-in `twicedaily`, first run at +60 s … +61 min (jitter).

### 2.1 HQ answers

| HQ answer | result | Retry |
|---|---|---|
| 200, bare token that verifies with a valid payload | ok (stored) | — |
| 200, verify fails | unverified + reason | — |
| 200, other body | bad_response | first failure |
| 3xx | redirect | — |
| 401 | unauthorized | no |
| 403 site_mismatch / https_required | same name | — |
| 400 | rejected + hq_code | — |
| 429 | rate_limited, retry_until = clamp(Retry-After, 60, 86400) | — |
| 503 / 5xx | unavailable | first failure |
| WP_Error | network | first failure |

HQ's `message` is never stored; `code` only if `^[a-z_]{1,40}$`; clock skew from the `Date` header.

Changed while building (review findings, 3.31.197): a 503 sets `retry_until` too (clamp(Retry-After, 60, 86400), so the button waits as long as HQ asks); `bad_response` also covers any other non-3xx/4xx/5xx status; a first failure from the button gets the same one retry as one from the schedule; a blank `WFO_HQ_URL` is off; a `WFO_HQ_TRUSTED_KEYS` that is not an array is reported (`bad_trusted_keys`) and the shipped list is used.

## 3. Trusted keys

`TrustedKeys::SHIPPED` in code; the owner pastes the line from HQ's `signing-key create`. Until then the placeholder is ignored: checks still reach HQ (HQ records them) and the page says the signing key is unknown. Tests use a fixed seed; e2e sets `WFO_HQ_TRUSTED_KEYS`; `tests/fixtures/licence-v1-vector.json` is generated by HQ's own classes and must verify here (two codebases, same bytes).

## 4. Off by default

When `WFO_HQ_URL` is not defined, `license_boot()` makes one `defined()` check and one in-memory `wp_next_scheduled()`, then returns. Golden's static inventory names the two new hooks (`tests/golden/expected.json`). Settings Overview gains one row (`ews_license_state`, kind `data`: the export shows a count, never the licence). Because the option is in `Options::all()`, WordPress's option preload on every request names it too (one more name in the same query, nothing written).

## 5. The page

Capability `ews_manage_settings`; refused while off. Shows: status chip (icon + word), band «للمتابعة فقط: لا شيء يُطبَّق في هذا الإصدار», licence card (mode, status, plan, period end, next mode and date, valid until / expired), limits against local counts (over-limit flagged, not enforced), features HQ vs this site, last check (time, result in words, trigger, failures, retry allowed after, last good licence, skew warning, what was sent), technical details collapsed (HQ host, key prefix and source, trusted kids, config problems, test-mode warning). Refresh: admin-post `ews_license_refresh`, nonce, capability, refused within 60 s of the last attempt or while Retry-After holds, PRG with `license_done=<result>`.

Mockup first: `docs/mockups/subscription/`, screens sub-ok, sub-unreachable, sub-refused, sub-another-site, sub-never, sub-config, sub-unverified, Arabic and English.

## 6. Edge cases

Clock skew (iat_future, shown); HQ down for days (12-hour ticks + one retry, last good kept and shown expired after exp); key revoked (401) vs unknown signing kid (update the plugin); site moved (403 site_mismatch, HQ resets); www vs bare host are different; multisite off; DISABLE_WP_CRON needs system cron; cron + button at once (the claim and the merge each read and write under a MySQL named lock; a press re-checks the one-minute gap inside the claim; an older attempt never hides a newer one, an older iat never replaces a newer one, and only the attempt that was recorded schedules a retry); a stored attempt time more than 10 minutes ahead of now (the clock was stepped back) is stale and overwritten; an all-digit kid such as `2027` is kept (PHP makes it an integer key); JSON-quoted token = bad_response; key never in a query string, redirect or log.

## 7. Tests

PHPUnit: Token (valid, HQ vector, every character changed, other site, nonce, expired boundary, iat boundary, unknown kid, v 2 / "1", missing fields, non-canonical base64url, length, parts, signature size, depth, payload shape), Config, TrustedKeys, SiteHost, CheckBody (HQ regexes copied as constants), Client with fakes (every table row, no HTTP on config problems, headers and body, last good kept, failures, retryAt, merge rules), View. e2e `tests/e2e_licensing.py` + mu-plugin stubbing `pre_http_request` for `hq.e2e.test` (signs with the test seed): off = nothing at all; on = request shape and page; each answer; button rules; nothing enforced with HQ saying blocked; removal unschedules. Module/layer/translation checks updated.

## 8. Release

3.31.197: version lines, readme, CHANGELOG, Golden expected.json, ARCHITECTURE.md, modules.json/md, mockups README.

## 9. Risks

Format drift between two implementations (vector + copied regexes); HQ's version regex rejecting real PHP strings (clean versions sent); placeholder kid (phase 5 must not ship without a real kid); host mismatch; Golden's static inventory; version clash with WFplugin on the next sync; cron not running; sodium_compat speed (cron only).

## 10. Open questions for Ahmed (defaults used)

1. Key location [`WFO_HQ_LICENSE_KEY` or `WFO_HQ_LICENSE_KEY_FILE` in `WFO_PRIVATE_DIR`; both = error]
2. Who sees the page [`ews_manage_settings`]
3. What counts as an employee [every active employee; daily workers with status active]
4. `WFO_HQ_TRUSTED_KEYS` replaces the shipped keys [yes]
5. Real public key for kid 2026a before merge [placeholder until HQ production has its key]
6. Spare offline signing key as a second kid [yes, when created]
7. Multisite [off]
8. Version [3.31.197]
9. First check [1–61 minutes after setting WFO_HQ_URL, then every 12 hours]
10. Retry after an error [one retry after 30 min or Retry-After, max 6 h]
11. Show HQ's limits and features now [yes, with the "not enforced" band]
12. Keep the last licence when WFO_HQ_URL is removed [yes, hidden]
13. Refresh rate limit [once a minute, not during Retry-After]
14. Audit Log entry for Refresh [no]
15. Cross-repo CI job [not now: vector + manual staging check]
