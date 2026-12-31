# Runbook

What to do when something breaks. Every command runs in `/srv/carpet` as
the deploy user; `./dc.sh` is `docker compose` for the deployed release
([DEPLOYMENT.md](DEPLOYMENT.md) §2.4). PostgreSQL commands go through the
`ops` container, which holds the database administrator's connection
settings.

## 1. First look (any alert)

```bash
./dc.sh ps                                  # every service "Up … (healthy)"
./dc.sh exec app php artisan infra:check    # database, Redis, queue, scheduler, storage
./dc.sh logs --since 30m --tail=200 <service>
df -h /
```

- A stopped or unhealthy service: `./dc.sh up -d` starts what is not
  running (containers also restart by themselves); `./dc.sh restart <service>`.
- Everything healthy but users cannot connect: check from outside
  (`curl -sS -o /dev/null -w '%{http_code}\n' https://api.<domain>/up`), then
  DNS, the provider's firewall, the network. On the server:
  `curl -sS --resolve api.<domain>:443:127.0.0.1 https://api.<domain>/up`.

## 2. Database

Signs: `- database: …` in the heartbeat alert, API errors, `/up` answering 500.

```bash
./dc.sh logs --tail=200 postgres
./dc.sh exec ops psql -d postgres -c "SELECT pid, state, now() - query_start AS age, left(query, 80) AS query
    FROM pg_stat_activity WHERE datname = 'carpet' ORDER BY age DESC NULLS LAST LIMIT 20"
```

- Not running: the log says why — most often a full disk (§6). Fix the
  cause, then `./dc.sh up -d`.
- A query that runs for minutes: `./dc.sh exec ops psql -d postgres -c 'SELECT pg_terminate_backend(<pid>)'`.
- "too many connections" (limit 100): look for stuck queries as above;
  every PHP-FPM worker keeps one connection (`DB_PERSISTENT`), so
  `PHP_FPM_MAX_CHILDREN` must stay well below the limit
  ([DEPLOYMENT.md](DEPLOYMENT.md) §8).
- Password refused after a change: §9.
- Wrong or lost data: [BACKUP_RESTORE.md](BACKUP_RESTORE.md) §3.4 (copy
  rows from a backup) or §3.3 (restore everything).

## 3. Redis

Signs: `- redis: …`; the API answers 503 `service_unavailable`; sign-ins fail.

```bash
./dc.sh logs --tail=100 redis
./dc.sh exec redis sh -c 'REDISCLI_AUTH="$REDIS_PASSWORD" redis-cli info memory' | grep -E 'used_memory_human|maxmemory_human'
./dc.sh exec app php artisan queue:monitor redis:default
```

- `OOM command not allowed`: Redis is full and refuses writes (it never
  evicts queued jobs). Usually a queue backlog because the worker is
  stopped (§4). If the host has memory to spare, raise `REDIS_MAXMEMORY`
  and `./dc.sh up -d`. `./dc.sh exec app php artisan cache:clear` empties
  only the cache database (not the queue), and with it rate-limit counters
  and the maintenance flag.
- Restarting (`./dc.sh restart redis`) keeps the data (append-only file,
  at most about one second lost).

## 4. Queue worker and scheduler

- `- queue: … probe job was not processed in time`: the worker is stopped,
  stuck, or far behind.
  `./dc.sh logs --tail=200 queue`, `queue:monitor` as in §3, then
  `./dc.sh restart queue`. Workers also restart by themselves every hour.
- The external API heartbeat is missing while no Telegram alert came: the
  scheduler (or the whole server) is down. `infra:check` shows
  `Scheduler … FAIL`; `./dc.sh restart scheduler`. In maintenance mode
  (§11) the scheduler pauses, so the heartbeat stops too.
- `N queued job(s) failed in the last 5 minutes`:

  ```bash
  ./dc.sh exec app php artisan queue:failed
  ./dc.sh exec ops psql -d carpet -c "SELECT uuid, failed_at, left(exception, 300) FROM failed_jobs ORDER BY failed_at DESC LIMIT 5"
  ```

  Fix the cause (often push notifications: the Firebase key, §9), then
  `./dc.sh exec app php artisan queue:retry all`, or discard one with
  `queue:forget <uuid>`.

## 5. Object storage

- `- storage: …`: the provider's status page; the key (expired or
  rotated: §9); the endpoint from the server:
  `./dc.sh exec ops curl -sS -o /dev/null -w '%{http_code}\n' <AWS_ENDPOINT>`.
  While storage is down, uploads fail with a clear error and images do not
  load; everything else works.
- **`bucket allows anonymous reads`: urgent.** Customers' photos and
  expense receipts are readable by anyone. Remove the public access policy
  or ACL at the provider now; the next heartbeat (≤ 5 minutes) passes
  again. Then find out who changed it.

## 6. Disk full

```bash
df -h /
docker system df
./dc.sh exec ops ls -lh /backups
./dc.sh exec ops psql -d carpet -c "SELECT relname, pg_size_pretty(pg_total_relation_size(relid)) AS size
    FROM pg_statio_user_tables ORDER BY pg_total_relation_size(relid) DESC LIMIT 10"
```

- Old images: `docker image prune -a --filter "until=720h"` (images in use
  are kept; a rollback pulls its images again).
- Local dumps: the newest `BACKUP_LOCAL_KEEP` (4) per database; lower it if
  needed — the off-host copies are the real backups.
- Container logs are capped (20 MB × 5 per container).
- If PostgreSQL stopped because the disk filled up: free space first,
  then `./dc.sh up -d`.
- For good: a bigger disk at the provider.

## 7. Certificates

Caddy obtains and renews the certificates itself (Let's Encrypt; the
`ACME_EMAIL` address receives expiry notices). When renewal fails:

```bash
./dc.sh logs --since 24h caddy 2>&1 | grep -i -E 'acme|certificate|obtain|renew' | tail -n 50
```

Causes: DNS no longer points at this server, port 80 or 443 is closed
(firewall, provider), or Let's Encrypt limits after many failed attempts
(Caddy retries with back-off). Never delete the `caddy_data` volume: it
holds the certificates and the ACME account.

HSTS is on for a year: browsers refuse plain HTTP for these names, so
never point them at a host without HTTPS.

## 8. Backup failures

`database backup FAILED`: `./dc.sh logs --since 7h ops | grep 'ops '`.

| Log line | Cause |
|---|---|
| `missing required setting …` | `.env.production` |
| `pg_dump: error: connection …` | the database (§2) |
| `suspiciously small dump` | an empty or broken database: check §2 before anything else |
| rclone errors (403, timeouts) | the off-host key, bucket or network; the dump is still on the host |
| `No space left on device` | §6 |

Then `./dc.sh exec ops ops-backup` by hand. `media backup FAILED`: the
`MEDIA_BACKUP_*` or `OFFSITE_S3_*` keys, or the network.

## 9. Changing a secret

In a quiet hour; edit `.env.production` first, keep the password manager
in step.

| Secret | Then |
|---|---|
| `APP_DB_PASSWORD` | `./dc.sh run --rm ops ops-provision-db` (applies it), then `./dc.sh up -d`; in between the application cannot connect (seconds) |
| `POSTGRES_ADMIN_PASSWORD` | `./dc.sh exec postgres psql -U <POSTGRES_ADMIN_USER> -d postgres -c '\password <POSTGRES_ADMIN_USER>'` (type the new value), then `./dc.sh up -d` (PostgreSQL restarts for a few seconds). The setting itself is used only when the database volume is created |
| `REDIS_PASSWORD` | `./dc.sh up -d` (Redis and the backend containers restart; queued jobs are kept) |
| `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` | a new key at the provider, `./dc.sh up -d`, `infra:check`, then delete the old key |
| `OFFSITE_S3_*`, `MEDIA_BACKUP_*` | the same, then `./dc.sh exec ops ops-backup` |
| `ADMIN_WEB_SESSION_SECRET` | `./dc.sh up -d`; every administrator is signed out |
| `OPS_TELEGRAM_BOT_TOKEN` | @BotFather `/revoke`, the new token, `./dc.sh up -d` |
| `TELEGRAM_LOGIN_BOT_TOKEN` | @BotFather `/revoke`, the new token, `./dc.sh up -d`, then `./dc.sh run --rm app php artisan telegram-login:webhook`; customers cannot sign in with Telegram in between |
| `SMS_ESKIZ_PASSWORD` | the new password at Eskiz, then `./dc.sh up -d`; the server signs in again by itself, and customers can use Telegram in between |
| Firebase key | a new key for the service account (Google Cloud console), replace `secrets/firebase-credentials.json` (same owner and mode), `./dc.sh restart app queue scheduler`, check a push on staging, delete the old key |
| Deploy SSH key | a new pair; replace the line in `~deploy/.ssh/authorized_keys` and `DEPLOY_SSH_KEY` in GitHub; run a deploy |
| GHCR token | a new one (`read:packages`), `docker login ghcr.io` again, revoke the old |
| Backup key | [BACKUP_RESTORE.md](BACKUP_RESTORE.md) §5 |
| `APP_KEY` | only if it may have leaked: it encrypts the Super Admins' two-factor keys. Never just replace it: append the old value to `APP_PREVIOUS_KEYS` (comma-separated), set the new one (`echo "base64:$(openssl rand -base64 32)"`), `./dc.sh up -d`. The two-factor keys stay readable through the old value; sign-ins waiting for their code (5 minutes) and the failed-login counts start over; run `./dc.sh run --rm app php artisan telegram-login:webhook` if the Telegram sign-in is on. Keep the old value in `APP_PREVIOUS_KEYS` until every Super Admin has turned two-factor off and on again (their key is then encrypted with the new one): without it they cannot sign in (§12) |

The Super Admin's own password: the admin web has no screen for it yet.
Through the API, with the values typed in (not kept in the shell history
or shown in the process list; passwords without `"` or `\`, which would
break the JSON). With two-factor authentication on, the password step
answers a challenge and the code from the app completes the sign-in:

```bash
read -rs PW; read -rs NEW_PW
API=https://api.<domain>/api/v1
SIGNIN="$(printf '{"login":"%s","password":"%s","device_name":"cli"}' '<email>' "$PW" \
  | curl -fsS "$API/auth/login" -H 'Content-Type: application/json' -H 'Accept: application/json' --data-binary @-)"
CHALLENGE="$(printf '%s' "$SIGNIN" | sed -n 's/.*"challenge":"\([^"]*\)".*/\1/p')"
if [ -n "$CHALLENGE" ]; then
  read -r -p 'Code from the app: ' CODE
  SIGNIN="$(printf '{"challenge":"%s","code":"%s"}' "$CHALLENGE" "$CODE" \
    | curl -fsS "$API/auth/two-factor/challenge" -H 'Content-Type: application/json' -H 'Accept: application/json' --data-binary @-)"
fi
TOKEN="$(printf '%s' "$SIGNIN" | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p')"
printf '{"current_password":"%s","password":"%s","password_confirmation":"%s"}' "$PW" "$NEW_PW" "$NEW_PW" \
  | curl -sS "$API/auth/change-password" -H "Authorization: Bearer $TOKEN" \
      -H 'Content-Type: application/json' -H 'Accept: application/json' --data-binary @-
curl -sS -X POST "$API/auth/logout" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
unset PW NEW_PW SIGNIN CHALLENGE CODE TOKEN
```

## 10. A failed deploy

Telegram: `deploy: vX.Y.Z FAILED on <host> — previous release: vA.B.C`.
The GitHub Actions log shows the step.

| Failed at | State | Do |
|---|---|---|
| pull | nothing changed | registry login ([DEPLOYMENT.md](DEPLOYMENT.md) §2.7); does the tag's release exist? Run again |
| provisioning, backup | nothing changed | §2, §8; run again |
| migrations | the previous release still runs; the failed migration was rolled back (each runs in a transaction), earlier ones of this release stay | read the error, fix it in a new release |
| start, verify | the new release runs and is unhealthy | deploy the previous release ([DEPLOYMENT.md](DEPLOYMENT.md) §5), then investigate |

Running a deploy of the same version again is safe.

## 11. Maintenance mode

```bash
./dc.sh exec app php artisan down --retry=60   # the API answers 503; /up stays 200
./dc.sh exec app php artisan up
```

It applies to every container at once (stored in Redis). Queue workers
and scheduled tasks pause while it is on, so the external API heartbeat
alerts after 10 minutes: pause that check for longer work.

## 12. The Super Admin cannot sign in

- Too many attempts: 5 a minute per account and address; wait a minute.
  10 wrong passwords within 15 minutes lock the account for the rest of
  the window, from any address.
- Two-factor (Phase 16b), "the code is not valid" although it is the
  app's current code: the phone's clock is more than 30 seconds off —
  turn on automatic date and time on the phone.
- Five wrong two-factor codes within 15 minutes lock the second factor for
  the rest of the window, and Telegram says so ([MONITORING.md](MONITORING.md) §3).
  If it was not the Super Admin typing, someone knows the password:
  change it (§9) once the window ends.
- Forgotten password (there is no reset for this account): create a
  second Super Admin, then keep using that one.

  ```bash
  # .env.production: SUPER_ADMIN_EMAIL=<a new address>, SUPER_ADMIN_PASSWORD=<strong>
  ./dc.sh run --rm app php artisan db:seed --class=SuperAdminSeeder --force --no-interaction
  # delete the SUPER_ADMIN_PASSWORD value again
  ```

  The seeder never changes an existing account; the old one stays as it is.
- A lost two-factor device:
  1. Sign in with a recovery code (on the code step: "Ilovaga kira
     olmayapsizmi? Zaxira kod bilan kiring"); each code works once. Then
     **Xavfsizlik** → turn it off and set it up again on the new phone,
     which also makes new recovery codes.
  2. No recovery code left: on the server

     ```bash
     ./dc.sh exec app php artisan auth:two-factor:disable <e-mail>
     ```

     asks for confirmation, turns two-factor off for that Super Admin and
     ends all their sessions (security log `auth.two_factor.disabled` with
     `via: console`; audit log `admin.two_factor_disabled` without an
     actor). The next sign-in needs only the password and leads straight
     to setting it up again (it is required in production).
- Every Super Admin with two-factor gets a server error at sign-in after
  an `APP_KEY` change: the old value is missing from `APP_PREVIOUS_KEYS` (§9) —
  put it back and `./dc.sh up -d`. If it is lost for good, run the command
  above for each Super Admin.

## 13. Suspected break-in

1. If data may be leaking: `./dc.sh stop caddy` (everything goes offline).
2. Keep evidence: `./dc.sh logs --no-color > ~/incident-$(date +%F).log`,
   the security log ([MONITORING.md](MONITORING.md) §4),
   `/var/log/auth.log`.
3. Revoke what the server holds: the deploy key, the GHCR token, the S3
   keys, the Telegram token, the Firebase key (§9). Sign everyone out:
   `./dc.sh exec ops psql -d carpet -c 'DELETE FROM personal_access_tokens'`.
4. Rebuild on a fresh server with new secrets ([BACKUP_RESTORE.md](BACKUP_RESTORE.md) §6),
   restoring a backup from before the break-in.
5. The owner checks the duty to report a personal-data breach with the
   lawyer ([`PHASE_16_PRODUCTION_AUDIT.md`](../architecture/PHASE_16_PRODUCTION_AUDIT.md) §5).

## 14. A new issue in GlitchTip

Phase 16c ([MONITORING.md](MONITORING.md) §2.4). An issue is an unhandled
error; the report holds the error, its stack trace, the route and — for
the API — the `request_id` tag, never who it happened to.

1. The request's log lines (with the user and factory ids the report
   leaves out): `./dc.sh logs --since 24h app | grep <request_id>`.
2. Many events at once usually means a dependency, not code: §1, then the
   heartbeat alert. Redis and storage outages are not reported (the
   heartbeat alerts on them); a database outage is, as one issue.
3. Fixed in a release: mark the issue resolved; it reopens if the error
   comes back.
4. GlitchTip itself down: nothing else is affected — the API and the admin
   web drop their reports, the apps keep theirs. `./dc.sh logs --tail=100 glitchtip`,
   then `./dc.sh up -d`. It uses the same PostgreSQL (its own database).
