# WhatsApp: hidden numbers (LID) link by code. Design

Target release: 3.31.181. This is my assumption: expected.json says 3.31.180 is the current release.
Builds on: W1 (docs/tasks/whatsapp.md §13, owner N9, Q8, N10), W2 (docs/tasks/whatsapp-w2.md). This design closes open question N11.

## 0. Owner's decisions (binding, 2026-12-09)
1. A person whose WhatsApp sends a hidden ID (`interlocutor` = `<digits>@lid`) may link by the code alone.
   - Once linked, the hidden ID gets everything a number gets: notifications (still sent to the typed number), STOP and HELP, and W2 swipe-reply 1/2.
2. It has its own switch under WhatsApp on Feature Configuration, **off by default**.
   - While off, nothing changes: no table or column change, pages byte-identical, and @lid messages are still recorded as `hidden`.

## 1. What happens today (code facts this design relies on)
- **Parsing:** `UmGateway::parseInbound()` sets `from = PhoneNumber::normalise(interlocutor)`. `normalise()` returns null for anything with `@` other than `@s.whatsapp.net` or `@c.us`.
- **Inbound handling:** `whatsapp_handle_inbound()` (includes/trait-whatsapp.php:365):
  - builds `$hash = number_hash(from)` or `''`;
  - `claimInbound` uses `from_hash=''`;
  - `from===null` gives kind `hidden`, then return.
  - Otherwise `contactByHash` (by `number_hash`). START checks `$c->code_hash` and the expiry, with `BAD_PER_HOUR` counted per `from_hash`.
- **Sending:** always to `whatsapp_number_open($contact)`, the typed number (`send_due`, `reconcile`).
- **W2 (`whatsapp_command`, trait-whatsapp-approvals.php:146):**
  - compares `token.number_hash` with `contact.number_hash`. That still holds for a hidden-ID person: the number is the same typed number.
  - counts the once-an-hour hints with `inboundCount($c->number_hash,'hint')`. This **breaks for a hidden ID**: the inbound row's `from_hash` is the hidden-ID hash, so the count is always 0 and every stray "ok" gets a hint. It must count by the sender's hash (see §4).
- **Codes:** `HMAC(secret('hash'), 'code|'+code)` in `contacts.code_hash`.
  - There is no index on `code_hash`, and codes are not unique across people. Today each code is checked only against the contact the number points to.
- **Schema convention:** tables and columns are made in the Features validate step (`ensureSchema` / `ensureTokens`), with `ews_schema_target()` not bumped.
  - `ensureSchema(true)` also runs from `whatsapp_schema_ready()` and `ensureTokens()`. So the hidden-ID columns **must not** be added to the existing `CREATE TABLE contacts` text, or a W2 switch-on would add them while this switch is off.
- **Uninstall:** drops `ews_wa_*` and deletes the `ews_%` options. A new option is covered by that.

## 2. Parsing (pure)
- **`PhoneNumber::hiddenId(string $raw): ?string`** (new):
  - matches `/^(\d{5,20})(?::\d{1,3})?@lid$/` after trim. The `:NN` device suffix is dropped.
  - returns `'lid:'.$digits`, or null.
  - `normalise()` is unchanged (it still returns null for @lid).
- **`UmGateway::parseInbound()`:** each item gains `'lid' => $from===null ? PhoneNumber::hiddenId(interlocutor) : null`.
  - This is pure and has no effect unless the switch is on. The array shape and phpdoc are updated, and `$m` docblocks in `handle_inbound` and `poll` gain `lid:?string`.
- **`whatsapp_lid_hash($lid)`** (trait, new): `hash_hmac('sha256','lid|'.$lid, $this->whatsapp_secret('hash'))`.
  - Same secret as `number_hash`, with its own prefix, so it can never equal a number hash.
- The hidden ID itself is never stored in clear and never logged. It has no number to mask, so it shows nowhere.

## 3. Data
**Switch option:** `ews_whatsapp_lid` = `['on'=>0|1,'made'=>0|1,'on_at'=>ts]`, not autoloaded.
- Registered in `src/Settings/Options.php` (group features, kind grouped, builtin "off", page ews31-features).
- `made` works like `ews_leave_files_table`: it lets the cleanup and forget paths know the columns exist without a `SHOW COLUMNS` query.

**Columns on `ews_wa_contacts`, added only when the switch is first turned on:**
```
lid_hash   CHAR(64) NULL          -- UNIQUE KEY lid_hash (lid_hash)
linked_via VARCHAR(6) NULL        -- NULL/'number': START came from the typed number; 'lid': linked by code alone
KEY code_hash (code_hash)         -- the code-alone lookup
```

**`WhatsAppStore` / `WordPressWhatsAppStore` additions.** Each returns empty, false or no-op while `!lidReady()`:
- `lidReady(): bool`: a memoised `SHOW COLUMNS FROM contacts LIKE 'lid_hash'`, called only when the option has `made`.
- `ensureLid(): bool`:
  - first `ensureSchema(true)`;
  - then `dbDelta` with the contacts `CREATE TABLE` text **plus** the two columns and two keys. Make the base column list a private `contactsSql(bool $lid)` used by both, so the text is not duplicated. `dbDelta` handles the SQLite translation, which is why it is used rather than a raw `ALTER`;
  - finally resets the memo.
- `contactByLid(string $lidHash): ?object`
- `contactsByCode(string $codeHash, string $notBefore): list<object>`: `WHERE code_hash=%s AND code_expires>=%s AND state IN ('pending','confirmed') AND number_hash IS NOT NULL LIMIT 2`.
- `codeTaken(string $codeHash, string $now, int $exceptUser): bool`
- `releaseLid(string $lidHash, int $exceptUser): void`: sets `lid_hash=NULL, linked_via=NULL` on any other contact that is not `confirmed`.
- `inboundKindCount(string $kind, string $since): int`: site-wide, using the `created_at` key.
- `lidLinkedCount(): int`: `state='confirmed' AND linked_via='lid'`.

**Upgrade path:** none while off.
- On the first switch-on: `whatsapp_lid_validate()` → `ensureLid()`. A failure gives `features_error=wa_table`.
- Then `made=1` is saved.
- Columns are never dropped: switching off keeps them, and uninstall drops the table.

**Lifecycle. Every write of `lid_hash` / `linked_via` is guarded by `whatsapp_lid_made()`, because writing an unknown column would fail the whole `saveContact`.**
| Event | Proposed handling |
|---|---|
| Linked by code from a hidden ID | `lid_hash=H, linked_via='lid'`, `releaseLid(H, uid)` first |
| START later from the typed number (number proven) | `linked_via=NULL`; `lid_hash` kept |
| START from a known hidden ID (180-day reconfirm) | normal START path against that contact; `lid_hash` kept |
| Number changed on My Profile (`whatsapp_number_save`) | clear `lid_hash, linked_via` (they re-link). Owner question O4 |
| STOP | `lid_hash` kept, so the later STOP/HELP still resolves. Re-linking goes through `number_save` anyway |
| `whatsapp_forget` (off, admin off, user deleted) | add `lid_hash=>null, linked_via=>null` to the cleared fields |
| `releaseHash` (another user typed the same number) | unchanged SQL (no new column in it). A stale `lid_hash` on an `off` row is released by `releaseLid` at the next link |
| Uninstall | table dropped; option deleted by the `ews_%` sweep |
| Switch turned off later | §7, owner question O1 |

## 4. Inbound routing: changes to `whatsapp_handle_inbound()`
```
$from=$m['from']; $lid=null;
if($from===null && ($m['lid']??null)!==null && $this->whatsapp_lid_on()) $lid=$m['lid'];
$hash = $from!==null ? number_hash($from) : ($lid!==null ? $this->whatsapp_lid_hash($lid) : '');
claimInbound($key, from_hash=$hash ...)                    // '' and 'hidden' exactly as today while off
tooOld → 'old'
if($from===null && $lid===null){ kind 'hidden'; return; }  // unchanged while off
$c = $from!==null ? contactByHash($hash) : $store->contactByLid($hash);
if($lid!==null && (!$c || $c->state==='off')) return $this->whatsapp_lid_link($m,$key,$hash,$at,$now);
... rest as today, with two changes:
  - whatsapp_command($c,$m,$kind,$reason,$at,$now,$key,$hash)   // new last param: the sender's hash
  - START success: when whatsapp_lid_made(): from a number → +['linked_via'=>null]; from a hidden ID → keep lid_hash
```

**`whatsapp_lid_on()`:** `whatsapp_on() && !empty(lid option['on']) && store->lidReady()`, memoised per request. While WhatsApp is off it reads nothing.

**`whatsapp_lid_link()`** (new, in the new trait). It runs under the existing `wa_poll` lock, so links are made one at a time.
1. `ReplyParser::parse()`. Anything but START gives kind `hidden`, no reply. This is N10: an unknown sender gets silence.
2. Per hidden ID: `inboundCount($hash,'lid_bad', -1h) >= Codes::BAD_PER_HOUR` (5) gives `locked`.
3. Site-wide cap: `inboundKindCount('lid_bad', -1h) >= Codes::LID_BAD_SITE_PER_HOUR` (proposed 20; owner question O6) gives `lid_locked`.
   - This pauses code-alone linking only. Linking by number is unaffected.
4. `contactsByCode(Codes::hash($code), utc(($at?:$now)-60))`.
   - If the count is not exactly 1, the kind is `lid_bad`. An ambiguous match is never a link.
5. `$other = contactByLid($hash)`. If it belongs to another user and is `confirmed`, the kind is `lid_taken`.
   - Q8 applies: one person per WhatsApp. There is no WhatsApp reply.
   - `set_transient('ews_wa_notice_'.$uid,'taken',1800)` so the person's card shows the existing "taken" notice on its next status poll.
6. `releaseLid($hash,$uid)`.
7. `saveContact($uid, ['state'=>'confirmed','code_hash'=>null,'code_expires'=>null,'confirmed_at'=>now,'last_in_at'=>now,'undeliverable'=>0,'lid_hash'=>$hash,'linked_via'=>'lid'])`.
   - If the unique key rejects the write (a race), the kind is `lid_taken`.
8. `updateInbound(kind 'start', user_id)`.
9. `whatsapp_audit_as($uid,'whatsapp_confirmed','Linked WhatsApp '.mask(number).' by code alone (WhatsApp hides the sender\'s number)')`.
10. `whatsapp_reply($uid,'lid_confirm',$late)`. It goes to the typed number with its own line (§6). Owner question O3.

**New inbound kinds**, all ≤ 10 chars for `VARCHAR(10)`: `lid_bad`, `lid_locked`, `lid_taken`. `hidden`, `locked` and `start` keep their meaning.

**Code uniqueness:** while `whatsapp_lid_on()`, `whatsapp_new_code()` draws again (at most 3 times) when `codeTaken(hash, now, uid)`.
- One query, only while on. It is backed by the ambiguity rule in step 4.

**Brute force arithmetic:** 31^6 ≈ 8.9e8 codes. With about 10 live codes, a 20-an-hour site cap gives about 5e-6 per day.
- A correct guess links the attacker's WhatsApp to a pending person. The attacker gets STOP/HELP for that person.
- The attacker cannot decide leave: prompts go to the typed number, so the attacker never holds a message to swipe-reply to. See risk R3.

**W2 (`whatsapp_command`):**
- **Hint count fix:** `inboundCount($fromHash,'hint',…)`. While off, `$fromHash === $c->number_hash`, so behaviour is identical.
- **Sender rule for code-alone contacts:** when `linked_via==='lid'`, approve/reject are accepted only when `$fromHash === $c->lid_hash`.
  - The reason: the typed number is unproven. Whoever really holds it receives the prompts and could otherwise decide (R1).
  - A decision from the number gets the `expired`-style answer, and the token stays open.
  - STOP and HELP are accepted from either the hidden ID or the number; the number holder may stop spam. Owner question O2.
- Tokens (`number_hash`), the daily cap, `decide_as`, the audit "· from WhatsApp" and the in-app notice are unchanged. The LID contact is `$c`, exactly like a number contact.

**Reconcile risk:** `whatsapp_reconcile` matches the gateway's OUT `interlocutor` against the typed number.
- If Unlimited Messaging reports our sends to a LID chat as `@lid`, a timed-out send is never found and is re-sent after three looks.
- Proposal: `parseOutbound` adds `lid`. When the hidden-ID switch is on, a match also counts when `lid_hash(o.lid) === contact.lid_hash`. This needs the gateway check in O8.

**Probe** (the swipe-reply check): while the hidden-ID switch is on, each entry also records `'hidden'=>$m['from']===null`. The template adds " · hidden number: Yes/No" only when `isset($p['hidden'])`, so nothing changes while off.

## 5. Features page block
Template `templates/admin/features-whatsapp.php`: a new `<tr>` placed after the approvals row and before "Linked people", inside `<?php if ($wa['on']): ?>`. Golden runs with WhatsApp off, so the page stays byte-identical. Exact block, to be mocked up first in `docs/mockups/whatsapp/lid-features-off.{en,ar}.html` and `lid-features-on.{en,ar}.html`:
- **th:** "Hidden numbers"
- **Controls:** `<input type="hidden" name="wa_lid_present" value="1">` and a checkbox `wa_lid`: **"Let people whose WhatsApp hides their number link by the code alone"**
- **Description:** "Off by default. Some WhatsApp accounts send messages without their phone number (a hidden ID). With this on, sending START and the code from My Profile links that WhatsApp even though its number cannot be checked. Notifications and leave approval messages still go to the number the person typed; replies, STOP and approvals are read from the hidden ID."
- **Risk line** (`wfo-wa-risk`): "The typed number is not checked for these people: if someone types a wrong number, their messages go to that number. Each link is in the Audit Log."
- **Stats:** "Messages from hidden numbers in the last 30 days: %d" (`inboundKindCount('hidden', -30d)`).
  - When on, add " · Linked by code: %d" (`lidLinkedCount()`).
  - The hidden count is the "hidden counts" view. It is put here, not on the WhatsApp log page, so the log page is not changed while the switch is off (O7).

**Linked people table** (the audited list): the state cell appends " · by code (number hidden)" when `($c->linked_via ?? '')==='lid'`.
- The column does not exist while off, so the output is identical.
- The Notification Policy Center summary is unchanged.

**Validate and save:**
- `whatsapp_lid_validate($post,$wa_on)` is called from `whatsapp_features_validate()`. It follows the pattern of `whatsapp_approvals_validate`:
  - not posted or not `manage_options` → null;
  - on without WhatsApp on → `wa_lid_needs_wa`;
  - WhatsApp being turned off forces it off;
  - on and not made → `ensureLid()`, or `wa_table`.
- `whatsapp_lid_save()`:
  - writes only on a change;
  - on → `on_at=now`, `made=1`;
  - audit `whatsapp_lid_update` "Hidden-number linking: on/off";
  - the off actions in §7.
- New `features_error` strings: `wa_lid_needs_wa`, reusing the `wa_table` text. Both are added to the error map.

## 6. My Profile text (mockups `lid-profile-linked.{en,ar}.html`, `lid-chat.{en,ar}.html`)
- **Pending card:** while on, the hint "Send it from the number you typed." becomes "Send it from your WhatsApp on that number." Owner question O5; the alternative is no change.
- **Linked card with `linked_via==='lid'`:** one line under the number: "Your WhatsApp hides its number, so it was linked by the code. Messages go to the number above; if they do not arrive, use Change the number."
  - This catches typos. While off, `linked_via` is never set, so nothing changes.
- **Reply `lid_confirm`:** "your WhatsApp is linked by its code. Notifications go to the number you typed on My Profile. Send STOP at any time to turn them off."
  - It goes to the typed number. The person sees it in the same chat only if the number is theirs.

## 7. Switch turned off later (proposal; owner question O1)
- **Proposal:**
  - @lid messages become `hidden` again (the off state is exactly the current behaviour);
  - `lid_hash` is kept, so switching on again restores the links;
  - contacts with `linked_via='lid'` stay `confirmed` and keep getting notifications at their typed number. They consented, and they can stop from My Profile;
  - because their replies can no longer be read, on switch-off: `voidTokens(uid,'lid_off')` and `approve=0` for those contacts. Otherwise W2 would keep sending prompts they cannot answer.
  - The audit row lists how many were affected.
- **Alternatives for the owner:**
  - (b) set them back to `pending`, so they must re-link;
  - (c) keep reading already-linked hidden IDs while off. This breaks "nothing changes while off".

## 8. Files and functions
- `src/WhatsApp/PhoneNumber.php`: add `hiddenId()`.
- `src/WhatsApp/UmGateway.php`: `parseInbound` gains `lid`; `parseOutbound` gains `lid` (only if O8 confirms).
- `src/WhatsApp/Codes.php`: add `LID_BAD_PER_HOUR_SITE = 20`.
- `src/WhatsApp/LidSettings.php` (new, pure): `get($saved)` and `fromPost($post,$was,$now)`, in the style of `ApprovalSettings`.
- `src/WhatsApp/Data/WhatsAppStore.php` and `WordPressWhatsAppStore.php`: the §3 methods, plus the `contactsSql(bool $lid)` refactor.
- `includes/trait-whatsapp-lid.php` (new, `EWS_WhatsApp_Lid_Trait`, no SQL so it passes traits_clean):
  - `whatsapp_lid_settings`, `whatsapp_lid_on`, `whatsapp_lid_made`, `whatsapp_lid_hash`, `whatsapp_lid_link`;
  - `whatsapp_lid_view`, `whatsapp_lid_validate`, `whatsapp_lid_save`, `whatsapp_lid_switch_off`.
  - Required, and added to the `use` list in `employee-schedule-manager.php`.
  - Registered in the module map the check_modules test reads.
- `includes/trait-whatsapp.php`:
  - `whatsapp_handle_inbound` (§4);
  - `whatsapp_reply` (`lid_confirm` line);
  - `whatsapp_new_code` (uniqueness while on);
  - `whatsapp_number_save` and `whatsapp_forget` (clear the LID fields when made);
  - `whatsapp_features_view` (`'lid'=>$on?$this->whatsapp_lid_view():null`, and `via` in people rows);
  - `whatsapp_features_validate` / `_save` (call the LID ones);
  - `whatsapp_poll` (the probe's `hidden` field while on);
  - `whatsapp_reconcile` (O8).
- `includes/trait-whatsapp-approvals.php`: `whatsapp_command` gains `$fromHash`; the hint count and the `linked_via` sender rule.
- Templates: `templates/admin/features-whatsapp.php` (the row, the people marker, the probe segment) and `templates/app/whatsapp-card.php` (pending hint, linked line); `whatsapp_profile_card_html` passes `via`.
- `src/Settings/Options.php`: `ews_whatsapp_lid`. **Golden check:** `trait-core.php:83` primes `Options::all()`, so the IN list grows. Confirm, as W2 did for `ews_whatsapp_approvals`, that the golden traces do not capture that query text; otherwise record it in expected.json.
- Translations: the new strings go into the catalog and the .po/.pot for en and ar (check_translations, check_message_catalog).
- Docs: `docs/tasks/whatsapp-lid.md` (this design); mark N11 answered in whatsapp.md §13.10; add the mockups and link them from `docs/mockups/whatsapp/index.html`.

## 9. Tests
**Unit (`tests/unit/WhatsAppTest.php`):**
- `hiddenId`: `123456789@lid` gives `lid:123456789`; `123456789:12@lid` gives the same; `abc@lid`, `@lid`, `123@s.whatsapp.net`, a plain number and 25 digits give null.
- `normalise('…@lid')` is still null.
- `parseInbound`: m9 has `from=null` and `lid='lid:123'`; a number sender has `lid=null`.
- `LidSettings` get/fromPost defaults: off, `on_at`.
- `Codes::LID_BAD_PER_HOUR_SITE` bounds.
- The lid hash differs from the number hash for the same digits; this needs a small pure helper, or test it through the trait in e2e.

**e2e (new `tests/e2e_whatsapp_lid.py`)**, using the fake gateway: `inbound(mid, '987654321@lid', …)`; the mu needs no change, because interlocutor is free text.
- **Hidden-ID switch off** (WhatsApp on):
  - `START <valid code>` from @lid gives kind `hidden`, `from_hash=''`, no link and no reply;
  - no `lid_hash` column (`SHOW COLUMNS`);
  - the Features row is shown unchecked; the people list and card are unchanged.
- **Switch on without WhatsApp:** `wa_lid_needs_wa`.
- **Switch on:** the column and keys are made, the option has `made=1`, and the audit row exists.
- **Linking by code:**
  - pending emp1 sends `START code` from @lid: confirmed, `linked_via='lid'`, `lid_hash` set, the reply goes to the typed number with the `lid_confirm` text, audit "by code alone";
  - the card shows the linked line;
  - the same message read twice is handled once.
- **Wrong codes:** 5 wrong codes from one hidden ID give `locked`. Wrong codes from 20 different hidden IDs give `lid_locked` for the 21st, while a number START still links.
- **Expired code** (code_expires moved back) gives `lid_bad`. Two contacts forced to the same `code_hash` give `lid_bad` (ambiguous).
- **Hidden ID already linked to confirmed user A,** with a valid code for B: `lid_taken`, B not linked, B's card shows "taken".
- **After linking:** STOP from @lid stops (the final reply goes to the number); HELP from @lid gets the help reply; notifications go to the typed number.
- **Reconfirm** (`confirmed_at` older than 180 days): START from @lid with the new code confirms; `lid_hash` is kept.
- **Number proven later:** START from the typed number with a new code gives `linked_via=NULL`.
- **Number changed:** `lid_hash` is cleared, and @lid becomes `hidden` (unlinked). **forget:** cleared.
- **Switch off:** @lid becomes `hidden` again; the contact stays confirmed; open tokens are voided and `approve=0` (per O1); switching on again restores routing.
- **Probe while on:** entries carry `hidden`.

**e2e W2 (extend `tests/e2e_whatsapp_leave.py`, or a section in the new file):**
- A hidden-ID-linked approver opts in. A swipe-reply "1" from @lid on the prompt approves level 1: audit "from WhatsApp", the in-app notice is sent.
- "2 reason" from @lid rejects.
- "1" from the typed number for a `linked_via='lid'` contact decides nothing and the token stays open.
- Two stray "ok" messages from @lid in an hour give one hint, not two (the hint-count fix).
- Regression: the existing number path still gives one hint.

**Rerun:** e2e_whatsapp.py and e2e_whatsapp_leave.py unchanged (they must pass as is), e2e_features, settings overview, unit, phpstan, phpcs, check_modules, check_translations, check_message_catalog.

**Golden:** `expected.json` adds nothing for pages or actions; WhatsApp is off in the snapshot, so the pages are byte-identical. The inventory adds no hook, admin-post action or REST route. Only the Options prime list may need noting; see §8.

## 10. Risks
- **R1 (main): the typed number is unproven.** Under N9 it was proven by START from the number; code alone drops that proof.
  - A typo, or a malicious entry of someone else's number, sends that person's notifications to a stranger: first name, neutral line, link.
  - With W2, it sends leave prompts (employee name, leave type, dates) to the stranger.
  - It also blocks the real owner of that number (Q8, `taken`).
  - Partly mitigated: decisions are accepted only from the hidden ID, the "linked by code" line, the audit and the admin marker.
  - Fully mitigated only by the optional proof in O3.
- **R2:** codes are now matched across all pending people. Covered by: uniqueness at issue, the ambiguity rule, the per-hidden-ID 5/h limit, the site-wide 20/h cap, and the 30-minute life.
- **R3:** a guessed code links an attacker's WhatsApp to a victim's account: they can STOP or HELP, but cannot decide leave (they hold no prompt). A modified client forging `replyToExternalId` would need WhatsApp's random message id.
- **R4:** the hint over-sending bug (§4) exists only for hidden IDs; the fix is a no-op for numbers.
- **R5:** the gateway's handling of `@lid` for OUT messages and replies is undocumented. Reconcile duplicates are possible after a timeout until O8 is checked.
- **R6:** writing `lid_hash` or `linked_via` before the column exists would fail the whole `saveContact`. Every such write is guarded by `whatsapp_lid_made()` and `lidReady()`; test the forget path with the switch never on.
- **R7:** a person who was number-linked and later shows up as a hidden ID (privacy change) gets silence until they re-link. See O9.

## 11. Open questions for the owner (not decided here)
- **O1:** the switch turned off later. (a) Hidden-ID-linked people keep notifications, but their WhatsApp replies are ignored and approving from WhatsApp turns off (proposal); (b) they go back to "waiting" and must re-link; (c) already-linked hidden IDs keep working while off.
- **O2:** for a person linked by code, should decisions be accepted only from the hidden ID (proposal), or also from the typed number? Should STOP be accepted from both (proposal)?
- **O3:** should a code-alone link also require the person to swipe-reply "OK" to the confirmation sent to the typed number? That proves the number belongs to that WhatsApp and closes R1 at the cost of one more step. Alternatively, should W2 prompts go to code-linked people only after that proof?
- **O4:** when a code-linked person changes their number, should the hidden-ID link be cleared, so they send START again (proposal), or kept?
- **O5:** the pending card's text while on: change "Send it from the number you typed" (proposal), or leave it?
- **O6:** the site-wide cap on wrong codes from hidden IDs: 20 an hour (proposal)?
- **O7:** the hidden-message count: on the Feature Configuration row only (proposal), or also on the WhatsApp log page (which would change that page while the switch is off)?
- **O8:** may we check against the real gateway, with the probe, how sent messages and swipe-replies to a hidden-ID chat look (OUT `interlocutor`, `replyToExternalId`)? Reconcile and W2 depend on it.
- **O9:** a person already linked by number whose WhatsApp later hides the number: re-link through "Change the number" (proposal, no new UI), or a "Link again" button on the linked card?
- **O10:** one WhatsApp (hidden ID) for two employees, such as a shared phone: refuse as with numbers (Q8, proposal)?

## 12. Owner's answers (cards, 2026-12-09) — binding
- **O1:** switch turned off later: (a) they keep notifications at the typed number; replies from the hidden ID are not read; their open approval tokens are voided and WhatsApp approving (`approve`) is turned off for them. Switching on again restores the routing.
- **O2:** for a person linked by code, decisions only from the hidden ID; STOP (and HELP) from the hidden ID or the typed number.
- **O3:** **no** extra confirmation step. The linked card shows the "linked by code, the number was not checked" line (§6).
- **O4:** a number change clears the hidden-ID link; they send START again.
- **O5:** not asked separately: the pending card's hint changes only while the switch is on (proposal, follows O3's "no extra step").
- **O6:** site-wide cap of 20 wrong codes an hour from hidden IDs.
- **O7:** not asked separately: the hidden-message count is on the Feature Configuration row only (proposal), so the log page does not change while off.
- **O8:** yes, a check against the real gateway after implementation (the owner runs the probe with a hidden-number person).
- **O9:** a person whose number later becomes hidden re-links through "Change the number"; no new UI.
- **O10:** one WhatsApp (hidden ID) for one person, as with numbers (Q8).
- N11 in docs/tasks/whatsapp.md is answered by this release.

## 13. Where the code differs from the design (3.31.181) and the review's findings
- **Columns:** `ensureLid()` adds each column with its own `ALTER TABLE ... ADD COLUMN` and the keys with `CREATE [UNIQUE] INDEX`, as the
  other column upgrades in the plugin do, instead of a second `dbDelta` text (no `contactsSql(bool)` refactor).
- **`whatsapp_lid_made()`** reads the option only (the columns are never dropped once made), so no `SHOW COLUMNS` on each card.
- **Code alone links only a person waiting (`pending`)**, never one already confirmed (e.g. a number-linked person with a reconfirm
  code): they keep their proven number; a person whose number became hidden re-links through "Change the number" (owner O9).
- **A linked hidden id sending another person's code** is recorded `lid_taken` (handled in the normal START path), and that person's
  card shows "taken".
- **Switched off:** besides closing prompts and `approve=0`, code-linked people are not offered approving on My Profile and get no
  prompt while their replies are not read.
- **Not done (owner O8 first):** reconcile matching by hidden id (`parseOutbound` lid). The probe records "hidden number" while on.
- **A stopped code-linked person keeps their hidden id** (so STOP and HELP still resolve); that WhatsApp cannot link anyone else until
  the person changes the number (O10).
