#!/usr/bin/env bash
# Final System Check, environment A1 (docs/architecture/FINAL_SYSTEM_CHECK.md §1, §10).
#
#   a1.sh build         both Flutter web release builds (with source maps) and the admin
#                       web's production build; once per checkout
#   a1.sh up            create a run: throwaway database (production seed only), API and
#                       queue worker containers, own Redis prefix and MinIO bucket, the
#                       admin web and both Flutter web builds served locally; prints the run id
#   a1.sh check <run>   the scenarios S0–S9 and the ledgers (fsc.js) on that run
#   a1.sh down <run>    remove everything a run created (containers, database, Redis keys,
#                       bucket, servers); keeps the run's directory (evidence, logs)
#   a1.sh status <run>
#   a1.sh resume <run>  after a restart of the machine: the run's containers and servers again
#
# Needs the development stack running (`docker compose up -d`: postgres, redis, minio and the
# app image), Flutter, the admin web's dependencies (`npm ci` in frontend/) and a global
# Playwright, as the web e2e (PLAYWRIGHT_NODE_PATH, default `npm root --global`).
# A run writes only to $FSC_OUT (default ${TMPDIR:-/tmp}/carpet-final-check), outside the
# repository; its credentials only to $FSC_OUT/runs/<run>/env (mode 600), never printed.
# Never touches the development database: only databases named carpet_platform_fsc_<digits>.
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
OUT="${FSC_OUT:-${TMPDIR:-/tmp}/carpet-final-check}"
WEB_DIR="$OUT/web"
API_PORT=8391 WEB_PORT=3391 CUST_PORT=8392 ORG_PORT=8393
PG_USER="${POSTGRES_USER:-carpet_platform}"
compose() { docker compose -f "$ROOT/docker-compose.yml" "$@"; }
psql_admin() { compose exec -T postgres psql -U "$PG_USER" -d postgres -v ON_ERROR_STOP=1 -qAt -c "$1"; }
log() { printf '[a1 %s] %s\n' "$(date -u +%T)" "$*"; }
wait_for() { # url seconds
  for _ in $(seq 1 "$2"); do curl -fsS -o /dev/null "$1" 2>/dev/null && return 0; sleep 1; done
  echo "timed out waiting for $1" >&2; return 1
}
# A server in its own session (pid = process group), output to the run's logs, never to
# the caller's terminal: `down` kills the whole group.
start_bg() { # name dir command...
  local name="$1" dir="$2"; shift 2
  ( cd "$dir" && exec setsid "$@" ) > "$RUN_DIR/logs/$name.log" 2>&1 < /dev/null &
  echo $! > "$RUN_DIR/pids/$name"
}
# The port must answer with this run's server and the expected build (a stale server on the
# port would otherwise be used silently).
check_static() { # name port dir
  local pid; pid="$(cat "$RUN_DIR/pids/$1")"
  kill -0 "$pid" 2>/dev/null || { echo "$1 is not running (port $2 taken?)" >&2; return 1; }
  [ "$(curl -s "http://127.0.0.1:$2/main.dart.js" | md5sum | cut -c1-32)" = "$(md5sum < "$3/main.dart.js" | cut -c1-32)" ] \
    || { echo "port $2 does not serve $3" >&2; return 1; }
}
names() { # run id → the names a run uses
  RUN_ID="$1"
  [[ "$RUN_ID" =~ ^[0-9]+$ ]] || { echo "bad run id '$RUN_ID'" >&2; exit 1; }
  RUN_DIR="$OUT/runs/$RUN_ID"
  DB="carpet_platform_fsc_${RUN_ID}"
  API_C="carpet_fsc_api_${RUN_ID}"
  QUEUE_C="carpet_fsc_queue_${RUN_ID}"
  PREFIX="fsc${RUN_ID}-"
  BUCKET="fsc-${RUN_ID}"
  [[ "$DB" =~ ^carpet_platform_fsc_[0-9]+$ ]] || { echo "refusing database '$DB'" >&2; exit 1; }
}
servers() { # the admin web and both Flutter web builds, for this run
  start_bg admin-web "$ROOT/frontend" env ADMIN_API_BASE_URL="$FSC_API" ADMIN_WEB_SESSION_SECRET="$(openssl rand -base64 32)" \
    ADMIN_WEB_SECURE_COOKIES=false npx next start -p "$WEB_PORT" -H 127.0.0.1
  start_bg web-customer "$OUT" python3 -m http.server "$CUST_PORT" --bind 127.0.0.1 --directory "$WEB_DIR/customer"
  start_bg web-organization "$OUT" python3 -m http.server "$ORG_PORT" --bind 127.0.0.1 --directory "$WEB_DIR/organization"
  wait_for "http://127.0.0.1:${WEB_PORT}/login" 90
  wait_for "http://127.0.0.1:${CUST_PORT}/" 20
  wait_for "http://127.0.0.1:${ORG_PORT}/" 20
  check_static web-customer "$CUST_PORT" "$WEB_DIR/customer"
  check_static web-organization "$ORG_PORT" "$WEB_DIR/organization"
}

build() {
  mkdir -p "$WEB_DIR" "$OUT/logs"
  for app in customer organization; do
    log "Flutter web build: $app (API http://127.0.0.1:${API_PORT}/api/v1)"
    (cd "$ROOT/mobile-app-$app" && flutter build web --release --source-maps --no-web-resources-cdn \
        --dart-define=APP_ENV=development --dart-define=API_BASE_URL="http://127.0.0.1:${API_PORT}/api/v1" \
        -o "$WEB_DIR/$app") > "$OUT/logs/build-$app.log" 2>&1 \
      || { tail -20 "$OUT/logs/build-$app.log" >&2; exit 1; }
  done
  log "admin web: production build"
  (cd "$ROOT/frontend" && npm run build) > "$OUT/logs/build-admin-web.log" 2>&1 \
    || { tail -20 "$OUT/logs/build-admin-web.log" >&2; exit 1; }
  log "built: $WEB_DIR/customer, $WEB_DIR/organization, frontend/.next"
}

down() {
  names "$1"
  set +e
  log "removing run $RUN_ID"
  for f in "$RUN_DIR"/pids/*; do
    [ -f "$f" ] || continue
    pid="$(cat "$f")"; kill -TERM -- "-$pid" 2>/dev/null || kill "$pid" 2>/dev/null; rm -f "$f"
  done
  docker rm -f -v "$API_C" "$QUEUE_C" >/dev/null 2>&1
  psql_admin "DROP DATABASE IF EXISTS \"${DB}\" WITH (FORCE)" >/dev/null 2>&1
  for n in 0 1; do
    compose exec -T redis sh -c "redis-cli -n $n --scan --pattern '${PREFIX}*' | xargs -r redis-cli -n $n DEL" >/dev/null 2>&1
  done
  compose exec -T minio mc rb --force "local/${BUCKET}" >/dev/null 2>&1
  left=""
  psql_admin "SELECT 1 FROM pg_database WHERE datname = '${DB}'" | grep -q 1 && left="$left database"
  docker ps -a --format '{{.Names}}' | grep -qx "$API_C\|$QUEUE_C" && left="$left containers"
  compose exec -T minio mc ls "local/${BUCKET}" >/dev/null 2>&1 && left="$left bucket"
  keys=$(for n in 0 1; do compose exec -T redis redis-cli -n $n --scan --pattern "${PREFIX}*" 2>/dev/null; done | wc -l)
  [ "$keys" -gt 0 ] && left="$left redis($keys)"
  if [ -n "$left" ]; then log "WARNING: still present:$left"; return 1; fi
  log "run $RUN_ID removed (evidence kept in $RUN_DIR)"
}

up() {
  for app in customer organization; do
    [ -f "$WEB_DIR/$app/index.html" ] || { echo "missing Flutter web build $WEB_DIR/$app: run a1.sh build" >&2; exit 1; }
  done
  [ -f "$ROOT/frontend/.next/BUILD_ID" ] || { echo "missing the admin web's production build: run a1.sh build" >&2; exit 1; }
  names "$(date +%s)"
  mkdir -p "$RUN_DIR/logs" "$RUN_DIR/pids" "$RUN_DIR/shots"
  # The API container's user (uid 1000) writes its logs here.
  chown 1000:1000 "$RUN_DIR/logs" 2>/dev/null || chmod 777 "$RUN_DIR/logs"
  trap 'status=$?; if [ $status -ne 0 ]; then log "set-up failed"; down "$RUN_ID"; fi' EXIT
  # Credentials exist for this run only (the run's env file, mode 600); never printed.
  umask 077
  cat > "$RUN_DIR/env" <<EOF
FSC_RUN_ID=$RUN_ID
FSC_DB=$DB
FSC_API_CONTAINER=$API_C
FSC_QUEUE_CONTAINER=$QUEUE_C
FSC_BUCKET=$BUCKET
FSC_WEB_DIR=$WEB_DIR
FSC_API=http://127.0.0.1:${API_PORT}/api/v1
FSC_ADMIN_WEB=http://127.0.0.1:${WEB_PORT}
FSC_CUSTOMER_WEB=http://127.0.0.1:${CUST_PORT}
FSC_ORG_WEB=http://127.0.0.1:${ORG_PORT}
FSC_ADMIN_LOGIN=fsc-admin-${RUN_ID}@fsc.invalid
FSC_ADMIN_PASSWORD=Fsc!$(openssl rand -hex 10)Aa1
EOF
  umask 022
  # shellcheck disable=SC1091
  . "$RUN_DIR/env"
  log "database $DB"
  psql_admin "CREATE DATABASE \"${DB}\""
  compose exec -T minio mc mb "local/${BUCKET}" >/dev/null
  common=(-e DB_DATABASE="$DB" -e REDIS_PREFIX="$PREFIX" -e CACHE_PREFIX="$PREFIX" -e QUEUE_CONNECTION=redis
    -e AWS_BUCKET="$BUCKET" -e PUSH_DRIVER=log -e AUTH_SUPER_ADMIN_TWO_FACTOR=required
    -e CORS_ALLOWED_ORIGINS="http://127.0.0.1:${CUST_PORT},http://127.0.0.1:${ORG_PORT}"
    -v "$RUN_DIR/logs:/var/www/html/storage/logs")
  log "API on 127.0.0.1:${API_PORT}: migrate, production seed (roles, permissions, one Super Admin)"
  compose run -d --no-deps --name "$API_C" -p "127.0.0.1:${API_PORT}:8000" "${common[@]}" \
    -e PHP_CLI_SERVER_WORKERS=4 -e SUPER_ADMIN_EMAIL="$FSC_ADMIN_LOGIN" -e SUPER_ADMIN_PASSWORD="$FSC_ADMIN_PASSWORD" \
    app sh -c 'php artisan migrate --force && php artisan db:seed --force && exec php artisan serve --no-reload --host=0.0.0.0 --port=8000' >/dev/null
  wait_for "http://127.0.0.1:${API_PORT}/up" 180
  log "queue worker on the run's database and Redis prefix"
  compose run -d --no-deps --name "$QUEUE_C" "${common[@]}" app php artisan queue:work --tries=3 --sleep=1 >/dev/null
  log "admin web on 127.0.0.1:${WEB_PORT}, the apps on ${CUST_PORT} (customer) and ${ORG_PORT} (organization)"
  servers
  trap - EXIT
  log "run $RUN_ID is up: $RUN_DIR/env"
  echo "$RUN_ID"
}

check() { # run id, then fsc.js options (--only S0,S1 | --from S2)
  names "$1"; shift
  [ -f "$RUN_DIR/env" ] || { echo "no run $RUN_ID in $OUT/runs" >&2; exit 1; }
  NODE_PATH="${PLAYWRIGHT_NODE_PATH:-$(npm root --global)}" node "$HERE/fsc.js" "$RUN_DIR" "$@" 2>&1 | tee "$RUN_DIR/fsc-output.txt"
}

# After a restart of the machine: the run's containers are stopped and its servers gone; the database survives.
resume() {
  names "$1"
  # shellcheck disable=SC1091
  . "$RUN_DIR/env"
  docker start "$API_C" "$QUEUE_C" >/dev/null
  wait_for "http://127.0.0.1:${API_PORT}/up" 120
  for f in "$RUN_DIR"/pids/*; do
    [ -f "$f" ] || continue
    pid="$(cat "$f")"; kill -0 "$pid" 2>/dev/null && kill -TERM -- "-$pid" 2>/dev/null; rm -f "$f"
  done
  servers
  log "run $RUN_ID resumed"
}

case "${1:-}" in
  build) build ;;
  up) up ;;
  check) check "${2:?run id}" "${@:3}" ;;
  resume) resume "${2:?run id}" ;;
  down) down "${2:?run id}" ;;
  status) names "${2:?run id}"; docker ps --filter "name=fsc_.*_${RUN_ID}" --format '{{.Names}}\t{{.Status}}'; psql_admin "SELECT datname FROM pg_database WHERE datname = '${DB}'" ;;
  *) echo "usage: $0 build | up | check <run> [--only S0,S1 | --from S2] | down <run> | status <run> | resume <run>" >&2; exit 2 ;;
esac
