# Feature Configuration 3.31.185: tabs, search, a Save per card, summary (design)

Read-only architect design, 2026-12-11, on 3.31.184 as merged (`deb21c5`). Inputs: docs/tasks/features-page.md,
docs/tasks/features-safety.md (§10 binding), mockups docs/mockups/features-layout/layout-c.*, templates/admin/features.php,
templates/admin/features-whatsapp.php, includes/trait-features.php, src/Settings/FeatureSections.php. §10 below holds the owner's
answers and is binding.

## 0. Principles
- **The server stays as 184 built it.** The page keeps every field name, and each card posts `section=<key>` to `ews31_features_save`.
  `features_save_section()` already does the rest: nonce → cap → strip → required → dependents → save → audit → JSON or redirect.
- **Server changes in 185 are additions:** JSON `field`/`fields`/`closed`/`rev`/`refresh`; translated messages; the dependents check
  moved after validation; a stale check (`rev`); the layout switch; the uninstall card (§10 H).
- **Registry and code:**
  - The registry tabs are kept as implemented (owner, §10 F): `leave_type` is in Requests.
  - Counts: Attendance 8 · Requests 8 · Schedules 6 · App 6 · People 5 · Reports 4.
  - "Vacation Requests" is a static card.

## 1. Rollout: a switch, off by default (§10 A)
- **The option:** `ews_feature_features_tabs` (bool, default 0), in `Options::all()`, so `prime_options()` loads it in its one query.
  While off, today's page is unchanged.
- **The offer on the classic page:** one info line above the form, "A new layout of this page is ready: tabs, search and a Save per
  section — [Switch to it]".
  - It is a small separate form posting `ews31_features_layout`.
  - `tests/golden/pages.json` gains one normalise regex that strips that block, so Golden still proves the rest of the classic page
    is byte-identical.
- **The tabs page** has "Back to the classic layout".
- **The handler `features_layout_handler()`:** cap `ews_manage_settings`, nonce `ews_features_layout`, `to` = tabs|classic; writes the
  option and an audit row `features_layout_update`; redirects.
- **Later:** the classic page and the no-section full post are removed in a later release, once the owner has used the new page.

## 2. Page structure
### 2.1 Reusing the card markup: chunk markers
- **Markers:** `<?php $mark('<key>'); ?>` sits at the very start of each card's first line, directly before `<div`, with `$mark('')`
  before the savebar.
- **Classic:** passes a no-op `$mark`, so the output is byte-identical (Golden proves it).
- **Tabs:** passes a chunker.
  - Each call does `ob_get_clean()` into `$chunks[$prev]`, then `ob_start()`.
  - The head (form, nonce, the hidden `*_present` fields) and the tail are dropped.
  - Then `templates/admin/features-tabs.php` renders.
  - try/finally: if the buffers do not balance, fall back to the classic render.

### 2.2 The tabs page (`features-tabs.php`, new)
- **Order:** h1 → top notice (no-JS returns, `wa_tested`/`wa_people`) → summary strip → search → tablist (`FeatureSections::TABS`) →
  one `role=tabpanel` per tab → search results → one `<dialog>`.
- **Each card is its own form** `.fl-card`:
  - hidden fields: `action`, `_wpnonce` (no id), `rev[<key>]`, and the section's `PAGE_HIDDEN` fields;
  - `.fl-body` holding the chunk(s);
  - `.fl-card-foot` holding a status line (`role=status`, `aria-live=polite`) and `<button name="section" value="<key>">Save this
    section</button>`.
- **Ids and deep links:** cards with no id get the registry id. Existing deep links keep working.
- **How cards map to sections:**
  - **Week lock:** one form, two buttons, `week_lock` first and `schedule_change` second. With JS, Enter picks the section that owns
    the focused field.
  - **Gemini (Q7):** goes inside the schedule_planner form as a sub-panel, with one Save.
  - **My approvals (Q6):** one Save.
  - **Face:** includes the photo part.
  - **WhatsApp:** includes approvals and hidden numbers (Q12).
  - **Vacation:** an info card, with no Save and not counted.
- **Read-only:** when `!features_section_can(cap)`, the chunk is in `<fieldset disabled class="fl-ro">` and the footer says "View
  only". The 3.31.183 offline-mode `inert` block stays.

### 2.3 Without JavaScript
- **Layout:** all panels are stacked, and the tabs are `<a href="#tab-x">` anchors.
- **Save:** a Save posts that section and returns to `&features_saved=1&section=<key>#card`.
- **Errors:** show in that card.
- **`features_confirm=<key>`:** the card shows the dependents text and a `confirm_dependents=1` checkbox.

### 2.4 Summary strip (§10 D: as proposed)
- **What it shows:**
  - "N / 33 features on" with a progress bar. Sections without an on/off are not counted: attendance page cards, early leave,
    branches, privacy, vacation, uninstall.
  - Attention chips that link to their card.
  - Each tab shows on/total, a red dot when it needs attention, and an "unsaved" marker.
- **How it is computed:**
  - `features_page_data()` is extracted from `admin_features()`, moving calls without adding any.
  - `features_states($d)` returns key → `{on, attention[]}`.
  - Pure `FeatureSections::tabCounts()`.
- **Attention:** each item comes from a warning the page already prints.
  - WhatsApp on and not ACTIVE.
  - Offline mode stopped.
  - Leave files exposed.
  - AI without a readable Gemini key.
  - Planner on without Office/WFH types.
  - HR letters on and HR not set or My approvals off.
  - Change requests on and My approvals off.
  - Managers' minimum above the managers counted.
  - Occasion ended.

### 2.5 Search
- **The index:** built in the browser from each card's text plus `data-search`. `data-search` comes from a new registry key `search`
  (Arabic + English names and keywords; about 15 cards are English-only in the Arabic UI).
- **Normalising:** lowercase; Arabic diacritics and tatweel removed; أ/إ/آ/ٱ→ا, ى→ي, ة→ه, ؤ→و, ئ→ي; Arabic-Indic digits → 0-9.
- **Matching:** every token must match. Rank title > keywords > text.
- **Results:** as in mockup C, with title, tab and an On/Off pill. The count is announced in `aria-live`.
- **Choosing a result:** opens the tab, scrolls to the card and focuses it. Esc clears the search.

### 2.6 Deep links and accessibility
- **Hash:** `#tab-<key>` opens a tab; `#<card id>` opens its tab and the card; the `section` query parameter does the same.
- **History:** `replaceState` writes `#tab-<key>`.
- **One-shot parameters:** `features_saved`, `features_error`, `features_confirm`, `section`, `wa_tested`, `wa_people` are removed
  after reading. `wa_people` writes an audit row every time it loads.
- **Tabs:** ARIA tabs with roving tabindex. The arrows follow the visual direction (reversed in RTL); Home and End work.
- **Errors:** `aria-invalid` plus `aria-describedby`, and focus goes to the first invalid field.
- **The confirmation:** a native `<dialog>`. Esc cancels and focus returns to Save.
- **Switches:** the checkboxes are restyled as switches with CSS only.

## 3. JavaScript: `assets/js/admin-features-tabs.js` (new, ES5 style)
- **Root data:** `#wfo-ftabs` carries `data-owners` (field base → section), `data-refresh-url` and `data-i18n` (PHP `__()`).
- **Unsaved changes:**
  - The baseline is each section's `FormData` entries. Passwords count only when not empty.
  - When the card differs from its baseline: the footer says "Changes not saved", the Save becomes primary, and the tab gets a
    marker.
  - `beforeunload` warns while any card is dirty. Switching tabs gives no dialog (§10 E).
  - The secret inputs get `autocomplete=new-password`.
- **Save:**
  - Intercept `submit`. The section is `e.submitter.value`, or for Enter the owner of the focused field.
  - Send `fd = FormData(form)` with `section` and `format=json` via `fetch`.
  - One save at a time, with the button disabled and `aria-busy`.
- **Answers:**
  - **200:** "Saved ✓ HH:MM"; clear passwords; new baseline; update `rev`; refresh.
  - **422:** mark `fields[]` and show "Nothing in this section was saved".
  - **409 `section_confirm`:** the dialog shows `message` and `closed[].text`. "Turn them off" resends with `confirm_dependents=1`;
    Cancel keeps the card dirty.
  - **409 `section_stale`:** message plus "Load the saved values", which refreshes this card after a warning.
  - **403 `nonce`:** GET the refresh URL for a fresh nonce and retry once. If the GET lands on the login page: "You were signed out".
  - **403 forbidden / `section_offline_admin`:** message.
  - **400 missing:** "Reload the page".
  - **Network error or an answer that is not JSON:** "The server did not answer: it may not have been saved. Reload to check."
- **Refresh after a save, without a page reload:**
  - GET the page and parse it with `DOMParser`.
  - Swap the summary and the tab counts.
  - Update every `_wpnonce`/`rev`.
  - Replace the `.fl-body` of every form that is not dirty and whose server HTML changed.
  - Re-run inline scripts in a replaced body, and dispatch `wfo:card` so `admin-occasions.js` binds again.
  - The footer is never replaced.

## 4. Server changes
- **`FeatureSections` (pure):**
  - `ERROR_FIELDS` and `errorFields($code)` cover every `errorMessage` code. Examples: om_min→om_min, om_day→om_days, wl_time→
    wl_cutoff_time, sc_my_approvals→sc_enabled, occ_bad_date→occ_until/occ_founded, sp_key/sp_sodium→sp_gemini_key, ai_limits,
    lf_exposed, offline_mode_numbers, wa_limits, early_leave_monthly. section_*/nonce/om_dept/wa_unreachable have no field.
  - `search` (ar+en) and `internal` per section.
  - `PAGE_HIDDEN`.
  - `FORM` gains `rev`.
  - `tabCounts()`.
- **`features_section_fail()`:**
  - 422 adds `field` and `fields`.
  - `message` is translated.
  - 409 adds `closed: [{section,label,text}]`. Example: "Offline mode goes off too: N Sign Out(s) waiting are kept as Sign In
    attempts…"; `_n` "N waiting change request(s) to HR are closed and their managers told."
- **Dependents:** split into `features_section_dependents_list()` and a wrapper, and checked after validation (a post that 422s does
  not ask to confirm first).
- **JSON 200** adds `closed`, `refresh` (key + also_off) and `rev`.
- **Stale check (§10 G):**
  - `features_rev($key)` = md5 of the section's options, internal ones excluded.
  - A posted `rev[$key]` that differs gives 409 `section_stale`; no `rev` posted, no check.
  - This also fixes the department-tab race on `ews_office_minimum`.
- **Q9 (§10 C):** an off feature with a wrong field keeps refusing, now only in its own card with the field marked.
- **Q10 (§10 H):**
  - A new section `uninstall` (card `ews-uninstall`, tab Reports, cap admin, field `delete_data_on_uninstall`).
  - `privacy_settings_save($post,$parts)` writes only the given parts.
  - The legacy full post keeps writing all of them as today (Q3).
- **`trait-admin.php`:** enqueue the tabs CSS/JS only while the layout is tabs.

## 5. Files
- `src/Settings/FeatureSections.php`, `FeatureSettings.php` (`section_stale`), `Options.php` (the switch).
- `includes/trait-features.php`: `features_page_data` + render; `features_states`, `features_rev`, `features_layout`,
  `features_layout_handler`, `features_section_dependents_list`; changes to `features_section_fail`, `features_save_section` and
  `features_save_run`.
- `includes/trait-admin.php`, `includes/trait-privacy.php`.
- `templates/admin/features.php` (markers), new `templates/admin/features-tabs.php`.
- New `assets/js/admin-features-tabs.js`, `assets/css/admin-features-tabs.css` and `-rtl.css`.
  - The CSS includes the sticky card footer (§10 J), phone width and `prefers-reduced-motion`.
- `assets/js/admin-occasions.js`: `init(root)` plus the `wfo:card` listener.
- Translations (.po/.pot/.mo/.l10n.php).
- Golden: pages.json, expected.json, and a new `actions_features.php`.
- CI steps, CHANGELOG, version.
- Step 0: mockup states (§10 O).

## 6. Edge cases
- **Two admins:** different sections are independent; the same section → stale.
- **A settings manager without `manage_options`:** admin-only cards are read-only. Corrections or the Offline Screen off while offline
  mode is on → 403 in the card (Q4).
- **Department tabs:** links reload with `om_dept`; `beforeunload` warns when dirty. The refresh keeps `om_dept`. Q13 holds.
- **WhatsApp GET links:**
  - Test connection, Turn off and Show the numbers return to People `#wfo-wa`.
  - The refresh never carries `wa_people`.
- **Secrets:** rendered with `value=""` and cleared after a save. The JSON shows only Set/Replaced/Not set. No drafts in storage.
- **Hidden error fields:** focus goes to the card and the message names the field.
- **Upgrade and rollback:** one new option, ignored by 3.31.184.

## 7. Tests
- **Unit:**
  - errorFields covers every code.
  - Every section has `search` ar+en.
  - ALL is grouped by tab.
  - PAGE_HIDDEN equals the page's hidden inputs.
  - tabCounts.
  - Every `$mark` is a registry key and appears once.
  - **184 leftover:** a scan that the helper savers write only their section's options ∪ internal.
- **e2e `tests/e2e_features_tabs.py`:**
  - Off: no tablist and no assets.
  - On: each card posted unchanged → 200, no change, no audit.
  - Each card's fields equal the classic page's fields for that section.
  - The no-JS redirect and the confirm checkbox.
  - `field`/`fields`; 409 `closed`; stale; read-only for a settings manager.
  - Secrets never sent.
  - Summary numbers.
  - The layout handler.
- **`e2e_features_sections.py` additions:** Q5 (My approvals or Week lock off with a waiting change request → 409, then confirm);
  department tab via the section path; dependents after validation (a bad time gives 422, not 409); the uninstall card's cap.
- **Browser `tests/features_tabs_browser.js`:**
  - Tabs by click and keyboard, hash, deep link.
  - Search in English and Arabic.
  - Save with no navigation; summary updated.
  - Unsaved marker and `beforeunload`.
  - 422 field marked.
  - 409 in-page dialog (Cancel, Confirm) and the Q5 dialog.
  - Read-only for a settings manager.
  - A tampered nonce is retried.
  - The Gemini key is cleared and never sent back.
  - Department tab.
  - No JS.
  - Stale across two contexts.
  - RTL Arabic.
  - Phone 390×844 in Arabic and English.
  - No JS errors.
- **Golden:**
  - New `actions_features.php` with legacy cases and section cases.
  - The classic pages stay identical; the tabs pages are listed.

## 8. Risks
1. A marker that eats a newline breaks byte identity; Golden catches it.
2. Unbalanced buffers → try/finally with the classic fallback.
3. Card markup drift → the no-op save test and the field-equality test.
4. The refresh GET is a full render per save: strip one-shot parameters and never replace dirty cards.
5. Enter in a form with two sections → the owner map; without JS the first button wins.
6. `rev` false positives → internal options excluded; the cost is one card reload.
7. Translations: every new string needs Arabic.
8. Scope: server and tests first, then the markers (prove Golden), then the template, CSS and JS.

## 10. Owner's answers (cards, 2026-12-11) — binding
- **A Rollout:** a switch, off by default. Today's page is unchanged; a one-line offer switches to the new layout; "Back to the classic
  layout" on the new one.
- **C Q9:** an off feature with a wrong field: **only that card is refused**, with the field marked; other cards are unaffected.
- **G Same section saved by someone else since the page opened:** **the second person is told** ("changed by someone else since you
  opened the page") with "Load the saved values". Nothing is overwritten silently.
- **H Q10 "Delete all data when the plugin is deleted":** **its own card, site administrator only**, in Reports & AI.
- **F Q11 Tabs:** **as the code** (the registry merged in 184).
- **O Mockups:** **add the missing states and show the owner first**: the confirmation dialog, a field error, a read-only card, phone,
  and Arabic. The server work goes ahead meanwhile.
- **D Summary:** **as proposed** (N / 33, attention chips from the page's existing warnings, on/total per tab).
- **J Save bar:** **stays visible** at the bottom of the screen on long cards.
- **The other questions keep the design's proposals:**
  - **B:** the offer is site-wide, by anyone with Settings permission, and audited.
  - **E:** an unsaved marker on the tab, warning only when leaving the page.
  - **I:** the English-only card texts are translated in a later release.
  - **K:** Vacation stays an info card.
  - **N:** the classic page is removed in a later release, once the owner has used the new one.
