#!/usr/bin/env bash
# Workforce One: update the plugin (and the lockdown must-use plugin) on hosted company sites.
#
# Sites made by tools/new_company.sh cannot update plugins from wp-admin (DISALLOW_FILE_MODS) and
# their code is owned by root, so updates are done here, as root:
#
#   sudo bash tools/update_company.sh --plugin /root/workforce-one.zip --slug acme
#   sudo bash tools/update_company.sh --plugin /root/workforce-one.zip --all
#
# Before anything changes, the site's database is saved to
# /root/wfo-backups/<slug>/db/<slug>-<date>.sql.gz (root only; the last 10 are kept). If that copy
# fails or looks incomplete, the site is NOT updated and the script moves on to the next one.
# Then the new plugin folder is unpacked next to the old one and swapped in with a rename, and the
# site is loaded once so the plugin runs its database upgrade. The lockdown file is replaced just before. The old folder is kept in
# /root/wfo-backups/<slug>/workforce-one.previous until the next update, for a quick rollback.
# If the site fails after the swap, the old folder is put back and the command to restore the saved
# database is printed (it is not restored by itself, so nothing written meanwhile is lost silently).
set -euo pipefail

PLUGIN='' SLUGS=() ALL=0
while [[ $# -gt 0 ]]; do
  case "$1" in
    --plugin) PLUGIN=$2; shift 2;;
    --slug) SLUGS+=("$2"); shift 2;;
    --all) ALL=1; shift;;
    -h|--help) sed -n '2,/^set -e/{/^set -e/!p}' "$0"; exit 0;;
    *) echo "Unknown option: $1" >&2; exit 1;;
  esac
done

die() { echo "ERROR: $*" >&2; exit 1; }
[[ $EUID -eq 0 ]] || die "run as root (sudo)."
[[ -f $PLUGIN ]] || die "plugin zip not found: ${PLUGIN:-missing --plugin}"
LOCKDOWN="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/lockdown/wfo-lockdown.php"
[[ -f $LOCKDOWN ]] || die "lockdown plugin not found: $LOCKDOWN"
php -l "$LOCKDOWN" >/dev/null || die "the lockdown plugin has a syntax error: $LOCKDOWN"
for SLUG in "${SLUGS[@]}"; do
  # Only a safe folder name is checked here (new_company.sh holds the 2-28 rule for new sites), so a site
  # made before that rule can still be updated.
  [[ $SLUG =~ ^[a-z][a-z0-9-]{1,30}$ ]] || die "bad slug: $SLUG"
done
# One update at a time: two runs would share the same staging and backup folders.
exec 9>/run/wfo-update.lock
flock -n 9 || die "another update_company.sh is running."
if [[ $ALL -eq 1 ]]; then
  for f in /root/wfo-companies/*.txt; do [[ -e $f ]] && SLUGS+=("$(basename "$f" .txt)"); done
fi
[[ ${#SLUGS[@]} -gt 0 ]] || die "no company: use --slug <slug> (repeatable) or --all."

STAGE=$(mktemp -d)
trap 'rm -rf "$STAGE"' EXIT
unzip -q "$PLUGIN" -d "$STAGE"
[[ -f $STAGE/workforce-one/employee-schedule-manager.php ]] || die "the zip has no workforce-one/employee-schedule-manager.php"
NEW_VERSION=$(grep -m1 -oP '^\s*\*\s*Version:\s*\K\S+' "$STAGE/workforce-one/employee-schedule-manager.php" || echo '?')

FAILED=0
for SLUG in "${SLUGS[@]}"; do
  SITE_USER="wfo-$SLUG"
  ROOT_DIR=$(find "/home/$SITE_USER/htdocs" -mindepth 1 -maxdepth 1 -type d 2>/dev/null | head -1 || true)
  if [[ -z $ROOT_DIR || ! -f $ROOT_DIR/wp-config.php ]]; then
    echo "[$SLUG] skipped: no site found for $SITE_USER"; FAILED=1; continue
  fi
  PLUGINS="$ROOT_DIR/wp-content/plugins"
  # From "/": WP-CLI cannot start mysqldump or its other helpers from a folder the site user cannot enter (/root).
  wpc() { ( cd / && sudo -u "$SITE_USER" -H -- wp --path="$ROOT_DIR" --quiet "$@" ); }
  BEFORE=$(wpc option get ews_schema_version 2>/dev/null || echo '?')

  # 1) Save the database first. No copy, no update.
  BACKUP="/root/wfo-backups/$SLUG"; install -d -m 700 "$BACKUP" "$BACKUP/db"
  DUMP="$BACKUP/db/$SLUG-$(date +%Y%m%d-%H%M%S).sql.gz"
  [[ ! -e $DUMP ]] || DUMP="${DUMP%.sql.gz}-$$.sql.gz"   # never overwrite an earlier copy
  # wp-cli reads the database login from wp-config.php; the dump streams to root's folder, the
  # site user never writes there. --single-transaction: a consistent copy without locking the site.
  # No --no-tablespaces here: WP-CLI adds it itself when the dump program knows it, and passing it again made WP-CLI
  # also send "--tablespaces=''", which the dump refuses.
  dump_db() { ( set -o pipefail; umask 077; cd / && sudo -u "$SITE_USER" -H -- wp --path="$ROOT_DIR" --quiet db export - \
         --single-transaction --quick "$@" | gzip > "$DUMP" ) && gzip -t "$DUMP" 2>/dev/null \
       && [[ $(zcat "$DUMP" | tail -n 1) == *'Dump completed'* ]]; }
  if dump_db; then
    echo "[$SLUG] database saved: $DUMP ($(du -h "$DUMP" | cut -f1))"
  else
    rm -f "$DUMP"
    echo "[$SLUG] NOT updated: the database copy failed (disk full? database down?). Nothing was changed."
    FAILED=1; continue
  fi
  # Keep the 10 newest copies of this site.
  find "$BACKUP/db" -maxdepth 1 -name "$SLUG-*.sql.gz" -type f -printf '%T@ %p\n' | sort -rn | tail -n +11 | cut -d' ' -f2- | xargs -r rm -f --

  # 2) The lockdown first, so the new plugin's first request (it may be a visitor's) already runs under it. Renamed into
  # place: a request never loads half a file. The old one is kept beside the old plugin folder.
  MU="$ROOT_DIR/wp-content/mu-plugins"
  install -d -m 755 -o root -g root "$MU"
  rm -f "$BACKUP/wfo-lockdown.previous"
  if [[ -f $MU/wfo-lockdown.php ]]; then cp -a "$MU/wfo-lockdown.php" "$BACKUP/wfo-lockdown.previous"; fi
  install -m 644 -o root -g root "$LOCKDOWN" "$MU/wfo-lockdown.new"
  mv -f "$MU/wfo-lockdown.new" "$MU/wfo-lockdown.php"

  # 3) Swap the plugin folder.
  rm -rf "$PLUGINS/.workforce-one-new"
  cp -a "$STAGE/workforce-one" "$PLUGINS/.workforce-one-new"
  chown -R root:root "$PLUGINS/.workforce-one-new"
  find "$PLUGINS/.workforce-one-new" -type d -exec chmod 755 {} +
  find "$PLUGINS/.workforce-one-new" -type f -exec chmod 644 {} +
  rm -rf "$BACKUP/workforce-one.previous"
  if [[ -d $PLUGINS/workforce-one ]]; then mv "$PLUGINS/workforce-one" "$BACKUP/workforce-one.previous"; fi
  mv "$PLUGINS/.workforce-one-new" "$PLUGINS/workforce-one"

  if wpc eval 'wfo_lockdown_sync_role();' && AFTER=$(wpc option get ews_schema_version); then
    echo "[$SLUG] updated to $NEW_VERSION (database $BEFORE -> $AFTER)"
    # The roles get what they should have, as the operator: a visitor's request may have run the upgrade, and only the
    # operator may add a role or change Administrator (3.32.2). Then the Company Admin role follows Administrator.
    wpc eval 'exit(apply_filters("ews_ensure_roles",[])===[]?0:1);' && wpc eval 'wfo_lockdown_sync_role();' \
      || echo "[$SLUG] warning: could not refresh the roles' permissions; run the update again"
    # Long-break alerts go to the company admin, never to the operator account (3.31.199; owner, Dec 23 2026). Locked by the lockdown.
    wpc option update ews_feature_break_escalation_company_admin 1 >/dev/null || echo "[$SLUG] warning: could not turn on break alerts for the company admin"
  else
    echo "[$SLUG] FAILED after the swap; rolling back"
    rm -rf "$PLUGINS/workforce-one"
    if [[ -f $BACKUP/wfo-lockdown.previous ]]; then
      cp -a "$BACKUP/wfo-lockdown.previous" "$MU/wfo-lockdown.new" && mv -f "$MU/wfo-lockdown.new" "$MU/wfo-lockdown.php"
    fi
    if [[ -d $BACKUP/workforce-one.previous ]]; then
      mv "$BACKUP/workforce-one.previous" "$PLUGINS/workforce-one"; echo "[$SLUG] the old plugin is back."
    else
      echo "[$SLUG] there was no earlier plugin folder: this site now has NO Workforce One plugin."
    fi
    echo "[$SLUG] If the site still fails, restore the database saved before the update (anything saved"
    echo "        since then, such as new sign-ins, is lost; tables added by the new version stay):"
    echo "        zcat $DUMP | sudo -u $SITE_USER -H -- wp --path=$ROOT_DIR db import -"
    FAILED=1
  fi
done
exit $FAILED
