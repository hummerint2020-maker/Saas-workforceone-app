# Dark mode for the employee app (design, 2026-12-14)

**Status:** design by the read-only architect. Owner answers are recorded in §10 once given.

**Owner decisions so far:**
- The mockup is approved: `docs/mockups/dark-mode/`.
- The app follows the phone's setting by default.
- Each employee can choose Light, Dark or Same as phone.
- A Features switch turns dark mode on; it is off by default.
- English first; Arabic (right to left) must work too.
- The dark palette is set in Appearance, not written into the code.

**Scope:** wp-admin is out of scope, apart from the Appearance and Features pages.

## 1. How colours work today

### Tokens
`assets/css/app-shell.css:7-16` declares the colour tokens on `.ews-app.wfo-app`:
- hero, hero-start, hero-mid
- hl, hl-ink
- pri, pri-dark, pri-soft
- bg, surface, ink, muted, line
- shadow

The brand tokens (hero, hl and pri) come from the site's Appearance settings at runtime:
- `Appearance::cssVars()` in `src/Settings/Appearance.php:197` builds them.
- `appearance_css()` in `includes/trait-appearance.php:48` passes them to `wp_add_inline_style('workforce-one-shell', …)`, called from `includes/trait-frontend.php:382`.
- The login page gets the same tokens on `.wfo-login` (`trait-app-layout.php:181`).
- The presence page and the kiosk get them on `body` (`trait-presence.php:162`).

bg, surface, ink, muted and line cannot be configured today.

How often the app CSS already uses each token:

| Token | Uses |
|---|---|
| pri | 244 |
| muted | 236 |
| ink | 199 |
| surface | 138 |
| line | 115 |
| pri-soft | 101 |
| bg | 74 |

### Colours written directly in the CSS
The app-*.css files contain about **1,315** literal colours:

| File | Count |
|---|---|
| attendance | 255 |
| requests | 124 |
| approvals | 104 |
| shell | 76 |
| schedule | 66 |
| ai | 65 |
| time | 62 |
| corrections | 51 |
| daily-workers | 51 |
| profile | 45 |
| reports | 45 |
| home | 43 |
| leave | 39 |
| insights | 36 |
| planner | 36 |
| whatsapp | 34 |
| login | 32 |
| notifications | 25 |
| leave-files | 24 |
| presence | 20 |
| people | 19 |
| pay | 17 |
| polls | 17 |
| employees | 14 |
| skeleton | 9 |
| team | 6 |

Older stylesheets also load on every app page:
- `workforce-one.css` has **1,224** literal colours in 125 KB. It holds `.ews-ux-modal`, the older forms and the notification dropdown.
- `workforce-one-ui.css` has 42.
- `occasions.css` has 90.

The main patterns:

| Kind | Colours |
|---|---|
| White surfaces | `#FFF` ×146 |
| Light grey fills | `#EEF0F5` ×29, `#F7F8FC`, `#F3F4FA` ×9 (also on `body.wfo-fullscreen`, `app-shell.css:84`) |
| Dark text | `#3B4466` ×51, `#141A33`, `#13235B` ×27, `#5F6584`, `#667085` |
| Status pairs (soft background / text) | red `#FFE8EC`/`#A51D3E`, green `#E6F7EF`/`#0F6B43`, amber `#FFF2DE`/`#8A4F00`, blue `#E7EEFF`/`#1F4FB8`, violet `#F1EAFF`/`#5B34B5` |
| Borders | `#E8E9F2`, `#C9CDDB` |
| Shadows | `rgba(19,35,91,.08/.28)` |
| The default purple | `#5B3FD9` ×53 |

The 53 copies of `#5B3FD9` are a latent bug: they ignore a site's custom brand colour.

### Colours outside the stylesheets
- `templates/app/time.php:187` uses `var(--wfo-primary-soft,#eceafd)`. That token does not exist, so the fallback is always used.
- `assets/js/offline-mode.js` has 27 literal colours, for its toasts and its confirm dialog (lines 273 and 347).
- `includes/trait-reports.php:920-932` builds the emailed report. It is not affected.

### Modals and toasts outside the app root
These are added to `document.body`, outside `.wfo-app`, so the tokens on `.wfo-app` do not reach them:
- `workforce-one.js:69`, `:163` and `:636` (the face camera)
- `leave.js:73`
- `offline-mode.js`

### Dark behaviour that already exists
- The offline page (`templates/pwa/offline.php:31-32`) already turns dark with `prefers-color-scheme`.
- The phone's status-bar colour is already dark: `templates/pwa/head.php` and `Pwa\Manifest::THEME_COLOR` both use `#101828`.

## 2. Approach: tokens everywhere, plus a small stylesheet for the older CSS

Every dark colour must be a variable, because the owner wants the palette editable in Appearance.

### Step A: new tokens, light output unchanged
Add these semantic tokens to `app-shell.css`, each set to today's value:

| Token | Today's value |
|---|---|
| `--wfo-surface-2` | `#EEF0F5` |
| `--wfo-ink-2` | `#3B4466` |
| `--wfo-line-strong` | `#C9CDDB` |
| `--wfo-field-line` | today's field border |
| `--wfo-ok` / `-soft`, `--wfo-bad` / `-soft`, `--wfo-warn` / `-soft`, `--wfo-info` / `-soft`, `--wfo-violet` / `-soft` | today's status pairs |
| `--wfo-on-pri` | `#fff` |
| `--wfo-shadow-strong` | today's strong shadow |

Then:
- replace the literal colours in app-*.css with `var(--…)`, keeping the same light values;
- regenerate every `-rtl.css` with rtlcss, which leaves `var()` alone;
- change the `#5B3FD9` copies to `var(--wfo-pri)`. This looks different only on sites with a custom brand (see Q1).

### Step B: dark values come only from PHP
No dark colour is written into the CSS files. PHP emits them, and only when the feature is on (§3).

### The older stylesheets
Add `assets/css/app-dark.css` and its RTL twin:
- loaded only when the feature is on;
- covers `.ews-ux-modal`, the forms, the notification dropdown, `.ews-btn.secondary` and tables, with selectors scoped to the dark theme;
- uses only `var(--wfo-*)`, no literal colours.

### When the feature is off
There is no attribute, no dark variables, no `app-dark.css` and no new markup, so Golden's page comparison is unaffected.

Golden does not compare CSS, though, so Step A is checked by a new computed-style test (§8).

## 3. Applying the theme without a flash

### The choice
- User meta `ews_app_theme` holds `light`, `dark` or `system`; when it is missing, it means `system`.
- `app_theme()` in a new `includes/trait-dark-mode.php` returns:
  - `''` when the feature is off;
  - otherwise the meta value, or `system` when no one is logged in.

### The attribute
When `app_theme()` is not empty, the server writes `data-wfo-theme` in two places:
- on `.ews-app` in `templates/app/layout.php:54`;
- on `<html>`, through a `language_attributes` filter on app pages only. Being on `<html>`, it also reaches the modals and toasts added to `body`.

### The dark variables
`Appearance::darkCssVars($cfg, $base)` emits them under these selectors:
- `html[data-wfo-theme=dark]` and `html[data-wfo-theme=dark] .ews-app.wfo-app`, with the dark tokens and `color-scheme:dark`;
- `@media (prefers-color-scheme:dark){ html[data-wfo-theme=system], html[data-wfo-theme=system] .ews-app.wfo-app { … } }`;
- for themes that drop the `<html>` attribute, `.wfo-app[data-wfo-theme…]` versions of the same selectors.

The block is added in `appearance_css()` and travels in the inline style, so it is there at first paint and the page does not flash. It also carries:
- the fixed dark tokens: status tints at about 16% opacity, lighter status text, and the shadow `rgba(0,0,0,.35)`;
- `body.wfo-fullscreen{background:var(--wfo-bg)}`.

`color-scheme:dark` takes care of date and time inputs, select boxes and scrollbars.

### Other pages and parts
- **Login** (`templates/app/login.php`): no user is known, so it uses `system`. The dark block is also emitted for `.wfo-login` (Q4).
- **Skeleton loader:** `app-skeleton.css` (9 colours) is changed to tokens.
- **Offline-mode toasts and dialog:** `offline-mode.js` uses `var(--wfo-surface,#fff)` and similar, with today's colour as the fallback.
- **Status-bar colour and manifest:** unchanged in phase 1, since the manifest cannot vary per user (Q6).
- **Saved offline copies of pages:** they keep the theme they had when they were saved, and refresh on the next save. The offline page already follows the phone (Q5).
- **Face camera and QR windows:** covered by the tokens on `<html>` plus `app-dark.css`. The video itself is unchanged.

## 4. The employee's choice in My Profile
- `templates/app/my-profile.php` gets an "Appearance" card with Light / Dark / Same as phone. It appears only when the feature is on.
- The card posts `action=ews_profile_theme_save` with the nonce `ews_profile_theme_save`.
- `profile_theme_save()` goes in `includes/trait-profile-account.php`, following the profile-photo save. It:
  - checks the nonce and that the user is logged in;
  - accepts only the three values;
  - saves the choice, or deletes it for `system`;
  - redirects back with a message;
  - refuses when the feature is off.
- `my-profile.js` changes the attribute at once; the form still posts.
- When the feature is turned off, the saved choices are kept but ignored.
- `uninstall.php` deletes `ews_app_theme`.

## 5. Appearance: an editable dark palette

### Saved settings
- New keys in the existing `ews_appearance` option, in `Appearance::DEFAULTS`: `dark_bg`, `dark_surface`, `dark_ink`, `dark_muted`, `dark_line`, `dark_primary`, `dark_header_start`, `dark_header_end`, `dark_highlight`.
- An empty value means automatic.
- `config()` checks each one with `hex()`.
- The light settings and `cssVars()` are not touched.

### Defaults
- Each preset in `PRESETS` gets a `dark` map. For Indigo it is the mockup palette: `#0F1220`, `#181C2E`, `#E9EBF5`, `#9AA0BC`, `#262B42`, `#8B7BFF`, and the header `#0B1330` → `#3B2C8F`.
- For a custom brand, `Appearance::darkDefaults($cfg)` works the palette out from the brand colours, so each site keeps its own brand in dark mode:
  - the primary colour is lightened until it reads at 4.5:1 on the dark surface;
  - the header colours are darkened by mixing with black at about 0.45.
- The highlight defaults to the light highlight, so the brand yellow stays.

### Derived tokens
- `--wfo-pri-dark` is the primary mixed with black (0.12).
- `--wfo-pri-soft` is the primary mixed with the surface (0.80).
- `--wfo-on-pri` is the readable text colour on the primary (`onColor`).

The mockup's white text on `#8B7BFF` reads at only 3.3:1 (Q3).

### Contrast check
`fromPost()` requires at least 4.5:1 for:
- text on the background, and on the surface;
- muted text on the surface;
- the primary on the surface;
- button text on the primary;
- white on both ends of the header gradient;
- the highlight's text on the highlight.

Lines on the surface only produce a warning. Today, Appearance refuses a failing colour and keeps the old one (Q2).

### The Appearance page
- `templates/admin/appearance.php` gets a "Dark mode" section with the colour fields and "Reset dark colours" (`dark_reset=1`, recorded in the Audit Log).
- The preview gets a Light/Dark toggle, and the page warns about low contrast as colours are typed.
- `admin_appearance()` passes `preview_dark_css`.
- When the feature is off, the section shows a note with a link to Features (Q7).

## 6. Features switch, files and conventions

### The switch
- `ews_feature_dark_mode` in `src/Settings/Options.php`: kind `bool`, default `false`, page `ews31-features`.
- `FeatureSections::SECTIONS['dark_mode']`, on the `app` tab. It gets an entry in the search list and a `dark_mode_present` field.

### Saving it
- In `includes/trait-features.php`, saved like the skeleton switch.
- Audit row `dark_mode_feature_update`.
- Added to `$on` and to `features_states()`.

### The card
- In `templates/admin/features.php`, next to the skeleton card.

### New files
- `includes/trait-dark-mode.php`
- `assets/css/app-dark.css` and its RTL twin
- `tests/dark_mode_browser.js`
- `tests/e2e_dark_mode.py`

### Translations
- Add the strings to `.pot` and `-ar.po`, then compile.
- Add JSON translations only if `my-profile.js` shows strings.

### Release
- Probably two releases: 3.31.194 and 3.31.195.

## 7. Edge cases
- **Logos:** keep their own background.
- **Avatars:** use tokens.
- **Charts:** use tokens.
- **Occasions artwork:** checked in phase 2.
- **AI reports box:** uses tokens; its gradients are written as literal colours today.
- **Status colours in dark:** lighter text, for example green `#5BD39A` and red `#FF8FA6`, on 16% tints. Each pair must read at 4.5:1.
- **Print:** a `@media print` rule switches back to the light tokens.
- **Out of scope:** emails, wp-admin and the kiosk.
- **Themes that drop the `<html>` attribute:** the app itself still turns dark, but modals added to `body` do not. Accepted.

## 8. Tests

### Unit tests
- `Appearance::config` with the dark keys.
- `darkDefaults`: Indigo matches the mockup, a custom brand is worked out correctly, and every pair reads at 4.5:1 or more.
- `darkCssVars`.
- `fromPost` contrast refusal and reset.
- `FeatureSections` covers the new section.

### Light output stays identical (the key test)
`tests/dark_mode_browser.js --base <old plugin>`:
- pages: about 15 app pages, in English and Arabic;
- what it does: records the computed colour, background, border and shadow of every element;
- passes when: the records are equal on the old and new code, both with the feature off and with it on and Light chosen.

### Golden
Passes unchanged with the feature off.

### Browser, dark
- "Same as phone", with the phone set to dark and to light.
- The saved choice forcing dark, and forcing light.
- No flash on first paint.
- Right-to-left in dark.
- Modals and toasts on `body` in dark.
- An axe-core contrast check.

### e2e
- Feature off: no attribute, and the profile post is refused.
- Feature on: the nonce is required, only the three values are accepted, and `system` deletes the meta.
- Feature turned off and on again: the employee's choice is kept.
- Appearance: save, reset and contrast refusal.
- The Features audit row.

### Existing suites to run again
- `e2e_appearance.py`
- `e2e_my_profile.py`
- `e2e_features_tabs.py`
- `skeleton_browser.js`
- `offline_mode_browser.js`
- `pwa_browser.js`

## 9. Risks, effort and phases

### Risks
- **Replacing about 1,300 colours:** a mistake can slip through. The computed-style test catches it.
- **Default purple becoming the brand colour:** sites with a custom brand will look different (Q1).
- **Button contrast:** the mockup's primary button does not read well enough (Q3).
- **Older CSS:** if `app-dark.css` misses a piece, white boxes will show in dark mode.
- **Themes that strip the `<html>` attribute:** modals on those sites stay light.

### Effort and phases
**Phase 1 (about 4–5 days):**
- the tokens and the Appearance dark palette;
- the Features switch, the saved choice and the profile card;
- the shell (tab bar, More sheet), Home, Sign In, Leave, Requests, Profile, Login and the skeleton loader;
- `app-dark.css`;
- `offline-mode.js`.

**Phase 2 (about 3–4 days):**
- attendance, approvals, schedule, AI, reports, insights;
- corrections, daily workers, planner, WhatsApp;
- notifications, people, pay, polls;
- presence, team, employees, leave files, occasions.

**Between the two phases:** the phase-2 screens still look partly light in dark mode (Q8).

## 10. Open questions for the owner
1. **Default purple:** should the 53 places that write the default purple follow a custom brand colour? Sites with a custom brand would see this change even with dark mode off.
2. **Low-contrast dark colours:** refuse them, as Appearance does today, or warn and save anyway?
3. **White text on the dark primary (3.3:1):** use dark text on buttons, a darker button colour with white text, or accept it?
4. **Login page:** follow the phone's dark setting, or always stay light?
5. **Offline page:** today it follows the phone even while the feature is off. Should it follow the feature switch and the employee's choice instead?
6. **Status-bar colour:** should it change between light and dark?
7. **Dark section in Appearance:** show it always, or only when the feature is on?
8. **Release:** ship phase 1 alone, with some screens partly light, or keep the switch hidden until phase 2?
9. **Scope:** confirm that the kiosk, wp-admin and the presence display stay out.
10. **Mobile API:** should its branding include the dark palette, for a future native app?

### Owner's answers (2026-12-14)
1. Default purple: **yes**, brand literals follow the company colour.
2. Low-contrast dark colours: **refuse** them, as Appearance does today.
3. Dark primary: **a darker purple with white text**.
4. Login page: **follows the phone** (when the feature is on).
5. Offline page: **follows the feature switch and the employee's choice**.
6. Status-bar colour: **changes** to the dark header colour in dark mode.
7. Appearance dark section: **always shown**, with a note and a link to Features while the feature is off.
8. Release: **wait for both phases**; the switch stays hidden until phase 2 is done.
9. Scope: **confirmed**; kiosk, wp-admin and the presence display stay out.
10. Mobile API: **not now**.

### Critical files
- `src/Settings/Appearance.php`
- `includes/trait-appearance.php`
- `assets/css/app-shell.css` (and the other app-*.css files, plus the new `app-dark.css`)
- `src/Settings/FeatureSections.php`
- `includes/trait-features.php`
- `templates/admin/features.php`
- `templates/app/my-profile.php`
- `includes/trait-profile-account.php`
- `templates/app/layout.php`
