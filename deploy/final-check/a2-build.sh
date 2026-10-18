#!/usr/bin/env bash
# The five production images from this checkout's Dockerfiles, for a machine whose outbound
# HTTPS goes through a TLS-intercepting proxy (a sandbox): package downloads inside a build
# fail there unless the proxy's CA is trusted (PHASE_15_QA_FINAL.md §7). Anywhere else — CI, a
# server, a workstation — this script is not needed: `a2-run.sh up` lets the smoke test build
# the images itself.
#
# Each Dockerfile is copied with one CA step after every FROM of a public base image that runs
# a download; nothing else differs, and the diff of every copy is saved next to it. The CA is
# then trusted inside those images: they are for this machine's check only, never pushed. The
# repository is not changed.
#
#   EXTRA_CA_FILE=<the proxy's CA, PEM> a2-build.sh
#       builds $IMAGE_REGISTRY/<image>:$APP_VERSION (default local/carpet/…:smoke)
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
OUT="${FSC_OUT:-${TMPDIR:-/tmp}/carpet-final-check}/a2/build"
REG="${IMAGE_REGISTRY:-local/carpet}"
TAG="${APP_VERSION:-smoke}"
CA="${EXTRA_CA_FILE:?EXTRA_CA_FILE: the CA of the TLS proxy (PEM); without such a proxy, a2-run.sh up builds the images itself}"
[ -s "$CA" ] || { echo "no CA in $CA" >&2; exit 1; }
mkdir -p "$OUT"

# copy <name> <dockerfile> → $OUT/<name>.Dockerfile with the CA step after each public FROM
# (not after a FROM of an earlier stage, nor the composer stage, which only lends its binary).
copy() {
  local name="$1" src="$2" dst="$OUT/$1.Dockerfile"
  python3 -I - "$src" "$dst" "$(sha256sum "$CA" | cut -c1-16)" <<'PY'
import re, sys
src, dst, ca_sum = sys.argv[1], sys.argv[2], sys.argv[3]
step = ('RUN --mount=type=secret,id=extra_ca mkdir -p /usr/local/share/ca-certificates'
        ' && cat /run/secrets/extra_ca > /usr/local/share/ca-certificates/extra-ca.crt'
        ' && cat /run/secrets/extra_ca >> /etc/ssl/certs/ca-certificates.crt')
out = []
for line in open(src, encoding='utf-8'):
    out.append(line)
    m = re.match(r'FROM\s+(\S+)', line)
    if m and (':' in m.group(1)) and not m.group(1).startswith('composer:'):
        # The CA's hash is part of the instruction, so a changed CA is never taken from the build cache.
        out.append(step + f'  # local check only: the CA of the TLS proxy (sha256 {ca_sum}…)\n')
        if m.group(1).startswith('node:'):
            # (ENV takes no trailing comment.)
            out.append('# local check only: Node reads the extended bundle too\nENV NODE_EXTRA_CA_CERTS=/etc/ssl/certs/ca-certificates.crt\n')
open(dst, 'w', encoding='utf-8').write(''.join(out))
PY
  diff -u "$src" "$dst" > "$OUT/$name.diff" || true
  # A Dockerfile-specific ignore file follows the copy (same patterns, relative to the context).
  if [ -f "$src.dockerignore" ]; then cp "$src.dockerignore" "$dst.dockerignore"; fi
}

build() { # name dockerfile context
  copy "$1" "$2"
  echo "== $REG/$1:$TAG"
  docker build --secret "id=extra_ca,src=$CA" -f "$OUT/$1.Dockerfile" -t "$REG/$1:$TAG" "$3"
}

build ops       "$ROOT/docker/ops/Dockerfile"        "$ROOT/docker/ops"
build backend   "$ROOT/docker/php/Dockerfile.prod"   "$ROOT"
build nginx     "$ROOT/docker/nginx/Dockerfile.prod" "$ROOT"
build caddy     "$ROOT/docker/caddy/Dockerfile"      "$ROOT/docker/caddy"
build admin-web "$ROOT/frontend/Dockerfile"          "$ROOT/frontend"
echo "built: $(for i in ops backend nginx caddy admin-web; do docker image inspect "$REG/$i:$TAG" --format '{{.Id}}' | cut -c8-19; done | tr '\n' ' ')"
echo "diffs: $OUT/*.diff"
