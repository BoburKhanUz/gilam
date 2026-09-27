# Carpet Platform — Project State

Living document. Update after every completed phase / major milestone.

## Current Phase

Phase 0 — Repository Audit & Architecture: **COMPLETED** (documentation).
Phase 1 — Infrastructure & Docker: **NOT STARTED** (pending decision
confirmation, see below).

## Completed Phases

### PHASE: 0
STATUS: COMPLETED
COMPLETED:
- Audited repository — confirmed empty/greenfield (no commits, no branches,
  no files).
- Authored `docs/architecture/MASTER_ARCHITECTURE.md`,
  `docs/business/BUSINESS_RULES.md`, `docs/database/DATABASE_DESIGN.md`,
  `docs/development/IMPLEMENTATION_PLAN.md`.
- Scaffolded root directory structure per the prompt's §6 layout.
FILES CREATED:
- docs/architecture/MASTER_ARCHITECTURE.md
- docs/business/BUSINESS_RULES.md
- docs/database/DATABASE_DESIGN.md
- docs/development/IMPLEMENTATION_PLAN.md
- docs/development/PROJECT_STATE.md (this file)
- README.md, .gitignore (root scaffolding)
- Empty directories: docker/{nginx,php,postgres,redis}, backend/, frontend/,
  mobile-app-customer/, mobile-app-organization/, docs/api/
FILES MODIFIED: none (greenfield)
DATABASE CHANGES: none yet
API CHANGES: none yet
TESTS: Passed: 0 / Failed: 0 (no code yet)
KNOWN ISSUES: none blocking
SECURITY NOTES: no code exists yet to audit; tenant-isolation and
authorization architecture decisions are documented in
MASTER_ARCHITECTURE.md §4 and §8 for implementation starting Phase 2/3.
NEXT PHASE: 1 — Infrastructure & Docker

## Pending Tasks / Blockers

Phase 1 can start immediately on defaults, but the following decisions from
`MASTER_ARCHITECTURE.md` §8 should be confirmed (or explicitly left as
default) before the phase they gate:

- D1 (tenant isolation model) — before Phase 3
- D2 (money storage precision) — before Phase 3
- D3 (payment gateway) — before Phase 13, non-blocking earlier
- D4 (SMS/OTP provider) — before Phase 8/13 if OTP is required for MVP
- D5 (object storage provider) — before Phase 1
- D6 (map provider) — informational only, no blocker
- D7 (Super Admin seed credentials) — before running seeders in Phase 3;
  requires the user to supply email/password via `.env`, never hard-coded

## Important Decisions Log

- 2026-09-27: Adopted single-database, shared-schema, `factory_id`-scoped
  multi-tenancy as the default architecture (D1), pending confirmation.
- 2026-09-27: Adopted `customer_profiles` as factory-scoped (not global)
  to satisfy strict cross-tenant customer-data isolation — documented as a
  deliberate deviation from the prompt's literal table list in
  `DATABASE_DESIGN.md` §11.
- 2026-09-27: Adopted cash-basis profit definition (`Revenue = collected
  payments`, not order value) as the default in `BUSINESS_RULES.md` §15,
  pending confirmation before Phase 10.

## Database State

No migrations exist yet. Schema is a Phase 0 proposal only
(`docs/database/DATABASE_DESIGN.md`).

## API State

No routes implemented yet. Conventions are documented
(`docs/architecture/MASTER_ARCHITECTURE.md` §6) for implementation in
Phase 2.
