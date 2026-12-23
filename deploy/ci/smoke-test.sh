#!/usr/bin/env bash
# Production stack smoke test (Phase 16): docker-compose.prod.yml as deployed,
# with Caddy's local CA and MinIO standing in for the S3 services
# (deploy/ci/docker-compose.ci.yml). Probes what production relies on: TLS
# and redirects, HSTS, the API header set, what is reachable from outside,
# forwarded-address trust, the cached configuration, maintenance mode across
# containers, infra:check, the heartbeat (and its failure with the queue
# worker stopped), a backup → restore round trip and a disaster restore of
# the live database, and that the Super Admin must set up two-factor
# authentication (Phase 16b). MinIO's health URL stands in for the external
# monitor.
#
#   deploy/ci/smoke-test.sh            build the images, test, tear down
#   NO_BUILD=1 IMAGE_REGISTRY=… APP_VERSION=… deploy/ci/smoke-test.sh
#   KEEP=1 …                           leave the stack running afterwards
#
# Needs: Docker with Compose v2, curl, openssl, jq; ports 80 and 443 free.
set -euo pipefail
cd "$(dirname "$0")/../.."

export APP_VERSION="${APP_VERSION:-smoke}"
export IMAGE_REGISTRY="${IMAGE_REGISTRY:-local/carpet}"
API=api.carpet.test
ADMIN=admin.carpet.test

work="$(mktemp -d)"
env_file="$work/env"
created_secrets=0
# The env file is the only source: Compose would let a same-named variable
# in the calling shell override it (e.g. an AWS_ACCESS_KEY_ID set for some
# other tool), so every key it defines is removed from the environment first.
dc() {
    env $(sed -n 's/^\([A-Za-z_][A-Za-z0-9_]*\)=.*/-u \1/p' "$env_file") \
        docker compose -f docker-compose.prod.yml -f deploy/ci/docker-compose.ci.yml --env-file "$env_file" "$@"
}

step() { printf '\n== %s\n' "$*"; }
fail() { printf 'FAIL: %s\n' "$*" >&2; exit 1; }

# Every socket of the host with local port 80 or 443, in any state (a
# listener, or a connection whose local port it is), with its process where
# that may be read; then every container and what it publishes.
edge_port_holders() {
    echo "--- sockets of the host with local port 80 or 443:"
    if command -v ss >/dev/null; then
        local ss_cmd=(ss) holders
        if [ "$(id -u)" != 0 ] && sudo -n true 2>/dev/null; then ss_cmd=(sudo -n ss); fi
        holders="$("${ss_cmd[@]}" -H -tuanp '( sport = :80 or sport = :443 )' 2>&1 || true)"
        printf '%s\n' "${holders:-(none)}"
    else
        echo "(ss is not installed)"
    fi
    echo "--- containers (docker $(docker version --format '{{.Server.Version}}' 2>/dev/null || echo '?')):"
    docker ps -a --format '{{.Names}}\t{{.Status}}\t{{.Ports}}' || true
}

# `up` for the whole stack. Caddy is the only service that publishes host
# ports. On the CI runners its start has failed with "failed to bind host
# port for 0.0.0.0:443 … address already in use" in about one run in ten
# (three by 2026-12-23), on the first start of a fresh machine, with nothing
# in this test that takes the port before; what held it is not known. So a
# refused bind prints what holds the ports and the start is tried again: an
# occurrence is then a warning with the evidence, not a failed run. Any other
# failure of `up` fails at once.
start_stack() {
    local attempt attempts=3
    for attempt in $(seq 1 "$attempts"); do
        if dc up -d --no-build --wait 2>&1 | tee "$work/up.log"; then return 0; fi
        grep -q 'address already in use' "$work/up.log" || return 1
        edge_port_holders
        [ "$attempt" -lt "$attempts" ] || break
        if [ "${GITHUB_ACTIONS:-}" = true ]; then
            echo "::warning title=Host port taken::Caddy could not bind a host port (attempt $attempt of $attempts); the job log lists what held it."
        fi
        echo "--- a host port of the edge was taken (attempt $attempt of $attempts); trying again in 10 s"
        sleep 10
        # A container whose start was refused a port starts without its
        # published ports the next time (Docker 29): a new one.
        dc rm -s -f caddy >/dev/null 2>&1 || true
    done
    echo "the edge's host ports stayed taken for $attempts attempts" >&2
    return 1
}

cleanup() {
    status=$?
    if [ "$status" -ne 0 ]; then
        echo "--- smoke test failed; service state and recent logs:" >&2
        dc ps -a >&2 || true
        dc logs --no-color --tail=80 >&2 || true
    fi
    if [ "${KEEP:-0}" != 1 ]; then
        dc down -v --remove-orphans >/dev/null 2>&1 || true
        if [ "$created_secrets" = 1 ]; then rm -rf secrets; fi
    else
        echo "KEEP=1: stack left running; env file: $env_file"
    fi
    [ "${KEEP:-0}" = 1 ] || rm -rf "$work"
    exit "$status"
}
trap cleanup EXIT

step "images"
if [ "${NO_BUILD:-0}" != 1 ]; then
    # The ops image first: it creates the backup key pair below.
    echo "COMPOSE_PROJECT_NAME=carpet-smoke" > "$env_file"
    docker build -t "$IMAGE_REGISTRY/ops:$APP_VERSION" docker/ops
fi
identity="$(docker run --rm --entrypoint age-keygen "$IMAGE_REGISTRY/ops:$APP_VERSION" 2>/dev/null)"
recipient="$(printf '%s\n' "$identity" | sed -n 's/^# public key: //p')"
[ -n "$recipient" ] || fail "could not create an age key pair"

minio_secret="$(openssl rand -hex 16)"
cat > "$env_file" <<EOF
COMPOSE_PROJECT_NAME=carpet-smoke
APP_VERSION=$APP_VERSION
IMAGE_REGISTRY=$IMAGE_REGISTRY
APP_ENV=production
API_DOMAIN=$API
ADMIN_DOMAIN=$ADMIN
ACME_EMAIL=smoke@example.com
CADDY_GLOBAL_OPTIONS=local_certs
APP_KEY=base64:$(openssl rand -base64 32)
LOG_LEVEL=info
POSTGRES_ADMIN_PASSWORD=$(openssl rand -hex 16)
APP_DB_PASSWORD=$(openssl rand -hex 16)
REDIS_PASSWORD=$(openssl rand -hex 16)
AWS_ENDPOINT=http://minio:9000
AWS_PUBLIC_ENDPOINT=http://minio:9000
AWS_ACCESS_KEY_ID=smokeminio
AWS_SECRET_ACCESS_KEY=$minio_secret
AWS_BUCKET=carpet-media
PUSH_DRIVER=log
SUPER_ADMIN_EMAIL=admin@carpet.test
SUPER_ADMIN_PASSWORD=Sm0ke-$(openssl rand -hex 8)-Pw!
ADMIN_WEB_SESSION_SECRET=$(openssl rand -base64 48 | tr -d '\n')
BACKUP_AGE_RECIPIENT=$recipient
BACKUP_DATABASES=carpet
BACKUP_REMOTE=offsite:carpet-backups
OFFSITE_S3_ENDPOINT=http://minio:9000
OFFSITE_S3_ACCESS_KEY_ID=smokeminio
OFFSITE_S3_SECRET_ACCESS_KEY=$minio_secret
MEDIA_BACKUP_SOURCE=media:carpet-media
MEDIA_BACKUP_DESTINATION=offsite:carpet-media-copy
MEDIA_BACKUP_ACCESS_KEY_ID=smokeminio
MEDIA_BACKUP_SECRET_ACCESS_KEY=$minio_secret
OPS_HEARTBEAT_ENABLED=true
OPS_HEARTBEAT_URL=http://minio:9000/minio/health/live
OPS_BACKUP_HEARTBEAT_URL=http://minio:9000/minio/health/live
OPS_MEDIA_BACKUP_HEARTBEAT_URL=http://minio:9000/minio/health/live
EOF
admin_password="$(sed -n 's/^SUPER_ADMIN_PASSWORD=//p' "$env_file")"

# The decryption key, as the owner would place it for restore drills.
if [ ! -d secrets ]; then mkdir secrets; created_secrets=1; fi
printf '%s\n' "$identity" > secrets/backup-age-identity.txt
chmod 0644 secrets/backup-age-identity.txt

if [ "${NO_BUILD:-0}" != 1 ]; then
    dc build
fi

step "start: databases, provisioning, migrations, seed, everything"
dc up -d --no-build --wait postgres redis minio
dc run --rm --no-deps ops ops-provision-db
dc run --rm --no-deps app php artisan migrate --force --no-interaction
dc run --rm --no-deps app php artisan db:seed --force --no-interaction
start_stack || fail "the stack did not start"

curl_tls() { curl -sS --noproxy '*' --max-time 20 --resolve "$API:443:127.0.0.1" --resolve "$ADMIN:443:127.0.0.1" --cacert "$work/caddy-root.crt" "$@"; }
for _ in $(seq 1 30); do
    dc exec -T caddy cat /data/caddy/pki/authorities/local/root.crt > "$work/caddy-root.crt" 2>/dev/null && break
    sleep 1
done
[ -s "$work/caddy-root.crt" ] || fail "Caddy's local CA certificate did not appear"

step "HTTP is redirected to HTTPS"
redirect="$(curl -sS --noproxy '*' -o /dev/null -w '%{http_code} %{redirect_url}' --resolve "$API:80:127.0.0.1" "http://$API/up")"
[[ "$redirect" =~ ^30[18]\ https://$API/up$ ]] || fail "expected a redirect to https, got: $redirect"
echo "$redirect"

step "API over TLS: health, HSTS, the API header set, no server banner"
curl_tls -D "$work/up.headers" -o /dev/null "https://$API/up"
tr -d '\r' < "$work/up.headers" > "$work/up.h"
head -n 1 "$work/up.h" | grep -q ' 200' || fail "/up did not answer 200"
grep -qi '^strict-transport-security: max-age=31536000$' "$work/up.h" || fail "HSTS header missing"
if grep -qi '^server:' "$work/up.h"; then fail "a Server header leaks: $(grep -i '^server:' "$work/up.h")"; fi
dc exec -T app php -r 'require "vendor/autoload.php"; echo json_encode(App\Http\Middleware\SecurityHeaders::HEADERS);' > "$work/expected.json"
check_headers() {  # $1 headers file
    jq -r 'to_entries[] | "\(.key)\t\(.value)"' "$work/expected.json" | while IFS=$'\t' read -r name value; do
        count="$(grep -ci "^$name:" "$1" || true)"
        [ "$count" = 1 ] || fail "$name appears $count times in $1"
        actual="$(grep -i "^$name:" "$1" | cut -d' ' -f2-)"
        [ "$actual" = "$value" ] || fail "$name is '$actual', expected '$value'"
    done
}
check_headers "$work/up.h"
curl_tls -D "$work/dot.headers" -o /dev/null "https://$API/.env"
tr -d '\r' < "$work/dot.headers" > "$work/dot.h"
head -n 1 "$work/dot.h" | grep -q ' 403' || fail "dotfiles are not refused"
check_headers "$work/dot.h"
echo "headers ok (Laravel response and nginx-only response)"

step "Super Admin web over TLS"
curl_tls -D "$work/admin.headers" -o /dev/null "https://$ADMIN/login"
tr -d '\r' < "$work/admin.headers" > "$work/admin.h"
head -n 1 "$work/admin.h" | grep -q ' 200' || fail "admin /login did not answer 200"
grep -qi '^strict-transport-security: max-age=31536000$' "$work/admin.h" || fail "HSTS missing on the admin host"
grep -qi "^content-security-policy: .*nonce-" "$work/admin.h" || fail "admin CSP nonce missing"
echo "admin ok"

step "only Caddy is reachable from outside"
for service in nginx app queue scheduler admin-web postgres redis ops minio; do
    published="$(dc ps --format '{{.Publishers}}' "$service" | tr -d '[]')"
    [[ -z "$published" || "$published" != *"0.0.0.0"* && "$published" != *"::"* ]] || fail "$service publishes ports: $published"
done
dc port caddy 443 >/dev/null || fail "caddy does not publish 443"
echo "exposure ok"

step "sign-in through the edge; a forged X-Forwarded-For is not believed"
code="$(curl_tls -o "$work/login.json" -w '%{http_code}' -H 'Content-Type: application/json' -H 'Accept: application/json' \
    -d "{\"login\":\"admin@carpet.test\",\"password\":\"$admin_password\",\"device_name\":\"smoke\"}" "https://$API/api/v1/auth/login")"
[ "$code" = 200 ] || fail "Super Admin sign-in answered $code: $(cat "$work/login.json")"
jq -e '.data.token.access_token | length > 20' "$work/login.json" >/dev/null || fail "no token in the sign-in response"
curl_tls -o /dev/null -H 'Content-Type: application/json' -H 'Accept: application/json' -H 'X-Forwarded-For: 203.0.113.77' \
    -d '{"login":"nobody@carpet.test","password":"wrong-password-1","device_name":"smoke"}' "https://$API/api/v1/auth/login" || true
sleep 1
ip="$(dc exec -T app sh -c 'cat storage/logs/security-*.log' | grep '"auth.login.failed"' | tail -n 1 | jq -r '.context.ip')"
[ -n "$ip" ] && [ "$ip" != null ] || fail "the failed sign-in was not in the security log"
[ "$ip" != 203.0.113.77 ] || fail "the forged X-Forwarded-For was believed"
case "$ip" in 172.30.0.2|172.30.0.3|172.30.0.4) fail "a proxy address ($ip) was taken as the client" ;; esac
echo "client recorded as $ip (forged value ignored)"

step "two-factor is required for the Super Admin (Phase 16b)"
token="$(jq -r '.data.token.access_token' "$work/login.json")"
code="$(curl_tls -o "$work/admin-api.json" -w '%{http_code}' -H "Authorization: Bearer $token" -H 'Accept: application/json' "https://$API/api/v1/admin/permissions")"
if [ "$code" != 403 ] || ! jq -e '.code == "two_factor_setup_required"' "$work/admin-api.json" >/dev/null; then
    fail "/admin without two-factor answered $code: $(cat "$work/admin-api.json")"
fi
code="$(curl_tls -o "$work/two-factor.json" -w '%{http_code}' -H "Authorization: Bearer $token" -H 'Accept: application/json' "https://$API/api/v1/auth/two-factor")"
if [ "$code" != 200 ] || ! jq -e '.data.two_factor == {"enabled": false, "confirmed_at": null, "recovery_codes_left": 0, "required": true}' "$work/two-factor.json" >/dev/null; then
    fail "the two-factor status answered $code: $(cat "$work/two-factor.json")"
fi
echo "two-factor required ok"

step "runtime: non-root, cached configuration, OPcache, Redis password, app role"
[ "$(dc exec -T app id -u | tr -d '\r')" = 10001 ] || fail "app does not run as uid 10001"
dc exec -T app test -f bootstrap/cache/config.php || fail "configuration is not cached"
[ "$(dc exec -T app php -r 'echo ini_get("opcache.validate_timestamps");' | tr -d '\r')" = 0 ] || fail "OPcache re-validates files"
dc exec -T redis redis-cli ping 2>&1 | grep -q NOAUTH || fail "Redis answers without a password"
[ "$(dc exec -T ops psql -d postgres -tAc "SELECT rolsuper FROM pg_roles WHERE rolname = 'carpet'" | tr -d '\r')" = f ] || fail "the application role is a superuser"
log_config="$(docker inspect -f '{{json .HostConfig.LogConfig.Config}}' "$(dc ps -q app)")"
[[ "$log_config" == *'"max-size":"20m"'* ]] || fail "container logs are not rotated: $log_config"
echo "runtime ok"

step "PHP-FPM keeps its database connections (DB_PERSISTENT, Phase 16c)"
sessions() { dc exec -T ops psql -d postgres -tAc "SELECT sessions FROM pg_stat_database WHERE datname = 'carpet'" | tr -d '\r'; }
before="$(sessions)"
for _ in $(seq 1 40); do
    code="$(curl_tls -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $token" -H 'Accept: application/json' "https://$API/api/v1/auth/me")"
    [ "$code" = 200 ] || fail "auth/me answered $code"
done
opened=$(( $(sessions) - before ))
# One per PHP-FPM worker that served a request (6 start), not one per request.
[ "$opened" -lt 15 ] || fail "40 requests opened $opened database sessions: connections are not kept"
echo "40 requests, $opened new database sessions"

step "maintenance mode applies to every container"
dc exec -T app php artisan down --retry=5 >/dev/null
[ "$(curl_tls -o /dev/null -w '%{http_code}' "https://$API/api/v1/factories")" = 503 ] || fail "maintenance mode not in effect"
[ "$(curl_tls -o /dev/null -w '%{http_code}' "https://$API/up")" = 200 ] || fail "/up is not 200 during maintenance"
dc exec -T scheduler php artisan up >/dev/null
[ "$(curl_tls -o /dev/null -w '%{http_code}' -H 'Accept: application/json' "https://$API/api/v1/factories")" = 200 ] || fail "maintenance mode not lifted from another container"
echo "maintenance ok"

step "infra:check (database, Redis, queue round trip, scheduler, storage)"
for attempt in $(seq 1 18); do
    if dc exec -T app php artisan infra:check > "$work/infra.txt" 2>&1; then break; fi
    [ "$attempt" = 18 ] && { cat "$work/infra.txt"; fail "infra:check failed"; }
    sleep 10   # the scheduler records its first heartbeat within a minute
done
cat "$work/infra.txt"

step "heartbeat: healthy → ping; queue worker stopped → failure, no ping; recovery"
dc exec -T scheduler php artisan ops:heartbeat | tee "$work/heartbeat.txt"
grep -q 'heartbeat sent' "$work/heartbeat.txt" || fail "the heartbeat URL was not requested"
dc stop queue
if dc exec -T scheduler php artisan ops:heartbeat > "$work/heartbeat-down.txt" 2>&1; then
    fail "the heartbeat passed with the queue worker stopped"
fi
cat "$work/heartbeat-down.txt"
grep -q -- '- queue: ' "$work/heartbeat-down.txt" || fail "the heartbeat did not report the queue"
if grep -q 'heartbeat sent' "$work/heartbeat-down.txt"; then fail "the heartbeat pinged while failing"; fi
dc start queue
dc exec -T scheduler php artisan ops:heartbeat > "$work/heartbeat-up.txt"
grep -q 'heartbeat sent' "$work/heartbeat-up.txt" || fail "the heartbeat did not recover"

step "backup → off-host → restore → identical row counts"
dc exec -T ops ops-backup | tee "$work/backup.txt"
if grep -q 'heartbeat ping failed' "$work/backup.txt"; then fail "the backup heartbeat was not delivered"; fi
dc exec -T ops sh -c 'head -c 21 "$(ls -1t /backups/carpet-*.dump.age | head -n 1)"' | grep -q '^age-encryption.org/v1' || fail "the dump is not age-encrypted"
tiers="$(dc exec -T ops rclone lsf -R offsite:carpet-backups | tr -d '\r')"
for tier in recent daily weekly monthly; do
    grep -q "^$tier/carpet-" <<< "$tiers" || fail "no $tier copy off-host"
done
dc exec -T ops ops-restore --database carpet --latest-remote --target carpet_restore_check \
    --replace --compare-with carpet --expect-exact --drop-after

step "monthly restore drill (the cron job's own script)"
dc exec -T ops ops-restore-drill

step "media copy"
dc exec -T ops sh -c 'echo smoke > /tmp/probe.txt && rclone copyto --s3-no-check-bucket /tmp/probe.txt media:carpet-media/smoke/probe.txt'
dc exec -T ops ops-media-backup | tee "$work/media.txt"
grep -q 'media backup complete' "$work/media.txt" || fail "the media backup did not complete"
if grep -q 'heartbeat ping failed' "$work/media.txt"; then fail "the media backup heartbeat was not delivered"; fi
dc exec -T ops rclone lsf offsite:carpet-media-copy/smoke | grep -q '^probe.txt$' || fail "media copy missing"

step "disk check through the cron wrapper (environment file, container log)"
dc exec -T ops ops-run ops-disk-check
sleep 1
dc logs --no-color ops | grep -q 'ops disk [0-9]*%\|ops alert .*disk [0-9]*% full' || fail "the cron wrapper did not log the disk check"

# The procedure of docs/operations/BACKUP_RESTORE.md §3.3.
step "disaster restore: the live database replaced from off-host, owned by the application role"
psql_carpet() { dc exec -T ops psql --no-psqlrc -d carpet -tAc "$1" | tr -d '\r'; }
counts="SELECT (SELECT count(*) FROM migrations) || ' migrations, ' || (SELECT count(*) FROM users) || ' users'"
before="$(psql_carpet "$counts")"
dc exec -T app php artisan down --retry=60 >/dev/null
dc stop queue scheduler
dc exec -T ops ops-restore --database carpet --latest-remote --target carpet --replace --owner carpet
after="$(psql_carpet "$counts")"
[ "$after" = "$before" ] || fail "after the restore: $after; before: $before"
foreign="$(psql_carpet "SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = 'public' AND pg_get_userbyid(c.relowner) <> 'carpet'")"
[ "$foreign" = 0 ] || fail "$foreign restored objects are not owned by the application role"
dc start queue scheduler
dc exec -T app php artisan up >/dev/null
code="$(curl_tls -o "$work/login2.json" -w '%{http_code}' -H 'Content-Type: application/json' -H 'Accept: application/json' \
    -d "{\"login\":\"admin@carpet.test\",\"password\":\"$admin_password\",\"device_name\":\"smoke\"}" "https://$API/api/v1/auth/login")"
[ "$code" = 200 ] || fail "sign-in after the restore answered $code"
for attempt in $(seq 1 18); do
    if dc exec -T app php artisan infra:check > "$work/infra2.txt" 2>&1; then break; fi
    [ "$attempt" = 18 ] && { cat "$work/infra2.txt"; fail "infra:check failed after the restore"; }
    sleep 10
done
echo "restored in place ($after); sign-in and infra:check ok"

printf '\nproduction smoke test passed\n'
