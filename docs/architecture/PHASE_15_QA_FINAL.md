# Phase 15 — Testing & QA: as built

Status: **implemented; every approved gate passed locally** (§8). One item
needs the repository owner: GitHub Actions does not start any run in this
repository (§6, first item), so the new CI workflow has not yet run on
GitHub; each of its jobs was run here step for step.

Audit, findings QF1–QF11 and the decisions: [`PHASE_15_QA_AUDIT.md`](PHASE_15_QA_AUDIT.md).
This document records what was built, how it is verified and what remains.

Baseline: Phase 14 at `4a44b51`: 744 tests / 30,375 assertions, 136 API
routes, 31 migrations. Phase 15 adds one migration (`idempotency_keys`),
no route, and no business rule.

## 1. Findings → implementation

| # | Finding | Built | Verified by |
|---|---|---|---|
| QF1 (High) | A failed upload was reported as success, with a bogus path | `SingleFileCollection::store()` accepts only the exact path it asked for and turns any driver error into `DependencyUnavailable::storage()`. The answer is **503** `code: storage_unavailable` with `Retry-After: 30`, and nothing is recorded. A file stored before a failed database write is deleted. Replaced or cleared files are deleted after the commit, best effort: an unreachable store logs `media.orphaned_file` (path only). OpenAPI `StorageUnavailable` on the 4 upload operations | `StorageFailureTest` (8: broken disk, unreachable S3 endpoint, all 4 upload kinds, no leak of host / path / exception, recovery); `TransactionRollbackTest` (no orphan after a failed save); mutants SF1–SF6 |
| QF2 (Medium) | Order and payment writes could double on retry | An optional `Idempotency-Key` header (16–100 of `A-Za-z0-9_-`) on **only** customer order placement, staff order creation, order payments and Super Admin subscription payments (middleware `idempotent`). It claims the key and the write in one transaction (`idempotency_keys`, unique per user + operation + key; the CHECK constraints are in the migration). A replay returns the stored response with `Idempotent-Replayed: true`. A concurrent duplicate waits on the unique index, then replays, or gets 409 `idempotency_request_in_progress` after `IDEMPOTENCY_LOCK_TIMEOUT_MS`. The same key with a different body gets 422 `idempotency_key_reused`. A refused request writes nothing and frees the key. Kept 24 h (`idempotency:prune`, hourly). The apps reuse one key per form until it succeeds and show "still processing" / "safe to retry" texts; the web subscription-payment dialog carries a hidden key | `IdempotencyTest` (15), `IdempotencyConcurrencyTest` (storms of 8 real PHP processes on PostgreSQL, wait / 409, constraints), `TransactionRollbackTest` (a failed payment keeps no key); Flutter `idempotency_test`, `retry_test` (both apps); Vitest; mutants ID1–ID16; live replay in the clean environment (§7) |
| QF3 (Low) | E2E runs left data in the development database | `npm run e2e` = `e2e/run-isolated.sh`. Each run gets its own database `carpet_platform_e2e_<run>`, API container, Redis prefix and web server, all removed afterwards, also on failure or Ctrl-C. Playwright refuses to start without it. The old residue was removed after a backup (§7) | 26 / 26 on a throwaway database; nothing left behind (no container, no `carpet_platform_e2e_%` database) |
| QF4 (Medium) | Responses were never checked against the schemas | `Tests\Concerns\ValidatesOpenApi` (opis/json-schema, dev only) validates real responses against `openapi.yaml` (draft 2020-12) and reports undocumented fields. The `Error.code` enum was completed (4 codes). No runtime cost | `OpenApiResponseContractTest`: all 136 operations, error shapes, a replay, and a self-test that a wrong body fails |
| QF5 (Low) | Atomicity was not proven under failure | PL/pgSQL triggers created inside the test transaction fail one table's write. **Defect found and fixed:** customer order placement created the customer's factory record outside the order transaction, so a failed placement left an orphan record. It is now one transaction | `TransactionRollbackTest` (10: placement, manual order, final pricing, payment + paid amount, idempotent payment, refund, expense + receipt file, subscription payment, employee creation, notification failure never undoing the change) |
| QF6 (Low) | A Redis outage was a generic 500 | Only phpredis connection errors anywhere in the exception chain map to **503** `code: service_unavailable` with `Retry-After`. Every other failure stays 500. No host or connection detail in the body. OpenAPI `ServiceUnavailable` on all 136 operations | `RedisOutageTest` (4); `HealthCheckTest`; mutants DU1–DU3, RO1–RO2 |
| QF7 (Low) | List endpoints lacked regression guards | — (tests only) | `ListEndpointsTest`: 16 lists × pagination bounds, filters, sorting, Tashkent day boundaries, tenant isolation, empty states (7 tests, 3,897 assertions) |
| QF8 (Low) | UI test gaps | Web: `e2e/navigation.spec.ts`. Customer app: a screen tour. It found two layout overflows in Russian and at 320 dp: the order card's status / payment badges and the profile's "phone verified" label. Both now shrink with an ellipsis, with no visual change where they fit | Web 8 tests: refresh / direct URL, back / forward, 390 px with no horizontal scroll, logout in another tab, a session revoked or expired **on the server**, a stale form, an unreachable API with retry. Flutter `screen_tour_test` (17): 21 signed-in + 3 signed-out screens × uz / ru × phone / 360 / 320 dp; empty, failing-server, offline, loading, navigation |
| QF9 (Low) | Release builds fell back to the debug key | Both apps: without a complete `android/key.properties` (existing keystore) a release build stops with "Release signing is not configured"; never the debug key | Missing / incomplete / missing keystore → refused; release APKs signed with a throwaway key (deleted afterwards) inspected: backup off, cleartext off, not debuggable; static manifest test; CI job |
| QF10 (Medium) | No CI | `.github/workflows/ci.yml` + `.github/actions/backend-stack`. No secrets; §4 | Each job run locally (§4); actionlint clean; Laravel skeleton workflows in `backend/.github` removed (never read by GitHub, targeted `master` / SQLite) |
| QF11 | Informational | — | Unchanged: §6 |

## 2. Defects found during implementation

| Where | Defect | Fix |
|---|---|---|
| Customer order placement | Orphan factory customer record after a failed placement (QF5) | One transaction |
| Customer app | Overflow of the order card badges and the profile label in ru / at 320 dp (QF8) | Shrink with an ellipsis |
| `IdempotencyTest` | **Intermittent failure (about 1 in 8 runs).** `expires_at` is stored to the second while the test travelled from the running clock, so "24 h minus 1 s" could already be past the truncated expiry | The test freezes time at a whole second. 30 / 30 repeated runs and 5 full runs green; not hidden, not retried |
| Mutation coverage | 5 rules not pinned by any test (§5) | Tests added |
| `ApiExceptionRenderer` | Predis branch: dead code (Predis not installed, phpredis configured) | Removed |
| Phase 15 test files | Pint style drift had gone unnoticed | Formatted; CI now runs `pint --test` |

None of these was Critical or High.

## 3. Test coverage added

| Suite | Phase 14 | Phase 15 |
|---|---|---|
| Backend (PHPUnit, PostgreSQL) | 744 / 30,375 assertions | **796 / 35,697** |
| Web unit (Vitest) | 80 | **84** |
| Web e2e (Playwright + axe) | 18 | **26** (throwaway database) |
| Flutter core | 15 | **19** |
| Flutter customer | 78 (+1 live) | **99** (+1 live) |
| Flutter organization | 91 (+6 live) | **94** (+6 live) |
| Mutants (committed, re-runnable) | 51 (Phase 14 only) | **500** over Phases 5–15 |

New backend test files: `Storage/StorageFailureTest`,
`Idempotency/IdempotencyTest`, `Idempotency/IdempotencyConcurrencyTest`,
`Infrastructure/RedisOutageTest`, `Contract/OpenApiResponseContractTest`,
`Integrity/TransactionRollbackTest`, `Lists/ListEndpointsTest`,
`Platform/TokenLifetimeDefaultsTest`.

## 4. Continuous integration

`.github/workflows/ci.yml` runs on every push and pull request, plus
nightly and on demand. It uses no secrets: the compose defaults,
per-run generated credentials, and a release build that is only checked
to refuse.

| Job | Steps | Run here |
|---|---|---|
| Backend | image + PostgreSQL / Redis / MinIO from `docker-compose.yml`; Composer; key; Pint; migrate + seed + status on a fresh database; full suite; security / contract / docs / idempotency tests in random order | In the clean environment (§7): Pint 516 files clean, 32 migrations, 796 passed, random order 164 passed |
| Web | ESLint, tsc, Vitest, `next build` | Clean, 84 / 84, built |
| Web e2e | `npm run e2e` with Playwright 1.56.1 | 26 / 26 |
| Flutter × 3 | pub get, analyze, `dart format --set-exit-if-changed`, test | Clean, 19 / 99 / 94 |
| Android × 2 | debug APK; release build must stop with the signing message | Customer 177 MB, organization 175 MB; both releases refused |
| Security mutation | `php tests/Mutation/run.php` (nightly / on demand) | 500 / 500 (§5) |

## 5. Mutation testing

`backend/tests/Mutation/run.php` + `mutants.php` (committed; CI nightly).
How it works:
- Every earlier phase's mutants that still match the code (Phases 5–13:
  428; Phase 14: 50) and 28 new ones for QF1 / QF2 / QF6.
- Each test selection must pass unmutated first.
- A mutant that makes its tests hang counts as killed after a time limit;
  its whole process group is stopped.
- Files are restored after each mutant. A run that was killed outright is
  repaired by the next one (`.pending.json`).

- First consolidated run: **495 / 505** killed.
- Real gaps, fixed with tests:
  - P7-M37: the explicit "not offered by this factory" check. The
    composite key and the price lookup still refused the request, but
    the check itself was not pinned.
  - P12-T2: the token-lifetime defaults. Docker Compose sets both
    variables, so the config default had never been tested.
  - P14-TP10: IPv6 trusted-proxy masks above /32.
  - P9-Q50, P14-CO5: test selection and search text updated after later
    changes.
- Equivalent, documented in `mutants.php` and not run:
  - P6-M15: the column was redefined by a later migration.
  - P9-Q32, P9-Q35: already documented in Phase 9.
  - P10-F17: `to` carries the same rules.
  - P10-F94: the generated `remaining_amount` is 0 for cancelled orders.
  - P14-AU11: Phase 14.
- Final: **500 / 500 killed**; 6 equivalents documented. 28 Phase 5–13
  mutants target code that later phases rewrote and were not carried over.

## 6. Known limitations

- **GitHub Actions does not start runs in this repository.** Every push
  since the workflow was added produced a single `startup_failure` with no
  job. This includes a minimal probe workflow (one `echo`, no third-party
  action; added and removed again in `a0afd57` / `06b64b1`), so the cause is
  a repository or account setting rather than `ci.yml`. Likely causes are
  Actions disabled for the repository, or the account's Actions
  minutes / spending limit for private repositories. The setting cannot be
  read from this environment. **Owner action:** enable Actions (Settings →
  Actions) and check billing; the next push then runs `ci.yml`.
- The mutation job is nightly / on demand (about 1 hour); pull requests
  run the full suite instead.
- Live concurrency of idempotent writes is proven by the process-pool tests
  against PostgreSQL (real parallel PHP processes). The live check on the
  stack covers replay only, so no duplicate orders were written to the
  development data.
- QF11 items stand: development PHP-FPM pool sizing, no production backup
  automation, and the object store not covered by `pg_dump` (Phase 16).
- In this sandbox the Docker images need the egress proxy's CA (§7). This
  does not apply to ordinary environments or CI.

## 7. Verification runs

**Clean environment.** Steps:
1. Before: `pg_dump` of the development database, plus a row-count and
   content-hash fingerprint of every table and the MinIO files.
2. `docker compose --profile web down` without `-v`, so the volumes stay.
3. A fresh `git clone` of HEAD (`5aa7930`, no untracked file), as a
   separate compose project with new volumes. It follows README "Setup":
   `.env` from `.env.example` with new passwords, `composer install`,
   `key:generate`, `migrate --seed`, demo data.

In this sandbox the two images were built from the repository
Dockerfiles plus only the egress proxy's CA (the TLS-intercepting proxy;
no other difference, checked by `diff`).

Results:
- 8 / 8 services healthy; `/up` 200.
- 32 migrations, none pending.
- `infra:check` 5 / 5: database, Redis, a queue job round trip, the
  scheduler heartbeat, storage write / read / delete with anonymous read
  refused.
- **796 tests passed** in the clean clone; Pint clean; random order 164
  passed.
- Smoke flow 16 / 16:
  - Super Admin, customer, owner and employee sign in;
  - the customer places an order and its retry with the same key replays
    the same order;
  - the owner sees it, listed once;
  - logo upload to MinIO, and its signed URL serves the file;
  - an employee without `orders.view` is refused, and so is the owner on
    the admin API;
  - the web sign-in page answers.

Afterwards the disposable project and its volumes were removed and the
development stack was restarted on its own volumes. All 33 tables were
identical by row count and content hash. The one stored media object was
present; only MinIO's internal `.minio.sys` temp / usage files differed.

**Final gates** (development stack, after all changes):
- **Backend suite:** 5 full runs, 796 / 796 each: 3 in file order
  (147–157 s) and 2 in random order (seeds 15015, 777). No intermittent
  failure.
- **Pint:** clean (516 files).
- **Routes:** 136 routes = 136 OpenAPI operations; contract and docs tests
  green.
- **Live probes:** the Phase 14 audit probe **67 / 67** (4 roles, 43
  cross-tenant routes, mass assignment, attack uploads, bucket privacy,
  headers, limits) and the Phase 14 probe **56 / 56** (D1–D11, F13).
- **Web:** Vitest 84 / 84; tsc and ESLint clean; Playwright 26 / 26 on a
  throwaway database.
- **Flutter:** analyze clean; core 19, customer 99, organization 94.
- **Android:** debug APKs of both apps; both release builds refused
  without signing.
- **Docker:** 8 / 8 healthy; `/up` 200.

**E2E residue (QF3).** On 2026-10-01, after a `pg_dump` backup, the
development database was cleaned in one checked transaction of:
- 9 `E2E Wash …` factories with their 9 owners;
- 18 `E2E_T…` / `E2E_P…` plans;
- 14 subscriptions and 10 subscription payments;
- 2 notifications and 147 audit entries.

Each was verified to be a Playwright artifact, with no order, customer,
payment, service or employee depending on it. The "Live Wash" / LIVE
plans were kept.

## 8. Gate summary

| Gate | Result |
|---|---|
| Backend full suite, 3+ runs, no unexplained flakiness | 5 / 5 green (one test-timing flake found and fixed at its root, §2) |
| Pint | clean |
| Security regression | green (suite + random order) |
| Phase 14 probes | 67 / 67, 56 / 56 |
| OpenAPI | 136 / 136; real-response schema validation green |
| Web tests / Playwright on an isolated database | 84 / 84, 26 / 26 |
| Flutter analyze + tests | green (19 / 99 / 94) |
| Customer + organization APKs | built |
| Release signing guard | verified (refused without signing) |
| Idempotency concurrency, storage failure, Redis failure, rollback, lists | green |
| Mutation | 500 / 500 (6 documented equivalents) |
| Clean environment | green; development data unchanged |
| Docker | 8 / 8 healthy |
| CI on GitHub | **blocked by repository / account setting** (§6) |
