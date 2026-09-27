# Carpet Platform

Multi-tenant SaaS platform for carpet-washing factories: a Customer mobile
app, an Organization (owner/employee) mobile app, a Super Admin web app, and
a Laravel REST API that is the single source of truth for all business
logic, pricing, and financial calculations.

## Status

Greenfield project. Phase 0 (Repository Audit & Architecture) is complete —
see `docs/development/PROJECT_STATE.md` for current phase and
`docs/development/IMPLEMENTATION_PLAN.md` for the full phase-by-phase plan.
No application code exists yet; Phase 1 (Infrastructure & Docker) is next.

## Repository Layout

```
carpet-platform/ (this repo)
├── docker/                     # nginx, php, postgres, redis configs
├── backend/                    # Laravel 12 REST API (source of truth)
├── frontend/                   # Next.js Super Admin web app
├── mobile-app-customer/        # Flutter customer app
├── mobile-app-organization/    # Flutter owner/employee app
└── docs/
    ├── architecture/           # MASTER_ARCHITECTURE.md
    ├── business/                # BUSINESS_RULES.md
    ├── database/                 # DATABASE_DESIGN.md
    ├── api/                       # OpenAPI/endpoint docs (added per phase)
    └── development/                # IMPLEMENTATION_PLAN.md, PROJECT_STATE.md
```

## Where to Start Reading

1. `docs/architecture/MASTER_ARCHITECTURE.md` — system design, tech stack,
   multi-tenancy model, open decisions requiring confirmation.
2. `docs/business/BUSINESS_RULES.md` — pricing, money handling, order
   lifecycle, subscription rules.
3. `docs/database/DATABASE_DESIGN.md` — proposed schema.
4. `docs/development/IMPLEMENTATION_PLAN.md` — phase-by-phase plan and gates.
5. `docs/development/PROJECT_STATE.md` — current status, checkpoints,
   pending decisions.

## Setup

Docker-based local setup instructions will be added in Phase 1 alongside
`docker-compose.yml` and `.env.example`.
