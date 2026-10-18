#!/usr/bin/env bash
# Phase 15 (QF3): Playwright never writes to the development database.
#
#   npm run e2e [-- playwright args]
#
# Creates a throwaway database (carpet_platform_e2e_<run>) on the running
# Docker PostgreSQL, migrates and seeds it with per-run credentials, serves
# the API on it (own container, own Redis prefix, synchronous queue) and the
# Super Admin web app against that API, runs Playwright, then removes the
# container, the web server, the database and the Redis keys — also when a
# test fails or the run is interrupted. Requires `docker compose up -d`
# (postgres, redis, minio) and a Playwright browser.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
FRONTEND="$ROOT/frontend"
RUN_ID="$(date +%s)${RANDOM}"
DB="carpet_platform_e2e_${RUN_ID}"
CONTAINER="carpet_e2e_api_${RUN_ID}"
PREFIX="e2e${RUN_ID}-"
API_PORT="${E2E_API_PORT:-8191}"
WEB_PORT="${E2E_WEB_PORT:-3191}"
PG_USER="${POSTGRES_USER:-carpet_platform}"
WEB_PID=""

compose() { docker compose -f "$ROOT/docker-compose.yml" "$@"; }
psql_admin() { compose exec -T postgres psql -U "$PG_USER" -d postgres -v ON_ERROR_STOP=1 -qAt -c "$1"; }
log() { printf '[e2e] %s\n' "$*"; }

# Only ever a database this script names; never the development one.
if [[ ! "$DB" =~ ^carpet_platform_e2e_[0-9]+$ ]]; then
  echo "refusing to use database '$DB'" >&2
  exit 1
fi

cleanup() {
  local status=$?
  set +e
  log "cleaning up run ${RUN_ID}"
  if [[ -n "$WEB_PID" ]]; then kill -TERM -- "-$WEB_PID" 2>/dev/null || kill "$WEB_PID" 2>/dev/null; fi
  docker rm -f "$CONTAINER" >/dev/null 2>&1
  psql_admin "DROP DATABASE IF EXISTS \"${DB}\" WITH (FORCE)" >/dev/null 2>&1
  for n in 0 1; do
    compose exec -T redis sh -c "redis-cli -n $n --scan --pattern '${PREFIX}*' | xargs -r redis-cli -n $n DEL" >/dev/null 2>&1
  done
  if psql_admin "SELECT 1 FROM pg_database WHERE datname = '${DB}'" | grep -q 1; then
    log "WARNING: database ${DB} is still present"
    status=1
  fi
  log "done (exit ${status})"
  exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT TERM

wait_for() { # url, seconds
  for _ in $(seq 1 "$2"); do
    curl -fsS -o /dev/null "$1" 2>/dev/null && return 0
    sleep 1
  done
  echo "timed out waiting for $1" >&2
  return 1
}

# Credentials exist for this run only.
ADMIN_LOGIN="e2e-admin-${RUN_ID}@e2e.invalid"
ADMIN_PASSWORD="E2e!$(openssl rand -hex 10)Aa1"
# A second Super Admin only for the session tests (revoked / expired / other tab).
ADMIN2_LOGIN="e2e-session-${RUN_ID}@e2e.invalid"
ADMIN2_PASSWORD="E2s!$(openssl rand -hex 10)Bb2"
# A third one only for the two-factor tests (Phase 16b): it turns two-factor on and off.
ADMIN3_LOGIN="e2e-two-factor-${RUN_ID}@e2e.invalid"
ADMIN3_PASSWORD="E2t!$(openssl rand -hex 10)Cc3"
DEMO_PASSWORD="E2eDemo$(openssl rand -hex 8)"

log "database ${DB}"
psql_admin "CREATE DATABASE \"${DB}\""

log "API on 127.0.0.1:${API_PORT} (migrate + seed)"
# The suite drives its first Super Admin faster than a person can: about 140
# API requests in its first minute, over the 120 a minute per user of
# production, so a fast run got 429 answers. This API allows 1000; every other
# limit stays as in production, and backend tests cover the 120.
compose run -d --no-deps --name "$CONTAINER" -p "127.0.0.1:${API_PORT}:8000" \
  -e DB_DATABASE="$DB" -e REDIS_PREFIX="$PREFIX" -e CACHE_PREFIX="$PREFIX" -e QUEUE_CONNECTION=sync \
  -e API_RATE_LIMIT_PER_USER=1000 \
  -e PHP_CLI_SERVER_WORKERS=4 -e SUPER_ADMIN_EMAIL="$ADMIN_LOGIN" -e SUPER_ADMIN_PASSWORD="$ADMIN_PASSWORD" \
  -e DEMO_USER_PASSWORD="$DEMO_PASSWORD" -e ADMIN2_LOGIN="$ADMIN2_LOGIN" -e ADMIN2_PASSWORD="$ADMIN2_PASSWORD" \
  -e ADMIN3_LOGIN="$ADMIN3_LOGIN" -e ADMIN3_PASSWORD="$ADMIN3_PASSWORD" \
  app sh -c 'php artisan migrate --force && php artisan db:seed --force && php artisan db:seed --class=DemoDataSeeder --force \
    && SUPER_ADMIN_EMAIL="$ADMIN2_LOGIN" SUPER_ADMIN_PASSWORD="$ADMIN2_PASSWORD" php artisan db:seed --class=SuperAdminSeeder --force \
    && SUPER_ADMIN_EMAIL="$ADMIN3_LOGIN" SUPER_ADMIN_PASSWORD="$ADMIN3_PASSWORD" php artisan db:seed --class=SuperAdminSeeder --force \
    && exec php artisan serve --no-reload --host=0.0.0.0 --port=8000' >/dev/null
wait_for "http://127.0.0.1:${API_PORT}/up" 180

cd "$FRONTEND"
if [[ "${E2E_SKIP_BUILD:-0}" != "1" ]]; then
  log "building the web app"
  npx next build >/dev/null
fi
log "web app on 127.0.0.1:${WEB_PORT}"
ADMIN_API_BASE_URL="http://127.0.0.1:${API_PORT}/api/v1" ADMIN_WEB_SESSION_SECRET="$(openssl rand -base64 32)" \
  ADMIN_WEB_SECURE_COOKIES=false setsid npx next start -p "$WEB_PORT" -H 127.0.0.1 >/dev/null 2>&1 &
WEB_PID=$!
wait_for "http://127.0.0.1:${WEB_PORT}/login" 60

log "playwright"
E2E_ISOLATED=1 E2E_BASE_URL="http://127.0.0.1:${WEB_PORT}" \
  E2E_ADMIN_LOGIN="$ADMIN_LOGIN" E2E_ADMIN_PASSWORD="$ADMIN_PASSWORD" \
  E2E_OWNER_LOGIN="owner@demo.local" E2E_OWNER_PASSWORD="$DEMO_PASSWORD" \
  E2E_ADMIN2_LOGIN="$ADMIN2_LOGIN" E2E_ADMIN2_PASSWORD="$ADMIN2_PASSWORD" \
  E2E_ADMIN3_LOGIN="$ADMIN3_LOGIN" E2E_ADMIN3_PASSWORD="$ADMIN3_PASSWORD" \
  E2E_DB="$DB" E2E_PG_USER="$PG_USER" E2E_COMPOSE_FILE="$ROOT/docker-compose.yml" E2E_API_CONTAINER="$CONTAINER" \
  npm run --silent e2e:playwright -- "$@"
