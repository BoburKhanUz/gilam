# Backups and restore

Decision Q6: a database dump every 6 hours, encrypted and copied off the
host at once (RPO ≤ 6 h); service restored within 4 hours (RTO); 7 daily,
4 weekly and 6 monthly copies; a monthly restore drill; the owner holds
the decryption key. Everything runs in the `ops` container
(`docker/ops/`).

## 1. What is backed up

| Data | How | Where | Worst-case loss |
|---|---|---|---|
| PostgreSQL databases in `BACKUP_DATABASES` (`carpet`; add `glitchtip` once it runs) | `pg_dump` (custom format), encrypted with [age](https://age-encryption.org) to the owner's public key | the newest 4 on the host (`backups` volume) and, at once, the off-host bucket (`BACKUP_REMOTE`) | 6 hours |
| Media bucket (avatars, logos, expense receipts) | daily `rclone copy` to a second bucket; copy only — nothing is deleted there | `MEDIA_BACKUP_DESTINATION` | 1 day (plus the provider's own durability) |
| `.env.production`, `secrets/` | by the owner, once and after every change | the owner's password manager | — |

Not backed up, by design: Redis (cache, queue and locks — jobs still
waiting in the queue, such as unsent push notifications, are lost with
it), Caddy's certificates (issued again), images (in the registry),
container logs and the security log (lost with the server).

## 2. Schedule and retention

| Asia/Tashkent | Job |
|---|---|
| 00:05, 06:05, 12:05, 18:05 | `ops-backup` |
| 03:35 every day | `ops-media-backup` |
| every hour at :15 | `ops-disk-check` |
| 04:45 on the 1st | `ops-restore-drill` |

`deploy.sh` also runs `ops-backup` before every migration.

Off the host, under `BACKUP_REMOTE` (for example `offsite:carpet-backups`):

| Prefix | Content | Kept |
|---|---|---|
| `recent/` | every dump | 48 hours |
| `daily/` | the first dump of each day (UTC) | 7 days |
| `weekly/` | the first of each ISO week | 4 weeks |
| `monthly/` | the first of each month | 6 months |

A failed backup sends a Telegram alert and withholds the backup
heartbeat, so the external monitor alerts too ([MONITORING.md](MONITORING.md)).

The server holds a key that can write and delete in the backup bucket. If
the provider offers it, turn on **object versioning** for that bucket,
with old versions kept 30 days: a compromised server then cannot erase
the history.

## 3. Restoring

### 3.1 The decryption key

`ops-restore` needs the age private key at
`/srv/carpet/secrets/backup-age-identity.txt`. If it is not kept there,
put it there for the restore only:

```bash
sudo install -o root -g root -m 0400 carpet-backup-key.txt /srv/carpet/secrets/backup-age-identity.txt
# … restore …
sudo shred -u /srv/carpet/secrets/backup-age-identity.txt
```

The file may hold several keys, one per line (old and new, after a key
change: §5). Decryption happens before anything is dropped: with the wrong
key nothing changes.

### 3.2 Choosing the dump

| Dump | Option |
|---|---|
| the newest off-host | `--latest-remote` |
| the newest on this host | `--latest-local` (`./dc.sh exec ops ls -l /backups`) |
| an older one | `./dc.sh exec ops rclone lsf offsite:carpet-backups/daily` (or `weekly`, `monthly`), then `./dc.sh exec ops rclone copyto offsite:carpet-backups/daily/carpet-20261015.dump.age /backups/restore.dump.age` and `--source /backups/restore.dump.age` |
| the one a deploy took before migrating | the newest dump older than the deploy (`ls -l /backups`, or `recent/`) |

### 3.3 Restoring the live database

For lost or damaged data, a migration gone wrong, or a new server (§6).
Everything after the dump's time is lost, so first consider §3.4.

```bash
./dc.sh exec app php artisan down --retry=60   # the API answers 503 (Retry-After)
./dc.sh stop queue scheduler                   # nothing else writes
./dc.sh exec ops ops-backup                    # the current state, while it can still be read (may fail: carry on)
./dc.sh exec ops ops-restore --database carpet --latest-remote --target carpet --replace --owner carpet
./dc.sh start queue scheduler
./dc.sh exec app php artisan up
./dc.sh exec app php artisan infra:check
```

`--replace` drops the database first; `--owner carpet` makes the
application role the owner of the database and of every table, as
provisioning does (without it the application could not read the restored
tables). Sign in to the admin web and check a recent order afterwards.

### 3.4 Restoring into a separate database

To look at or copy back a few rows without touching live data:

```bash
./dc.sh exec ops ops-restore --database carpet --source /backups/restore.dump.age \
    --target carpet_inspect --compare-with carpet
./dc.sh exec ops psql -d carpet_inspect
./dc.sh exec ops psql -d postgres -c 'DROP DATABASE carpet_inspect WITH (FORCE)'
```

`--compare-with` reports whether the table set and the migrations match
and how many rows each side has. Drop the copy when done: it holds
personal data.

### 3.5 Media

The `MEDIA_BACKUP_*` key may only read the media bucket. To copy files
back, use a key that may write to it, typed in and never stored:

```bash
read -rs RCLONE_CONFIG_MEDIA_ACCESS_KEY_ID; read -rs RCLONE_CONFIG_MEDIA_SECRET_ACCESS_KEY
export RCLONE_CONFIG_MEDIA_ACCESS_KEY_ID RCLONE_CONFIG_MEDIA_SECRET_ACCESS_KEY
./dc.sh run --rm -e RCLONE_CONFIG_MEDIA_ACCESS_KEY_ID -e RCLONE_CONFIG_MEDIA_SECRET_ACCESS_KEY ops \
    rclone copy --s3-no-check-bucket offsite:carpet-media-copy/<path> media:<AWS_BUCKET>/<path>
```

Without `<path>` this copies everything back (for example into a new
bucket after a provider loss; then point the `AWS_*` settings at it and
run `./dc.sh up -d`). `rclone copy` never deletes at the destination.

## 4. Restore drills

**Automatic**, at 04:45 on the 1st, when the key is on the server: the
newest off-host dump is restored into `carpet_restore_drill`, compared with
the live database (same tables and migrations; row counts reported — they
differ a little because the live database moved on) and dropped. Telegram
receives `monthly restore drill OK in Ns: T tables, R rows restored (L in carpet)`
or `FAILED`.

**By hand**, when the key is not kept on the server (Telegram then says
`skipped`): put the key in place (§3.1), run
`./dc.sh exec ops ops-restore-drill`, remove the key.

Keep a line per drill (date, duration, result) in the alert group or the
owner's notes; the duration is the database part of the 4-hour target.

The CI smoke test restores a backup on every run: into a scratch database
with identical row counts, through the drill script, and over the live
database with `--owner` followed by a sign-in.

## 5. The backup key

- The public key (`BACKUP_AGE_RECIPIENT`) is on the server; the private
  key stays with the owner — in the password manager and one offline copy
  (printed or on a USB stick, somewhere safe). **Without it no backup can
  be read, and nobody can recover it.**
- A copy on the server (`secrets/backup-age-identity.txt`) lets the drill
  run on its own. Whoever controls the server can then also read old
  backups; they can read the live database anyway.
- Changing the key (a new key holder, yearly, or a suspected leak): make a
  new pair (`age-keygen`), set `BACKUP_AGE_RECIPIENT`, `./dc.sh up -d ops`,
  `./dc.sh exec ops ops-backup`. Keep the old private key until the last
  backup made with it has expired (6 months) — or, after a leak, delete
  those older backups once new ones exist.
- Lost private key: change the key at once as above. Older backups cannot
  be read; they expire on their own.

## 6. Disaster recovery: the server is lost

Target: service back within 4 hours, data as of the newest off-host dump.

1. A new VM: [DEPLOYMENT.md](DEPLOYMENT.md) §2, with `.env.production` and
   `secrets/` from the password manager — the **same `APP_KEY`**.
2. GitHub: the environment's `DEPLOY_HOST` and `DEPLOY_KNOWN_HOSTS`.
3. DNS: the `A` records to the new address (TTL 300 s). Caddy can obtain
   certificates only once the names point at the new server.
4. **Deploy** the release that was running (the last successful Deploy run
   or the Telegram "deployed" message). The new database is empty and
   migrated. If the deploy's HTTPS check fails because DNS has not reached
   everyone yet, run it again.
5. Restore the database: §3.3 with `--latest-remote` and the key from the
   password manager.
6. Media live at the storage provider and are not affected; if the
   provider was lost too, §3.5.
7. Check: `infra:check`, an admin sign-in, an app sign-in, the heartbeat
   monitor receiving pings, the first scheduled backup.
8. If the old server comes back, never start it with the same settings
   (two schedulers, two backup writers): wipe it.
