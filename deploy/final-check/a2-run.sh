#!/usr/bin/env bash
# Final System Check, environment A2 (docs/architecture/FINAL_SYSTEM_CHECK.md §4, §10): the
# production images built from this checkout, `KEEP=1 deploy/ci/smoke-test.sh`, then the A1
# chain as API calls through Caddy (a2.js), then the stack removed as the smoke test does
# without KEEP.
#
#   a2-run.sh up                 the smoke test with KEEP=1, which builds the images (with
#                                EXTRA_CA_FILE set: uses those of a2-build.sh); prints the work dir
#   a2-run.sh journey <work dir> a2.js on the stack the smoke test left
#   a2-run.sh down <work dir>    `docker compose … down -v`, secrets/ and the work dir removed
#
# Touches only the Compose project carpet-smoke; refuses to start if secrets/ exists, so that
# `down` removes only what the smoke test created. Needs what the smoke test needs (Docker with
# Compose v2, curl, openssl, jq; ports 80 and 443 free) and Node. Writes to $FSC_OUT (default
# ${TMPDIR:-/tmp}/carpet-final-check), outside the repository.
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
OUT="${FSC_OUT:-${TMPDIR:-/tmp}/carpet-final-check}"
mkdir -p "$OUT/a2"

dc() { # env file, compose arguments… (as the smoke test: the env file is the only source)
  local env_file="$1"; shift
  env $(sed -n 's/^\([A-Za-z_][A-Za-z0-9_]*\)=.*/-u \1/p' "$env_file") \
    docker compose -f "$ROOT/docker-compose.prod.yml" -f "$ROOT/deploy/ci/docker-compose.ci.yml" --env-file "$env_file" "$@"
}

case "${1:-}" in
  up)
    [ ! -e "$ROOT/secrets" ] || { echo "secrets/ exists: refusing (down would remove it)" >&2; exit 1; }
    log="$OUT/a2/smoke-$(date +%s).log"
    no_build=0
    if [ -n "${EXTRA_CA_FILE:-}" ]; then
      # Behind a TLS proxy the images come from a2-build.sh.
      for i in ops backend nginx caddy admin-web; do docker image inspect "local/carpet/$i:smoke" >/dev/null || { echo "image local/carpet/$i:smoke missing: run a2-build.sh" >&2; exit 1; }; done
      no_build=1
    fi
    (cd "$ROOT" && NO_BUILD="$no_build" IMAGE_REGISTRY=local/carpet APP_VERSION=smoke KEEP=1 deploy/ci/smoke-test.sh) > "$log" 2>&1 || { echo "smoke test failed: $log" >&2; tail -40 "$log" >&2; exit 1; }
    work="$(sed -n 's/^KEEP=1: stack left running; env file: \(.*\)\/env$/\1/p' "$log")"
    [ -f "$work/env" ] && [ -f "$work/caddy-root.crt" ] || { echo "no work dir in $log" >&2; exit 1; }
    grep -q '^production smoke test passed$' "$log" || { echo "no pass line in $log" >&2; exit 1; }
    cp "$log" "$work/fsc-smoke.log"
    echo "$work"
    ;;
  journey)
    work="${2:?work dir}"
    run="$OUT/runs/a2-$(date +%s)"
    mkdir -p "$run"
    [ ! -f "$work/fsc-smoke.log" ] || cp "$work/fsc-smoke.log" "$run/smoke.log"
    (cd "$ROOT" && node "$HERE/a2.js" "$run" "$work") 2>&1 | tee "$run/a2-output.txt"
    ;;
  down)
    work="${2:?work dir}"
    [ -f "$work/env" ] || { echo "no env file in $work" >&2; exit 1; }
    grep -q '^COMPOSE_PROJECT_NAME=carpet-smoke$' "$work/env" || { echo "not the smoke-test project" >&2; exit 1; }
    dc "$work/env" down -v --remove-orphans
    rm -rf "$ROOT/secrets" "$work"
    left="$(docker ps -a --filter label=com.docker.compose.project=carpet-smoke -q | wc -l) containers, $(docker volume ls --filter label=com.docker.compose.project=carpet-smoke -q | wc -l) volumes, $(docker network ls --filter label=com.docker.compose.project=carpet-smoke -q | wc -l) networks"
    echo "carpet-smoke left: $left"
    ;;
  *) echo "usage: $0 up | journey <work dir> | down <work dir>" >&2; exit 2 ;;
esac
