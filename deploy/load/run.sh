#!/usr/bin/env bash
# Load-test baseline (Phase 16c, docs/operations/LOAD_TEST.md): runs
# deploy/load/api.js with k6 (Docker image) against the API through its TLS
# edge, and samples the containers' CPU and memory every 5 seconds.
#
#   deploy/load/run.sh <tokens.json> <out-dir>
#
# The tokens come from deploy/load/prepare.php (throwaway stacks only).
# Environment: API_HOST (default api.carpet.test), API_ADDRESS (where that
# host is reached, default 127.0.0.1), CA_FILE (a CA to trust, e.g. Caddy's
# local CA of the smoke stack), STEPS / STEP_SECONDS / DIRECTORY_RATE (see api.js),
# STATS_FILTER (the containers to sample, default carpet-smoke).
set -euo pipefail
cd "$(dirname "$0")/../.."

tokens="$(realpath "${1:?tokens.json}")"
out="$(realpath -m "${2:?output directory}")"
host="${API_HOST:-api.carpet.test}"
mkdir -p "$out"
chmod 0777 "$out" # the k6 image runs as an unprivileged user

ca_args=()
if [ -n "${CA_FILE:-}" ]; then
    ca_args=(-v "$(realpath "$CA_FILE"):/load/ca.crt:ro" -e SSL_CERT_FILE=/load/ca.crt)
fi

docker stats --no-stream >/dev/null # fail early without Docker
(
    while true; do
        docker stats --no-stream --format '{{.Name}}\t{{.CPUPerc}}\t{{.MemUsage}}' |
            grep "${STATS_FILTER:-carpet-smoke}" | sed "s/^/$(date -u +%H:%M:%S)\t/" >> "$out/stats.tsv"
        sleep 5
    done
) &
sampler=$!
trap 'kill "$sampler" 2>/dev/null || true' EXIT

docker run --rm --network host --add-host "$host:${API_ADDRESS:-127.0.0.1}" \
    -v "$tokens:/load/tokens.json:ro" -v "$PWD/deploy/load/api.js:/load/api.js:ro" -v "$out:/out" \
    "${ca_args[@]}" \
    -e TOKENS=/load/tokens.json -e API="https://$host/api/v1" \
    -e STEPS="${STEPS:-25,50,100,200,300}" -e STEP_SECONDS="${STEP_SECONDS:-60}" -e DIRECTORY_RATE="${DIRECTORY_RATE:-9}" \
    grafana/k6:2.3.0 run --summary-export /out/summary.json /load/api.js | tee "$out/k6.txt"
