#!/usr/bin/env bash
# Deploys one release on this server (Phase 16; docs/operations/DEPLOYMENT.md).
#
#   ./deploy.sh v1.2.3      pull, back up, migrate, restart, verify
#
# Lives in /srv/carpet next to docker-compose.prod.yml, .env.production and
# secrets/. The GitHub Actions "Deploy" workflow copies this file and the
# compose file of the release here and runs it; it also works by hand.
#
# Rollback: ./deploy.sh "$(cat PREVIOUS_VERSION)". Migrations are written
# expand-then-contract, so the previous release still runs on the migrated
# schema; undoing a migration needs a restore (BACKUP_RESTORE.md).
set -euo pipefail
cd "$(dirname "$0")"

version="${1:-}"
if [[ ! "$version" =~ ^v[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    echo "usage: $0 vMAJOR.MINOR.PATCH" >&2
    exit 2
fi
env_file=.env.production
[ -r "$env_file" ] || { echo "$env_file is missing" >&2; exit 2; }

# The env file is the only source of settings (a same-named variable in this
# shell would otherwise win); APP_VERSION is the release being deployed.
dc() {
    env $(sed -n 's/^\([A-Za-z_][A-Za-z0-9_]*\)=.*/-u \1/p' "$env_file") APP_VERSION="$version" \
        docker compose -f docker-compose.prod.yml --env-file "$env_file" "$@"
}
setting() { sed -n "s/^$1=//p" "$env_file" | tail -n 1 | sed 's/^"\(.*\)"$/\1/'; }
log() { printf '%s deploy %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"; }
alert() {
    local token chat
    token="$(setting OPS_TELEGRAM_BOT_TOKEN)"
    chat="$(setting OPS_TELEGRAM_CHAT_ID)"
    [ -n "$token" ] && [ -n "$chat" ] || return 0
    curl -fsS --max-time 15 -o /dev/null --data-urlencode "chat_id=$chat" \
        --data-urlencode "text=[$(setting APP_ENV)] deploy: $*" \
        "https://api.telegram.org/bot$token/sendMessage" 2>/dev/null || true
}

current="$(cat DEPLOYED_VERSION 2>/dev/null || true)"
on_exit() {
    local status=$?
    if [ "$status" -ne 0 ]; then
        log "FAILED (exit $status)"
        alert "$version FAILED on $(hostname)${current:+ — previous release: $current (./deploy.sh $current)}"
    fi
}
trap on_exit EXIT

log "deploying $version (running: ${current:-nothing yet})"
# Only what is not here yet: every tag is pinned, and Docker Hub limits pulls.
dc pull --quiet --policy missing
# Compose only warns when an image it could build is missing; this server
# never builds, so a release without its images stops here.
for image in $(dc config --images); do
    docker image inspect "$image" >/dev/null 2>&1 || { log "image $image is not available"; exit 1; }
done

dc up -d --wait --no-build postgres redis
dc run --rm --no-deps ops ops-provision-db

if [ -n "$current" ]; then
    log "backup before migrating"
    dc run --rm --no-deps ops ops-backup
fi

log "migrations"
dc run --rm --no-deps app php artisan migrate --force --no-interaction

log "starting $version"
dc up -d --wait --no-build --remove-orphans

log "verifying"
api="$(setting API_DOMAIN)"
admin="$(setting ADMIN_DOMAIN)"
# Through Caddy on this host, with the real certificates (on a first deploy
# Caddy may still be obtaining them).
for url_host in "$api/up" "$admin/login"; do
    host="${url_host%%/*}"
    for attempt in $(seq 1 12); do
        if curl -fsS --max-time 15 -o /dev/null --resolve "$host:443:127.0.0.1" "https://$url_host"; then break; fi
        if [ "$attempt" = 12 ]; then log "https://$url_host is not answering"; exit 1; fi
        sleep 10
    done
done
# The scheduler records its first heartbeat within a minute of starting.
for attempt in $(seq 1 12); do
    if dc exec -T app php artisan infra:check >/dev/null 2>&1; then break; fi
    if [ "$attempt" = 12 ]; then dc exec -T app php artisan infra:check; exit 1; fi
    sleep 10
done

if [ -n "$current" ] && [ "$current" != "$version" ]; then
    echo "$current" > PREVIOUS_VERSION
fi
echo "$version" > DEPLOYED_VERSION
log "deployed $version"
alert "$version deployed on $(hostname)"
