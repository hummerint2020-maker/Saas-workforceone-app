#!/usr/bin/env bash
# Workforce One: remove what a FAILED site creation left on the server, so HQ can queue the site again
# ("Cleaned up — retry" on the company page). Run as root:
#
#   sudo bash tools/remove_failed_company.sh --slug acme --base workforceone.example          # look only
#   sudo bash tools/remove_failed_company.sh --slug acme --base workforceone.example --yes    # remove
#
# Without --yes it only prints what it found and changes nothing. With --yes it asks you to type the
# slug, saves the database to /root/wfo-backups/removed/, deletes the site (and its database and
# site user) with clpctl, removes the site user's crontab, moves the logins file and the agent's
# files for this company to "removed" folders, and prints "Cleaned" at the end. Only then press
# "Cleaned up — retry" in HQ.
#
# It refuses, and changes nothing, when:
#   - the agent reported this site as made (result ok): that is a live company, not a failed one;
#   - the site has employees, or more users than the two new_company.sh makes (people may be using it);
#   - the logins file is older than 3 days (an old site, not today's failure), unless --older-ok.
# The saved database and the moved files are kept; delete them by hand after 30 days.
set -euo pipefail

SLUG='' BASE='' YES=0 OLDER_OK=0 STATE_DIR=/var/lib/wfo-agent CREDS_DIR=/root/wfo-companies
while [[ $# -gt 0 ]]; do
  case "$1" in
    --slug) SLUG=$2; shift 2;;
    --base) BASE=$2; shift 2;;
    --yes) YES=1; shift;;
    --older-ok) OLDER_OK=1; shift;;
    --state-dir) STATE_DIR=$2; shift 2;;
    --creds-dir) CREDS_DIR=$2; shift 2;;
    -h|--help) sed -n '2,/^set -e/{/^set -e/!p}' "$0"; exit 0;;
    *) echo "Unknown option: $1" >&2; exit 1;;
  esac
done

die() { echo "ERROR: $*" >&2; exit 1; }
[[ $EUID -eq 0 ]] || die "run as root (sudo)."
[[ $SLUG =~ ^[a-z][a-z0-9-]{1,27}$ && $SLUG != *- && $SLUG != *--* ]] || die "bad --slug (2-28 lowercase letters, digits and single dashes)."
[[ $BASE =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$ ]] || die "bad --base (the domain company sites live under)."
command -v clpctl >/dev/null || die "clpctl not found (run this on the CloudPanel server)."

DOMAIN="$SLUG.$BASE"
SITE_USER="wfo-$SLUG"
DB_NAME="wfo_${SLUG//-/_}"
ROOT_DIR="/home/$SITE_USER/htdocs/$DOMAIN"
CREDS="$CREDS_DIR/$SLUG.txt"
wpc() { sudo -u "$SITE_USER" -H -- wp --path="$ROOT_DIR" --quiet --skip-plugins --skip-themes "$@"; }

# --- what is there -------------------------------------------------------------------------------------------
echo "Looking for what is left of $DOMAIN:"
FOUND=0
say() { echo "  - $*"; FOUND=1; }
id "$SITE_USER" >/dev/null 2>&1 && say "Linux user $SITE_USER"
[[ -d /home/$SITE_USER ]] && say "home folder /home/$SITE_USER"
[[ -f $ROOT_DIR/wp-config.php ]] && say "WordPress in $ROOT_DIR"
[[ -d /var/lib/mysql/$DB_NAME ]] && say "database $DB_NAME"
[[ -f /etc/nginx/sites-enabled/$DOMAIN.conf ]] && say "nginx site $DOMAIN"
crontab -u "$SITE_USER" -l >/dev/null 2>&1 && say "crontab of $SITE_USER"
[[ -f $CREDS ]] && say "logins file $CREDS"
STATES=()
if [[ -d $STATE_DIR/jobs ]]; then
  while IFS= read -r -d '' f; do
    if python3 -I -c 'import json,sys; s=json.load(open(sys.argv[1])); sys.exit(0 if s.get("slug")==sys.argv[2] and s.get("type","create")=="create" else 1)' "$f" "$SLUG" 2>/dev/null; then
      STATES+=("$f"); say "agent state $(basename "$f")"
    fi
  done < <(find "$STATE_DIR/jobs" -maxdepth 1 -name '*.json' -print0)
fi
[[ $FOUND -eq 1 ]] || { echo "  nothing. Cleaned"; exit 0; }

# --- refusals ------------------------------------------------------------------------------------------------
for f in "${STATES[@]}"; do
  if python3 -I -c 'import json,sys; s=json.load(open(sys.argv[1])); r=s.get("result") or {}; sys.exit(0 if r.get("result_code")=="ok" else 1)' "$f"; then
    die "the agent reported this site as made ($(basename "$f"), result ok). It is not a failed site; nothing was changed."
  fi
done
if [[ -f $ROOT_DIR/wp-config.php ]]; then
  USERS=$(wpc user list --format=count 2>/dev/null || echo 0)
  PREFIX=$(wpc db prefix 2>/dev/null || echo wp_)
  [[ $PREFIX =~ ^[A-Za-z0-9_]+$ ]] || PREFIX=wp_
  EMPLOYEES=$(wpc db query "SELECT COUNT(*) FROM ${PREFIX}ews_employees" --skip-column-names 2>/dev/null || echo 0)
  [[ $USERS =~ ^[0-9]+$ ]] || USERS=0
  [[ $EMPLOYEES =~ ^[0-9]+$ ]] || EMPLOYEES=0
  (( EMPLOYEES == 0 )) || die "the site has $EMPLOYEES employees: people are using it. Nothing was changed."
  (( USERS <= 2 )) || die "the site has $USERS users (new_company.sh makes 2): people are using it. Nothing was changed."
fi
if [[ -f $CREDS && $OLDER_OK -eq 0 ]] && [[ -n $(find "$CREDS" -mtime +3 -print) ]]; then
  die "the logins file is older than 3 days: this looks like an old site, not today's failure. Add --older-ok if you are sure. Nothing was changed."
fi

if [[ $YES -eq 0 ]]; then
  echo
  echo "Nothing was changed. To remove all of the above, run again with --yes."
  exit 0
fi

# --- remove --------------------------------------------------------------------------------------------------
[[ -r /dev/tty ]] || die "--yes needs a terminal to confirm."
read -r -p "Type the slug ($SLUG) to remove $DOMAIN for good: " TYPED < /dev/tty
[[ $TYPED == "$SLUG" ]] || die "that is not the slug. Nothing was changed."

STAMP=$(date +%Y%m%d-%H%M%S)
REMOVED=/root/wfo-backups/removed
install -d -m 700 /root/wfo-backups "$REMOVED"
if [[ -d /var/lib/mysql/$DB_NAME ]]; then
  DUMP="$REMOVED/$SLUG-$STAMP.sql.gz"
  if [[ -f $ROOT_DIR/wp-config.php ]]; then
    ( umask 077; wpc db export - --single-transaction --quick --no-tablespaces | gzip > "$DUMP" ) || true
  fi
  if ! gzip -t "$DUMP" 2>/dev/null; then
    rm -f "$DUMP"
    ( umask 077; clpctl db:export --databaseName="$DB_NAME" --file="$DUMP" ) || true
  fi
  gzip -t "$DUMP" 2>/dev/null || die "the database could not be saved, so nothing was removed. Check the database, then run again."
  echo "Database saved: $DUMP"
fi

crontab -u "$SITE_USER" -r 2>/dev/null || true
if id "$SITE_USER" >/dev/null 2>&1 || [[ -f /etc/nginx/sites-enabled/$DOMAIN.conf ]]; then
  clpctl site:delete --domainName="$DOMAIN" --force || echo "Warning: clpctl could not delete the site $DOMAIN; delete it in CloudPanel."
fi
if [[ -d /var/lib/mysql/$DB_NAME ]]; then
  clpctl db:delete --databaseName="$DB_NAME" --force || echo "Warning: clpctl could not delete the database $DB_NAME; delete it in CloudPanel."
fi

move() { local dir=$1; shift; install -d -m 700 "$dir"; for f in "$@"; do [[ -e $f ]] && mv -- "$f" "$dir/$(basename "$f").$STAMP"; done; return 0; }
move "$CREDS_DIR/removed" "$CREDS"
for f in "${STATES[@]}"; do
  id=$(basename "$f" .json)
  move "$STATE_DIR/removed" "$f" "$STATE_DIR/jobs/$id.progress" "$STATE_DIR/jobs/$id.out" "$STATE_DIR/jobs/$id.key"
done

# --- check ---------------------------------------------------------------------------------------------------
LEFT=()
id "$SITE_USER" >/dev/null 2>&1 && LEFT+=("Linux user $SITE_USER")
[[ -d /home/$SITE_USER ]] && LEFT+=("home folder")
[[ -d /var/lib/mysql/$DB_NAME ]] && LEFT+=("database $DB_NAME")
[[ -f /etc/nginx/sites-enabled/$DOMAIN.conf ]] && LEFT+=("nginx site")
if [[ ${#LEFT[@]} -gt 0 ]]; then
  echo "Still there: ${LEFT[*]}. Remove it in CloudPanel, then run this again. Do NOT press \"Cleaned up — retry\" yet."
  exit 1
fi
echo "Cleaned"
