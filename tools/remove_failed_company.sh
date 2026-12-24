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
#   - the agent has no finished, failed site job for this company (script_failed or interrupted; checks_failed
#     only with --checks-failed-ok, because Ahmed may have marked that site OK). --no-agent-job is for a site
#     that new_company.sh made by hand and that failed;
#   - the agent is still working on this company, or is running right now (it takes the agent's lock);
#   - the site has employees, requests, tasks, payroll or daily workers, or more users than the two
#     new_company.sh makes, or the site's database cannot be read to tell;
#   - the slug is a reserved name, the domain is not the one in /etc/wfo-agent.conf, or the site's web
#     server file does not point into /home/wfo-<slug>;
#   - the logins file is older than 3 days (an old site, not today's failure), unless --older-ok.
# The saved database and the moved files are kept; delete them by hand after 30 days.
set -euo pipefail

SLUG='' BASE='' YES=0 OLDER_OK=0 CHECKS_OK=0 NO_JOB=0 CONF=/etc/wfo-agent.conf
while [[ $# -gt 0 ]]; do
  case "$1" in
    --slug) SLUG=$2; shift 2;;
    --base) BASE=$2; shift 2;;
    --yes) YES=1; shift;;
    --older-ok) OLDER_OK=1; shift;;
    --checks-failed-ok) CHECKS_OK=1; shift;;
    --no-agent-job) NO_JOB=1; shift;;
    --config) CONF=$2; shift 2;;
    -h|--help) sed -n '2,/^set -e/{/^set -e/!p}' "$0"; exit 0;;
    *) echo "Unknown option: $1" >&2; exit 1;;
  esac
done

die() { echo "ERROR: $*" >&2; echo "Nothing was changed." >&2; exit 1; }
[[ $EUID -eq 0 ]] || die "run as root (sudo)."
[[ $SLUG =~ ^[a-z][a-z0-9-]{1,27}$ && $SLUG != *- && $SLUG != *--* ]] || die "bad --slug (2-28 lowercase letters, digits and single dashes)."
case "$SLUG" in www|hq|admin|api|app|mail|staging|test) die "'$SLUG' is a reserved name; no company site uses it.";; esac
[[ $BASE =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$ ]] || die "bad --base (the domain company sites live under)."
command -v clpctl >/dev/null || die "clpctl not found (run this on the CloudPanel server)."

# The agent's own settings, so this looks where the agent looks.
conf() { [[ -r $CONF ]] && sed -n "s/^[[:space:]]*$1[[:space:]]*=[[:space:]]*\"\{0,1\}\([^\"]*\)\"\{0,1\}[[:space:]]*$/\1/p" "$CONF" | tail -n 1; return 0; }
STATE_DIR=$(conf state_dir); STATE_DIR=${STATE_DIR:-/var/lib/wfo-agent}
CREDS_DIR=$(conf creds_dir); CREDS_DIR=${CREDS_DIR:-/root/wfo-companies}
LOCK_FILE=$(conf lock_file); LOCK_FILE=${LOCK_FILE:-/run/wfo-agent.lock}
AGENT_BASE=$(conf base_domain)
[[ -z $AGENT_BASE || $AGENT_BASE == "$BASE" ]] || die "--base $BASE is not the agent's base_domain ($AGENT_BASE)."

DOMAIN="$SLUG.$BASE"
SITE_USER="wfo-$SLUG"
DB_NAME="wfo_${SLUG//-/_}"
ROOT_DIR="/home/$SITE_USER/htdocs/$DOMAIN"
CREDS="$CREDS_DIR/$SLUG.txt"
VHOST="/etc/nginx/sites-enabled/$DOMAIN.conf"
# WP-CLI as the site user, without its own config file or packages (the site user could plant one).
wpc() { ( cd / && sudo -u "$SITE_USER" -H -- env WP_CLI_CONFIG_PATH=/dev/null wp --path="$ROOT_DIR" --quiet --skip-plugins --skip-themes --skip-packages "$@" ); }

# Hold the agent's lock for the whole run: the agent never works on anything while this runs.
exec 9>>"$LOCK_FILE"
flock -n 9 || die "the agent is running right now. Wait a minute and run this again."

# --- what is there -------------------------------------------------------------------------------------------
echo "Looking for what is left of $DOMAIN:"
FOUND=0
say() { echo "  - $*"; FOUND=1; }
id "$SITE_USER" >/dev/null 2>&1 && say "Linux user $SITE_USER"
[[ -d /home/$SITE_USER ]] && say "home folder /home/$SITE_USER"
[[ -f $ROOT_DIR/wp-config.php ]] && say "WordPress in $ROOT_DIR"
[[ -d /var/lib/mysql/$DB_NAME ]] && say "database $DB_NAME"
[[ -f $VHOST ]] && say "nginx site $DOMAIN"
{ crontab -u "$SITE_USER" -l >/dev/null 2>&1 || [[ -f /var/spool/cron/crontabs/$SITE_USER ]]; } && say "crontab of $SITE_USER"
[[ -f $CREDS ]] && say "logins file $CREDS"
STATES=() FAILED_JOB=0
if [[ -d $STATE_DIR/jobs ]]; then
  while IFS= read -r -d '' f; do
    verdict=$(python3 -I - "$f" "$SLUG" <<'PY' 2>/dev/null || echo unreadable
import json, sys
s = json.load(open(sys.argv[1]))
if s.get("slug") != sys.argv[2] or s.get("type", "create") != "create":
    print("other")
elif s.get("step") not in ("acknowledged", "closed_by_hq", "conflict"):
    print("busy")
else:
    print("result:" + str((s.get("result") or {}).get("result_code", "")))
PY
)
    case "$verdict" in
      other) continue;;
      unreadable) die "the agent state $(basename "$f") cannot be read. Look at it by hand first.";;
      busy) die "the agent is still working on this company ($(basename "$f")). Wait until HQ shows its result.";;
      result:ok) die "the agent reported this site as made ($(basename "$f")). It is not a failed site.";;
      result:checks_failed)
        [[ $CHECKS_OK -eq 1 ]] || die "this site was made but failed a check ($(basename "$f")); you may have marked it OK in HQ. If HQ still shows it for review, add --checks-failed-ok."
        FAILED_JOB=1;;
      result:script_failed|result:interrupted) FAILED_JOB=1;;
    esac
    STATES+=("$f"); say "agent state $(basename "$f") (${verdict#result:})"
  done < <(find "$STATE_DIR/jobs" -maxdepth 1 -name '*.json' -print0)
fi
if [[ $FOUND -eq 0 ]]; then
  echo "  nothing of this company is on the server (check that the slug and domain are right)."
  echo "Cleaned"
  exit 0
fi

# --- refusals ------------------------------------------------------------------------------------------------
[[ $FAILED_JOB -eq 1 || $NO_JOB -eq 1 ]] || die "the agent has no failed site job for $SLUG here. If new_company.sh was run by hand and failed, add --no-agent-job."
if [[ -d /home/$SITE_USER/htdocs ]]; then
  for d in /home/"$SITE_USER"/htdocs/*; do
    [[ ! -e $d || $d == "$ROOT_DIR" ]] || die "$SITE_USER has another site folder ($d). Look at it by hand."
  done
fi
if [[ -f $VHOST ]] && ! grep -Eq "^[[:space:]]*root[[:space:]]+/home/$SITE_USER/htdocs/$DOMAIN/?;" "$VHOST"; then
  die "the nginx site $DOMAIN does not serve /home/$SITE_USER/htdocs/$DOMAIN. It may belong to another site."
fi
if [[ -d /var/lib/mysql/$DB_NAME && -f $ROOT_DIR/wp-config.php ]]; then
  wpc db query "SELECT 1" --skip-column-names >/dev/null 2>&1 || die "the site's database cannot be read, so it is not known whether people use it."
  if wpc core is-installed >/dev/null 2>&1; then
    USERS=$(wpc user list --format=count 2>/dev/null) || die "the site's users could not be counted."
    [[ $USERS =~ ^[0-9]+$ ]] || die "the site's users could not be counted."
    (( USERS <= 2 )) || die "the site has $USERS users (new_company.sh makes 2): people are using it."
    # Not "db prefix": WP-CLI prints it as a log line, which --quiet hides.
    PREFIX=$(wpc config get table_prefix 2>/dev/null) || die "the site's table prefix could not be read."
    [[ $PREFIX =~ ^[A-Za-z0-9_]+$ ]] || die "the site's table prefix could not be read."
    TABLES=$(wpc db query "SHOW TABLES LIKE '${PREFIX}ews%'" --skip-column-names 2>/dev/null) || die "the site's tables could not be listed."
    for t in $TABLES; do
      case "${t#"$PREFIX"}" in
        ews_employees|ews_leave_requests|ews_vacation_requests|ews_early_leave_requests|ews_overtime_requests|ews_tasks|ews_teams|ews_payroll_runs|ews_salary_advances|ews_schedule_swaps|ews_face_profiles|ews_dw_*) ;;
        *) continue;;
      esac
      [[ $t =~ ^[A-Za-z0-9_]+$ ]] || continue
      ROWS=$(wpc db query "SELECT COUNT(*) FROM \`$t\`" --skip-column-names 2>/dev/null) || die "$t could not be counted."
      [[ $ROWS =~ ^[0-9]+$ ]] || die "$t could not be counted."
      (( ROWS == 0 )) || die "$t has $ROWS rows: people are using this site."
    done
  fi
fi
if [[ -f $CREDS && $OLDER_OK -eq 0 ]] && [[ -n $(find "$CREDS" -mmin +4320 -print) ]]; then
  die "the logins file is older than 3 days: this looks like an old site, not today's failure. Add --older-ok if you are sure."
fi

if [[ $YES -eq 0 ]]; then
  echo
  echo "Nothing was changed. To remove all of the above, run again with --yes."
  exit 0
fi

# --- remove --------------------------------------------------------------------------------------------------
[[ -r /dev/tty ]] || die "--yes needs a terminal to confirm."
read -r -p "Type the slug ($SLUG) to remove $DOMAIN for good: " TYPED < /dev/tty
[[ $TYPED == "$SLUG" ]] || die "that is not the slug."

STAMP=$(date +%Y%m%d-%H%M%S)
REMOVED=/root/wfo-backups/removed
install -d -m 700 /root/wfo-backups "$REMOVED"
# A copy counts only if it is whole: valid gzip and mysqldump's own last line.
whole() { gzip -t "$1" 2>/dev/null && [[ $(zcat "$1" | tail -n 1) == *'Dump completed'* ]]; }
if [[ -d /var/lib/mysql/$DB_NAME ]]; then
  DUMP="$REMOVED/$SLUG-$STAMP.sql.gz"
  # --no-tablespaces for MySQL; MariaDB's dump does not know it, so the second try goes without it.
  wpdump() { ( set -o pipefail; umask 077; wpc db export - --single-transaction --quick "$@" | gzip > "$DUMP" ) && whole "$DUMP"; }
  if [[ -f $ROOT_DIR/wp-config.php ]] && { wpdump --no-tablespaces 2>/dev/null || wpdump; }; then
    :
  else
    rm -f "$DUMP"
    ( umask 077; clpctl db:export --databaseName="$DB_NAME" --file="$DUMP" ) >/dev/null 2>&1 || true
    whole "$DUMP" || { rm -f "$DUMP"; die "the database could not be saved whole, so nothing was removed. Check the database, then run again."; }
  fi
  echo "Database saved: $DUMP ($(du -h "$DUMP" | cut -f1))"
fi

crontab -u "$SITE_USER" -r 2>/dev/null || true
rm -f "/var/spool/cron/crontabs/$SITE_USER"
if id "$SITE_USER" >/dev/null 2>&1 || [[ -f $VHOST || -d /home/$SITE_USER ]]; then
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

# --- check: the same things the agent checks before it makes a site --------------------------------------------
LEFT=()
id "$SITE_USER" >/dev/null 2>&1 && LEFT+=("Linux user $SITE_USER")
[[ -e /home/$SITE_USER ]] && LEFT+=("home folder")
[[ -e $CREDS ]] && LEFT+=("logins file")
[[ -e /var/lib/mysql/$DB_NAME ]] && LEFT+=("database $DB_NAME")
[[ -e $VHOST ]] && LEFT+=("nginx site")
[[ -e /var/spool/cron/crontabs/$SITE_USER ]] && LEFT+=("crontab")
if [[ ${#LEFT[@]} -gt 0 ]]; then
  echo "Still there: ${LEFT[*]}. Remove it in CloudPanel, then run this again. Do NOT press \"Cleaned up — retry\" yet."
  exit 1
fi
echo "Cleaned"
