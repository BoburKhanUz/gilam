# Operations

How the Carpet Platform runs in production (Phase 16). Decisions:
[`PHASE_16_PRODUCTION_AUDIT.md`](../architecture/PHASE_16_PRODUCTION_AUDIT.md) §8.

| Document | For |
|---|---|
| [DEPLOYMENT.md](DEPLOYMENT.md) | preparing a server, the first deploy, routine deploys, rollback, sizing |
| [BACKUP_RESTORE.md](BACKUP_RESTORE.md) | what is backed up, keys, restore drills, disaster recovery |
| [MONITORING.md](MONITORING.md) | Telegram alerts, heartbeats, uptime checks, logs |
| [RUNBOOK.md](RUNBOOK.md) | what to do when something breaks |

## Shape of a production host

```
Internet ──► Caddy (80/443: TLS, HSTS, redirects)
               ├── api.<domain>    ──► nginx ──► app (PHP-FPM)
               ├── admin.<domain>  ──► admin-web (Super Admin BFF) ──► nginx
               └── errors.<domain> ──► GlitchTip (profile "errors")
             queue · scheduler (same image as app) · PostgreSQL · Redis
             ops (backups, restore drills, disk checks, Telegram alerts)
             media and off-host backups: S3-compatible storage outside the VM
```

- One `docker-compose.prod.yml` (repository root); every configuration file
  is baked into an image, so the server holds only
  `/srv/carpet/{docker-compose.prod.yml, deploy.sh, dc.sh, .env.production, secrets/}`
  (`dc.sh`: `docker compose` for the deployed release).
- Images: `ghcr.io/boburkhanuz/gilam/{backend,nginx,caddy,ops,admin-web}:<tag>`,
  built and verified by the "Release images" workflow for every `v*.*.*` tag.
- Only Caddy publishes ports. PostgreSQL, Redis, PHP-FPM, nginx and the
  Super Admin web are reachable only on the internal networks.
- The development stack (`docker-compose.yml`) is unchanged and unrelated.

## Verified in CI

`deploy/ci/smoke-test.sh` (CI job "Production stack", and again before
every release push) starts this exact stack with Caddy's local CA and MinIO
for the S3 services, then checks: HTTP → HTTPS, HSTS, the API header set on
Laravel and nginx responses, admin CSP, that only Caddy is reachable, that
a forged `X-Forwarded-For` is ignored, non-root PHP, cached configuration,
OPcache, Redis password, a non-superuser database role, rotated container
logs, maintenance mode across containers (with `/up` still answering),
`infra:check`, the heartbeat (pinging when healthy, alerting and not
pinging with the queue worker stopped), a backup → off-host → restore with
identical row counts, the restore drill, the media copy, the disk check,
and a disaster restore of the live database followed by a sign-in.
`deploy/ci/scan-images.sh` then scans the images (Trivy).
