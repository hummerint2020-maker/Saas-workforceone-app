#!/usr/bin/env bash
# Workforce One: set up a new company on a CloudPanel VPS with one command.
#
# Creates  https://<slug>.<base domain>  as its own WordPress site (own Linux user, own database,
# own PHP-FPM pool), installs WordPress and the Workforce One plugin, makes the app page, sets
# Cairo time, switches WP-Cron to a real cron job, installs a Let's Encrypt certificate, and
# saves the logins to /root/wfo-companies/<slug>.txt (readable by root only).
#
# Lockdown: the company gets a "Company Admin" login (every Workforce One page, users, settings) and
# never a WordPress Administrator. The Administrator account ("operator") is yours only. Plugins,
# themes and WordPress itself cannot be installed or changed from wp-admin (DISALLOW_FILE_MODS, the
# must-use plugin tools/lockdown/wfo-lockdown.php), and all code is owned by root, so PHP running as
# the site user cannot write it; only wp-content/uploads stays writable. Update a site's plugin
# with tools/update_company.sh.
#
# Private files (face photos, HR letters, leave attachments, correction photos) are kept OUTSIDE the
# website folder, in /home/<site user>/wfo-private (owner the site user, mode 700), and wp-config.php
# gets define('WFO_PRIVATE_DIR', ...) pointing there. The web server only publishes
# /home/<site user>/htdocs/<domain>, so these files can never be opened by a direct link. Include
# that folder in your backups, next to the database.
#
# Run as root on the VPS, after CloudPanel is installed and the DNS record *.<base domain>
# points to the VPS:
#
#   sudo bash tools/new_company.sh --slug acme --name "Acme Trading" \
#        --base workforceone.example --email it@acme.com --plugin /root/workforce-one.zip
#
# --plugin is a zip of the workforce-one folder (cd repo && zip -r /root/workforce-one.zip workforce-one).
# Optional: --php 8.3 (default), --timezone Africa/Cairo (default), --admin-user admin (the company's
# login; default admin), --operator-email you@yourcompany (default wfo-operator@<base>),
# --wp-version 7.1.3 (default: latest).
#
# Subscription (licensing): --hq-url https://hq.example --license-key-file /root/acme.key connects the site
# to HQ. Give both or neither. The key file holds the site's licence key as HQ showed it once (43 characters);
# it is copied to <private folder>/hq-licence.key (owner the site user, mode 600) and never printed. The site
# then applies the subscription (WFO_HQ_ENFORCE) and shows "Being prepared" until HQ sends its first licence
# (WFO_HQ_START_MODE setup). Without these options the site works as before, with no subscription.
#
# --progress-file /var/lib/wfo-agent/jobs/7.progress (used by tools/agent/wfo-agent.php): one "step=<id>" line as each
# step starts, then the outcome of the checks (cert=, private=, uploads_php=, hq=) and "done=1" only when the script
# reached its end. Nothing secret is written there.
set -euo pipefail

SLUG='' NAME='' BASE='' EMAIL='' PLUGIN='' PHP=8.3 TZ_NAME=Africa/Cairo ADMIN_USER=admin WP_VERSION='' OPERATOR_EMAIL='' HQ_URL='' LICENSE_KEY_FILE='' PROGRESS_FILE=''
while [[ $# -gt 0 ]]; do
  case "$1" in
    --slug) SLUG=$2; shift 2;;
    --name) NAME=$2; shift 2;;
    --base) BASE=$2; shift 2;;
    --email) EMAIL=$2; shift 2;;
    --plugin) PLUGIN=$2; shift 2;;
    --php) PHP=$2; shift 2;;
    --timezone) TZ_NAME=$2; shift 2;;
    --admin-user) ADMIN_USER=$2; shift 2;;
    --wp-version) WP_VERSION=$2; shift 2;;
    --operator-email) OPERATOR_EMAIL=$2; shift 2;;
    --hq-url) HQ_URL=$2; shift 2;;
    --license-key-file) LICENSE_KEY_FILE=$2; shift 2;;
    --progress-file) PROGRESS_FILE=$2; shift 2;;
    -h|--help) sed -n '2,/^set -e/{/^set -e/!p}' "$0"; exit 0;;
    *) echo "Unknown option: $1" >&2; exit 1;;
  esac
done

die() { echo "ERROR: $*" >&2; exit 1; }
step() { echo; echo "==> $*"; }
progress() { [[ -z $PROGRESS_FILE ]] || printf '%s\n' "$1" >> "$PROGRESS_FILE"; }

[[ -z $PROGRESS_FILE || ( $PROGRESS_FILE == /* && $PROGRESS_FILE != *..* ) ]] || die "--progress-file: an absolute path."
progress step=preflight
[[ $EUID -eq 0 ]] || die "run as root (sudo)."
[[ -n $SLUG && -n $NAME && -n $BASE && -n $EMAIL && -n $PLUGIN ]] || die "missing options; see --help."
# The same rule as HQ (wfo-hq Companies\Domain\Slug): the slug becomes the subdomain, the Linux user
# wfo-<slug> and the database wfo_<slug>, which are capped at 32 characters, so the slug is 2-28.
[[ $SLUG =~ ^[a-z][a-z0-9-]{1,27}$ && $SLUG != *- && $SLUG != *--* ]] \
  || die "slug: 2-28 lowercase letters, digits and single dashes, starting with a letter and not ending with a dash."
case "$SLUG" in www|hq|admin|api|app|mail|staging|test) die "slug: '$SLUG' is reserved; pick another.";; esac
# The name goes into the logins file, one "Label: value" per line, which check_site.py reads back: no line
# breaks or other control characters, and at most 100 characters.
[[ $NAME != *[[:cntrl:]]* ]] || die "name: no line breaks or other control characters."
[[ $NAME != -* ]] || die "name: must not start with - (WP-CLI would read it as one of its options)."
# Counted in characters even without a UTF-8 locale (bash would count an Arabic name in bytes).
NAME_CHARS=$(python3 -I -c 'import sys; print(len(sys.argv[1].encode("utf-8","surrogateescape").decode("utf-8","replace")))' "$NAME" 2>/dev/null || echo "${#NAME}")
(( NAME_CHARS <= 100 )) || die "name: at most 100 characters."
PLAIN_EMAIL='^[A-Za-z0-9][A-Za-z0-9._%+-]{0,63}@[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*\.[A-Za-z]{2,24}$'
[[ $EMAIL =~ $PLAIN_EMAIL ]] || die "email: a plain address only (letters, digits and . _ % + - before the @, starting with a letter or digit)."
[[ -f $PLUGIN ]] || die "plugin zip not found: $PLUGIN"
LOCKDOWN="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/lockdown/wfo-lockdown.php"
[[ -f $LOCKDOWN ]] || die "lockdown plugin not found: $LOCKDOWN"
COMPANY_NAME_PHP="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/site/company_name.php"
[[ -f $COMPANY_NAME_PHP ]] || die "company name script not found: $COMPANY_NAME_PHP"
[[ $ADMIN_USER =~ ^[a-z0-9._-]{3,40}$ && $ADMIN_USER != wfo-operator ]] || die "admin user: 3-40 lowercase letters, digits, . _ -, and not wfo-operator."
command -v clpctl >/dev/null || die "clpctl not found; install CloudPanel first."
command -v openssl >/dev/null || die "openssl not found."
# Subscription: both options or neither. The key is read once and checked without ever being printed (nor traced
# under bash -x: the check is a pipe into grep -q).
HQ_KEY=''
if [[ -n $HQ_URL || -n $LICENSE_KEY_FILE ]]; then
  [[ -n $HQ_URL && -n $LICENSE_KEY_FILE ]] || die "--hq-url and --license-key-file go together."
  while [[ $HQ_URL == */ ]]; do HQ_URL=${HQ_URL%/}; done
  LABEL='[a-z0-9]([a-z0-9-]*[a-z0-9])?'
  [[ $HQ_URL =~ ^https://$LABEL(\.$LABEL)*(:([0-9]{1,5}))?(/[A-Za-z0-9._~-]+)*$ ]] \
    || die "--hq-url: an https:// address with a lowercase host, such as https://hq.example."
  [[ -z ${BASH_REMATCH[5]:-} || ( ${BASH_REMATCH[5]} -ge 1 && ${BASH_REMATCH[5]} -le 65535 ) ]] || die "--hq-url: the port must be 1-65535."
  [[ $HQ_URL != */wp-json* && $HQ_URL != */wp-admin* ]] || die "--hq-url: the HQ site's address only (the plugin adds /wp-json/...)."
  [[ -f $LICENSE_KEY_FILE && -r $LICENSE_KEY_FILE ]] || die "licence key file not found or not readable: $LICENSE_KEY_FILE"
  KEY_SIZE=$(stat -L -c %s -- "$LICENSE_KEY_FILE" 2>/dev/null || true)
  [[ -n $KEY_SIZE && $KEY_SIZE -le 200 ]] || die "licence key file: too large for a licence key."
  [[ $(stat -L -c %a -- "$LICENSE_KEY_FILE") == ?00 ]] || echo "Note: $LICENSE_KEY_FILE can be read by other users; delete it once the site is made."
  # The canonical encoding of 32 bytes, as the plugin checks it: 43 characters, the last one of 16.
  tr -d '[:space:]' < "$LICENSE_KEY_FILE" | grep -qE '^[A-Za-z0-9_-]{42}[AEIMQUYcgkosw048]$' \
    || die "licence key file: not a licence key (43 letters, digits, - or _, exactly as HQ showed it)."
  { HQ_KEY=$(tr -d '[:space:]' < "$LICENSE_KEY_FILE"); } 2>/dev/null
fi

DOMAIN="$SLUG.$BASE"
OPERATOR_EMAIL=${OPERATOR_EMAIL:-wfo-operator@$BASE}
[[ $OPERATOR_EMAIL =~ $PLAIN_EMAIL ]] || die "--operator-email: a plain address only."
[[ $OPERATOR_EMAIL != "$EMAIL" ]] || die "--operator-email must differ from the company email."
SITE_USER="wfo-$SLUG"
DB_NAME="wfo_${SLUG//-/_}"
DB_USER="$DB_NAME"
ROOT_DIR="/home/$SITE_USER/htdocs/$DOMAIN"
# Private files live beside htdocs, not inside it: nginx never serves this folder.
PRIVATE_DIR="/home/$SITE_USER/wfo-private"
CRED_DIR=/root/wfo-companies
CRED_FILE="$CRED_DIR/$SLUG.txt"
pw() { openssl rand -base64 24 | tr -dc 'A-Za-z0-9' | head -c 20; }

[[ ! -e $CRED_FILE ]] || die "$CRED_FILE already exists: this company was set up before."
id "$SITE_USER" >/dev/null 2>&1 && die "Linux user $SITE_USER already exists."

# WP-CLI (CloudPanel usually ships it; install it if not).
if ! command -v wp >/dev/null; then
  step "Installing WP-CLI"
  curl -fsSL -o /usr/local/bin/wp https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
  chmod 755 /usr/local/bin/wp
fi

# The vhost template must exist under this exact name.
clpctl vhost-templates:list 2>/dev/null | grep -qw 'WordPress' || die "CloudPanel has no 'WordPress' vhost template (run: clpctl vhost-templates:import)."

# DNS check: the name should already point to this server, or the certificate will fail later.
SERVER_IP=$(curl -fsS4 --max-time 5 https://api.ipify.org 2>/dev/null || true)
DNS_IP=$(getent ahostsv4 "$DOMAIN" | awk 'NR==1{print $1}' || true)
if [[ -n $SERVER_IP && $DNS_IP != "$SERVER_IP" ]]; then
  echo "Warning: $DOMAIN resolves to '${DNS_IP:-nothing}', this server is $SERVER_IP. The site will be created, the certificate may fail."
fi

progress step=credentials
SITE_PW=$(pw); DB_PW=$(pw); ADMIN_PW=$(pw); OPERATOR_PW=$(pw)
OPERATOR_USER=wfo-operator
mkdir -p "$CRED_DIR"; chmod 700 "$CRED_DIR"
# Save the passwords before anything else, so a failure halfway never loses them.
umask 077
cat > "$CRED_FILE" <<EOF
Company:        $NAME
App:            https://$DOMAIN/app/
wp-admin:       https://$DOMAIN/wp-admin/
Company login (give to the customer, role Company Admin):
  User:         $ADMIN_USER
  Password:     $ADMIN_PW
  Email:        $EMAIL
Operator login (YOURS ONLY, WordPress Administrator):
  User:         $OPERATOR_USER
  Password:     $OPERATOR_PW
  Email:        $OPERATOR_EMAIL
Linux/SFTP:     $SITE_USER / $SITE_PW   (yours only)
Database:       $DB_NAME / $DB_USER / $DB_PW
Private files:  $PRIVATE_DIR   (outside the website; back it up)
Created:        $(date '+%Y-%m-%d %H:%M %Z')
EOF
umask 022

step "Creating the site $DOMAIN (PHP $PHP)"
progress step=site
clpctl site:add:php --domainName="$DOMAIN" --phpVersion="$PHP" --vhostTemplate='WordPress' \
  --siteUser="$SITE_USER" --siteUserPassword="$SITE_PW"
[[ -d $ROOT_DIR ]] || die "expected site folder $ROOT_DIR was not created."

step "Creating the database"
progress step=database
clpctl db:add --domainName="$DOMAIN" --databaseName="$DB_NAME" --databaseUserName="$DB_USER" --databaseUserPassword="$DB_PW"

# From "/": run from a folder the site user cannot enter (root's /root, where SSH and cron start), WP-CLI cannot
# start its own helpers (rewrite flush, mysqldump, sendmail) and the step fails.
wpc() { ( cd / && sudo -u "$SITE_USER" -H -- wp --path="$ROOT_DIR" --quiet "$@" ); }

step "Installing WordPress"
progress step=wordpress
wpc core download --force ${WP_VERSION:+--version="$WP_VERSION"}
wpc config create --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass="$DB_PW" --dbhost=127.0.0.1 --skip-check
wpc config set DISABLE_WP_CRON true --raw
wpc config set WP_DEBUG false --raw
wpc config set FORCE_SSL_ADMIN true --raw
wpc config set DISALLOW_FILE_EDIT true --raw

step "Private files folder outside the website: $PRIVATE_DIR"
progress step=private_dir
# Only the site user (the user PHP runs as) can open it; nobody else on the server, and not the web.
install -d -o "$SITE_USER" -g "$(id -gn "$SITE_USER")" -m 700 "$PRIVATE_DIR"
case "$PRIVATE_DIR/" in "$ROOT_DIR/"*) die "private folder $PRIVATE_DIR is inside the website folder.";; esac
wpc config set WFO_PRIVATE_DIR "$PRIVATE_DIR" --type=constant

if [[ -n $HQ_URL ]]; then
  step "Subscription: connecting to HQ ($HQ_URL)"
  progress step=hq_config
  KEY_DEST="$PRIVATE_DIR/hq-licence.key"
  # Written by the site user (whose PHP reads it), so root never follows a link left in its folder; mode 600.
  # printf is a shell builtin: the key is in no process's arguments.
  { printf '%s\n' "$HQ_KEY" | sudo -u "$SITE_USER" -H -- sh -c 'umask 077; rm -f -- "$1"; cat > "$1"' _ "$KEY_DEST"; } 2>/dev/null \
    || die "could not write $KEY_DEST as $SITE_USER."
  HQ_KEY=''
  wpc config set WFO_HQ_URL "$HQ_URL" --type=constant
  wpc config set WFO_HQ_LICENSE_KEY_FILE "$KEY_DEST" --type=constant
  wpc config set WFO_HQ_ENFORCE true --raw --type=constant
  wpc config set WFO_HQ_START_MODE setup --type=constant
fi
# If CloudPanel limits PHP to some folders (open_basedir), the private folder must be one of them.
POOL_CONF=$(grep -lE -- "^user[[:space:]]*=[[:space:]]*${SITE_USER}[[:space:]]*$" /etc/php/"$PHP"/fpm/pool.d/*.conf 2>/dev/null | head -1 || true)
BASEDIR=$( [[ -n $POOL_CONF ]] && grep -E '^[[:space:]]*php_(admin_)?value\[open_basedir\]' "$POOL_CONF" | tail -1 | cut -d= -f2- | tr -d ' "'"'" || true)
if [[ -z $POOL_CONF ]]; then
  echo "Note: could not find this site's PHP-FPM settings to check open_basedir; the web check at the end tells."
elif [[ -n $BASEDIR ]]; then
  BASEDIR_OK=no
  IFS=: read -ra BASEDIR_PARTS <<< "$BASEDIR"
  for part in "${BASEDIR_PARTS[@]}"; do
    part=${part%/.}; part=${part%/}
    [[ -n $part && ( $PRIVATE_DIR == "$part" || $PRIVATE_DIR == "$part"/* ) ]] && BASEDIR_OK=yes
  done
  if [[ $BASEDIR_OK == no ]]; then
    echo "Warning: PHP for this site may only open these folders (open_basedir in $POOL_CONF): $BASEDIR"
    echo "  Add $PRIVATE_DIR there (CloudPanel -> Sites -> $DOMAIN -> PHP Settings), or private files cannot be saved."
  fi
fi
wpc core install --url="https://$DOMAIN" --title="$NAME" --admin_user="$OPERATOR_USER" \
  --admin_password="$OPERATOR_PW" --admin_email="$OPERATOR_EMAIL" --skip-email
wpc option update admin_email "$EMAIL"   # site notices go to the company
wpc option update timezone_string "$TZ_NAME"
wpc option update blog_public 0          # keep the company's app out of search engines
wpc rewrite structure '/%postname%/'
wpc plugin delete hello akismet 2>/dev/null || true
wpc post delete 1 2 --force 2>/dev/null || true   # sample post and page

step "Installing Workforce One"
progress step=plugin
TMP_ZIP=$(mktemp /tmp/workforce-one-XXXX.zip); cp "$PLUGIN" "$TMP_ZIP"; chmod 644 "$TMP_ZIP"
wpc plugin install "$TMP_ZIP" --activate
rm -f "$TMP_ZIP"
wpc post create --post_type=page --post_status=publish --post_title=App --post_name=app --post_content='[employee_app]'
# Long-break alerts go to the company admin, never to the operator account (Workforce One 3.31.199; owner's choice, Dec 23 2026).
wpc option update ews_feature_break_escalation_company_admin 1
# The company adds all its people from an Excel file at the start (Workforce One 3.32.7, off by default on the sites that are there already).
wpc option update ews_feature_employee_import 1
# The app and its sign-in page show the company's own name from the start, not the plugin's built-in brand name
# (Settings -> Appearance -> Company name). The script goes in on standard input, so the site user never reads tools/.
CN_OUT=$(wpc eval-file - "$NAME" < "$COMPANY_NAME_PHP" 2>&1 || true)
[[ $CN_OUT == *company_name=set* ]] || echo "Warning: could not set the company name in the app; set it in Settings -> Appearance."

step "Lockdown: Company Admin login, no code changes from wp-admin, code owned by root"
progress step=lockdown
install -d -m 755 "$ROOT_DIR/wp-content/mu-plugins"
install -m 644 "$LOCKDOWN" "$ROOT_DIR/wp-content/mu-plugins/wfo-lockdown.php"
wpc eval 'wfo_lockdown_sync_role();'
wpc user create "$ADMIN_USER" "$EMAIL" --role=wfo_company_admin --user_pass="$ADMIN_PW" --display_name="$NAME"
wpc config set DISALLOW_FILE_MODS true --raw
lock_code() {
  chown -R root:root "$ROOT_DIR"
  find "$ROOT_DIR" -type d -exec chmod 755 {} +
  find "$ROOT_DIR" -type f -exec chmod 644 {} +
  chown "root:$SITE_USER" "$ROOT_DIR/wp-config.php"; chmod 640 "$ROOT_DIR/wp-config.php"
  install -d -o "$SITE_USER" -g "$SITE_USER" -m 755 "$ROOT_DIR/wp-content/uploads"
  chown -R "$SITE_USER:$SITE_USER" "$ROOT_DIR/wp-content/uploads"
}
lock_code

SUBSCRIPTION="not connected (no --hq-url)"
if [[ -n $HQ_URL ]]; then
  # Before the cron job exists, so two checks cannot run side by side. Codes only (result, reason): never the key.
  step "Subscription: first check with HQ"
  progress step=first_check
  wpc eval 'do_action("ews_license_tick");' >/dev/null 2>&1 || true
  # shellcheck disable=SC2016  # PHP, not shell
  LIC=$(wpc eval '$s=get_option("ews_license_state"); $s=is_array($s)?$s:[];
    $c=WorkforceOne\Licensing\Config::fromValues(WorkforceOne\Licensing\Data\ConstantsConfig::values());
    $k=function($v){return preg_replace("/[^a-z0-9_]/","",(string)$v);};
    echo $k($s["result"]??"")," ",$k($s["reason"]??"")," ",empty($s["token"])?"no_licence":"licence"," ",in_array("no_trusted_keys",$c->problems(),true)?"no_trusted_keys":"keys";' 2>/dev/null || true)
  read -r LIC_RESULT LIC_REASON LIC_TOKEN LIC_KEYS <<<"${LIC:-none none no_licence keys}"
  if [[ $LIC_TOKEN == licence ]]; then
    SUBSCRIPTION="connected to $HQ_URL (licence received)"
  elif [[ $LIC_RESULT == network || $LIC_RESULT == unavailable || $LIC_RESULT == rate_limited ]]; then
    SUBSCRIPTION="HQ did not answer yet ($LIC_RESULT); the site asks again by itself and shows \"Being prepared\" until then"
    echo "Note: $SUBSCRIPTION"
  else
    SUBSCRIPTION="NOT CONNECTED - first check: ${LIC_RESULT:-none}/${LIC_REASON:-none}. Fix it, then press \"Ask HQ now\" on the Subscription page"
    echo "WARNING: $SUBSCRIPTION"
  fi
  if [[ $LIC_KEYS == no_trusted_keys ]]; then
    SUBSCRIPTION+="; nothing is applied: this plugin has no HQ signing key yet"
    echo "Note: this plugin build has no HQ signing key, so nothing is applied on the site."
  fi
fi

step "Real cron instead of WP-Cron (every minute)"
progress step=cron
CRON_LINE="* * * * * $(command -v wp) --path=$ROOT_DIR cron event run --due-now --quiet >/dev/null 2>&1"
( crontab -u "$SITE_USER" -l 2>/dev/null | grep -vF "$ROOT_DIR cron event run" || true; echo "$CRON_LINE" ) | crontab -u "$SITE_USER" -

step "HTTPS certificate (Let's Encrypt)"
progress step=certificate
if clpctl lets-encrypt:install:certificate --domainName="$DOMAIN"; then
  CERT=ok
else
  CERT=failed
  echo "Warning: certificate not installed. Fix the DNS, then run: clpctl lets-encrypt:install:certificate --domainName=$DOMAIN"
fi

step "Checking the private files folder (as the website's PHP sees it)"
progress step=private_check
# The website runs on PHP-FPM, whose limits (open_basedir) do not apply to wp-cli, so the real test
# is a tiny probe page, owned by root, that writes and deletes a file in the private folder.
PRIV_PROBE="wfo-private-probe-$(openssl rand -hex 6).php"
# shellcheck disable=SC2016  # $f is PHP, not shell
printf '<?php $f=%s; echo (@file_put_contents($f,"x")!==false && @unlink($f)) ? "wfo-private-ok" : "wfo-private-bad";\n' \
  "'$PRIVATE_DIR/.wfo-probe-$(openssl rand -hex 6)'" > "$ROOT_DIR/$PRIV_PROBE"
chmod 644 "$ROOT_DIR/$PRIV_PROBE"
PRIV_WEB=$(curl -sk --max-time 10 --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/$PRIV_PROBE" 2>/dev/null || true)
[[ $PRIV_WEB == *wfo-private-* ]] || PRIV_WEB=$(curl -s --max-time 10 --resolve "$DOMAIN:80:127.0.0.1" "http://$DOMAIN/$PRIV_PROBE" 2>/dev/null || true)
rm -f "$ROOT_DIR/$PRIV_PROBE"
PRIV_CLI=$(wpc eval 'echo (defined("WFO_PRIVATE_DIR") && is_dir(WFO_PRIVATE_DIR) && wp_is_writable(WFO_PRIVATE_DIR)) ? "ok" : "bad";' 2>/dev/null || true)
PRIV_MODE=$(stat -c '%U %a' "$PRIVATE_DIR" 2>/dev/null || true)
if [[ $PRIV_CLI == ok && $PRIV_MODE == "$SITE_USER 700" && $PRIV_WEB == *wfo-private-ok* ]]; then
  PRIVATE_FILES="outside the website ($PRIVATE_DIR)"
elif [[ $PRIV_CLI == ok && $PRIV_MODE == "$SITE_USER 700" && $PRIV_WEB != *wfo-private-* ]]; then
  PRIVATE_FILES="set ($PRIVATE_DIR), but the website did not answer the check; run tools/lockdown/check_site.py later"
  echo "Note: $PRIVATE_FILES"
else
  PRIVATE_FILES="NOT READY - check $PRIVATE_DIR (wp-cli: ${PRIV_CLI:-no answer}, website: ${PRIV_WEB:-no answer}, owner/mode: ${PRIV_MODE:-missing})"
  echo "WARNING: private files folder not ready: $PRIVATE_FILES"
  echo "  Usually open_basedir: in CloudPanel -> Sites -> $DOMAIN -> PHP Settings, allow $PRIVATE_DIR."
fi

step "Checking that PHP cannot run from uploads"
progress step=uploads_check
PROBE="wfo-probe-$(openssl rand -hex 6).php"
echo '<?php echo "wfo-php-ran";' > "$ROOT_DIR/wp-content/uploads/$PROBE"
PROBE_OUT=$(curl -sk --max-time 10 --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/wp-content/uploads/$PROBE" 2>/dev/null || true)
PROBE_OUT+=$(curl -s --max-time 10 --resolve "$DOMAIN:80:127.0.0.1" "http://$DOMAIN/wp-content/uploads/$PROBE" 2>/dev/null || true)
rm -f "$ROOT_DIR/wp-content/uploads/$PROBE"
if [[ $PROBE_OUT == *wfo-php-ran* ]]; then
  UPLOADS_PHP="RUNS - fix it"
  echo "WARNING: PHP files in uploads are executed. In CloudPanel → Sites → $DOMAIN → Vhost, add before the PHP block:"
  echo '  location ~* ^/wp-content/uploads/.*\.php$ { deny all; }'
else
  UPLOADS_PHP="blocked"
fi

# The outcome for the agent: codes only, then done=1 (written last, only here).
progress "cert=$CERT"
case "$PRIVATE_FILES" in "outside the website"*) progress private=ok;; "set ("*) progress private=unchecked;; *) progress private=bad;; esac
[[ $UPLOADS_PHP == blocked ]] && progress uploads_php=blocked || progress uploads_php=runs
# A plugin build without HQ's signing key (staging, before the key goes into the code): HQ answered and sent a licence,
# only its signature could not be checked. Not a failed site; the staging checklist adds the key afterwards. Any other
# outcome (HQ refused the key, a config problem) stays a failure.
case "$SUBSCRIPTION" in
  "connected to"*) progress hq=connected;;
  "HQ did not answer"*) progress hq=waiting;;
  "not connected (no"*) progress hq=none;;
  *) if [[ ${LIC_KEYS:-} == no_trusted_keys && ${LIC_RESULT:-} == unverified ]]; then progress hq=no_keys; else progress hq=failed; fi;;
esac
progress done=1

echo
echo "Done: $NAME"
echo "  App:       https://$DOMAIN/app/"
echo "  wp-admin:  https://$DOMAIN/wp-admin/  (company login $ADMIN_USER, role Company Admin)"
echo "  Operator:  $OPERATOR_USER (yours only; in the logins file)"
echo "  Uploads:   PHP $UPLOADS_PHP"
echo "  Private:   $PRIVATE_FILES  (back this folder up with the database)"
echo "  HTTPS:     $CERT  (the camera and face sign-in need HTTPS)"
echo "  HQ:        $SUBSCRIPTION"
echo "  Logins saved in $CRED_FILE"
echo "Next: in wp-admin → Workforce One, add the work locations, departments and employees."
