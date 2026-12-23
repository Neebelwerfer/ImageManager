# Shared helpers for the deploy scripts (sourced, not run). Everything goes through docker compose with ONE settings
# file, so the scripts work the same on the Pi and in a throwaway test copy:
#   ENV_FILE=/path/to/other.env ./backup.sh        (default: deploy/.env next to these scripts)

DEPLOY_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ENV_FILE="${ENV_FILE:-$DEPLOY_DIR/.env}"

log() { printf '%s  %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"; }
die() { log "ERROR: $*" >&2; exit 1; }

# Never fail silently: any command that fails unexpectedly says where.
set -o errtrace
trap 'log "ERROR: a command failed (line $LINENO of ${BASH_SOURCE[1]:-script}, exit code $?)" >&2' ERR

[ -f "$ENV_FILE" ] || die "settings file not found: $ENV_FILE (copy deploy/.env.example to deploy/.env and fill it in)"

dc() { docker compose --env-file "$ENV_FILE" -f "$DEPLOY_DIR/docker-compose.yml" "$@"; }

# Value of one setting from the settings file (no quotes handling needed: the file is simple KEY=value lines).
# A missing setting gives an empty value (not an error), so optional settings can be left out.
env_value() { grep -E "^$1=" "$ENV_FILE" | tail -n 1 | cut -d= -f2- || true; }

# Fail early and clearly if the stack is not running.
require_running() {
    dc exec -T db true 2>/dev/null || die "the database container is not running (start it with: docker compose --env-file $ENV_FILE -f $DEPLOY_DIR/docker-compose.yml up -d)"
    dc exec -T app true 2>/dev/null || die "the app container is not running"
}
