# Phase 16 — Production Readiness Audit (read-only)

Status: **decisions taken (§8); implementation in progress (§10).** The
audit itself (§1–§7) changed no application code, configuration or
infrastructure; it is kept as written, with the outcome in §8 and §10.

Every statement was verified at `5cc024a` (the head of PR #1, since merged
into `main` as `6c8cb89` with an identical tree) by reading the
repository. The Docker daemon is not running in this session's
container, so **no live probe was made**; where a live figure is needed it
is quoted from Phase 15 ([`PHASE_15_QA_FINAL.md`](PHASE_15_QA_FINAL.md) §7,
[`PHASE_15_QA_AUDIT.md`](PHASE_15_QA_AUDIT.md) QF11). No secret value was
read into this document: the local `.env` files were inspected for key
names and for whether a key is set, never for values.

Scope ([`IMPLEMENTATION_PLAN.md`](../development/IMPLEMENTATION_PLAN.md)
Phase 16): production Docker / nginx / TLS configuration, backup strategy,
queue worker and scheduler in the production topology, logging and
monitoring, health checks, deployment documentation — plus the items
earlier phases explicitly deferred to Phase 16:

- production proxy addresses, TLS, HSTS
  ([`PHASE_14_SECURITY_FINAL.md`](PHASE_14_SECURITY_FINAL.md) §6, D5);
- "2FA for the Super Admin, secret rotation, dependency / container
  scanning, WAF — Phase 16 or later" (same section);
- PHP-FPM sizing, production backup automation, object-store backup
  (QF11).

Product gaps that are **not** readiness work (online payments, OTP, iOS,
the service catalogue screen) are listed in §7 as launch risks, because
they decide *when* a public launch makes sense.

## 1. Baseline

| Item | State at `5cc024a` |
|---|---|
| Phases | 0–15 complete ([`PROJECT_STATE.md`](../development/PROJECT_STATE.md)); customer-app redesign (phases 1–4 of that work) merged with PR #1 |
| CI | `.github/workflows/ci.yml`: backend (Pint, migrations + seeders, full suite, security / contract / idempotency tests in random order), web (ESLint, tsc, Vitest, build), Playwright e2e on a throwaway database, Flutter (core + both apps), Android (debug APKs; release build must refuse without signing), nightly security mutation check. Last run on `5cc024a`: all jobs green |
| Branches | `main` = `6c8cb89` (PR #1 merged); the repository's **default branch is still `claude/awesome-maxwell-eas2nn`** and `main` is unprotected; `claude/intelligent-darwin-c90ngu` = `e50d784` "Service catalogue backend" (1 commit on `e4afa8d`, backend + API docs, CI green, **no PR**, not merged) |
| Backend | Laravel 12, PHP 8.4, PostgreSQL 16, Redis 7, S3 driver; 136 API routes; 32 migrations (33 with the catalogue branch) |
| Clients | Super Admin web (Next.js 16, BFF); customer app `uz.carpetplatform.customer` 0.8.0+1; organization app `uz.carpetplatform.organization` 0.9.0+1; Android only (iOS "architecture-ready, not built") |

## 2. What already holds (production-relevant controls in place)

These were built in earlier phases and need configuration, not code:

| Control | Where |
|---|---|
| Production refuses to boot with `APP_DEBUG=true` | `app/Support/ProductionSafety.php`, called in `AppServiceProvider::boot` |
| Security headers on every API response (app **and** nginx copy); HSTS explicitly left to the TLS proxy | `app/Http/Middleware/SecurityHeaders.php`, `docker/nginx/conf.d/default.conf` |
| Forwarded addresses believed only from `TRUSTED_PROXIES` (IP / CIDR, wildcard rejected) | `app/Http/Middleware/TrustConfiguredProxies.php`, `config/platform.php` |
| CORS allow-list, empty by default, no credentials | `config/cors.php` |
| Stateless bearer-token API (`SESSION_DRIVER=array`); token TTL 30 days, Super Admin 8 h; expired tokens pruned daily | `config/platform.php`, `routes/console.php` |
| Rate limits (API, login per account + IP, uploads) | `AppServiceProvider::configureRateLimiting` |
| Private bucket, media only through 30-minute signed URLs against a configurable public endpoint (`AWS_PUBLIC_ENDPOINT`) | `app/Domain/Media/SingleFileCollection.php`, `config/filesystems.php` |
| `GET /up` fails when PostgreSQL or Redis is down; `php artisan infra:check` verifies DB, Redis, a real queue round trip, the scheduler heartbeat and that the bucket refuses anonymous reads | `app/Listeners/CheckCriticalDependencies.php`, `app/Console/Commands/InfrastructureCheck.php` |
| One JSON log object per line on stderr; request id on every API request | `config/logging.php` (`stderr_json`), `AssignRequestId` |
| Scheduler: heartbeat (1 min), token prune, subscription sync + reminders, idempotency prune, notification retention | `routes/console.php` |
| Queue on Redis with retries and a `failed_jobs` table | `config/queue.php`, `0001_01_01_000002_create_jobs_table.php` |
| App containers can be stateless: no `env()` outside `config/` (so `config:cache` is safe), no encrypted columns (`APP_KEY` is not a data key), CSV exports stream, files go to S3 | repository-wide search |
| Super Admin web: multi-stage standalone image, non-root, healthcheck, per-request CSP nonce, no `NEXT_PUBLIC_` variable, session cookie HttpOnly + SameSite=Strict + `Secure` by default in production | `frontend/Dockerfile`, `src/proxy.ts`, `src/lib/config.ts`, `src/lib/session.ts` |
| Mobile: staging / production builds refuse a missing or non-HTTPS `API_BASE_URL` and a missing `MAP_TILE_URL`; release builds HTTPS-only; release build refuses to run without release signing; Android backup off | `carpet_mobile_core/lib/config/app_config.dart`, `android/app/build.gradle.kts`, Phase 14 D10 |

## 3. Today's topology vs what production needs

| Component | Today (development, `docker-compose.yml`) | Production gap |
|---|---|---|
| Backend image | `php:8.4-fpm-alpine` + extensions + Composer; **no application code in the image** — `./backend` is bind-mounted into `app`, `queue`, `scheduler`; dependencies installed inside the running container, dev packages included | PF1 |
| PHP runtime | `docker/php/php.ini` "development-friendly … production values are tuned separately in Phase 16": `opcache.validate_timestamps=1`, uploads 20 MB; FPM stock pool (5 workers, QF11) | PF6 |
| nginx | port 80 only, `server_name _`, no TLS, no HSTS, no compression; published on all interfaces; serves `backend/public` from the bind mount | PF1, PF2 |
| Super Admin web | port 3000 published on all interfaces, plain HTTP (`ADMIN_WEB_SECURE_COOKIES=false` in compose) | PF2 |
| PostgreSQL | `postgres:16-alpine`, default settings, data in a Docker volume, published on 127.0.0.1; **no backup** | PF3, PF6 |
| Redis | AOF on, `noeviction`, **no `maxmemory`, no password** by default; cache, queue and locks share one instance | PF6 |
| Object storage | `bitnamilegacy/minio` — frozen since 2025-08, accepted for development only (`PROJECT_STATE.md` known issues); production provider not provisioned (D5 names Cloudflare R2) | PF4 |
| Queue worker | `queue:work --tries=3 --sleep=3`; no `--max-time` / `--max-jobs`; nothing restarts workers after a deploy | PF6, PF8 |
| Scheduler | `schedule:work`, one container | fine for one host; documented in PF6 |
| Health checks | app: TCP socket on 9000; nginx: `/up`; queue / scheduler: `pgrep`; `infra:check` manual | PF10 |
| Logs | JSON on stderr → Docker's default `json-file` driver **without rotation** (an unbounded disk is a real risk: the Phase 14 sandbox filled up, there from build caches) | PF7 |
| Secrets | one repo-root `.env`; no production template; Firebase service account path planned as a mounted secret | PF5 |
| Deploy | none (CI deliberately has no secrets and no deploy job) | PF8 |

## 4. Findings

Severity: **Blocker** — no production traffic before it is fixed;
**High** — before a public launch; **Medium** — before launch or in the
first weeks; **Low / Info**.

### PF1 — No production build of the backend (Blocker)

The backend image contains the PHP runtime only. Code and `vendor/` come
from the host through a bind mount, Composer runs inside the live
container and installs `require-dev` packages (Faker, PHPUnit, Pint, Sail,
Collision, opis/json-schema …). nginx reads `backend/public` from the same
mount. A production host would need a full git checkout plus Composer, and
every container would run whatever is on the host disk.

Needed: a multi-stage production image (`composer install --no-dev
--classmap-authoritative`, code baked in, fixed non-root uid, no Composer /
git in the runtime layer); an entrypoint that caches configuration, routes
and events at start (`php artisan optimize` — safe, no `env()` outside
`config/`); an nginx image or configuration that needs only
`public/index.php` (the API serves no static files besides `robots.txt`).
The development compose file stays as it is.

### PF2 — No TLS, HSTS or production edge (Blocker)

nginx listens on plain HTTP with a catch-all `server_name _`; the Super
Admin web is published directly on port 3000. HSTS is intentionally not
set by the application ("set at the TLS-terminating proxy (Phase 16)").
`TRUSTED_PROXIES` names the development BFF address only; behind a TLS
proxy the real client address (rate limits, security logs) depends on
naming that proxy exactly.

Needed: a TLS-terminating edge with automatic certificate renewal; HTTP →
HTTPS redirect; HSTS; explicit host names with a default server that
refuses unknown hosts; compression for JSON; only ports 80 / 443 (and SSH)
reachable from the internet; PostgreSQL, Redis and the admin BFF never
published; `TRUSTED_PROXIES` = the edge (and the BFF on its network);
`ADMIN_WEB_SECURE_COOKIES=true`, `ADMIN_WEB_TRUST_FORWARDED_FOR=true` behind
an edge that overwrites `X-Forwarded-For`. Choice of edge: **Q5**.

### PF3 — No backups, no restore procedure (Blocker)

PostgreSQL lives in a Docker volume on the same disk as everything else;
nothing dumps it, copies it off the host or proves a restore. Object
storage is not covered by any database dump (QF11). Losing the host or the
volume loses every order, payment and account.

Needed: scheduled, encrypted PostgreSQL dumps copied off the host
immediately; retention; a scripted restore into a scratch database with a
row-count check, run on a schedule (restore drill) and once in CI on the
throwaway stack; object-storage protection (provider versioning and / or a
copy to a second location); custody of the encryption key and of the
`.env` secrets outside the server. Redis needs no off-host backup: it holds
cache, queue and locks only (idempotency records are in PostgreSQL), so a
loss costs at most queued push notifications. Targets: **Q6**.

### PF4 — Production object storage not chosen; development MinIO is frozen (Blocker)

Development uses `bitnamilegacy/minio:2025.7.23-debian-12-r5`, the last
build of an image that is no longer published — unsuitable for production.
D5 ([`MASTER_ARCHITECTURE.md`](MASTER_ARCHITECTURE.md) §8) plans Cloudflare
R2; switching is configuration only (`AWS_*`, `AWS_PUBLIC_ENDPOINT`), and
`infra:check` already verifies write / read / delete and that anonymous
reads are refused. The stored files are customer avatars, factory logos and
expense receipts — personal data in part, which ties this choice to the
legal question in **Q1**. Provider: **Q3**.

### PF5 — Secrets and production configuration are undefined (High)

There is no production environment template. Every value a production
deployment needs is scattered across `.env.example`,
`backend/.env.example` (which defaults to `APP_DEBUG=true`,
`LOG_LEVEL=debug`) and `frontend/.env.example`. Open points:

- `APP_KEY`: generate once, identical in `app`, `queue`, `scheduler`, kept
  outside the server;
- database, Redis (no password by default), S3 and admin-web secrets with
  rotation steps;
- the Firebase service account as a read-only mounted file
  (`FIREBASE_CREDENTIALS_PATH`), never in an image;
- the Super Admin bootstrap (`SUPER_ADMIN_EMAIL` / `SUPER_ADMIN_PASSWORD`,
  then remove the password). Hygiene note: the **development** repo-root
  `.env` in this workspace still has `SUPER_ADMIN_PASSWORD` set, contrary
  to the "remove after seeding" rule in `.env.example`;
- explicit production values: `APP_ENV=production`, `APP_DEBUG=false`,
  `LOG_LEVEL` (`info` or `warning`), `CORS_ALLOWED_ORIGINS` empty,
  `PUSH_DRIVER=fcm`, `DEMO_USER_PASSWORD` empty, and **never** running
  `DemoDataSeeder` / `DemoOrderScenariosSeeder` (they are not called by
  `DatabaseSeeder`; the runbook must keep it that way).

### PF6 — Runtime tuning and process topology (High)

- **PHP-FPM:** stock pool, 5 workers. QF11 measured p95 0.5–1.0 s at 50
  simultaneous requests on it — queueing, not slow code. Size
  `pm.max_children` from the host's memory; `pm.max_requests` against
  leaks; FPM status for monitoring.
- **php.ini:** `opcache.validate_timestamps=0` (code is immutable in the
  image), realistic `memory_limit`, `upload_max_filesize` / `post_max_size`
  and nginx `client_max_body_size` down from 20 MB to the API's real
  maximum (5 MB receipts, 2 MB images) plus margin.
- **Queue worker:** `--max-time` / `--memory` so workers recycle;
  `php artisan queue:restart` on every deploy, or old code keeps running.
- **Maintenance mode:** `APP_MAINTENANCE_DRIVER=file` works in development
  only because all containers share the bind mount; with baked images
  `php artisan down` would affect one container. Use the `cache` driver
  (Redis).
- **Redis:** `maxmemory` with `noeviction` (correct for a queue, but then
  memory must be bounded and monitored) and a password.
- **PostgreSQL:** memory settings for the host, connection limit ≥ FPM
  workers + queue + scheduler, slow-query logging.
- **Scheduler:** exactly one instance. A second application host later
  would need `onOneServer()` on the scheduled tasks.

### PF7 — No monitoring, alerting or error tracking (High)

Nothing watches the system: no uptime check, no alert when the queue
worker or scheduler stops (the heartbeat exists but only `infra:check`,
run by hand, reads it), no alert on failed jobs, disk, memory or
certificate expiry. No error tracking anywhere — backend, Super Admin web
or mobile (the customer app's analytics sink is `NoopAnalytics` outside
development, the organization app has none; neither app reports crashes).
Logs are JSON on stderr but not rotated, retained or searchable.

Needed at minimum: external uptime checks (API `/up`, admin login page); a
dead-man's-switch heartbeat — a scheduled command that runs the
`infra:check` probes (DB, Redis, queue round trip, storage) plus a
failed-jobs check and pings an external URL only on success, so a dead
scheduler, worker or host raises an alert; Docker log rotation; host
alerts (disk ≥ 80 %, memory); certificate expiry. Error tracking and the
alert channel: **Q7**.

### PF8 — No deployment process (High)

No image registry, no versioning or release tags, no deploy procedure, no
migration step, no smoke test after a deploy, no rollback plan. The
repository's default branch is a working branch, and `main` has no
protection (owner settings).

Needed: images built and pushed to a registry for release tags; a deploy
procedure (pull images → `migrate --force` → restart → `queue:restart` →
smoke test → `infra:check`); rollback = redeploy the previous tag, which
requires backward-compatible ("expand, then contract") migrations; a
written release checklist. Automation level: **Q9**. Default branch →
`main` and branch protection: owner action (**Q14**).

### PF9 — No dependency or image scanning (Medium)

CI runs no `composer audit`, no `npm audit`, no container image scan and
there is no Dependabot / Renovate configuration (deferred in Phase 14 to
"Phase 16 or later"). Third-party actions are pinned by tag. Proposal:
**Q11**.

### PF10 — Shallow container health checks (Medium)

The `app` container is "healthy" when port 9000 accepts a TCP connection,
even if every request fails; queue and scheduler are "healthy" when a
process with the right name exists, even if it is stuck. Only nginx's
check (`/up`) reflects real readiness. Proposal: FPM `ping` through
`cgi-fcgi` (or `/up` through nginx) for `app`; the heartbeat of PF7 for
queue and scheduler.

### PF11 — Mobile store release not prepared (Medium)

The apps build, and release builds are guarded, but nothing produces a
signed store artifact: no Play Console account / app entries, no upload
key held by the owner, no `flutter build appbundle` in a release pipeline,
no version-code policy (both apps are at build 1), no store listing,
privacy-policy URL or Data safety answers (the apps handle names, phone
numbers, addresses with map coordinates and photos). The production
`--dart-define` values depend on the API domain (Q4) and the tile provider
(Q12). iOS is not built at all.

### PF12 — External services need production accounts (Medium)

- **Map tiles:** production builds refuse to start without `MAP_TILE_URL`
  ("the public OpenStreetMap server is for development only"). A tile
  provider (paid service or self-hosted tiles) must be chosen — **Q12**.
- **Push:** a Firebase project with the two Android apps, the service
  account on the server (`PUSH_DRIVER=fcm`), `google-services.json` at
  build time ([`PUSH_NOTIFICATIONS.md`](../mobile/PUSH_NOTIFICATIONS.md)).
- **Mail:** nothing sends e-mail today (`MAIL_MAILER=log`, no mailable in
  the code); no action until a feature needs it.

### PF13 — Generous request limits (Low)

20 MB bodies and 60 s timeouts (nginx and PHP) are far above what the API
accepts (largest file 5 MB). Tightening them reduces the cost of abusive
uploads; covered by PF6.

### PF14 — Capacity unknown (Info)

The only figures come from the development pool (QF11) and are not a
capacity claim. After PF6, a short load test against the production
configuration (on staging, or on the production host before launch) gives
a first baseline.

## 5. Legal precondition (for the owner)

Uzbekistan's Law "On Personal Data" (Article 27-1, in force since April
2021) requires personal data of citizens of Uzbekistan processed through
information technologies to be collected, systematised and stored in
databases on technical means **physically located in Uzbekistan** and
registered in the state register of personal-data databases. The platform
stores names, phone numbers, addresses with coordinates and photos. This
must be confirmed with a lawyer **before** hosting is chosen: it may rule
out a foreign VPS for the database, Cloudflare R2 (D5) for media, and
foreign SaaS for error tracking or logs that would receive personal data.
This audit is not legal advice; it records the dependency (**Q1**).

## 6. Proposed production topology (first launch)

Minimal and close to what is already tested ("don't over-engineer"):

```
            Internet (80/443 only; SSH restricted)
                         │
                  ┌──────┴──────┐
                  │  TLS edge   │  certificates (auto-renew), HSTS,
                  │ (Q5)        │  HTTP→HTTPS, host routing, compression
                  └──┬───────┬──┘
     api.<domain>    │       │   admin.<domain>
              ┌──────┴──┐  ┌─┴──────────────┐
              │ nginx   │◄─┤ admin-web (BFF)│  (calls the API internally)
              └────┬────┘  └────────────────┘
              ┌────┴─────────────────────────┐
              │ app (php-fpm) · queue · scheduler   one baked image
              └────┬──────────────┬──────────┘
            ┌──────┴───┐    ┌─────┴────┐      object storage (Q3)
            │PostgreSQL│    │  Redis   │      backups off-host (Q6)
            └──────────┘    └──────────┘      monitoring (Q7)
```

- One Linux VM with Docker Compose and a separate
  `docker-compose.prod.yml` (proposal: 4 vCPU / 8 GB / 160 GB SSD for the
  launch; host choice **Q2**), plus a smaller staging VM with the same
  files (**Q8**).
- No MinIO in production; S3-compatible storage outside the VM (**Q3**).
- A `backup` service (cron in a container) for PF3.
- Scaling path later: managed or separate PostgreSQL, a second app host
  (`onOneServer()` for the scheduler), a CDN for media.

## 7. Launch risks outside Phase 16 (product decisions)

| Risk | Today | Consequence at launch |
|---|---|---|
| **No customer password recovery** | Customers can only change a password they know; Super Admin can reset factory owners, owners can reset employees — **nothing resets a customer** (`routes/api/v1.php`) | A customer who forgets the password is locked out for good; support cannot help (**Q13**) |
| Payments recorded manually | `PAYMENT_DRIVER=manual` only (D3) | No online payment; staff record money after it arrives |
| No OTP | D4; registration still reveals taken phones / e-mails (D6, deferred) | Accounts are not verified; enumeration stays possible (throttled) |
| "Xizmatlar" tab is a placeholder | Catalogue backend on `claude/intelligent-darwin-c90ngu`, unmerged; app screen not built | Fine for a beta; needs merge + app work for the full experience |
| Android only | iOS not built or tested | iPhone users cannot install |
| Super Admin without 2FA | password + 8 h tokens + rate limits | Highest-privilege account protected by a password only (**Q10**) |

## 8. Decisions

The owner chose the recommended option for every question. Q1, Q4, Q12
and part of Q14 are the owner's own actions and stay open until done.

| # | Topic | Options (recommendation first) |
|---|---|---|
| Q1 | Personal-data localization (§5) | Owner confirms with a lawyer; decides Q2, Q3, Q7 |
| Q2 | Hosting | (a) one VM at a provider with data centres in Uzbekistan, if Q1 requires it (b) a foreign VM (c) managed cloud services |
| Q3 | Object storage | (a) an S3-compatible service in Uzbekistan, if available (b) Cloudflare R2 (D5) (c) self-hosted S3-compatible server on the VM (maintained image + its own backups) |
| Q4 | Domains / DNS | Host names for the API and the admin panel (e.g. `api.` / `admin.`), optionally media; the owner registers the domain and controls DNS. Needed before the production app builds |
| Q5 | TLS edge | (a) Caddy with automatic Let's Encrypt certificates (b) nginx + certbot (c) a CDN / WAF in front (traffic decrypted by a third party — see Q1; trusted-proxy ranges) |
| Q6 | Backups | Proposal: PostgreSQL dump every 6 h, encrypted, copied off-host at once (RPO ≤ 6 h; WAL archiving later if minutes are needed); restore within 4 h (RTO); retention 7 daily / 4 weekly / 6 monthly; monthly restore drill; the owner holds the encryption key. Off-host destination depends on Q1 |
| Q7 | Monitoring and alerts | Alert channel: Telegram bot or e-mail; external uptime + heartbeat service; error tracking: (a) self-hosted (e.g. GlitchTip) (b) Sentry SaaS (data abroad — Q1) (c) logs and alerts only at launch; mobile crash reporting via Firebase Crashlytics: yes / no |
| Q8 | Staging environment | (a) yes, same compose on a small VM (b) no |
| Q9 | Deploy automation | (a) GitHub Actions deploy with manual approval in a protected environment (needs SSH secrets in GitHub) (b) documented manual deploy only |
| Q10 | Super Admin protection | (a) TOTP 2FA for the Super Admin in Phase 16 (b) restrict the admin host by IP allow-list (c) both (d) defer |
| Q11 | Supply-chain scanning | (a) Dependabot + `composer audit` + `npm audit` + image scan in CI (b) audits only (c) none |
| Q12 | External accounts (owner actions) | Map tile provider; Firebase project; Play Console account, app names, privacy-policy URL; who holds the upload keystore |
| Q13 | Customer password recovery | (a) small interim feature before launch: Super Admin resets a customer's password (endpoint + admin screen, outside Phase 16 scope) (b) wait for the OTP / recovery phase (c) launch without |
| Q14 | Branches | PR #1 is merged and Phase 16 continues from `main`. Open: set `main` as the default branch with protection (owner, repository settings); review / merge the catalogue branch |

Outcome:

| # | Decision | Where |
|---|---|---|
| Q1 | **Open (owner):** the lawyer's confirmation. Hosting in Uzbekistan (Q2) and self-hosted error tracking (Q7) hold either way | §5 |
| Q2 | (a) a VM at a provider with data centres in Uzbekistan; nothing provider-specific — any Linux VM with Docker | [`DEPLOYMENT.md`](../operations/DEPLOYMENT.md) |
| Q3 | S3-compatible storage outside the VM, provider chosen by the owner (in Uzbekistan if Q1 requires it); private bucket, key limited to it; no MinIO in production | `.env.production.example`, `docker-compose.prod.yml` |
| Q4 | **Open (owner):** the domain; `api.` / `admin.` (and `errors.`) per environment | [`DEPLOYMENT.md`](../operations/DEPLOYMENT.md) §6 |
| Q5 | (a) Caddy with automatic Let's Encrypt certificates, HSTS one year | `docker/caddy/` |
| Q6 | As proposed: a dump every 6 h, age-encrypted, off-host at once; RTO 4 h; 7 / 4 / 6 retention; monthly restore drill; the owner holds the key | `docker/ops/`, [`BACKUP_RESTORE.md`](../operations/BACKUP_RESTORE.md) |
| Q7 | Telegram alerts; an external heartbeat and uptime service; self-hosted GlitchTip with Sentry-compatible SDKs in the backend, the web app and both mobile apps (mobile crashes go there too) | `ops:heartbeat`, [`MONITORING.md`](../operations/MONITORING.md); SDKs: [`PHASE_16C_COMPLETION.md`](PHASE_16C_COMPLETION.md) §1 |
| Q8 | (a) a staging server with the same files | [`DEPLOYMENT.md`](../operations/DEPLOYMENT.md) §7 |
| Q9 | (a) GitHub Actions deploy, manual approval in the protected `production` environment | `.github/workflows/deploy.yml` |
| Q10 | (a) TOTP two-factor authentication for the Super Admin | 16b |
| Q11 | (a) Dependabot, `composer audit`, `npm audit`, image scan in CI | `.github/dependabot.yml`, `ci.yml`, `deploy/ci/scan-images.sh` |
| Q12 | **Open (owner):** map tiles, Firebase, Play Console, privacy-policy URL, upload keystore | [`RELEASE_CHECKLIST.md`](../mobile/RELEASE_CHECKLIST.md) §2 |
| Q13 | (a) the small interim feature, approved: the Super Admin resets a customer's password (endpoint, admin screen, tests) | 16b |
| Q14 | PR #1 merged; `main` is the default branch and protected by a ruleset (2026-10-18). **Open (owner):** review of the catalogue branch | [`DEPLOYMENT.md`](../operations/DEPLOYMENT.md) §3 |

## 9. Planned execution (after approval)

| Package | Content | Depends on |
|---|---|---|
| A — Production images | `docker/php/Dockerfile.prod` (multi-stage, `--no-dev`, baked code, fixed uid), entrypoint (`optimize`), production `php.ini` and FPM pool, nginx production config (host names, default server refuses, compression, real limits), Redis and PostgreSQL production config, `docker-compose.prod.yml` (no published database / Redis ports, log rotation, healthchecks of PF10, maintenance driver `cache`, worker flags) | — |
| B — TLS edge | Edge service per Q5, HSTS, redirects, `TRUSTED_PROXIES` / BFF flags wired and probed | Q4, Q5 |
| C — Secrets | `.env.production.example` (names, no values), secrets layout on the host, Firebase mount, Super Admin bootstrap and rotation steps | — |
| D — Backups | Backup service (dump → encrypt → off-host, retention), restore script with row-count check, CI job that backs up and restores the throwaway stack, object-storage protection | Q3, Q6 |
| E — Monitoring | Heartbeat command (probes + failed jobs → external ping), uptime checks, alert wiring, error tracking per Q7 | Q7 |
| F — CI / CD | Build production images in CI; push to GHCR on release tags; scanning per Q11; deploy workflow per Q9 with smoke test and rollback by tag | Q9, Q11 |
| G — Mobile release | Signed AAB build steps, version-code policy, store checklist (listing, privacy policy, Data safety), crash reporting per Q7 | Q4, Q12 |
| H — Documentation | `docs/operations/`: `DEPLOYMENT.md` (provisioning, first deploy, routine deploy, rollback), `BACKUP_RESTORE.md`, `MONITORING.md`, `RUNBOOK.md` (database / Redis / storage down, stuck queue, full disk, certificate renewal, key rotation, Super Admin lock-out), `RELEASE_CHECKLIST.md`; README "Production" section; `PROJECT_STATE.md` | all |
| I — Verification | Production stack started in the sandbox (edge with a local CA): HTTPS redirect, HSTS, headers, closed ports, `TRUSTED_PROXIES` behaviour, OPcache / FPM / config cache active, `artisan down` across containers, worker restart on deploy, backup → restore with identical row counts, heartbeat failure when the queue or scheduler is stopped, `infra:check`, all test suites, CI green with the new jobs, a first load-test baseline | A–H |

**Definition of done:** a fresh VM can be provisioned from the documents
alone; the production stack passes package I; a restore from an off-host
backup has been performed and timed; alerts fire for a stopped worker, a
stopped scheduler and an unreachable API; CI is green, including the new
production-image and scanning jobs. The live first deployment itself
needs the owner's accounts and secrets (Q2–Q5, Q12) and is done together
with the owner.

## 10. Implementation

Three sub-phases, each reported to the owner before the next:

| Sub-phase | Content | State |
|---|---|---|
| 16a — infrastructure | packages A–F and H–I: production images, Caddy, `docker-compose.prod.yml`, secrets layout, backups and restore, heartbeat and Telegram alerts, CI smoke test and scanning, release and deploy workflows, Dependabot, `docs/operations/` | done, verified locally (below) |
| 16b — features | Q13 (Super Admin resets a customer's password), Q10 (Super Admin TOTP) | done, verified locally ([`PHASE_16B_ACCOUNT_SECURITY.md`](PHASE_16B_ACCOUNT_SECURITY.md) §3) |
| 16c — completion | GlitchTip and the SDKs (Q7), mobile release (package G, `RELEASE_CHECKLIST.md`), a first load-test baseline, `PROJECT_STATE.md`, final report | done, verified locally ([`PHASE_16C_COMPLETION.md`](PHASE_16C_COMPLETION.md) §5) |

### 10.1 Verified in 16a

`deploy/ci/smoke-test.sh` starts `docker-compose.prod.yml` with the release
images (Caddy's local CA and MinIO in place of the S3 services) and checks
what package I asked for — apart from the load-test baseline (16c) and what
needs the owner's accounts:
HTTP → HTTPS, HSTS, the API header set on Laravel and nginx-only responses,
only Caddy reachable, a forged `X-Forwarded-For` ignored, non-root PHP,
cached configuration and OPcache, a Redis password, a non-superuser
database role, rotated logs, `artisan down` across containers (with `/up`
still 200), `infra:check`, the heartbeat (ping when healthy; failure and no
ping with the queue worker stopped; recovery), a backup → off-host →
restore with identical row counts, the restore drill, the media copy, the
disk check, and a disaster restore over the live database followed by a
sign-in. It runs in CI ("Production stack") and before every release push.
`deploy.sh` and `dc.sh` were also run end to end in the sandbox against a
local registry holding two releases: a first deploy, the Super Admin
created through `dc.sh`, a second deploy with its pre-migration backup and
`PREVIOUS_VERSION`, a rollback, a release without images that stopped
before changing anything, and a stray shell variable that did not override
`.env.production`.
The definition of done above is met except for what needs the owner: a
first deploy on a real VM, alerts and external monitors on real accounts,
a timed restore of production-sized data, and CI on the pushed branch.

### 10.2 Found while implementing

| Finding | Resolution |
|---|---|
| Compose lets a variable of the calling shell override `--env-file` (in the sandbox an unrelated `AWS_ACCESS_KEY_ID` replaced the configured one) | `deploy.sh`, `dc.sh` and the smoke test remove every key of the env file from the environment first |
| nginx resolves `fastcgi_pass app:9000` once at start; a recreated `app` container may get another address | Docker's resolver with a variable upstream: resolved per request |
| The 90-day security log lives in `storage/logs`, inside the container | `app_logs` volume |
| Caddy refuses an empty site address (GlitchTip not configured) | `ERRORS_DOMAIN` defaults to `errors.localhost` |
| A restore made by the superuser leaves the tables owned by it: the application could not read a restored database | `ops-restore --owner` (database and every object owned by the application role); tested by the disaster-restore step |
| `/up` stays 200 in maintenance mode (Laravel exempts it), while queue workers and the scheduler pause, so the external heartbeat alerts during maintenance | documented ([`RUNBOOK.md`](../operations/RUNBOOK.md) §11) |
| `npm audit`: two high-severity advisories (`next` < 16.3.8, `source-map-js` < 1.2.2) | upgraded; web lint, types, Vitest, build and Playwright e2e passed |
| Trivy: outdated Alpine packages in the nginx and Caddy bases, Caddy 2.11.4 (Go dependencies), npm bundled in the admin web runtime image | `apk upgrade` in every image, Caddy 2.11.6, npm removed from the runtime image. Remaining high-severity findings (October 2026 scan) are upstream: Caddy's Go standard library and `x/net` (4), PostgreSQL's `gosu` (1 critical, 24 high), Redis (2) — reported on every scan; only fixable critical findings in the project's own images stop a release |
| `docker compose pull` may only warn when an image of a service with a `build:` section cannot be pulled; `up` would then try to build on the server | `deploy.sh` pulls only missing images, checks that every image of the release is present and starts with `--no-build` |
| The admin web has no screen for the Super Admin's own password | API procedure in [`RUNBOOK.md`](../operations/RUNBOOK.md) §9; a screen is not in the approved scope |

### 10.3 Done in 16c

Error tracking in all four applications, scrubbed before anything leaves
(Q7); the mobile release workflow, version-code policy and checklist
(PF11 — prepared up to what needs the owner's accounts and the account
deletion decision); the load-test baseline (PF14: about 80 requests a
second as configured, about 170 with persistent database connections).
Details, verification and what is left open:
[`PHASE_16C_COMPLETION.md`](PHASE_16C_COMPLETION.md).
