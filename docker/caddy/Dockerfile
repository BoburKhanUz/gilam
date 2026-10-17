# Production TLS edge (Phase 16, Q5). The Caddyfile is baked in; certificates
# and ACME state live in the caddy_data volume (docker-compose.prod.yml).
FROM caddy:2.11.6-alpine

# OS packages patched at build time; base bumps come from Dependabot.
RUN apk upgrade --no-cache

COPY Caddyfile /etc/caddy/Caddyfile
