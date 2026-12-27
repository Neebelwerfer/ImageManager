#!/usr/bin/env bash
# Puts a backup bundle back: REPLACES the database and the photos of the stack that the settings file describes.
#
#   ./restore.sh /path/to/imagemanager-<date>.tar            (asks you to type RESTORE first)
#   ENV_FILE=/path/to/other.env ./restore.sh bundle.tar      (restore into another stack, e.g. a test copy)
#   ./restore.sh bundle.tar --yes                            (no question: for tests)
#
# On a brand-new machine: first put the bundle's own `env` file in place as deploy/.env (tar -xf bundle.tar env), start
# the stack (docker compose up -d), then run this. The APP_KEY must be the same as in the bundle, or everyone is
# logged out; the script refuses to go on if it is not. A bundle made before M14 has encrypted photos this version cannot show.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

BUNDLE="${1:-}"; ASSUME_YES="${2:-}"
[ -n "$BUNDLE" ] && [ -f "$BUNDLE" ] || die "usage: ./restore.sh /path/to/bundle.tar [--yes]"
require_running

WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
tar -C "$WORK" -xf "$BUNDLE"
for f in MANIFEST database.sql.gz photos.tar env; do [ -f "$WORK/$f" ] || die "the bundle is missing $f"; done
(cd "$WORK" && grep -E '^[0-9a-f]{64} [ *]' MANIFEST | sha256sum -c --quiet) || die "the bundle is damaged (checksum mismatch)"

BUNDLE_KEY="$(grep -E '^APP_KEY=' "$WORK/env" | tail -n 1 | cut -d= -f2-)"
[ "$BUNDLE_KEY" = "$(env_value APP_KEY)" ] || die "this stack's APP_KEY differs from the bundle's: sessions would not match. Use the bundle's env file as the settings file."

log "bundle from: $(grep '^created=' "$WORK/MANIFEST" | cut -d= -f2-), $(grep '^photo_files=' "$WORK/MANIFEST" | cut -d= -f2-) photo files"
if [ "$ASSUME_YES" != "--yes" ]; then
    printf 'This REPLACES the database and all photos of project "%s". Type RESTORE to go on: ' "$(env_value COMPOSE_PROJECT_NAME)"
    read -r answer; [ "$answer" = "RESTORE" ] || die "cancelled, nothing was changed"
fi

log "stopping the scheduler"
dc stop scheduler > /dev/null

log "restoring the database"
dc exec -T db sh -c 'psql -v ON_ERROR_STOP=1 -q -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "DROP SCHEMA public CASCADE; CREATE SCHEMA public;"' > /dev/null
gunzip -c "$WORK/database.sql.gz" | dc exec -T db sh -c 'psql -v ON_ERROR_STOP=1 -q -U "$POSTGRES_USER" -d "$POSTGRES_DB"' > /dev/null

log "restoring the photos"
dc exec -T app sh -c 'rm -rf /var/www/html/storage/app && mkdir -p /var/www/html/storage/app'
dc exec -T app tar -C /var/www/html/storage -xf - < "$WORK/photos.tar"

log "starting the scheduler and clearing the cache"
dc exec -T app php artisan cache:clear > /dev/null
dc start scheduler > /dev/null
log "restore finished"
