#!/usr/bin/env bash
# Writes one backup bundle: the database, all photos (plain files since M14) and the settings file (.env, with the APP_KEY
# that keeps the login sessions valid and the database password). Weekly by the systemd timer, before every update, or by hand.
#
#   ./backup.sh                       -> BACKUP_DIR/imagemanager-<date>.tar  (default BACKUP_DIR: ~/imagemanager-backups)
#   BACKUP_KEEP=4 ./backup.sh         -> how many bundles to keep (older ones are removed after a successful new one)
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

BACKUP_DIR="${BACKUP_DIR:-$HOME/imagemanager-backups}"
BACKUP_KEEP="${BACKUP_KEEP:-4}"          # bundles kept; each is about the size of the photo library
STAMP="$(date '+%Y-%m-%d_%H%M%S')"
BUNDLE="$BACKUP_DIR/imagemanager-$STAMP.tar"
WORK="$(mktemp -d "$BACKUP_DIR.work.XXXXXX" 2>/dev/null || mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
require_running

# The database first, the photos second: an upload writes its files before its database rows, so a photo that is in
# the dump is always in the files; the other way round would leave rows without files.
log "dumping the database"
dc exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner' | gzip > "$WORK/database.sql.gz"
gzip -t "$WORK/database.sql.gz"

log "copying the photos"
dc exec -T app tar -C /var/www/html/storage -cf - app > "$WORK/photos.tar"
tar -tf "$WORK/photos.tar" > /dev/null

cp "$ENV_FILE" "$WORK/env"
{
    echo "created=$(date -Is)"
    echo "git_commit=$(git -C "$DEPLOY_DIR" rev-parse HEAD 2>/dev/null || echo unknown)"
    echo "photo_files=$(tar -tf "$WORK/photos.tar" | grep -vc '/$' || true)"
    (cd "$WORK" && sha256sum database.sql.gz photos.tar env)
} > "$WORK/MANIFEST"

# Written under a temporary name and renamed at the end, so a half-written bundle is never mistaken for a good one.
tar -C "$WORK" -cf "$BUNDLE.partial" MANIFEST database.sql.gz photos.tar env
tar -tf "$BUNDLE.partial" > /dev/null
chmod 600 "$BUNDLE.partial"
mv "$BUNDLE.partial" "$BUNDLE"
log "bundle written: $BUNDLE ($(du -h "$BUNDLE" | cut -f1))"

# Keep the newest BACKUP_KEEP bundles.
ls -1t "$BACKUP_DIR"/imagemanager-*.tar 2>/dev/null | tail -n +"$((BACKUP_KEEP + 1))" | while read -r old; do
    log "removing old bundle: $old"
    rm -f -- "$old"
done
log "done"
