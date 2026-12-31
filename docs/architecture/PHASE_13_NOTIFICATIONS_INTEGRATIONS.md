# Phase 13 — Notifications & Integrations

Status: **implemented (Phase 13).** D1–D19 were approved as documented;
§24 describes what was built, the one deviation from the text of D15, and
the verification. §1–§23 are the audit / design as approved (verified in
the repository at `5ab6614`).

Requirement sources, in order of authority: the official decisions in
`MASTER_ARCHITECTURE.md` §8 (D1–D7), the master specification (§7 stack,
§39 notifications, §62 Phase 13 — see the note below), `IMPLEMENTATION_PLAN.md`
Phase 13, the phase designs that deferred work here
(`CUSTOMER_MOBILE_APP.md` C2 / §15, `ORGANIZATION_MOBILE_APP.md` R8 / G5,
`SUBSCRIPTION_SAAS.md` §2 / §13, `DATABASE_DESIGN.md` §14), and
`BUSINESS_RULES.md`.

> **Note on the master specification.** It is not stored in the repository
> (the docs cite it as "spec §nn"). This audit used the copy supplied with
> the Phase 0 prompt. The passages it relies on are quoted here so the
> document stands on its own:
>
> - **§39 Notifications** — "Implement notification architecture. Events:
>   new order, order accepted, order rejected, pickup scheduled, carpet
>   received, measurement completed, final price available, washing started,
>   drying started, order ready, delivery started, order completed, payment
>   received, subscription expiring, subscription expired. Use push
>   notifications. Store notification history."
> - **§7 Stack** — backend "Laravel Queue, Laravel Scheduler, Laravel
>   Notifications, Laravel Events/Listeners where appropriate"; mobile
>   "Firebase Cloud Messaging".
> - **§62 Phase 13** — "Implement: FCM, email where needed, storage, maps,
>   payment integration architecture."
> - **§60 Environment** — document "mail, firebase, maps, payment provider".

---

## 1. Baseline

| Item | Value |
|---|---|
| Branch / commit | `claude/awesome-maxwell-eas2nn` at `5ab6614` (Phase 12 design `44f06b8`), clean tree |
| Backend | 618 tests / 16,821 assertions; Pint clean |
| API | 130 routes = 130 OpenAPI operations |
| Database | 30 migrations, 0 pending (PostgreSQL 16) |
| Mutation (Phase 12) | 41 / 41 killed |
| Web | 75 Vitest, 18 Playwright (axe WCAG 2.1 AA), live 28 / 28 |
| Docker | default 7 services; `--profile web` 8 healthy; `/up` 200; `infra:check` 5 / 5 |

## 2. Repository Audit

Searched the whole repository (backend, frontend, both Flutter apps, the
shared package, Docker, docs; vendor / node_modules / build output
excluded) for: mail, smtp, telegram, sms, firebase, fcm, apns, notification,
webhook, payment, gateway, invoice, renewal, subscription, queue, job,
event, listener, provider, integration, device token, Payme / Click / Uzum,
Twilio / Eskiz / PlayMobile / OneSignal.

| Term | Found in code | What it is |
|---|---|---|
| notification | `Customer\NotificationController`, `CustomerNotificationResource`, the customer app's `features/notifications`, `User` uses `Notifiable` | a **derived** feed (below); `Notifiable` is the framework default, never used |
| firebase / fcm | only `.env` / `.env.example`: `FIREBASE_CREDENTIALS_PATH=` (blank, "used starting Phase 13") | nothing else — no SDK, no config, no `google-services.json` |
| mail / smtp / mailgun / postmark / ses | framework default `config/mail.php`, `config/services.php`; `MAIL_MAILER=log` everywhere | no Mailable, no mail sent anywhere |
| telegram / sms / apns / device token / webhook | none (webhook only as a framework logging option; "SMS" only in customer-app copy explaining phone changes need OTP later) | — |
| payment / gateway / Payme / Click | `PAYMENT_DRIVER=manual` in env files; comments "no gateway (D3)"; "Payme / Click" only in env comments and in the customer app's payment copy | **no gateway abstraction, and `PAYMENT_DRIVER` is read by no code** |
| invoice | a test fixture string only | nothing |
| renewal | subscription renewal by a **manually recorded** payment (`SubscriptionLifecycle::pay`); organization-app copy | no automatic renewal |
| queue / job | Redis queue, `queue` container (`queue:work --tries=3`), `jobs` / `job_batches` / `failed_jobs` tables, one job (`RecordQueueHeartbeat`) | infrastructure only |
| event / listener | `Events/Auth/*` (login, logout, registration, password change, login failure) → `LogSecurityEvent`; `CheckCriticalDependencies` | security logging only — **no business events** |
| scheduler | `infrastructure-heartbeat` (every minute), `sanctum:prune-expired` (daily), `subscriptions:sync` (hourly) | — |

## 3. Existing Notification Infrastructure

| Capability | Exists? | Detail |
|---|---|---|
| Laravel Notification classes / channels | **No** | none defined |
| `notifications` table / model | **No** | planned for Phase 13 in `DATABASE_DESIGN.md` §14 |
| Customer feed | **Yes (derived)** | `GET customer/notifications` (Phase 8, G4): the customer's own orders' `order_status_histories` rows, newest first, customer-safe fields (no actors; a note only as a cancellation / rejection reason; `final_total` only on price events) |
| Organization feed | **Yes (derived)** | `GET organization/activity` (Phase 9, G5, `orders.view`): the factory's order history, `actor=customer` filter |
| Read / unread | **Device-local only** | the customer app keeps a "last seen id" in local storage; the tab badge counts newer items; no server read state; the organization app has none |
| Push (FCM / APNs) | **No** | no Firebase project, no SDK in either app, no device-token storage |
| Deep links | **Yes** | both apps use go_router paths (`/orders/:id`), documented as "ready for push payloads in Phase 13" |
| Notification settings / preferences | **No** | no requirement found |
| Email / SMS / Telegram | **No** | D4: no SMS dependency; no documented email flow |

Both derived feeds are documented as placeholders: "push delivery and stored
read state are Phase 13" (`NotificationController`), "Phase 13: FCM + stored
notifications with server read state replace the data source behind the
same repository interface" (`CUSTOMER_MOBILE_APP.md` §15), "push is Phase 13"
(`ActivityController`, `ORGANIZATION_MOBILE_APP.md` R8).

## 4. Existing Integration Infrastructure

| Integration | Provider | Configuration | Credentials | Implementation | Test transport |
|---|---|---|---|---|---|
| Email | none | framework `config/mail.php`; `MAIL_MAILER=log` (compose, env files) | none | none | `log` mailer |
| Telegram | none | none | none | none | — |
| SMS / OTP | none (D4: "no external SMS dependency, not even for development") | none | none | `phone_verified_at` column only; `AUTHENTICATION.md` §8 plans a `VerificationCodeSender` contract | — |
| Push | none | `FIREBASE_CREDENTIALS_PATH=` placeholder | none; no Firebase project; application ids `uz.carpetplatform.customer` / `.organization` | none | — |
| Payments | manual only (D3) | `PAYMENT_DRIVER=manual`, unused | none | `RecordPayment` / `RecordRefund` (orders), `SubscriptionLifecycle::pay` (subscriptions) record money already received | — |
| Object storage (D5) | MinIO (dev), R2-compatible (prod) | Laravel `s3` disk (`AWS_ENDPOINT`, path-style) | env only | `SingleFileCollection`: private bucket, 30-minute signed URLs, audited | MinIO in Docker; `infra:check` round-trip |
| Maps (D6) | OpenStreetMap raster tiles via `flutter_map` | `MAP_TILE_URL` build define; default public OSM (dev only) | none | backend stores coordinates only; nearby search in SQL | — |

Known open items carried into Phase 13 by earlier checkpoints:

- **Storage.** Signed URLs are generated against the internal endpoint
  (`http://minio:9000`), so previews of logos, avatars and receipts cannot
  load in a browser or device against the dev stack (PROJECT_STATE, Phase 10
  and 11 known issues). Replacing the host after signing would break the
  SigV4 signature; the fix is signing with a client configured for the
  public endpoint.
- **Maps.** "Public OSM tiles are for development; production needs
  `MAP_TILE_URL`" — the production tile provider is an open decision
  (Phase 8 C4).

## 5. Subscription Events

| Moment | How it exists today | Laravel event? |
|---|---|---|
| Plan assigned / changed | `SubscriptionLifecycle::assign` → audit `subscription.assigned` / `subscription.plan_changed` | no |
| Payment recorded (renewal) | `SubscriptionLifecycle::pay` → `subscription_payments` row + audit `subscription_payment.recorded`, `subscription.renewed` | no |
| Cancelled | `SubscriptionLifecycle::cancel` → audit `subscription.cancelled` | no |
| Past due / expired / cancelled at period end | computed from dates on every request (`Entitlements::resolve`); persisted hourly by `subscriptions:sync`, which audits `subscription.status_changed` `{from, to}` | no |
| **Expiring soon** | **does not exist** — no state, no scheduled check, no threshold anywhere | no |

## 5a. Business event map (all domains)

"Service" = a domain action class; "history" = an `order_status_histories`
row (append-only, written in the same transaction); "audit" = an
`audit_logs` action.

| Event | Service | History | Audit | Laravel event |
|---|---|---|---|---|
| Factory created / suspended / activated | `CreateFactoryWithOwner`, `ChangeFactoryStatus` | — | `factory.*` | no |
| Owner created / suspended | `StaffAccounts` | — | `owner.*` | no |
| Employee created / suspended | `StaffAccounts` | — | `employee.*` | no |
| Customer created (factory record) | `ManageFactoryCustomer` | — | `customer.created` | no |
| Customer registered (app account) | `RegisterCustomer` | — | — | **yes** (`UserRegistered`, security log only) |
| Order created | `CreateOrder` | `event: created` (→ pending) | `order.created` | no |
| Accepted / rejected / pickup / received / measuring / washing / drying / ready / delivering / completed / cancelled | `ChangeOrderStatus` | one row per transition | `order.status_changed` | no |
| Measurement recorded (per item) | `RecordMeasurement` | — | `order.measurement_recorded` | no |
| Final price available | `FinalizeOrderPricing` | `event: final_priced` (measuring → measuring) | `order.final_priced` | no |
| Final price confirmed / declined | `OrderWorkflow` | `final_price_confirmed` / `final_price_declined` | `order.final_confirmed` | no |
| Order payment received / refund | `RecordPayment` / `RecordRefund` | — | `payment.recorded` / `payment.refunded` | no |
| Subscription events | §5 | — | §5 | no |

Consequences: every §39 order event has a durable, transactional source row
(history or audit) that can serve as an **idempotency key**; nothing is
dispatched after commit today; 29 domain classes use `DB::transaction` while
every queue connection has `after_commit => false` (§15 C9).

## 6. Payment Infrastructure

- Order payments: `payments` ledger (type payment / refund; methods cash,
  card, bank transfer, online; statuses pending / completed / failed /
  cancelled — only `completed` is ever written), recorded by staff after the
  money arrived.
- Subscription payments: `subscription_payments`, append-only, recorded by
  the Super Admin; plan snapshot since Phase 12.
- **No gateway, no abstraction, no callback / webhook route, no signature
  verification, no payment initiation, no customer-side payment.** D3
  requires "a clean payment gateway abstraction … The first (and for now
  only) implementation records internal/manual payments
  (`PAYMENT_DRIVER=manual`)" — the abstraction was never built and the
  variable is unused (§15 C2).
- No provider has been chosen; no merchant account or credentials exist;
  no business rule defines online payment (who pays what online — the
  customer an order, or the factory its subscription —, when an online
  payment is final, refunds through the provider, fees).

## 7. Invoice Infrastructure

None: no model, number sequence, PDF generation or legal format.
`BUSINESS_RULES.md` mentions "invoice" only to say the estimate is never an
invoice. No accounting, tax or legal invoice rule exists in any document
(`SUBSCRIPTION_SAAS.md` lists invoices only as "not Phase 11").

## 8. Automatic Renewal Infrastructure

Renewal today = a manually recorded payment extends the term by one billing
interval (D2 of Phase 11). There is a scheduler and a grace period, but **no
stored payment method, no authorization / recurring-charge capability, no
provider** — automatic charging is impossible without a gateway that
supports recurring payments and without rules for retries and failures.

## 9. Mobile Infrastructure

| | Customer app | Organization app |
|---|---|---|
| Notification screen | yes — tab 4 "Bildirishnomalar" over `customer/notifications` | "Faoliyat" (activity) screen over `organization/activity` |
| Unread badge | yes — device-local last-seen marker | no |
| Server read state | no | no |
| Push SDK (`firebase_core` / `firebase_messaging`) | no | no |
| Local notifications | no | no |
| Device registration | no | no |
| Deep links | `/orders/:id` etc. (go_router) | `/orders/:id` etc. (go_router, permission-guarded) |
| Background / foreground message handling | no | no |
| Android `POST_NOTIFICATIONS` permission | not declared | not declared |
| Architecture | repository → Riverpod provider → screen; `NotificationRepository` is the swap point (§15) | same pattern |

Environment: Flutter SDK and Android SDK are installed here (release APKs
were built in Phases 8–11); there is no device / emulator, no Firebase
project, no `google-services.json`, and no iOS toolchain — so push can be
built and unit-tested here, but **real delivery cannot be verified in this
environment** without a Firebase project and a device.

## 10. Queue Infrastructure

- Redis queue (`QUEUE_CONNECTION=redis`), one worker container
  (`queue:work --tries=3 --sleep=3`, health check), `retry_after` 90 s,
  failed jobs stored in `failed_jobs` (`database-uuids`; 0 rows).
- Scheduler container running `schedule:work` (hourly `subscriptions:sync`).
- `infra:check` proves the queue by processing a probe job.
- `after_commit => false` on every connection.

Notification delivery should be **asynchronous on this queue** (no new queue
system): a push provider call must never run inside a request's database
transaction or slow down a status change.

## 11. Database Audit

Existing tables that help: `order_status_histories` (idempotent source for
order events), `audit_logs` (payment / subscription sources), `users`
(recipients; `status`), `employees` + `employee_permissions` (who at a
factory may see orders), `customer_profiles.preferred_locale` (customer
language), `personal_access_tokens` (device sessions), `failed_jobs`.

No existing table can hold notifications or device tokens. Candidates:

| Structure | Needed? | Why / reuse | Tenant relation | Indexes | Retention | Privacy |
|---|---|---|---|---|---|---|
| `notifications` | **yes** (§39 "store notification history"; planned in DATABASE_DESIGN §14) | Laravel's database-channel shape (`id` uuid, notifiable, `type`, `data`, `read_at`) plus `factory_id` (nullable for platform-level) and a `source_key` | `factory_id` of the event; recipient = one user | `(notifiable_id, read_at, created_at)`, unique `(notifiable_id, source_key)` for idempotency, `factory_id` | decision D9 | `data` holds identifiers + the minimum the text needs (order number, status, amount for the customer's own order) — no phones, addresses or other customers |
| `device_tokens` | **yes** for FCM | nothing existing fits | per **user** (not factory) | unique `token`; `user_id` | removed on logout / session revoke / FCM "unregistered"; stale after N days (D9) | the token is a credential-like secret: never logged, never returned in full |
| `notification_deliveries` | optional | per-device attempt log; `failed_jobs` + a status on the notification may suffice | via notification | `(notification_id)` | short | none beyond the notification |
| `webhook_events`, `payment_transactions` | only with a real gateway (D10) | — | — | — | — | — |
| `invoices` | no (D11) | — | — | — | — | — |
| `integration_credentials` | **no** | secrets stay in environment / files (spec §60, D7 precedent) — never in the database | — | — | — | — |

## 12. API Audit

Existing: `GET customer/notifications` (derived feed), `GET
organization/activity` (derived feed). Missing for §39:

| Missing API | Purpose |
|---|---|
| `GET notifications` (+ `unread_count`) | the signed-in user's stored notifications, any role |
| `POST notifications/{id}/read`, `POST notifications/read-all` | server read state |
| `POST devices` / `DELETE devices/{token}` | register / remove an FCM token for the current session |

Not needed without a gateway / invoices / renewal: payment callbacks,
webhooks, invoice or renewal endpoints. Existing endpoints stay unchanged.

## 13. Super Admin Audit

The spec's Super Admin sections (§45, §47, §52) require no notification or
integration screens. Phase 12 deferred "notifications" and "system
settings" (D5 there). Possible additions — delivery health (failed pushes),
notification log, integration status — have no requirement; recommended
deferred (D14). The platform audit log already shows every administrative
action. No Super Admin recipient appears in §39.

## 14. Deferred Functionality

| Feature | Where mentioned | Current status | Phase 13? | Reason |
|---|---|---|---|---|
| Push notifications (FCM) + stored history | spec §7, §39, §62; IMPLEMENTATION_PLAN 13; CUSTOMER_MOBILE_APP C2 / §15; ORGANIZATION_MOBILE_APP R8; DATABASE_DESIGN §14 | derived feeds, no push | **yes** | the phase's core requirement |
| Email "where needed" | spec §62; IMPLEMENTATION_PLAN 13; AUTHENTICATION §8 | log mailer, no mail | **no flow identified** (D13) | no document names a flow that needs email; password reset by email was never approved (D4 / Phase 4 "no email flow") |
| Storage finalization | spec §62; IMPLEMENTATION_PLAN 13; PROJECT_STATE known issues | works; dev signed URLs carry the internal host | **yes (small)** | listed for Phase 13; config-level fix (D15) |
| Maps finalization | spec §62; IMPLEMENTATION_PLAN 13; Phase 8 C4 | OSM dev tiles; production provider open | **decision only** | the provider choice is the owner's (D16); no code needed |
| Payment integration architecture | spec §62; D3; IMPLEMENTATION_PLAN 13 | manual only; abstraction missing | **architecture yes, provider no** (D10) | D3 requires the abstraction; no provider / credentials / rules exist |
| Payment gateway (Payme, Click, …) | D3; SUBSCRIPTION_SAAS §2 (S10) / §13; CUSTOMER_MOBILE_APP; env comments | none | **no** — until a provider is chosen | D3: "no specific gateway is integrated yet"; spec says "architecture" |
| Invoices | SUBSCRIPTION_SAAS §13 | none | **no** (D11) | no legal / accounting rule anywhere |
| Automatic renewal | SUBSCRIPTION_SAAS §13; IMPLEMENTATION_PLAN 11 | manual renewal | **no** (D12) | needs a recurring-capable gateway and rules |
| OTP / SMS | D4; AUTHENTICATION §8; CUSTOMER_MANAGEMENT D4 | none | **no** | D4 |
| Password reset (email) | AUTHENTICATION §8; CUSTOMER_MOBILE_APP C6 | none | **no** (D13) | not approved; D4 |
| Branch limits, promotions, advanced CRM, API access, storage limits | spec §41, §43; SUBSCRIPTION_SAAS §2 / §13 | no module | **no** | no underlying module; not integrations |
| Reviews | spec §40; DATABASE_DESIGN §14 | none | **no** | not notifications / integrations |
| XLSX / PDF exports | SUBSCRIPTION_SAAS X5 / D6 | CSV only (Excel since 31 December 2026) | **no** | no format specified |
| Subscription-state filter (admin) | SUPER_ADMIN_WEB D7 | deferred | **no** | admin UX, not Phase 13 |
| Revenue / profit / MRR | SUPER_ADMIN_WEB D6 | not reported | **no** | no recognition rule |
| 2FA for Super Admin | SUPER_ADMIN_WEB §4 | none | **no** | noted as a Phase 14 (security audit) candidate |
| Telegram / WhatsApp contact fields | PROJECT_STATE Phase 8 decisions | none | **no** | profile data, not an integration; still undecided |
| Marketplace commission | spec §46; SUBSCRIPTION_SAAS | none | **no** | later phase by the spec |

## 15. Contradictions

| ID | Requirement | Current implementation | Problem | Proposed resolution |
|---|---|---|---|---|
| C1 | IMPLEMENTATION_PLAN 13 "payment gateway integration (per D3/D4)"; `.env.example` "wired up in Phase 13"; SUBSCRIPTION_SAAS "gateways Phase 13" | manual only | D3 says no gateway is chosen and the spec's Phase 13 says "payment integration **architecture**"; there is no provider, merchant account, credential or online-payment rule | Phase 13 builds the **abstraction** (D3) only; a concrete provider is a later, separately approved step (D10). Correct the env comments |
| C2 | D3: "build a clean payment gateway abstraction", driver `PAYMENT_DRIVER=manual` | no abstraction; `PAYMENT_DRIVER` read nowhere | an approved decision was never implemented | a `PaymentGateway` contract with the manual driver selected by `PAYMENT_DRIVER` (behaviour unchanged) — if D10 approves |
| C3 | §39 lists "measurement completed" and "final price available" separately | measurements are per item (audit only); the single completion moment is `final_priced` (measurement done **and** priced) | there is no separate "measurement completed" moment to notify | one notification on `final_priced` covers both, worded "measured — final price ready" (D5) |
| C4 | §39 "subscription expiring" | no expiring state, check or threshold | notification needs a rule nobody defined | a scheduled check with owner-approved thresholds (D6) |
| C5 | §7 "Firebase Cloud Messaging", §39 "use push" | no Firebase project, credentials or SDK; no device / iOS toolchain here | push can be built and tested with a fake transport, not delivered for real here | FCM behind a driver (`fcm` / `log` / `null`); real delivery verified once the owner supplies a Firebase project (D1) |
| C6 | MASTER_ARCHITECTURE: "backend stays locale-agnostic except for notification copy" | customers have `preferred_locale`; staff users have no language | a push text needs a language per recipient | store type + parameters; render the push text per device language registered with the token; in-app lists render on the client (D7) |
| C7 | CUSTOMER_MOBILE_APP §15: stored notifications "replace the data source behind the same repository"; "do not modify existing endpoints" (Phase 13 prompt) | `customer/notifications` returns derived history rows (their ids are history ids) | changing that endpoint's meaning breaks the Phase 8 contract | keep both derived feeds unchanged; add a new `GET notifications`; the apps switch repositories (D8) |
| C8 | SUBSCRIPTION_SAAS: "invoices, automatic renewal → D3 / Phase 13" | none | no legal rules for invoices; renewal needs recurring charging | defer both (D11, D12) |
| C9 | notifications must reflect committed data | 29 domain classes run in `DB::transaction`; queues `after_commit => false` | a queued notification could run before commit or for a rolled-back change | dispatch Phase 13 events / jobs **after commit** only (`ShouldDispatchAfterCommit` / `afterCommit()`), leaving the global setting unchanged |
| C10 | §62 "storage" (finalize) | dev signed URLs use `minio:9000` | previews fail against the dev stack | sign with a client for a public endpoint (`AWS_URL` / new `AWS_PUBLIC_ENDPOINT`), config-only (D15) |
| C11 | §62 "maps" (finalize); D6 "OSM + MapLibre" | `flutter_map` raster OSM; public tile server | public OSM is not for production traffic | owner picks a tile provider; no code change (D16) |
| C12 | §62 "email where needed" | no flow requires email | "where needed" names no flow | no email channel in Phase 13 unless the owner names a flow (D13) |
| C13 | §39 lists only fulfilment events | staff also need customer actions (new app order, price confirmed / declined, customer cancelled) — the organization feed already filters `actor=customer` | §39 "new order" is the only staff-directed item | matrix in §18 proposes staff notifications for customer actions (D4) |

## 16. Decisions

| # | Question | Recommendation |
|---|---|---|
| D1 | Push provider and credentials | FCM HTTP v1 for Android (iOS through FCM + APNs later, when an Apple account and toolchain exist). The owner creates **one Firebase project** with two Android apps (`uz.carpetplatform.customer`, `uz.carpetplatform.organization`) and supplies the service-account JSON path (`FIREBASE_CREDENTIALS_PATH`, secret file, never committed) and the two `google-services.json` files (kept out of the repo; builds work without them, push disabled) |
| D2 | Backend FCM client dependency | `google/auth` (service-account OAuth2) + Laravel's HTTP client for the v1 `messages:send` call — one small, Google-maintained package; alternative `kreait/laravel-firebase` (larger, full Firebase SDK) |
| D3 | Channels in Phase 13 | database (history) + push. No email, SMS or Telegram |
| D4 | Event → recipient matrix | §18 as proposed (customer: their own order's events; factory: owner + **active** employees holding `orders.view`; subscription notices: the owner only) |
| D5 | "Measurement completed" | merged into the `final_priced` notification (C3) |
| D6 | "Subscription expiring" rule | notify the owner **7 and 1 days** before the running term (trial or paid) ends, unless already cancelled-at-period-end or renewed; once per threshold per term; plus "expired" when `subscriptions:sync` persists `expired` |
| D7 | Notification language | stored as type + parameters; push text rendered per device (`locale` sent with the token, uz default); in-app lists rendered by the apps from type + parameters (both already localize statuses) |
| D8 | Existing derived feeds | keep `customer/notifications` and `organization/activity` unchanged; add `GET notifications`; no back-fill of past history into notifications (the derived feeds keep showing it) |
| D9 | Retention | notifications kept **12 months**, then pruned daily; device tokens removed on logout / session revocation / FCM `UNREGISTERED`, and after **60 days** unused |
| D10 | Payment integration | build the **gateway contract + manual driver** selected by `PAYMENT_DRIVER` (no behaviour change); no provider, callback, webhook or `payment_transactions` table until a provider and its rules are approved |
| D11 | Invoices | defer (no legal / accounting rules) |
| D12 | Automatic renewal | defer (no recurring-capable gateway) |
| D13 | Email | no email channel in Phase 13 (keep the `log` mailer) unless a flow is named |
| D14 | Super Admin web | no Phase 13 screens (delivery health / logs deferred) |
| D15 | Storage finalization | presign temporary URLs with a client configured for the public endpoint (`AWS_URL` if set), so dev and production previews work; config + one class |
| D16 | Maps | owner chooses the production tile provider (`MAP_TILE_URL`); no code change in Phase 13 |
| D17 | Mobile push behaviour | ask for notification permission after sign-in (Android 13+ `POST_NOTIFICATIONS`); foreground messages refresh the badge / list in-app (no system banner, no extra local-notifications package); taps open the deep link; token registered after login and deleted at logout |
| D18 | Suspended / blocked recipients | no notification rows or pushes for suspended users, inactive / suspended employees, or staff of a suspended factory; a blocked factory-customer still receives events of their existing orders (they can still view and cancel them) |
| D19 | Push content privacy | lock-screen text carries the order number, factory name (customer side) and the event; **no customer names, phones or addresses in staff pushes**; amounts only in the customer's own "final price" / "payment received" text |

## 17. Proposed Phase 13 Scope

### MUST HAVE

1. **Notification domain**: `notifications` table (history, server read
   state, idempotent per source × recipient, tenant-tagged) and
   `device_tokens`; Laravel database channel + a push channel.
2. **Business events after commit** from the existing actions (create,
   status change, final price, confirm / decline, order payment,
   subscription payment, sync-expired) and a scheduled
   `subscriptions:remind` (D6) — no change to the actions' rules or
   responses.
3. **Recipient resolution** per §18 with tenant isolation (D4, D18).
4. **Push delivery** on the Redis queue, FCM HTTP v1 driver + `log` / `null`
   drivers, retries with backoff, removal of dead tokens (D1, D2).
5. **APIs**: `GET notifications`, read / read-all, `POST` / `DELETE devices`
   (rate-limited; OpenAPI + docs).
6. **Mobile (both apps)**: FCM registration / removal, notification list on
   the new API with server read state and badge, deep links on tap,
   foreground refresh (D17); builds work without Firebase files.
7. **Retention** jobs (D9).
8. **Payment gateway contract + manual driver** wired to `PAYMENT_DRIVER`
   (D10) — no functional change.

### SHOULD HAVE

- Storage signed-URL fix for the public endpoint (D15).
- Environment documentation for mail, Firebase, maps, payment provider
  (spec §60), and corrected env comments (C1).

### DEFERRED

Concrete payment gateway, webhooks and payment transactions (until a
provider is approved); invoices; automatic renewal; email / SMS / Telegram
channels; OTP and password reset; notification preferences; Super Admin
notification / integration screens; iOS push (needs an Apple account and
toolchain); production map provider selection (owner decision); every
non-integration item of §14.

## 18. Proposed Architecture

```
Domain action (transaction) ──writes history / audit / ledger (as today)
        │ after commit
        ▼
Laravel event (OrderEventOccurred, OrderPaymentRecorded, SubscriptionEvent…)
        │ queued listener (Redis)
        ▼
NotificationDispatcher ── RecipientResolver (tenant-safe) ── notifications rows
        │                                                     (unique per source × user)
        ▼
Push job per recipient ── PushSender (fcm | log | null) ── device_tokens
```

- **Event → notification matrix (proposed, D4):**

| Event (§39 or C13) | Source (idempotency key) | Recipient | Channel | Tenant scope | Required by |
|---|---|---|---|---|---|
| New order (customer app) | history `created`, `actor_role=customer` | owner + employees with `orders.view` | push + history | factory | §39 "new order" |
| Order accepted / rejected | history → accepted / rejected | the order's customer (app account) | push + history | the customer's own order | §39 |
| Pickup scheduled | history → pickup | customer | push + history | own order | §39 |
| Carpet received | history → received | customer | push + history | own order | §39 |
| Measurement completed + final price available | history `final_priced` | customer | push + history | own order | §39 (C3) |
| Final price confirmed / declined by the customer | history `final_price_confirmed` / `declined` (customer actor) | owner + employees with `orders.view` | push + history | factory | C13 (org feed G5) |
| Washing / drying started, ready, delivery started, completed | history → washing / drying / ready / delivering / completed | customer | push + history | own order | §39 |
| Cancelled | history → cancelled | the other side (customer if staff cancelled; staff if the customer cancelled) | push + history | order | C13 |
| Payment received (order) | `payments` row id | customer | push + history | own order | §39 |
| Subscription expiring (7 d, 1 d) | term id + threshold | owner | push + history | factory | §39 (D6) |
| Subscription expired | audit `subscription.status_changed` → expired | owner | push + history | factory | §39 |
| Subscription payment recorded | `subscription_payments` id | owner | push + history | factory | proposed (informational) |

Walk-in orders without an app account produce no customer notifications
(there is no recipient). Customer notifications carry only the customer's
own order data; staff notifications only their own factory's; nothing
platform-level is sent to factories or customers.

- **Idempotency**: unique `(recipient, source_key)` (e.g.
  `order_status_history:123`, `payment:45`, `subscription:9:expiring:7`) —
  retries and duplicate events create nothing twice.
- **Transactions**: events dispatch after commit (C9); jobs are
  `ShouldQueue` with `tries` / backoff; a provider failure never affects the
  business action.
- **Payment contract** (D10): `PaymentGateway` interface (initiate,
  capabilities) with `ManualPaymentGateway` returning "not supported online";
  resolved from `PAYMENT_DRIVER`; existing recording code unchanged.

## 19. Security Model

- **Secrets**: `FIREBASE_CREDENTIALS_PATH` points to a file mounted at
  runtime (never committed, never in images, never logged); future provider
  keys the same way. `.env.example` documents names only.
- **Tenant isolation**: recipients are derived server-side from the event's
  order / factory (never from client input); staff recipients are
  re-checked (active membership + `orders.view`) at dispatch; the
  notifications API returns only the caller's own rows (the id alone is
  never enough — 404 for anyone else's).
- **Device tokens**: bound to the user and the Sanctum session; removed on
  logout, password change / reset and suspension (the existing "revoke all
  sessions" paths); a token registered by another user is re-assigned, not
  shared; tokens never returned or logged in full.
- **PII**: D19 for push text; notification `data` stores identifiers and the
  minimum for display; logs record notification ids, never token or text.
- **Retries / idempotency**: §18; failed jobs visible in `failed_jobs`.
- **Webhooks / payment callbacks**: none in Phase 13 (D10). When a provider
  is added: signature verification, replay protection (event id + time
  window), idempotent processing, no redirect targets from input.
- **SSRF**: the only outbound host is Google's FCM / OAuth endpoints (fixed
  in config, not user-controlled).

## 20. Testing Strategy

- **Backend feature tests**: every matrix row fires once with the right
  recipients; walk-in orders produce no customer notification; employees
  without `orders.view`, inactive / suspended users and suspended factories
  get nothing; cross-tenant: another factory's staff and other customers
  never receive or read a notification (404 on read); read / read-all;
  unread count; device register / re-assign / delete / logout removal;
  idempotency under duplicate events and job retries; after-commit (rolled
  back action → nothing); expiring thresholds and "once per threshold";
  retention pruning; rate limits; validation.
- **Push driver tests** with a fake HTTP transport: payload shape (no PII
  for staff), OAuth token use, retry on 5xx / 429, `UNREGISTERED` → token
  removed, provider down → business action unaffected.
- **Payment contract**: manual driver selected by config; unknown driver →
  explicit failure at boot; existing payment tests unchanged.
- **Mutation testing** over recipient resolution, tenant filters,
  idempotency keys, thresholds, read state, token cleanup, driver selection
  — target 100 % killed.
- **Mobile**: repository contract tests, list / unread / read / empty /
  error states, badge, deep-link routing from a message payload, token
  registration on login and removal on logout (fake messaging); full
  regressions of both apps; analyze; APK builds with and without Firebase
  files.
- **Regression**: all 618 backend tests, web 75 + 18 E2E unchanged.

## 21. Live Verification Strategy

Against Docker with `NOTIFICATIONS_PUSH_DRIVER=log` (no Firebase project
here): drive real flows through the API (customer order → accept → … →
complete, payment, final price confirm / decline, cancellation, subscription
payment, expiring / expired via `subscriptions:remind` / `sync` with a
dated term) and verify notification rows, recipients, read state, tenant
isolation (second factory, second customer), queued jobs processed and the
logged push payloads (content rules). With real FCM credentials provided
later: one end-to-end push to a registered Android device per app.

## 22. Risks

| Risk | Mitigation |
|---|---|
| No Firebase project / device here: real push unverified | drivers + fake transport tests; owner-run device check documented |
| Notification storms (every status change × every employee) | recipients limited by permission; one row per recipient per source; queue absorbs bursts |
| Pushes before commit or for rolled-back actions | after-commit dispatch (C9), tested |
| PII on lock screens | D19 content rules, tested on payloads |
| Stale / hijacked device tokens | session-bound tokens, removal on logout / revocation / unregistered |
| Queue backlog delaying pushes | existing worker; failed jobs visible; `infra:check` already covers the queue |
| Breaking Phase 8 / 9 clients | existing feeds untouched (D8) |
| Scope creep into gateways / invoices | D10–D12 explicit deferrals |

## 23. Open Questions

1. Approve the event → recipient matrix (§18), including customer-action
   notifications to staff and "subscription payment recorded" to owners?
2. Expiring thresholds — 7 and 1 days (D6)? Should employees with
   `subscription.view` also be told?
3. Who creates and owns the Firebase project, and will a service account
   and the two `google-services.json` files be provided (D1)?
4. Backend FCM dependency: `google/auth` or `kreait/laravel-firebase` (D2)?
5. Retention: 12 months for notifications, 60 days for unused tokens (D9)?
6. Payment: approve "contract + manual driver only" for Phase 13 (D10), and
   name the first provider for a later phase?
7. Is there any flow that needs email now (D13)?
8. Production map tile provider (D16) — can be decided independently.

---

## 24. As built (Phase 13 implementation)

### 24.1 Backend

| Area | Implementation |
|---|---|
| Schema | `notifications` + `device_tokens` (`DATABASE_DESIGN.md` §14d); one forward migration, 31 in total |
| Types | `App\Domain\Notifications\NotificationType` — exactly the 19 types of the §18 matrix, each with one `Audience` (customer / factory staff / factory owner) |
| Recipients | `RecipientResolver` — the order's customer account (active, role customer; walk-ins none); the owner + active, non-deleted employees holding `orders.view` of an **active** factory; the owner for subscription notices. Never from request input |
| Events | `OrderHistoryRecorded` (from `OrderStatusHistory::record`, the single writer of history), `OrderPaymentRecorded` (`RecordPayment`), `SubscriptionPaymentRecorded` (`SubscriptionLifecycle`) — all `ShouldDispatchAfterCommit`; the queued `PublishNotifications` listener also has `afterCommit = true` (two layers, each tested) |
| Mapping | `OrderNotifications::typeFor()` — `created` by a customer → `order.new`; `final_priced` → `order.final_priced` (D5); customer confirm / decline / cancel → staff types; factory moves → customer types; `measuring` / `pending` and staff-side confirmations → nothing |
| Idempotency | `NotificationPublisher` inserts with `insertOrIgnore` on unique (recipient, `source_key`); pushes are queued only for rows actually created |
| Push | `SendPushNotification` job per device (tries 5, backoff 30 s / 2 min / 10 min / 30 min; `afterCommit`). Drivers (`PUSH_DRIVER`): `fcm` — FCM HTTP v1 via `google/auth` service-account OAuth2 (token cached 50 min) and Laravel's HTTP client; `log` — notification id, type and a 12-character SHA-256 fingerprint of the token only; `null`. 404 / `UNREGISTERED` / invalid `message.token` → the device row is deleted; 429 / 5xx / connection errors → retried; other refusals fail the job (visible in `failed_jobs`) |
| Texts | `NotificationRenderer` + `lang/{uz,ru}/notifications.php`; the customer's `preferred_locale`, otherwise the device's registered locale, uz default. Push `data` = `notification_id`, `type`, `order_id` |
| Reminders | `subscriptions:remind` hourly (after `subscriptions:sync`): 7 and 1 days before a trialing / active term ends unless `cancel_at_period_end`; the nearest threshold only (a missed hour never sends a stale "7"); key per term end + threshold, so a renewed term is reminded again; `expired` once for expiries persisted in the last 48 h |
| Retention | `notifications:prune` daily: notifications > 12 months, devices unused > 60 days |
| API | `GET notifications`, `GET notifications/unread-count`, `POST notifications/{id}/read`, `POST notifications/read-all`, `POST devices`, `DELETE devices` (customers, owners, employees; admins 403). Existing `customer/notifications` and `organization/activity` unchanged |
| Devices | bound to the user **and** the Sanctum session (FK cascade) — logout, password change and suspension remove them; a token re-registered by another account moves to it; one device per session (a rotated token replaces the old one); the token value is never returned; `user_id` in the request is refused (422); 20 registrations / min per user |
| Payments | `PaymentGateway` contract + `ManualPaymentGateway` (`PAYMENT_DRIVER=manual`, the only driver): `supportsOnlinePayments() = false`, `initiate()` throws. Recording payments is unchanged. No provider, webhook, invoice or automatic charging |
| Storage | presigned URLs are signed for `AWS_PUBLIC_ENDPOINT` when set (see 24.3) |

### 24.2 Mobile

Both apps share `carpet_mobile_core` (`NotificationApi`, `PushMessaging`,
`FirebasePushMessaging`, `PushRegistrar`). Customer: the Xabarlar tab lists
stored notifications with server read state and the server unread badge.
Organization: a bell with the unread badge on Home opens `/notifications`.
Permission is asked after sign-in; the token is registered with the app
language, re-registered on rotation and language change, removed before
sign-out; foreground messages refresh; taps open `/orders/{id}` (or the
subscription screen). Builds apply the Google services Gradle plugin only
when `google-services.json` is present — without it push is off and
everything else works. Details: `docs/mobile/PUSH_NOTIFICATIONS.md`.

### 24.3 Deviation from the text of D15 (reported)

D15 said "presign with a client configured for the public endpoint
(`AWS_URL` if set)". In Laravel `AWS_URL` already means the base URL of
**unsigned** `Storage::url()` links (and `infra:check` probes storage
through it); reusing it would change those semantics. The same fix was
built with a new variable, `AWS_PUBLIC_ENDPOINT` (filesystems
`s3.temporary_url_endpoint`) — the alternative C10 listed. Empty = the
previous behaviour; Docker sets `http://localhost:9000`. Verified live:
signed URLs point at `localhost:9000`, fetch 200, `infra:check` 5/5.

### 24.4 Verification

- Backend: 42 notification / integration feature tests (matrix, recipients,
  exclusions, privacy, after-commit, idempotency, drivers, FCM responses,
  retries, dead tokens, locales, read state, devices, retention, reminders,
  signed URLs, payment contract, same-second ordering); full suite 660 green.
- Mutation testing: 78 mutants over resolver, mapping, publisher,
  reminders, renderer, job, FCM sender, log driver, API, devices, events,
  retention, storage and payments — **78 killed**.
- Live (Docker, `PUSH_DRIVER=log`): 32/32 checks — a real app order through
  pricing, confirmation and payment; the right recipients only; staff
  payloads without customer data; one push per device through the Redis
  queue worker, no tokens or texts in logs; cross-user reads 404; admin
  403; subscription payment → owner only; reminders idempotent; logout
  removes the session's devices; legacy feeds unchanged.
- Real FCM delivery is **environment-dependent** (Firebase project,
  service-account secret, `google-services.json`, a device): not available
  here, so it is verified through the faked FCM transport and the log driver.

