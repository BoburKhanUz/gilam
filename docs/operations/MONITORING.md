# Monitoring

Decision Q7: alerts go to a Telegram group; an external service watches
heartbeats and uptime from outside the server; application errors go to a
self-hosted GlitchTip (Phase 16c). Alerts carry check names and short
reasons only — never personal data, request contents or secrets.

## 1. What watches what

| Check | Where it runs | Alerts | Catches |
|---|---|---|---|
| `ops:heartbeat` | scheduler, every 5 minutes | Telegram: once per 30 minutes while failing, once "passing again"; **no heartbeat ping while failing** | database; Redis; the queue worker (a real job round trip); object storage (write, read, delete, and the bucket must refuse anonymous reads). Failed queued jobs of the last 5 minutes: a warning |
| API heartbeat (external) | the external service | its own alert | no ping for 10 minutes: scheduler stopped, server or network down, or any check above failing |
| Backup and media-copy heartbeats (external) | the external service | its own alert | a backup or media copy that did not succeed in time |
| Uptime checks (external) | the external service | its own alert | API or admin web unreachable, certificate invalid |
| ops cron jobs | ops container | Telegram | backup or media copy failed, disk ≥ 80 %, monthly restore drill result |
| `deploy.sh` | each deploy | Telegram | deployed, or failed with the previous release to go back to |
| GlitchTip (§2.4) | its own container, profile `errors` | e-mail per new issue (when SMTP is set) | unhandled errors of the API (requests, queued jobs, commands), the Super Admin web (server and browser) and both apps (Dart, Flutter, native Android crashes) — without personal data |

The external service matters most: a server that is down cannot report
itself, and every heartbeat stops when the server, Docker, the scheduler
or the network does.

## 2. Setting up

After every change of `.env.production`: `./dc.sh up -d`.

### 2.1 Telegram

1. In Telegram, [@BotFather](https://t.me/BotFather) → `/newbot` → the
   token is `OPS_TELEGRAM_BOT_TOKEN`.
2. Create a group (for example "Carpet alerts"), add the bot and the
   people on call, and send `/start` in the group.
3. On your own computer, open
   `https://api.telegram.org/bot<token>/getUpdates`; the group's
   `"chat":{"id":-100…}` is `OPS_TELEGRAM_CHAT_ID` (negative for groups).
4. `./dc.sh up -d`, then `./dc.sh exec ops ops-alert "test"` — the group
   receives `[production] ops: test`.
5. The application's alert path, once, on staging or before launch:
   `./dc.sh stop queue`; within 5 minutes the group receives
   `[production] Carpet Platform: health checks failing` with
   `- queue: …`; `./dc.sh start queue`; within 5 minutes
   `health checks passing again`.

Without a token and chat id, alerts are only written to the container
logs.

### 2.2 Heartbeats (external)

Any dead-man's-switch service works (for example Healthchecks.io, or a
self-hosted Healthchecks on another machine): it gives each check a URL
and alerts when the URL is not requested in time. A ping is a plain `GET`
without data. Connect its alerts to the same Telegram group.

| Check | Setting | Period | Grace |
|---|---|---|---|
| API heartbeat | `OPS_HEARTBEAT_URL` | 5 minutes | 10 minutes |
| Database backup | `OPS_BACKUP_HEARTBEAT_URL` | 6 hours | 1 hour |
| Media copy | `OPS_MEDIA_BACKUP_HEARTBEAT_URL` | 1 day | 2 hours |

### 2.3 Uptime checks (external)

From outside the server, every 1–5 minutes:

| URL | Expect |
|---|---|
| `https://api.<domain>/up` | 200 (also during maintenance mode, which `/up` is exempt from) |
| `https://admin.<domain>/login` | 200 |

Add a certificate-expiry warning where the service offers one: Caddy
renews certificates well before they expire, so a warning at 14 days left
means renewal is failing ([RUNBOOK.md](RUNBOOK.md) §7).

### 2.4 GlitchTip

Error tracking (Phase 16c; what is and is not sent:
[`PHASE_16C_COMPLETION.md`](../architecture/PHASE_16C_COMPLETION.md) §1).
One project per application; every application sends nothing until its
DSN is set, and a GlitchTip that is down or slow never fails a request (the
API and the admin web give a report 2 seconds, then drop it; the apps keep
theirs on the phone and send them later).

1. DNS: `errors.<domain>` → the server. In `.env.production`:
   `ERRORS_DOMAIN=errors.<domain>`, `COMPOSE_PROFILES=errors`,
   `GLITCHTIP_DB_PASSWORD` and `GLITCHTIP_SECRET_KEY` (`openssl rand -hex 32`
   each), `GLITCHTIP_FROM_EMAIL`, and `GLITCHTIP_EMAIL_URL`
   (`smtp://user:password@host:587` to get alert e-mails;
   `consolemail://` only logs them).
2. Its database, then start it (migrations run on start; Caddy gets the
   certificate):

   ```bash
   ./dc.sh run --rm --no-deps ops ops-provision-db
   ./dc.sh up -d
   ./dc.sh exec glitchtip python manage.py createsuperuser   # the owner's account; sign-up is off
   ```

3. At `https://errors.<domain>`: create the organization and four projects —
   `backend` (PHP, Laravel), `admin-web` (Node.js), `customer-app` and
   `organization-app` (Flutter). Each project's *Settings → Client keys*
   shows its DSN.
4. The server applications report over the internal network: in
   `.env.production`, `BACKEND_ERROR_DSN` and `ADMIN_WEB_ERROR_DSN` are the
   DSNs with `https://errors.<domain>` replaced by `http://glitchtip:8000`
   (no TLS hop, and reports still arrive when Caddy is down); then
   `./dc.sh up -d`. The two app DSNs stay as shown (public, https): they are
   GitHub variables for the mobile release ([RELEASE_CHECKLIST.md](../mobile/RELEASE_CHECKLIST.md) §2).
5. Check: `./dc.sh exec app php artisan sentry:test` — an event "This is a
   test exception sent from the Sentry Laravel SDK" appears in `backend`.
6. Alerts: each project → *Alerts* → e-mail on a new issue (needs SMTP
   above). Look at the issue list after every deploy.
7. Optional: add `glitchtip` to `BACKUP_DATABASES` to keep the error
   history in the backups.

GlitchTip keeps events for 90 days (`GLITCHTIP_RETENTION_DAYS`). It also
scrubs at ingest (`GLITCHTIP_PII_SCRUB_DEFAULT` in docker-compose.prod.yml:
secrets, card numbers, e-mail addresses) and drops client IP addresses —
a second line behind the applications' own scrubbing. Not reported, by
design: validation and other 4xx refusals, business-rule refusals (422),
and Redis or storage outages, which the heartbeat alerts on (§1).

## 3. Alert messages

| Message | Where to look |
|---|---|
| `Carpet Platform: health checks failing` then `- database: …` | [RUNBOOK.md](RUNBOOK.md) §2 |
| `- redis: …` | RUNBOOK §3 |
| `- queue: … probe job was not processed in time …` | RUNBOOK §4 |
| `- storage: …` (including `bucket allows anonymous reads`) | RUNBOOK §5 |
| `N queued job(s) failed in the last 5 minutes` | RUNBOOK §4 |
| `ops: database backup FAILED`, `ops: media backup FAILED` | RUNBOOK §8 |
| `ops: disk N% full` | RUNBOOK §6 |
| `ops: monthly restore drill FAILED` or `skipped` | [BACKUP_RESTORE.md](BACKUP_RESTORE.md) §4 |
| `deploy: vX.Y.Z FAILED on … — previous release: …` | RUNBOOK §10 |
| `Super Admin #N: 5 wrong two-factor codes within 15 minutes — someone may know the password …` (Phase 16b) | RUNBOOK §12: if it was not that Super Admin, change the password; §13 if more looks wrong |
| external: API heartbeat missing | RUNBOOK §1, then §4 (scheduler) |
| external: uptime check failing | RUNBOOK §1 |

Each message starts with the environment (`[production]`, `[staging]`).
The application's alerts remember their cooldown inside the scheduler
container, so a deploy (which recreates it) may repeat one alert once.

## 4. Logs

```bash
./dc.sh logs -f --tail=100 app        # also: nginx, queue, scheduler, caddy, ops, postgres …
./dc.sh logs --since 1h queue
./dc.sh exec app php artisan infra:check
./dc.sh exec app php artisan queue:failed
```

| Source | Content |
|---|---|
| app, queue, scheduler | Laravel, one JSON object per line on stderr (`LOG_LEVEL`, default `info`) |
| nginx | JSON access log: time, client, request id, method, **path only** (no query string), status, size, durations |
| caddy | its own errors and certificate events |
| postgres | statements slower than 1 s, lock waits |
| ops | every cron job's output |

Container logs are rotated at 20 MB × 5 files per container; older lines
are gone.

The **security log** (sign-ins, failed sign-ins, password changes,
denied access; never passwords or tokens) is a daily file kept for 90 days
in the `app_logs` volume, so it survives deploys. Phase 16b adds the
two-factor steps: `auth.two_factor.challenged`, `auth.two_factor.failed`
(`invalid_code`, `invalid_recovery_code`, `too_many_failures`),
`auth.two_factor.recovery_code_used` (with the number left),
`auth.two_factor.enabled` / `disabled` (`via: self` or `console`) /
`recovery_codes_regenerated` — never a code, a key or a challenge:

```bash
./dc.sh exec app sh -c 'tail -n 100 "$(ls -1t storage/logs/security-*.log | head -n 1)"'
```

## 5. Not monitored yet

- Host CPU, memory and load (no metrics agent). A full disk is caught by
  the disk check; a full Redis by the heartbeat's queue check.
- PostgreSQL connection count and replication (single server).
- Slow requests: nginx logs every request's duration, nothing alerts on
  it.
- Performance (traces, slow transactions): error tracking only; the
  load-test baseline is in [LOAD_TEST.md](LOAD_TEST.md).
