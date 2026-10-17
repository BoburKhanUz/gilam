#!/usr/bin/env bash
# Image scan (Phase 16, decision Q11) of everything docker-compose.prod.yml
# runs. The five images built here fail on a fixable CRITICAL vulnerability;
# fixable HIGH ones are listed. The pinned upstream images (PostgreSQL,
# Redis, GlitchTip) are listed only: their fixes arrive as new upstream tags,
# which Dependabot proposes (at the time of writing PostgreSQL's findings are
# all in gosu, the binary its entrypoint uses to drop privileges).
#
#   IMAGE_REGISTRY=… APP_VERSION=… deploy/ci/scan-images.sh
set -euo pipefail
cd "$(dirname "$0")/../.."

trivy_image=aquasec/trivy:0.75.0
registry="${IMAGE_REGISTRY:-local/carpet}"
tag="${APP_VERSION:-smoke}"
cache="${TRIVY_CACHE_DIR:-$HOME/.cache/trivy}"
mkdir -p "$cache"

trivy() {
    docker run --rm -v /var/run/docker.sock:/var/run/docker.sock -v "$cache:/root/.cache/trivy" \
        "$trivy_image" image --quiet --scanners vuln --ignore-unfixed "$@"
}

images=()
for name in backend nginx caddy ops admin-web; do
    images+=("$registry/$name:$tag")
done
while read -r image; do
    images+=("$image")
done < <(grep -oE '^\s*image: (postgres|redis|glitchtip/glitchtip):\S+' docker-compose.prod.yml | awk '{ print $2 }')

failed=0
for image in "${images[@]}"; do
    printf '\n== %s\n' "$image"
    trivy --severity HIGH,CRITICAL --format table "$image"
    case "$image" in "$registry"/*) ;; *) continue ;; esac
    if ! trivy --severity CRITICAL --exit-code 1 --format table "$image" >/dev/null; then
        echo "::error::$image has fixable CRITICAL vulnerabilities"
        failed=1
    fi
done
exit "$failed"
