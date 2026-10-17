#!/usr/bin/env bash
# docker compose for this server's production stack (docs/operations): the
# release in DEPLOYED_VERSION, and .env.production as the only source of
# settings (a same-named variable in your shell is ignored, not used).
#
#   ./dc.sh ps
#   ./dc.sh logs -f --tail=100 app
#   ./dc.sh exec app php artisan infra:check
#   ./dc.sh run --rm ops ops-backup
set -euo pipefail
cd "$(dirname "$0")"

env_file=.env.production
version="$(cat DEPLOYED_VERSION 2>/dev/null || true)"
if [ -z "$version" ]; then
    echo "nothing deployed yet (no DEPLOYED_VERSION); run ./deploy.sh vX.Y.Z first" >&2
    exit 2
fi

exec env $(sed -n 's/^\([A-Za-z_][A-Za-z0-9_]*\)=.*/-u \1/p' "$env_file") APP_VERSION="$version" \
    docker compose -f docker-compose.prod.yml --env-file "$env_file" "$@"
