# Design: manage any announcement (times, pause and resume, cancel)

Paths are under `workforce-one/`. T = `includes/trait-announcements.php`, S = `includes/trait-announcements-send.php`. Line numbers are from the current working tree, which already holds your withdraw notice and the "Sent" tab.

**Summary:** one new capability, one new status value (`paused`), no new column or table. The only upgrade step is a one-time role tick.

## 1. Permission

**Cap:** `ews_announce_manage`, label "Announcements: change times, pause or cancel anyone's".
- Add it to `announce_permission_defs()` (T:43). The Roles page, saving, and hiding while off then follow by themselves (`trait-permissions.php:45`, `trait-settings-pages.php:62,73-76`, T:53).
- Never put it in `permission_defs()`, or it opens wp-admin (`trait-permissions.php:64-71`).

**Who has it by default**
- WordPress administrators always (`manage_options`).
- The EWS Administrator role is ticked, through `announce_role_defaults()` (T:48).
- EWS Manager and existing per-person grants do not get it.

**How it relates to the level**
- It is a separate axis, not a fourth level. `all` and `team` decide who you may write to; `manage` decides what you may do to anyone's.
- Add `announce_manages_of($uid)` and `announce_manages()` beside T:67-78, with a memo. True for `manage_options`, or for an active linked employee with the cap or a grant.
- `all` without `manage` keeps what the owner approved: see, remind, export, stop, withdraw. No times, pause or resume.
- `manage` without `all` can see everyone's (not drafts), change times, pause, resume, stop and withdraw. No writing, remind, export or text edit. Remind and export of their own stay if they also have `team`.

**`Rules::may()`** (`AnnouncementRules.php:102`): add a fifth parameter `bool $manage=false`, so existing calls and tests hold. Test it before the level check:

| Action | manage, any writer | Without manage |
|---|---|---|
| see | every state except draft | as today, plus paused |
| times | planned, live, paused, ended | never |
| pause | live | never |
| resume | paused | never |
| withdraw | planned, live, paused | as today, plus paused |
| edit | not given | own: live, plus paused (Q2) |
| export | not given | as today, plus paused |
| remind | not given | live only, as today |

**Per-person grants** (`Grants.php`)
- Keep `ews_announce_grants` as `[employee_id => string]`. Add three values: `manage`, `team_manage`, `all_manage`. Use underscores, because `sanitize_key` at T:145 strips a `+`.
- `clean()` and `fromPost()` accept them. `level()` reads the all/team part. New `manages(string $grant): bool`.
- The two selects in `templates/admin/roles.php:34-43` take the five options. The "people under them" text at `:39` must also cover `team_manage`. The audit at T:149 works unchanged.

## 2. Upgrade

**Trap:** `roles_matrix()` shows a default tick for a cap the role does not really have yet (`trait-settings-pages.php:24`). On a site that has the 3.31.207 zip, the box would look ticked and do nothing. So a real one-time step is needed.

- Add constant `ANNOUNCE_MADE = 2` for `ews_announcements_made`. Every reader tests only non-empty.
- `announce_schedule()` (S:16, called at `employee-schedule-manager.php:347`): when on and the autoloaded `made` is below 2:
  1. take `ews_with_lock('schema',…,null,0)` and read the option again;
  2. run `ensure_roles_permissions()`;
  3. set `made` to 2, still autoloaded.
- It runs once and costs no query afterwards. Saved unticks survive, because `desired()` prefers the saved value (`RolePermissions.php:40`).
- `announce_features_save()` (T:174-179): `$first = (int)made < 2`. This covers a site coming from main, and one that has the zip but is switched off.
- No `ews_schema_target()` bump, no dbDelta. Going back to 3.31.207 is safe: an unknown status is not "live", so paused ones stay hidden.

## 3. Data and states

- `status='paused'` fits VARCHAR(12). `state()` already returns any status other than `sent` as it is (`AnnouncementRules.php:94`).
- Reuse `withdrawn_at` and `withdrawn_by` as "when, and who took it out of the lists". Set them on pause, set them to NULL on resume, overwrite them on withdraw. Say so in a comment. The template must not print "Withdrawn:" while paused.

```
planned -times-> planned        planned -withdraw-> stopped (writer: draft), as today
live -pause-> paused -resume-> live
live | paused -withdraw-> withdrawn (final)
ended -times (later last day)-> live
```

| Situation | Behaviour |
|---|---|
| Lists, Dashboard card, unread count, confirming, "Remind them", new employees, day-before reminder | They already require `status='sent'` (`WordPressAnnouncementQuery.php:37`; `WordPressAnnouncementStore.php:265,274,330,335`), so pausing needs no change here. There are no pinned announcements. |
| **Outbox still sending** | **Must change.** `announce_batch()` claims a row before it checks "live" (S:75-80), so pausing midway would lose the remaining notifications for good. `outbox()` and `outboxLeft()` (Store:228-236) must join the announcement with `a.status<>'paused'`. Filtering in SQL, not PHP, also stops paused rows filling the 50-row limit and blocking others. In the batch, if `$a` is paused, `continue` before the claim. Never call `clearOutbox` on pause. Resume calls `announce_dispatch(time()+10,1)`. |
| Batch already running at the press | At most 50 more notifications go, as with withdraw today. WhatsApp lines already queued also go; the link shows "paused". |
| Confirm-by passes while paused | Nothing moves by itself. Resuming within the reminder window still sends that reminder. After the date it shows as late. |
| Show-until passes while paused | Stays `paused`. Resume is refused with `resume_until` ("Its last day has passed. Choose a later one first."), and the times form is on the same page. |
| Joined, or got an account, while paused | The next tick after resume adds them. `last_employee_id` is not changed. |
| Old notification opened | T:336 gets a `paused` text: "This announcement is paused for now." The bell entry is marked read as today, but the announcement stays unread and returns to the list on resume. No "opened" row is written. |
| Files | Closed to readers (T:683 requires live). Open to the writer, `all` and `manage`. |
| Rounds, reads, export, stats | Unchanged. Add `paused` to the sent-state lists: Query:74, `AnnouncementRules.php:106`, T:410, `announcement-reads.php:35`, `announcements-sent.php:27`. |
| Writer edits while paused (Q2) | T:606 saves from `[(string)$a->status]` instead of `['sent']`. With "ask again", the queued rows wait in the filtered outbox and go on resume. |
| Two people at once | Every write uses `save(id, rev, …, [status])`; the loser gets `changed`. A planned send racing a time change is already safe, because the tick saves with the rev it read. |

## 4. Files and functions

**`AnnouncementRules.php`**: `may()`, the `state()` doc comment, and new `timesFromPost(array $post, object $a, string $now): array{0:array,1:string}`:
- `send_at` only when planned. It must be ahead, unless it is unchanged.
- `confirm_by` only when important; `show_until` always.
- Reuse `date()`, `moment()`, `datesError()`. Keep the exception for an unchanged past confirm-by, as in `editFromPost()` (`:76`).
- Never touch title, text, files, version or round.

**`Hooks.php:12`**: add `times`, `pause`, `resume` to the loop.

**T, existing functions**
- `announce_view_allowed()` (T:80), `announcements_content()` (T:303-316), `announce_guard()` (T:464-466) and `announce_file_action()` (T:682) must accept `manage` as well as a level, and pass it to `may()`.
- `announce_guard()`'s "access" answer applies only when the person has neither.
- `announce_save_action`, `announce_send_action`, `announce_pick_action`, `act=new` and `act=check` stay level-only.
- `announce_sent_page()` (T:437): `by=all` is allowed for `all` or `manage`. For `manage` with no level, default to everyone's.
- `announce_withdraw_action()` (T:629): from `['sent','paused']`. The posted `was` check stays.

**T, three new actions**: POST, nonce `ews_announce_{times|pause|resume}_{id}`.
- All three use `announce_guard($x,'times')`, then check the exact state. A second press by another person then says "It was changed in the meantime", not "not available".
- `times` also compares the posted `rev`. When `confirm_by` changes on a sent one, set `auto_round=round-1` as at T:605. Refuse when nothing changed (`same`).
- `pause` and `resume` do not need the posted `rev`: a text change made meanwhile should not block a pause. They save with the row's own rev and exact status.
- New codes in `announce_notice()` and `announce_error()`: done `times`, `paused`, `resumed`; error `resume_until`.

**S**: `announce_batch()`, `announce_schedule()`, `announce_tell_writer()`.

**Audit**
- `announcement_times`, with old → new values
- `announcement_paused`
- `announcement_resumed`
- existing `announcement_stopped` and `announcement_withdrawn`

**Notifications to the writer**: only when someone else did it and the writer still has an account; no WhatsApp. Extend `announce_tell_writer()` (S:114) with `paused`, `resumed`, `times` (with the new dates), linking to `ann_act=reads`. Recipients are told nothing on pause, resume or a time change; the resume text says so.

## 5. Screens (phone first)

On "who read it" (`announcement-reads.php:65-67`), in this order:
1. **While paused:** chip "Paused", then `an-notice is-info` "Paused since {when}. Nobody sees it now.", with the main button "Show it again". It says: "It returns to everyone's list as it was. Nobody is notified again."
2. The existing "Change it" and "Export the list".
3. `<details class="an-card an-wd">` **"Change its times"**: native inputs for Send at (planned), Confirm by (important) and Show until, then Save.
4. `<details>` **"Pause it"** (live only): one line, then "Yes, pause it".
5. The existing "Withdraw it" or "Stop it", last.

Other screen changes:
- Put the times form in a new partial, `templates/app/announcement-times.php`. Also include it in `announcement-check.php` for the holder's own planned one, because T:409 sends that case there.
- `announcements-top.php`: tabs for a level or `manage`; "New announcement" only with a level; "Sent" when they see everyone's.
- `announcements-sent.php:19,23,33`: "Paused" label; the Yours/Everyone's chips for `all`, or `manage` with a level; no "Write the first one" text without a level.
- CSS: `.an-k.is-paused`, plus the RTL and dark files. No new JavaScript; use `data-an-once`.
- CLAUDE.md asks for a mockup before new UI. A small one of this page (live and paused, 390 px, Arabic) is enough.

## 6. Off by default, and Golden

- Off: no query, no cap on the Roles page, handlers refuse, and the upgrade step is skipped.
- `tests/golden/expected.json:31` lists the hook prefix `admin_post_ews_announce_`, so `hooks_added` should not change. Rerun Golden to confirm.
- `modules.json`: nothing new crosses modules; run `check_modules.py`.
- Also update the translations and catalog, `readme.txt`, the changelog, and the design doc.

## 7. Tests

**Unit (`tests/unit/AnnouncementsTest.php`)**
- The full `may()` table: `manage` × level × own × every state, including `paused`.
- Existing "no permission" loops must still pass with `manage=false`.
- `state()` for paused with a past show-until.
- `timesFromPost()`: past send time; unchanged past send time; past confirm-by unchanged and changed; show-until before confirm-by; clearing show-until with "New employees too"; extending an ended one; confirm-by ignored on an ordinary one.
- `Grants`: the three new values, `level()`, `manages()`, a refused unknown value.

**E2E (`tests/e2e_announcements.py`)**
1. **Upgrade from the zip:** remove the cap from the role and the saved matrix, set `made=1`, load a page. The administrator role really has it, `made` is 2, an earlier untick of another cap is kept, and a later untick of this one stays.
2. The same with the feature off, then switched on.
3. `manage` only, by name: no wp-admin, no "New announcement", sees everyone's; posted edit, remind, export, send and pick are refused; drafts stay hidden.
4. `all` without `manage`: posted times, pause and resume are refused; withdraw still works.
5. **Pause after the first 50 of 520:** the job sends nothing more, another announcement still goes out, and after resume everyone has exactly one.
6. Paused: gone from the list, Dashboard and unread count; the notification link says paused; files closed; confirming is refused; no reminder or new employee is added. After resume, earlier confirmations and "opened" rows are intact and no second notification is sent.
7. Show-until passes while paused: resume refused, then new times, then resumed.
8. Planned moved earlier and later; a stale `rev`; two people pausing; pause against withdraw.
9. Confirm-by moved: one new reminder. An ended one extended comes back.
10. Withdraw while paused. Writer edits while paused with "ask again": sent only after resume.
11. The writer is told once for each action, and never about their own.

**Update:** e2e checks at lines 149-152 (caps and first rows of the Roles page), and `tests/announcements_browser.js` plus its seed for the paused page (four widths, RTL, dark, no JavaScript).

## 8. Risks

1. **Outbox on pause:** the only place where a naive version loses data. E2E 5 is the guard.
2. **The new outbox join runs every five minutes.** It is a primary-key join on the few waiting rows; recheck it with `tests/load/announcements.py`.
3. **Roles upgrade racing a Roles save:** a very small window, once, under the lock.
4. **`withdrawn_at` with two meanings:** the template must decide by state, not by whether the date exists.
5. **A forgotten pause** stays paused. The chip in "Sent" is the only reminder. An automatic resume date is not in this design.

## OPEN QUESTIONS for the owner (max 4)

1. **What does someone with only the new permission see?** Recommended: all announcements except drafts, and who has read them, because it is the same page. Without writing, reminding or exporting.
2. **While an administrator has paused it, may its writer correct the text?** Recommended: yes, since a mistake is the likely reason for pausing. But only a holder of the new permission can show it again.
3. **Does the permission also change "Confirm by"?** Recommended: yes, otherwise the last day can clash with it. After a long pause no date moves by itself; the administrator chooses the new one.
4. **When it is shown again, are employees notified?** Recommended: no. It returns quietly; whoever had not received the first notification gets it then.

**To tell the owner, not ask:**
- "To anyone" people keep their approved right to withdraw others' announcements.
- EWS Administrator has the new permission from the start; it can be unticked.
- The writer is told about each change someone else makes.

### Critical Files for Implementation
- workforce-one/includes/trait-announcements.php
- workforce-one/includes/trait-announcements-send.php
- workforce-one/src/Announcements/AnnouncementRules.php
- workforce-one/src/Announcements/Data/WordPressAnnouncementStore.php
- workforce-one/templates/app/announcement-reads.php

Also: `src/Announcements/Grants.php`, `src/Announcements/Hooks.php`, `src/Announcements/Data/WordPressAnnouncementQuery.php`, `templates/admin/roles.php`, `templates/app/announcements-sent.php`, `templates/app/announcements-top.php` and `templates/app/announcement-check.php`, all under `workforce-one/`.

## Answered by the owner (2026-12-23)
The mockup (https://claude.ai/artifact/XMTwayoKbgfMs3CLg83r2d) is approved: build it. 1. Someone with only this permission sees every announcement
except drafts, and who read it; no writing, reminding or exporting. 2. The writer may correct the text while it is paused; only a holder shows it again.
3. "Confirm by" changes too (in the mockup). 4. Shown again quietly: only who had not received the first notification gets it.

## Built (3.31.208)

Differences from the design
- A grant by name has five values, chosen in the same two lists on Roles & Permissions.
- WhatsApp lines still in the queue (a daily limit can keep them for days) are held while it is paused, get their time again when it is shown, and
  are dropped when it is withdrawn. The design only mentioned that they go; this also closes the same gap for withdrawing.

Review (9 findings)
- Fixed: a reminder asked for before the pause went out after it; the writer could not correct a paused one whose last day had passed; a former
  writer with only this permission turned their planned one into a draft they could not open; a writer with no permission left got a link they could
  not open; the WhatsApp lines above; refused times lost what was chosen; the browser test skipped "Everyone's".
- Not fixed, rare: a Roles page opened before the update and saved after it leaves the new box unticked (tick it again); people whose first
  notification was dropped because the last day had passed before the sending finished do not get it if the day is then moved, they see it in their list.

## 3.31.209, from the owner's first use (2026-12-23)
An announcement meant for two people went to their whole department (25): the department was ticked as well, and the choices add up. The owner chose to
keep that and make it visible: the form says "Everyone in X gets it, not only the people you named" with a button that leaves only them, and "Check, then
send" says it again (also without JavaScript). The writer's profile picture is shown beside their name.
