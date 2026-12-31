# Deployment

How a server is prepared, how a release reaches it and how to go back.
Decisions behind it: [`PHASE_16_PRODUCTION_AUDIT.md`](../architecture/PHASE_16_PRODUCTION_AUDIT.md) §8
(hosting in Uzbekistan on any Linux VM with S3-compatible storage, Caddy
with Let's Encrypt, a staging server, deploys from GitHub Actions with a
manual approval).

## 1. What the owner provides

| Item | Used for |
|---|---|
| A Linux VM in Uzbekistan (production: 4 vCPU, 8 GB RAM, 160 GB SSD; staging: 2 vCPU, 4 GB, 60 GB), Ubuntu 24.04 LTS, a public IPv4 address | the whole stack (§8 for other sizes) |
| A domain with DNS control: `api.`, `admin.` (and `errors.` for GlitchTip) per environment | Caddy obtains the certificates for these names |
| S3-compatible storage: a **private** media bucket with a key limited to it, a read-only key for the media copy, and a backup bucket at another provider or account | media (`AWS_*`), [backups](BACKUP_RESTORE.md) |
| An age key pair for backups (§2.5), kept by the owner | backup encryption |
| A Telegram bot and a group chat for alerts; an external heartbeat and uptime service | [MONITORING.md](MONITORING.md) |
| A Firebase project and a service-account key (JSON) | push notifications |
| An SMTP account for alert e-mails (optional) | GlitchTip's issue alerts ([MONITORING.md](MONITORING.md) §2.4) |
| A GitHub personal access token (classic) with only `read:packages` | the server pulls the images |

No secret value is ever committed, sent in a chat or written into these
documents: they live in `/srv/carpet/.env.production`, `/srv/carpet/secrets/`
and the owner's password manager.

## 2. Preparing a server (once)

### 2.1 System

```bash
sudo apt-get update && sudo apt-get -y upgrade
sudo apt-get install -y unattended-upgrades curl
sudo dpkg-reconfigure -plow unattended-upgrades   # security updates automatically
timedatectl status                                 # "System clock synchronized: yes" (needed for TOTP)
```

Install Docker Engine and the Compose plugin from Docker's own apt
repository (<https://docs.docker.com/engine/install/ubuntu/>), then check
`docker compose version`.

### 2.2 Deploy user and SSH

```bash
sudo adduser --disabled-password --gecos "" deploy
sudo usermod -aG docker deploy
sudo install -d -o deploy -g deploy -m 0750 /srv/carpet
```

Membership of the `docker` group is equivalent to root: the deploy key
(§3) is a root key and is kept only in the GitHub environment.

In `/etc/ssh/sshd_config.d/10-carpet.conf`:

```
PasswordAuthentication no
PermitRootLogin no
```

then `sudo systemctl reload ssh` (keep a second session open until a new
login works).

### 2.3 Firewall

```bash
sudo ufw default deny incoming
sudo ufw allow OpenSSH        # or only from the administrators' addresses
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 443/udp        # HTTP/3
sudo ufw enable
```

Ports published by Docker bypass ufw. Only Caddy publishes any (80 and
443), so the rules above match what is reachable; the CI smoke test fails
if another service publishes a port. If the provider has its own firewall
or security group, open the same ports there.

### 2.4 Layout of `/srv/carpet`

```
/srv/carpet/
├── docker-compose.prod.yml   copied by every deploy (the release's own)
├── deploy.sh  dc.sh          copied by every deploy
├── .env.production           written by you; owner deploy, mode 600
├── secrets/                  owner root, mode 711
│   ├── firebase-credentials.json   owner 10001 (the app user), mode 400
│   └── backup-age-identity.txt     optional (§2.5); owner root, mode 400
├── DEPLOYED_VERSION          written by deploy.sh
└── PREVIOUS_VERSION          written by deploy.sh
```

`./dc.sh` is `docker compose` for this stack: it uses the deployed release
and `.env.production` only (a variable of the same name in your shell is
ignored). Every command in these documents is run in `/srv/carpet` as the
deploy user.

### 2.5 Settings: `.env.production`

Copy [`.env.production.example`](../../.env.production.example) from the
repository to `/srv/carpet/.env.production`, run `chmod 600` on it and
fill in every empty value. The comments in the file say what each one is.

| Value | How to make it |
|---|---|
| `POSTGRES_ADMIN_PASSWORD`, `APP_DB_PASSWORD`, `REDIS_PASSWORD`, `GLITCHTIP_DB_PASSWORD`, `GLITCHTIP_SECRET_KEY` | `openssl rand -hex 32` each |
| `APP_KEY` | `echo "base64:$(openssl rand -base64 32)"` |
| `ADMIN_WEB_SESSION_SECRET` | `openssl rand -base64 48` |
| `BACKUP_AGE_RECIPIENT` | on the owner's own computer: `age-keygen -o carpet-backup-key.txt`; the `# public key: age1…` line is the value. The file is the private key: store it in the password manager and offline, never in the repository |
| `BACKEND_ERROR_DSN`, `ADMIN_WEB_ERROR_DSN` | after GlitchTip is set up (§6, [MONITORING.md](MONITORING.md) §2.4); empty until then — nothing is reported |

Copy every value into the owner's password manager as well. Losing
`APP_KEY` or the age private key cannot be repaired (see
[BACKUP_RESTORE.md](BACKUP_RESTORE.md) §5).

`POSTGRES_ADMIN_PASSWORD` takes effect only when the database volume is
first created; to change it later see [RUNBOOK.md](RUNBOOK.md) §9.

### 2.6 Secret files

```bash
sudo install -d -o root -g root -m 0711 /srv/carpet/secrets
sudo install -o 10001 -g 10001 -m 0400 firebase-credentials.json /srv/carpet/secrets/
# Optional: lets the monthly restore drill run on its own (BACKUP_RESTORE.md §4).
sudo install -o root -g root -m 0400 carpet-backup-key.txt /srv/carpet/secrets/backup-age-identity.txt
```

The application runs as uid 10001 and reads the Firebase key through a
read-only mount; the ops container runs as root.

### 2.7 Registry access

As the deploy user:

```bash
docker login ghcr.io -u <github-user>   # password: the read:packages token
```

## 3. GitHub configuration (once)

1. **Default branch and protection** (decision Q14, done 2026-10-18):
   Settings → General → default branch `main`; Settings → Rules →
   Rulesets → a branch ruleset on the default branch:
   - restrict deletions, block force pushes;
   - require a pull request with 0 approvals (a single owner cannot
     approve their own pull requests);
   - require status checks, source GitHub Actions, each picked from the
     suggestions (a typed name that matches no job blocks every pull
     request): the nine jobs of the "CI" workflow,

     ```
     Backend (tests, Pint, security, OpenAPI)
     Web (ESLint, TypeScript, Vitest, build)
     Web end-to-end (Playwright, throwaway database)
     Production stack (images, TLS edge, backup and restore, image scan)
     Flutter mobile-packages/carpet_mobile_core
     Flutter mobile-app-customer
     Flutter mobile-app-organization
     Android mobile-app-customer (debug APK, release signing guard)
     Android mobile-app-organization (debug APK, release signing guard)
     ```

   - not the scheduled `Security mutation check`, not "up to date
     before merging", no linear history (merges are merge commits), no
     signed commits.
2. **Environments**: Settings → Environments → `production` and
   `staging`.
   - Deployment branches: *Selected branches* → `main`. The Deploy
     workflow is started from `main`; the version input picks the release.
   - `production`: *Required reviewers* → the owner (the approval of Q9).
   - Secrets of each environment:

     | Secret | Value |
     |---|---|
     | `DEPLOY_HOST` | the server's address |
     | `DEPLOY_USER` | `deploy` |
     | `DEPLOY_SSH_KEY` | a private key made only for this: `ssh-keygen -t ed25519 -N "" -f carpet-deploy`; its `.pub` goes into `~deploy/.ssh/authorized_keys` |
     | `DEPLOY_KNOWN_HOSTS` | `ssh-keyscan -t ed25519 <host>`, compared with `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub` run on the server |

   - Variable `DEPLOY_PATH` only when it is not `/srv/carpet`.
3. Releases need no secrets: "Release images" pushes with the workflow's
   own token.

## 4. A release

```
merge to main (CI green) → tag vX.Y.Z → "Release images" → Deploy: staging → check → Deploy: production (approval)
```

1. Tag the commit on `main` that CI passed:
   `git tag -a v1.2.0 -m "v1.2.0" && git push origin v1.2.0`.
2. **Release images** (`.github/workflows/release.yml`) builds the five
   images, runs the production smoke test and the image scan on exactly
   those images and only then pushes them to
   `ghcr.io/boburkhanuz/gilam/<image>:v1.2.0`.
3. Actions → **Deploy** → *Run workflow* (from `main`): environment and
   version. Production waits for the approval.
4. The workflow copies the release's `docker-compose.prod.yml`, `deploy.sh`
   and `dc.sh` to the server and runs `./deploy.sh v1.2.0`:

   | Step | What happens |
   |---|---|
   | pull | the images not on the server yet; a release image that cannot be pulled stops the deploy (the server never builds images) |
   | `postgres`, `redis` | started (or kept running) |
   | `ops-provision-db` | the application role and database exist, not superuser; passwords re-applied |
   | backup | `ops-backup` before migrating (skipped on the very first deploy) |
   | migrate | `php artisan migrate --force` in a one-off container of the new release |
   | start | `up -d --wait --remove-orphans`: containers whose image or settings changed are recreated |
   | verify | `https://<api>/up` and `https://<admin>/login` through Caddy on this host (retried for two minutes: on a first deploy Caddy may still be obtaining certificates), then `infra:check` |
   | record | `DEPLOYED_VERSION`, `PREVIOUS_VERSION`, a Telegram message |

   Any failing step stops the script and sends a Telegram message naming
   the previous release.

What users notice: recreating the containers takes a few seconds, during
which requests may fail with 502 and the apps retry. Migrations run while
the previous release is still serving, so every migration must work with
the release before it (add first, remove one release later).

## 5. Rollback

Run **Deploy** with the previous tag (the failure message names it;
`cat /srv/carpet/PREVIOUS_VERSION` too). The workflow copies that release's
own compose file. On the server, `./deploy.sh "$(cat PREVIOUS_VERSION)"`
does the same with the compose file already there, which is fine when the
two releases have the same one.

Migrations are not rolled back: the earlier release runs on the newer
schema. If a migration damaged data, restore the backup the deploy took
just before migrating ([BACKUP_RESTORE.md](BACKUP_RESTORE.md) §3).

## 6. The first deploy

1. DNS: `A` records (and `AAAA` if the server has IPv6) for the API and
   admin names point at the server, TTL 300 s; `dig +short api.<domain>`
   shows the address.
2. §2 and §3 are done; `.env.production` has `APP_ENV=production` and an
   empty `CADDY_GLOBAL_OPTIONS`.
3. Tag `v1.0.0` and run **Deploy** (§4).
4. Create the Super Admin (decision D7), once:

   ```bash
   # .env.production: SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD (12+ characters:
   # upper and lower case letters, numbers, symbols)
   ./dc.sh run --rm app php artisan db:seed --force --no-interaction
   # now delete the SUPER_ADMIN_PASSWORD value from .env.production again
   ```

   The seeder only creates roles, permissions and this account, and never
   changes an existing account.
5. Sign in at `https://admin.<domain>`. Two-factor authentication is
   required (`AUTH_SUPER_ADMIN_TWO_FACTOR=required`), so the **Xavfsizlik**
   page opens first: set it up with an authenticator app on the owner's
   phone and keep the ten recovery codes in the password manager — not on
   that phone (lost device: [RUNBOOK.md](RUNBOOK.md) §12). Then set up
   plans, factories and their owners
   ([`docs/web/super-admin/README.md`](../web/super-admin/README.md)).
6. Monitoring: Telegram test, heartbeat and uptime checks, then GlitchTip
   and the two error DSNs ([MONITORING.md](MONITORING.md) §2, §2.4).
7. Customer sign-in with Telegram: the bot and its webhook
   ([`TELEGRAM_LOGIN.md`](../architecture/TELEGRAM_LOGIN.md) §5). By SMS:
   the provider's contract, the approved texts and `SMS_*`
   ([`SMS_LOGIN.md`](../architecture/SMS_LOGIN.md) §4). Without either no
   customer can sign in.
8. Backups: `./dc.sh exec ops ops-backup`, then a restore drill
   ([BACKUP_RESTORE.md](BACKUP_RESTORE.md) §4). Note the time it took.
9. The mobile apps' production builds point at `https://api.<domain>`
   ([`RELEASE_CHECKLIST.md`](../mobile/RELEASE_CHECKLIST.md)).

Before step 3, while ports 80 and 443 are still free, run the load test on
this server from a copy of the repository outside `/srv/carpet`
([LOAD_TEST.md](LOAD_TEST.md) §4): it brings up the smoke-test stack (test
domains, a throwaway database), measures, and is removed afterwards. Its
account script refuses any stack whose `APP_URL` is not a `.test` host, so
it never touches real data.

## 7. Staging

The same procedure on its own VM, with its own domains (e.g.
`api.staging.<domain>`), `APP_ENV=staging`, its own `APP_KEY`, passwords,
buckets and keys, `PUSH_DRIVER=log` or a separate Firebase project, and
the smaller sizes of §8. The Telegram chat may be shared: every message
starts with `[staging]` or `[production]`. Staging never receives copies
of production data (personal data of customers); test with seeded or
made-up accounts.

## 8. Sizing

| Setting (`.env.production`) | 8 GB production | 4 GB staging |
|---|---|---|
| `PHP_FPM_MAX_CHILDREN` (≈ 60 MB each) | 24 | 8 |
| `POSTGRES_SHARED_BUFFERS` | `1GB` | `512MB` |
| `POSTGRES_EFFECTIVE_CACHE_SIZE` | `3GB` | `1536MB` |
| `REDIS_MAXMEMORY` | `512mb` | `256mb` |

Each PHP-FPM worker keeps one database connection (`DB_PERSISTENT`, on in
the app container; [LOAD_TEST.md](LOAD_TEST.md)): `PHP_FPM_MAX_CHILDREN`,
plus the queue worker, the scheduler, the ops jobs and GlitchTip, stays
below PostgreSQL's `max_connections=100`.

Disk: the database, four local dumps per database, about 1.1 GB of images
per release, container logs capped at 100 MB per container. The disk check
alerts at 80 % ([RUNBOOK.md](RUNBOOK.md) §6).

After changing a setting: `./dc.sh up -d` recreates only the services
whose settings changed.
