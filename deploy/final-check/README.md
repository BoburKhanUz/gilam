# Final System Check runner

The runner of the Final System Check's environments A1 and A2: plan in
[`FINAL_SYSTEM_CHECK_AUDIT.md`](../../docs/architecture/FINAL_SYSTEM_CHECK_AUDIT.md),
results in [`FINAL_SYSTEM_CHECK.md`](../../docs/architecture/FINAL_SYSTEM_CHECK.md).
It is a manual tool: CI does not run it. It never touches production, the
development database or a stack it did not create.

- **A1** (`a1.sh`, `fsc.js`): a throwaway database from the production seed
  only, its own API and queue worker containers on the development image,
  Redis prefix and MinIO bucket; the admin web (production build) and both
  Flutter apps (web release builds) served locally. Then the four journeys
  S0–S9 through the clients in Chromium: every step is checked on screen, in
  the API response the client received, and in SQL. At the end the ledgers:
  notifications per person, pushes per device, audit entries.
- **A2** (`a2-run.sh`, `a2.js`): `KEEP=1 deploy/ci/smoke-test.sh` on the
  production images, then the same chain as API calls through the TLS edge
  (Caddy's local CA), with SQL through the ops container. Afterwards the stack
  is removed as the smoke test removes it.

`fsc-lib.js` holds the shared helpers (SQL, API calls, TOTP, the Flutter
accessibility-tree helpers, the console-error sorting). `report.py` turns a
run's `results.json` into the tables of the report.

## Needs

- A1: the development stack running (`docker compose up -d`); Flutter
  (`FLUTTER_VERSION` in `.github/workflows/ci.yml`); the admin web's
  dependencies (`npm ci` in `frontend/`); a global Playwright with its
  Chromium, as for the web e2e (`npm install --global
  playwright@$PLAYWRIGHT_VERSION`, `playwright install chromium`;
  `PLAYWRIGHT_NODE_PATH` defaults to `npm root --global`); ports 8391, 3391,
  8392 and 8393 free.
- A2: what the smoke test needs (Docker with Compose v2, curl, openssl, jq;
  ports 80 and 443 free), Node, and no `secrets/` directory in the checkout.

## Run

```sh
# A1 (about 12 minutes)
deploy/final-check/a1.sh build                 # once per checkout: the web builds
run=$(deploy/final-check/a1.sh up | tail -1)
deploy/final-check/a1.sh check "$run"          # S0–S9; stops at the first failed step
deploy/final-check/a1.sh down "$run"           # removes everything the run created
python3 deploy/final-check/report.py "${FSC_OUT:-/tmp/carpet-final-check}/runs/$run/results.json"

# A2 (the image build, then about 4 minutes of smoke test and 2 of journey)
work=$(deploy/final-check/a2-run.sh up)
deploy/final-check/a2-run.sh journey "$work"   # prints its run directory (runs/a2-<id>)
deploy/final-check/a2-run.sh down "$work"
python3 deploy/final-check/report.py <the run directory>/results.json --api-only
```

Every run starts at S0 on a new database or a new stack. A run that stops is
removed (`down`) and repeated from S0, never resumed in the middle (the
`--only` and `--from` options of `check` are for developing a step).

## Outputs

Everything goes to `$FSC_OUT` (default `${TMPDIR:-/tmp}/carpet-final-check`),
outside the repository:

- `web/` holds the Flutter web builds;
- `runs/<run>/` holds:
  - `env` (the run's names and its credentials; mode 600, never printed) and `state.json`;
  - `results.json`: one entry per step, with its result and what the screen, the API and SQL showed;
  - `errors.json`: each client's console errors, sorted;
  - `statuses.json`: every API response the clients received;
  - `shots/`: a screenshot per step and client;
  - `logs/`: the API's and the servers' logs;
  - `fsc-output.txt`;
- `runs/a2-<id>/` holds the same for A2, plus the smoke test's log.

## Safety

- `fsc-lib.js` runs SQL only on a database named
  `carpet_platform_fsc_<digits>`; `a1.sh` creates and drops only that one.
- `a2-run.sh` touches only the Compose project `carpet-smoke`. It refuses to
  start while `secrets/` exists, because its `down` removes that directory.
- Accounts, phone numbers and data are made up for each run (`.invalid`
  addresses, phone numbers from the run id).
- Never point it at a real server: the journeys create factories, orders and
  payments.

## Behind a TLS-intercepting proxy

A machine whose outbound HTTPS goes through such a proxy (a sandbox) needs
two more settings:

- **`EXTRA_CA_FILE=<the proxy's CA, PEM>`:**
  - build the images with `a2-build.sh` first. It copies each Dockerfile with
    one CA step and saves the diffs. The images then trust that CA, so they
    are for that machine's check only and are never pushed;
  - `a2-run.sh up` then uses these images instead of building its own.
- **`CHROMIUM_PATH`**, when Playwright's own Chromium is not installed.

## When the product changes

The steps find screens by their Uzbek texts and accessible labels, the same
ones the apps' tests keep, so a changed text breaks the step that uses it:
fix the step, then run again from S0.

A step that meets a product problem records a finding and expects the
behaviour the check found; once the finding is fixed, the step is changed to
expect the fix. No step records a finding now. Two did in the first runs and
expect the fixes since:

- S3.4: C1, an employee who may add services (`orders.update`) gets the list
  of active services without `services.view`;
- S8.7: C2, the members of a suspended factory are refused with the code
  `factory_suspended` and the app tells them to contact the platform.

What the driver had to learn:

- the apps group money digits with a no-break space (U+00A0) in the
  accessibility tree, so `textLocator` also looks for that form;
- a screen that is already open keeps its data (C5), so the driver goes where
  a user would: the notification, the list, or the app reopened;
- `auth-login` allows five sign-ins a minute per account and address, so A2
  first waits out the smoke test's minute.
