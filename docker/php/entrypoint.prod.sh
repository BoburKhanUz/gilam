#!/bin/sh
# Production entrypoint (Phase 16) for app, queue and scheduler: cache the
# configuration, routes and events from this container's environment, then
# hand over to the image's own entrypoint. Fails fast on a bad configuration
# (e.g. APP_DEBUG=true with APP_ENV=production refuses to boot).
set -eu

php artisan optimize --no-ansi --quiet

exec docker-php-entrypoint "$@"
