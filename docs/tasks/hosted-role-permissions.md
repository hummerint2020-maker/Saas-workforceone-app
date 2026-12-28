# 3.32.2: Roles & Permissions on hosted company sites

Asked by the owner on 2026-12-26: solve the old problem and find its cause ("وحل المشكله القديمه وشوف السبب").

## The problem

On a hosted company site the Company Admin changes a permission on **Roles & Permissions**. The page says "saved" and shows the new ticks, but
people in that role keep what they had.

## The cause (reproduced on a site with the lockdown installed)

WordPress keeps every role in one option, `{prefix}user_roles`. `tools/lockdown/wfo-lockdown.php` locks that whole option for everyone but the
operator, so nobody can give themselves more than they should have. The lock is right; it is too wide: the plugin's own role permissions
(`ews_*`) live in the same option, so the write is dropped without a word. The page never checks, and it shows the wish it remembered
(`ews_role_permissions`), not what the roles really hold.

What else writes roles without being the operator:

| Writer | On a hosted site before this release |
|---|---|
| Roles & Permissions (`roles_apply()`) | dropped, "saved" shown |
| First switch-on of Announcements, Office days, AI, leave attachments (`ensure_roles_permissions()`) by the Company Admin | the roles never get the feature's default permissions |
| A visitor's request that runs the database upgrade before `update_company.sh` does | dropped, and the upgrade is marked done: new permissions never reach the roles |
| `wfo_lockdown_sync_role()` in a visitor's request | dropped, and its signature saved as done: the next real run by the operator is skipped, so the Company Admin role stays old |
| Server cron | runs through WP-CLI, which is the operator: works |

## A second hole found on the way

The lock compares the option's name letter by letter; the database does not (`WP_user_roles` finds the row `wp_user_roles`). The Company Admin has
`manage_options`, so a forged post to `wp-admin/options.php` with another letter case rewrote every role, and could change every other locked
option the same way. Reproduced: it replaced the Administrator role. This has to close with the fix, or the narrow door below means nothing.

## The design

**The lockdown decides by content, not by who asks or from which page.** For anyone but the operator, a write of the roles option starts from what is
stored and takes only this from the new value:

- in roles that **already exist** and whose name starts with `ews_`;
- permissions whose name is `ews_` + lower-case letters, digits, `_`, and is not on the denied list;
- on = `true`, off = removed.

Everything else stays as stored: Administrator, Company Admin, WordPress's own roles, any other permission inside an `ews_` role, role names, adding or
removing a role. A forged request, another plugin page or a hook all pass the same filter, so there is no path with wider rights.

**Names as the database reads them.** One general `pre_update_option` filter replaces the per-name filters. For anyone but the operator a name must be
plain ASCII of at most 191 characters (the column's length), and is compared without case. A lookup in the database is not enough: a longer name is not found,
then cut by the INSERT and written over the locked row (architect's review; the test has it).

**The door those names come through.** WordPress's hidden "All Settings" page (`wp-admin/options.php`) writes any option by name. It is closed to the company:
the page, and its form (`allowed_options`). The settings pages in the menu have their own lists.

**Denied permissions are denied to everyone but an Administrator**, not only to the Company Admin role. WordPress's Editor role has `unfiltered_html`, and the
company can make an Editor.

**Fresh, and once.** The filter merges into the roles as the database holds them, not as the request loaded them. The plugin reads the roles again, writes them
once (not once per permission) under a lock, and reads them back.

**The Company Admin role** is made by the operator only (WP-CLI, the server cron every minute, `new_company.sh`, `update_company.sh`) and compared
with what is stored, not with a saved signature.

**The plugin**
- `admin_roles_save()` reads the roles back after writing. What was not applied is not remembered as if it were, and the page names it instead of
  "saved". The Audit Log says which. A box the roles do not follow yet (a choice "saved" before this release) is named on the page.
- A hook, `ews_ensure_roles`, runs `ensure_roles_permissions()`. `update_company.sh` calls it as the operator after the swap: new permissions reach
  the roles whoever ran the upgrade, and choices a Company Admin "saved" before this release are applied.

No table change, no new screen. A site without the lockdown behaves as before, except that a refused write is now reported.

## How it reaches sites

- New sites: `new_company.sh` installs the lockdown file from the same release.
- Existing sites: `update_company.sh` already replaces the lockdown file (as root) on every update. Now it does so before the plugin, so no request runs
  the new plugin under the old lock; it checks the file's syntax first and puts the old one back if the update fails.
- Mixed versions: new plugin with the old lockdown: the change is refused and the page says so. Old plugin with the new lockdown: works.
- The provisioning agent takes both from the release it was cloned from, so the agent release must be made after this merge.

## Tests

- `tests/unit/SettingsPagesTest.php`: applying, comparing and remembering the matrix.
- `tests/e2e_lockdown_roles.py`: over HTTP on a site with the real lockdown file: the Company Admin's change applies to a person in that role; forged
  posts, other letter cases, Administrator, Company Admin, core roles, denied permissions; switch-on of a feature; the update script's step; the page's
  message when a site refuses the change.
- `tools/lockdown/check_site.py`: a permission is switched on and back through the page on the real site.

## Not in this release

- The main version (WFplugin): a normal WordPress site has no lockdown, so its Roles & Permissions page works. That repository still has an old copy of
  `tools/lockdown/`; hosted sites are made from this one.
- `setup_network` stays as WordPress has it on a single site (`manage_options`); the page needs `WP_ALLOW_MULTISITE` in `wp-config.php`, which is root's.

## Review

Two read-only passes on the diff. No way to more rights was found. Fixed: the read-back and what is remembered are now under the same lock as the write (two people
saving at once could see each other's change as "refused"); "All Settings" could still be opened with an extra address part; a role an administrator deleted gave
a false message; an update that waited for the lock could skip the roles without a word; `check_site.py` sends nothing unless the page shows what the roles hold
and it has a copy to put back.
