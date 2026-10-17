# Load test

Phase 16c (audit finding PF14): a first baseline of the API under load,
how to repeat it, and what it showed. It is a baseline, not a capacity
claim: the sandbox machine also ran the load generator, and the data set
was small.

## 1. Method

- **Stack:** the production stack of the smoke test
  ([`deploy/ci/smoke-test.sh`](../../deploy/ci/smoke-test.sh) with `KEEP=1`):
  the production images and settings, Caddy's TLS edge with its local CA,
  MinIO for S3, GlitchTip running (profile `errors`). Default sizing:
  `PHP_FPM_MAX_CHILDREN=24`, PostgreSQL `shared_buffers=1GB`.
- **Data:** the demo data (`DemoDataSeeder`, run once with `APP_ENV=local`
  in a one-off container) — one factory with five priced services, its
  owner and three employees, demo orders — plus 200 customers made through the
  registration action, each with a token
  ([`deploy/load/prepare.php`](../../deploy/load/prepare.php); it refuses any
  stack whose `APP_URL` is not a `.test` host).
- **Load** ([`deploy/load/api.js`](../../deploy/load/api.js), k6 2.3.0 in
  Docker, [`deploy/load/run.sh`](../../deploy/load/run.sh)), four scenarios
  at once, all through `https://api.carpet.test`:

  | Scenario | Rate | Requests |
  |---|---|---|
  | customers | stepped, see §2 | the signed-in app's reads: own orders (30 %), unread badge (25 %), profile, addresses, `auth/me` (15 % each) |
  | directory | 0.9 / s | public factory list and a factory with its prices |
  | orders | 1 / s | a customer places an order (with an idempotency key) |
  | staff | 4 / s | the organization app: orders, dashboard, customers, payments |

  Requests rotate over the accounts so that none reaches the API's own
  limit (120 a minute per user). Every request is tagged with its step.
- **Machine:** the sandbox VM — 4 vCPU, 15 GB RAM — running the stack, the
  load generator and an idle development stack together.

## 2. Results (17 October 2026)

**As configured** (`deploy/load/run.sh`, steps of 60 s after a 10 s ramp):

| Customers target | Completed (all scenarios) | Median | p95 | p99 | Errors | CPU: PHP-FPM / PostgreSQL |
|---|---|---|---|---|---|---|
| 25 / s | 29 / s | 47 ms | 102 ms | 155 ms | 0 | 71 % / 69 % |
| 50 / s | 54 / s | 58 ms | 139 ms | 208 ms | 0 | 127 % / 118 % |
| 100 / s | 82 / s | 6.6 s | 9.1 s | 9.2 s | 0 | 165 % / 156 % |
| 200 / s | 76 / s | 8.5 s | 9.0 s | 9.2 s | 0 | 161 % / 154 % |
| 300 / s | 83 / s | 7.7 s | 8.6 s | 8.8 s | 0 | 165 % / 160 % |

(100 % = one core.) Throughput levels off at **about 80 requests a
second**; beyond it requests wait in line (no errors, no timeouts, 25 164
iterations the generator could not start). All 22 678 checks passed, every
order was placed (201), no request was refused by a rate limit.

**What saturated first: PostgreSQL connections.** PostgreSQL counted
**23 532 new sessions** for 22 679 requests: PHP-FPM opens a new database
connection for every request (a process fork and a SCRAM password check
each time, and every new session warms its caches from scratch), which is
why PostgreSQL needed about as much CPU as PHP. As an experiment only —
not in the repository — the sandbox app container was switched to
persistent PDO connections (`PDO::ATTR_PERSISTENT`) and the test repeated
(steps of 45 s):

| Customers target | Completed | Median | p95 | p99 | Errors | CPU: PHP-FPM / PostgreSQL |
|---|---|---|---|---|---|---|
| 50 / s | 51 / s | 25 ms | 47 ms | 83 ms | 0 | 84 % / 23 % |
| 100 / s | 101 / s | 26 ms | 77 ms | 131 ms | 0 | 153 % / 41 % |
| 150 / s | 151 / s | 152 ms | 608 ms | 744 ms | 0 | 216 % / 60 % |
| 200 / s | 174 / s | 3.4 s | 3.8 s | 3.9 s | 0 | 227 % / 59 % |

70 PostgreSQL sessions in all; throughput about **170 requests a second**,
now limited by PHP CPU (about 13 ms per request). Persistent connections
are a decision for the owner (§3).

## 3. Findings

1. **One database connection per request** (above). Proposed: persistent
   connections for the `pgsql` connection (at most `PHP_FPM_MAX_CHILDREN`
   plus the queue and scheduler, well under `max_connections=100`), or
   PgBouncer. Either needs its own change and test pass.
2. **The public directory is limited per address, also when signed in.**
   `GET /factories`, `/factories/{id}` (and nearby) have no `auth`
   middleware, so the `api` limiter counts them per IP address — 60 a
   minute — even with a valid token. Customers behind one mobile carrier
   address (carrier-grade NAT) share those 60: busy hours could answer 429
   on the home screen. Proposed: key the limiter by the token's user when
   one is sent, by address otherwise. This is also why the test runs the
   directory at 0.9 a second (one generator address).
3. Small tables are read by sequential scans (PostgreSQL's choice at this
   size: users, customers, orders of a few hundred rows); repeat the test
   with production-sized data before reading anything into query plans.

## 4. Repeating it

From a copy of the repository on a machine with Docker, curl, openssl and
jq, ports 80 and 443 free. For the production server, **before its first
deploy** ([DEPLOYMENT.md](DEPLOYMENT.md) §6), in a directory of its own —
never `/srv/carpet`; the server has no repository credentials, so copy it
from the owner's computer:
`git archive HEAD | ssh deploy@<server> 'mkdir -p ~/carpet-load && tar -x -C ~/carpet-load'`.
The smoke test builds the images there (or, with `NO_BUILD=1
IMAGE_REGISTRY=… APP_VERSION=…`, uses released ones). In that directory:

```bash
KEEP=1 deploy/ci/smoke-test.sh            # prints the env file it keeps
# dc: docker compose -f docker-compose.prod.yml -f deploy/ci/docker-compose.ci.yml --env-file <that file>
dc run --rm --no-deps -e APP_ENV=local -e DEMO_USER_PASSWORD="$(openssl rand -hex 12)" \
  app php artisan db:seed --class=DemoDataSeeder --force
dc exec -T app php < deploy/load/prepare.php > tokens.json
dc exec -T caddy cat /data/caddy/pki/authorities/local/root.crt > caddy-root.crt
CA_FILE=caddy-root.crt deploy/load/run.sh tokens.json load-results/   # STEPS=25,50,100,200,300
dc down -v --remove-orphans && rm -rf secrets                          # what KEEP=1 left
```

`load-results/` holds the k6 output, `summary.json` (with p95 and errors
per step) and `stats.tsv` (CPU and memory of every container every 5 s);
keep it, then remove the copy of the repository and the built images
(`docker image rm` of the `local/carpet/*:smoke` images). Wait a minute
between two runs: the per-user limits count per minute.
