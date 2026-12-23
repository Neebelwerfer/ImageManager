#!/usr/bin/env bash
# Brings a new version from GitHub onto this machine, safely:
#   1. a backup bundle first      2. fetch + fast-forward the code      3. build the new image
#   4. migrate the database       5. restart the containers             6. wait until the app answers
# Any failed step stops the script. Before step 5 the running containers are never touched, so a failure up to
# there leaves the old version serving. If the new version does not come up healthy, the old image is put back.
#
#   ./update.sh                 follows the branch named by UPDATE_BRANCH in the settings file (default: main)
#   ./update.sh --force         rebuild and restart even if there is nothing new
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

REPO_DIR="$(cd "$DEPLOY_DIR/.." && pwd)"
# Order: shell variable, then the UPDATE_BRANCH line in the settings file, then main.
UPDATE_BRANCH="${UPDATE_BRANCH:-$(env_value UPDATE_BRANCH)}"; UPDATE_BRANCH="${UPDATE_BRANCH:-main}"
HEALTH_WAIT_SECONDS="${HEALTH_WAIT_SECONDS:-120}"
IMAGE_NAME="imagemanager"
IMAGE_TAG="$(env_value IMAGE_TAG)"; IMAGE_TAG="${IMAGE_TAG:-local}"
FORCE="${1:-}"

require_running
BEFORE="$(git -C "$REPO_DIR" rev-parse HEAD)"

log "step 1/6: backup"
"$DEPLOY_DIR/backup.sh"

log "step 2/6: fetching $UPDATE_BRANCH"
git -C "$REPO_DIR" fetch origin "$UPDATE_BRANCH"
git -C "$REPO_DIR" merge --ff-only "origin/$UPDATE_BRANCH" || die "the local code cannot be fast-forwarded (local changes or a different history). Nothing was changed."
AFTER="$(git -C "$REPO_DIR" rev-parse HEAD)"
if [ "$BEFORE" = "$AFTER" ] && [ "$FORCE" != "--force" ]; then
    log "already up to date ($AFTER). Use --force to rebuild anyway."
    exit 0
fi
log "updating $BEFORE -> $AFTER"

log "step 3/6: building the new image (this takes a few minutes on a Pi)"
docker tag "$IMAGE_NAME:$IMAGE_TAG" "$IMAGE_NAME:previous" 2>/dev/null || log "no previous image to keep (first build?)"
dc build app

log "step 4/6: migrating the database"
if ! dc run --rm --no-deps app php artisan migrate --force; then
    git -C "$REPO_DIR" reset --keep "$BEFORE" > /dev/null 2>&1 || true
    docker tag "$IMAGE_NAME:previous" "$IMAGE_NAME:$IMAGE_TAG" 2>/dev/null || true
    die "the migration FAILED. The running containers were not touched and still serve the old version. The code was put back to $BEFORE. If the database looks wrong, restore the bundle just written with ./restore.sh (newest file in the backup folder)."
fi

log "step 5/6: restarting with the new version"
dc up -d

log "step 6/6: waiting up to ${HEALTH_WAIT_SECONDS}s for the app to answer"
waited=0
until dc exec -T app curl -fsS http://127.0.0.1:8080/up > /dev/null 2>&1; do
    waited=$((waited + 5)); sleep 5
    if [ "$waited" -ge "$HEALTH_WAIT_SECONDS" ]; then
        log "the new version did not come up: putting the old image back"
        docker tag "$IMAGE_NAME:previous" "$IMAGE_NAME:$IMAGE_TAG"
        dc up -d
        die "update rolled back to the previous image. The database already has the new migrations; if the old version misbehaves, restore the bundle with ./restore.sh. Look at: docker compose logs app"
    fi
done
log "update finished: now at $AFTER"
