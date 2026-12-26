# i18n helpers

Wrap hard-coded UI text in gettext calls, one function (or region) at a time.
Both print every string they would wrap; review the list, then re-run with `--apply`.

```bash
# Templates (HTML outside <?php ?>):
python3 tools/i18n_wrap.py workforce-one/includes/trait-frontend.php \
  "    private function dashboard_content(){" "    private function week_dates(){"

# HTML built in PHP strings ($html.='<h3>…</h3>'):
php tools/i18n_wrap_php.php workforce-one/includes/trait-frontend.php \
  "    private function vacation_content(){" "    private function people_content(){"
```

Sentences that contain values ("Maximum %s hours") must be converted by hand to
`sprintf(__('… %s …'))` first, otherwise they are split into untranslatable fragments.
Values that are stored or compared in code (statuses such as "Approved") are never
wrapped; translate them at display time (`status_label()`).

# Sign In load test

`tools/load_signin.py` measures the start of a shift: many employees pressing Sign In in the same
second, through the real Web form. Run it against a **staging copy**, never a live site (seed turns
face and QR sign-in off and opens the sign-in window until cleanup).

```bash
# on the server
WP_CLI="wp --path=/var/www/html" python3 tools/load_signin.py seed --count 1600
# from another machine
python3 tools/load_signin.py run --url https://staging.example.com --levels 25,50,100,200,400,800
# back on the server
WP_CLI="wp --path=/var/www/html" python3 tools/load_signin.py count     # one sign-in per employee?
WP_CLI="wp --path=/var/www/html" python3 tools/load_signin.py cleanup
```

`--ramp 300` spreads each burst over 5 minutes instead of one moment; `--json` saves the results.

# New company on the VPS

`tools/new_company.sh` sets up one company on a CloudPanel VPS: its own site at
`https://<slug>.<base domain>` (own Linux user, database and PHP-FPM pool), WordPress, Workforce One,
the app page with the company's name on it (Settings -> Appearance -> Company name), Cairo time, a real cron
job instead of WP-Cron and a Let's Encrypt certificate. The
logins are saved in `/root/wfo-companies/<slug>.txt` (root only).

Private files (face photos, HR letters, leave attachments, correction photos) go to
`/home/wfo-<slug>/wfo-private`, outside the website folder (owner the site user, mode 700), and
`wp-config.php` gets `WFO_PRIVATE_DIR` pointing there, so no private file can be opened by a direct
link. **Back that folder up together with the database**: it is not inside `htdocs`.

```bash
cd /path/to/repo && zip -r /root/workforce-one.zip workforce-one
sudo bash tools/new_company.sh --slug acme --name "Acme Trading" \
     --base workforceone.example --email it@acme.com --plugin /root/workforce-one.zip
```

Needs CloudPanel installed and a DNS record `*.<base domain>` pointing to the VPS.

To connect the site to HQ (the subscription), add `--hq-url https://hq.example --license-key-file /root/acme.key`.
The key file holds the site's licence key as HQ showed it once. The script copies it to
`<private folder>/hq-licence.key` (owner the site user, mode 600), sets `WFO_HQ_URL`,
`WFO_HQ_LICENSE_KEY_FILE`, `WFO_HQ_ENFORCE` and `WFO_HQ_START_MODE setup` in `wp-config.php`, runs the first
check and prints its result code, never the key. Make the key file without leaving the key in the shell
history, for example `( umask 077; read -rs K; printf '%s\n' "$K" > /root/acme.key )` and paste the key, and
delete it afterwards with `shred -u /root/acme.key`. Until HQ sends the first
licence, the app shows "Being prepared". Without the two options the site has no subscription, as before.

## Lockdown of hosted sites

Every site made by `new_company.sh` gets two logins (both in `/root/wfo-companies/<slug>.txt`):

- **Company login** (give it to the customer): role **Company Admin** = Administrator minus everything
  that changes code (plugins, themes, files, updates, imports) or allows unfiltered HTML / uploads. It
  sees every Workforce One page, Users and Settings.
- **Operator** `wfo-operator` (yours only): the WordPress Administrator.

`tools/lockdown/wfo-lockdown.php` is installed as a must-use plugin (cannot be switched off from
wp-admin) and also: hides the Administrator role from everyone but the operator, reverts any attempt to
give it, hides the operator from the company and blocks editing it, keeps `default_role`,
`users_can_register`, `siteurl`, `home`, upload paths and theme options unchanged unless the operator
changes them, whatever page or forged request tries, and blocks the plugin / theme / update / tools screens. `DISALLOW_FILE_MODS` stops
installs and updates from wp-admin for everyone. Roles: the company switches the Workforce One permissions
(`ews_*`) of the Workforce One roles on and off in Roles & Permissions; every other role and permission is
the operator's (3.32.2; `docs/tasks/hosted-role-permissions.md`). All code is owned by root (only `wp-content/uploads`
is writable by the site user, `wp-config.php` is root:site 640), so even PHP code running as the site
cannot change it.

Update sites with:

```bash
sudo bash tools/update_company.sh --plugin /root/workforce-one.zip --slug acme   # or --all
```

It first saves the site's database to `/root/wfo-backups/<slug>/db/<slug>-<date>.sql.gz` (root only,
the last 10 kept); if that copy fails the site is left as it is and not updated. Then it swaps the
lockdown plugin and the plugin folder (the old ones stay in `/root/wfo-backups/<slug>/` and are put back if
the site fails to load), runs the database upgrade and refreshes the roles' permissions. After a failed update it prints the
command that restores the saved database:

```bash
zcat /root/wfo-backups/acme/db/acme-<date>.sql.gz | sudo -u wfo-acme -H -- wp --path=/home/wfo-acme/htdocs/<domain> db import -
```

Check a site after setup (32 checks: every Workforce One page opens for the company, blocked screens,
locked settings, a permission switched on and back in Roles & Permissions, no Administrator escalation, operator hidden, code not writable from PHP, private
files outside the website folder):

```bash
sudo python3 tools/lockdown/check_site.py acme            # add --insecure before Let's Encrypt
```

`new_company.sh` also checks that PHP files in uploads are not executed and prints the nginx rule to
add in CloudPanel if they are.

Known gap in the plugin: break escalations (`break_manager_user_ids()` in `includes/trait-breaks.php`)
go to the EWS roles and WordPress Administrators only, so a Company Admin does not get them; add
`wfo_company_admin` to that list.


# Company sites on the server

- `new_company.sh`: makes one company site (CloudPanel). Usually run by the agent, not by hand.
- `update_company.sh`: updates the plugin on company sites, with a database copy first.
- `remove_failed_company.sh`: removes what a failed site creation left, before HQ's "Cleaned up — retry".
- `site/company_name.php`: run by `new_company.sh` inside the new site (on standard input) to set the company name.
  Sites made before it show the built-in name "BA Team" until the company admin sets theirs in Settings ->
  Appearance (or root runs `sudo -u <site user> -H -- wp --path=<site> eval-file - "<name>" < tools/site/company_name.php`).
- `agent/`: the provisioning agent; its install guide is `agent/README.md`. `agent/invite.php` sends the company
  admin a welcome email ("[company] Your Workforce One site is ready") with WordPress's link to choose a password.
