# Final System Check — A1 and A2 (before the first deploy)

Status: **A1 and A2 done on 2026-10-18; D follows the first deploy (§9).**
Plan, scope and decisions F1–F4: [`FINAL_SYSTEM_CHECK_AUDIT.md`](FINAL_SYSTEM_CHECK_AUDIT.md).
Nothing in the product was changed for the check: no code, no
configuration, no data outside the check's own throwaway environments.
What the check found is reported here (§5); the owner's decisions are in §11.

**Result.** The four journeys of prompt §79.20 ran end to end on one
database, from the production seed, through their own clients (A1) and
again as API calls through the production images and the TLS edge (A2):

- **A1** (run `1792323984`): **54 steps — 52 passed, 2 findings, 0
  failed**, in 12 minutes. Every step agreed three ways: the screen, the
  API response the client received, and the database.
- **A2** (run `a2-1792323841`): the production smoke test **18 / 18**,
  then the same chain through `https://api.carpet.test`: **52 steps — 51
  passed, 1 finding (the same C1), 0 failed**; 316 responses at the edge,
  none 5xx; the only 429s were the rate-limit probe's own (X1: the 121st
  request in a minute).
- Of the 49 journey steps, **43 proven as built** (the two of P3 in the
  order the rules require), **3 as built differently by decision** (P1,
  P2, and the customer's "Pay" J2 as it exists: the factory records the
  payment) and **3 deferred by decision** (J1, J3, J4: not run, not
  counted as passed) — §2.
- Notifications reached exactly the right people, stored and pushed
  (26 = 13 + 5 + 4 + 4, nobody else); every write BUSINESS_RULES §19
  lists has its audit entry; the money matches the formula by hand (§6).
- **Findings C1–C7** (§5): none loses data or money, none is a security
  problem; one Medium (C1: an employee allowed to add services cannot
  see the list), five Low, one informational. C7 (a cancelled order
  shown as paid) was found afterwards, in a screenshot of the run (§3).
  Nothing was fixed in the check; the owner's decisions are in §11.
- Browser: **0 unexplained errors** in four clients; one known web-only
  Flutter focus error and C3 (§7).

## 1. What ran

| | A1 | A2 |
|---|---|---|
| Code | main `346405d` (the branch adds documents only) | the same, production images rebuilt from it |
| Stack | development images; a throwaway database `carpet_platform_fsc_<run>` with the **production seed** only (roles, permissions, one Super Admin with per-run credentials); its own API container, **queue worker** container (Redis queue), Redis prefix and MinIO bucket | `KEEP=1 deploy/ci/smoke-test.sh`: `docker-compose.prod.yml` as deployed (Caddy with its local CA, nginx, PHP-FPM, queue, scheduler, ops, PostgreSQL, Redis) plus MinIO for the S3 services |
| Settings as in production | two-factor **required** for the Super Admin; 120 requests a minute per user; `PUSH_DRIVER=log` (every push the queue worker would send is logged per device) | all of production's, `PUSH_DRIVER=log` |
| Clients | the Super Admin web (production build, `next start`) in Chromium at 1280 × 800; both Flutter apps as **web release builds** (`--no-web-resources-cdn`, `APP_ENV=development`, source maps) at 390 × 844 — owner and employee on two "phones", the customer on a third with the location granted | API calls through the TLS edge (`https://api.carpet.test`, Caddy's CA) |
| Driver | Playwright 1.56.1, Chromium 141, Flutter 3.47.5 builds; the Flutter accessibility tree | Node HTTPS client |
| Evidence per step | what the screen shows, the API response the client received (or a direct API read), an SQL query on the run's database | the API response, SQL through the ops container, the queue worker's and the edge's logs |
| Removed afterwards | containers, database, Redis keys, bucket, servers (`a1.sh down`) | `docker compose … down -v`, as the smoke test without `KEEP` |

The test devices: the web builds register no push device (Firebase is
not on the web), so each user also got one test device through
`POST devices`; the queue worker's `push.sent` log lines are matched to
them by fingerprint.

## 2. The journeys of prompt §79.20, step by step

Where each step of the audit's §3 was proven (A1 through the clients, A2
the same chain through the production edge). ✅ = proven on screen, API
and database; ◐ = built differently by decision, proven as built; ✗ =
deferred by decision (F1), not run and not counted as passed.

| Customer | | Proven in |
|---|---|---|
| Register | ✅ | S2.1 |
| Login | ✅ | S6.1 |
| Find nearby factory | ✅ | S2.2 |
| Select factory | ✅ | S2.3 |
| Select services | ✅ | S2.4 |
| Add carpet | ✅ | S2.4 |
| Upload photo | ✗ J1 | — |
| Enter estimated dimensions | ✅ | S2.4 |
| Calculate estimate | ✅ | S2.4, S2.5 |
| Create order | ✅ | S2.5, S6.3 |
| Track order | ✅ | S6.1, S6.2 |
| Receive final price | ✅ | S4.1, S4.2; declined: S6.4 |
| Pay | ◐ J2 | S5.2, S5.3 (recorded by the factory), S6.1, S6.2 |
| Complete | ✅ | S5.4, S6.1 |
| Review | ✗ J3 | — |

| Factory | | Proven in |
|---|---|---|
| Login | ✅ | S3.1 |
| Receive order | ✅ | S3.1 |
| Accept | ✅ | S3.2 |
| Receive carpet | ✅ | S3.2 |
| Measure | ✅ | S3.3, S3.6 |
| Calculate final amount | ✅ | S3.7 |
| Add services | ✅ P3 · C1 | S3.4–S3.6; refused after the final price: S3.7 |
| Add delivery | ✅ P3 · C4 | the customer's choice (S2.5); delivering: S5.4 |
| Receive payment | ✅ | S5.2, S5.3 |
| Update washing status | ✅ | S5.1 |
| Complete order | ✅ | S5.4 |

| Factory owner | | Proven in |
|---|---|---|
| Login | ✅ | S1.1 |
| Dashboard | ✅ | S1.1, S7.4 |
| Manage employees | ✅ | S1.4, S3.5, S7.10 |
| Manage prices | ✅ | S1.2, S7.8 |
| Manage services | ✅ | S1.2 |
| Manage customers | ✅ | S7.1, S7.2 |
| Manage expenses | ✅ | S7.3 |
| View revenue | ✅ | S7.5, S7.7 |
| View payments | ✅ | S7.6 |
| View outstanding balances | ✅ | S7.4, S7.1 |
| View profit | ✅ | S7.5 ("Natija") |
| View reports | ✅ | S7.5, S7.7 |
| Manage subscription | ◐ P1 | S7.9 |

| Super Admin | | Proven in |
|---|---|---|
| Login | ✅ | S0.1, S0.2, S8.1 |
| Dashboard | ✅ | S0.3, S8.2 |
| Create factory | ✅ | S0.5 |
| Create owner | ◐ P2 | S0.5 |
| Manage factories | ✅ | S8.7, S9.3 |
| Manage subscriptions | ✅ | S8.3 |
| Manage plans | ✅ | S0.4, S8.5 |
| View platform revenue | ✅ | S8.4 |
| View audit logs | ✅ | S8.6 |
| Manage platform settings | ✗ J4 | — |

Across the roles: notifications to exactly the right people, stored and
pushed (S9.5); an audit entry for every write BUSINESS_RULES §19 lists
(S9.6); uz ⇄ ru in each client (S9.1); an unreachable API and its
recovery (S9.2); another factory's owner refused with 404 (S9.3);
sign-out ending the sessions on the server (S9.4).

## 3. A1 — every step, with its evidence

Screen = what the driver read in the client; API = the response the client received (or a direct read); SQL = the run's database.

### S0 — Super Admin: two-factor, plan, factory

| Step | | Result | Screen | API | SQL |
|---|---|---|---|---|---|
| S0.1 | Super Admin signs in with the password; two-factor is required before anything else | ✅ pass | redirected to /security with the "required" notice | login 200; GET admin/dashboard 403 two_factor_setup_required | 1 Super Admin, two_factor_confirmed_at NULL |
| S0.2 | Two-factor set-up: key, first code, ten recovery codes | ✅ pass | QR code and key; 10 recovery codes once; status "Yoqilgan" | API sign-in now needs the challenge (202 → code → token) | two_factor_confirmed_at set; audit admin.two_factor_enabled |
| S0.3 | Dashboard of an empty platform | ✅ pass | dashboard renders | GET admin/dashboard 200, factories.total 0 | 0 factories, 0 subscription payments |
| S0.4 | Create a plan with a 14-day trial and every feature | ✅ pass | plan created (id 1), flash shown | GET admin/subscription-plans/{id}: FSC_START, 150 000 | subscription_plans: 150000, 14 trial days, {"exports":true,"analytics":true,"max_employees":5,"advanced_reports":true}; audit subscription_plan.created |
| S0.5 | Create the factory with its owner, coordinates and the trial plan (P2) | ✅ pass | factory 1 page, subscription "trialing" | GET admin/factories/{id}: active, owner phone | factory active at (41.311151, 69.279737); owner role factory_owner; subscription trialing on plan 1, 14 days; audit factory.created, owner.created, subscription.assigned |

### S1 — Owner sets up the factory

| Step | | Result | Screen | API | SQL |
|---|---|---|---|---|---|
| S1.1 | Owner signs in to the organization app; empty dashboard | ✅ pass | home: "Hozircha kutayotgan ish yoʻq", every status 0, money 0 soʻm | GET organization/context 200, GET organization/dashboard?period=today 200 | owner last_login_at set; a test push device registered by API |
| S1.2 | Manage services and prices: four services with their prices | ✅ pass | four services listed with their prices | 4 × POST organization/services 201 | services {"carpet":1,"stain":2,"antibac":3,"delivery":4}: main sqm 12 000, additional fixed 20 000, additional sqm 3 000, delivery fixed 15 000 (current prices); 8 service audit entries |
| S1.3 | Settings: accepting app orders, pickup and delivery on | ✅ pass | switches on | GET organization/settings 200 | accepts_orders, accepts_pickup, accepts_delivery true |
| S1.4 | Manage employees: an order worker with payments, a second one without | ✅ pass | two employees created | 2 × POST organization/employees 201 | employee A: customers.view, orders.measure, orders.status_update, orders.update, orders.view, payments.create, payments.view, pricing.view; employee B: orders.status_update, orders.view; a test push device each |

### S2 — Customer: register → nearby → order

| Step | | Result | Screen | API | SQL |
|---|---|---|---|---|---|
| S2.1 | Customer registers with a new phone (no SMS code: D4) and lands on home | ✅ pass | home: "Salom, Malika" | POST auth/register 201 (token issued) | users: role customer, active, phone not verified; one customer_profiles row; a test push device by API |
| S2.2 | Find nearby factory: the browser grants location, the new factory is listed with its distance | ✅ pass | home "Yaqin atrofdagi korxonalar": FSC Gilam Yuvish | GET factories/nearby 200: distance_km 0.7 | factory at (41.311151, 69.279737); great-circle distance 0.700 km |
| S2.3 | Select factory: its services and prices come from the API | ✅ pass | four services with their prices | GET factories/1 200: {"Gilam yuvish":12000,"Dogʻlarni ketkazish":20000,"Antibakterial ishlov":3000,"Yetkazib berish":15000} | the same current prices in service_prices |
| S2.4 | Select services, add a carpet with estimated dimensions, the server calculates the estimate | ✅ pass | Taxminiy hisob 92 000 soʻm | POST factories/1/estimate 200, total 92000 | stores nothing (no order rows yet) |
| S2.5 | Delivery to a new address (map), review, place the order | ✅ pass | review: delivery address, 72 000 + 20 000 + 15 000 = 107 000 soʻm; "Buyurtma yuborildi!" | POST customer/factories/1/orders 201 (GW-2026-000001) | order pending, source app, delivery to the snapshot address; items main:72000,additional:20000,delivery:15000; 1 history row; audit order.created; factory customer created (source app, linked); notifications order.new → users 2, 3, 4 (owner, A, B), pushes logged for their devices, none to the customer |

### S3 — Employee: accept → measure → add services → final price

| Step | | Result | Screen | API | SQL |
|---|---|---|---|---|---|
| S3.1 | Factory: an employee signs in; the new order waits for acceptance; order.new is in the notifications | ✅ pass | home "Qabul qilishni kutmoqda 1", the order opened from that queue: "1-bosqich / 9: Yangi" | GET notifications/unread-count 1; GET organization/orders/{id} pending | order pending |
| S3.2 | Accept → carpet received at the factory → measuring | ✅ pass | each action, then the next one offered | 3 × 200 | status measuring; history pending,accepted,received,measuring; customer notifications order.accepted, order.received |
| S3.3 | Measure the carpet: 3.10 × 2.00 m | ✅ pass | the line shows 6.2 m², 74 400 soʻm (the server's area and amount) | POST …/items/{item}/measurement 200 | 3.10 × 2.00 = 6.2000 m² × 12 000 = 74 400 |
| S3.4 | Add services: the employee may update orders but not view services — the add sheet is refused | ⚠️ finding | "Qoʻshish" shown; the sheet: "Bu amal uchun ruxsatingiz yoʻq." | GET organization/services 403 | employee A: customers.view, orders.measure, orders.status_update, orders.update, orders.view, payments.create, payments.view, pricing.view |
| S3.5 | The owner grants "Xizmatlarni koʻrish" on their own phone | ✅ pass | "Ruxsatlar saqlandi — keyingi soʻrovdan kuchga kiradi" | PUT organization/employees/{id}/permissions 200 | services.view added; 3 permission audit entries |
| S3.6 | Add services: the antibacterial line during measuring (P3: before the final price), measured too | ✅ pass | line added and measured | POST …/items 201; POST …/measurement 200 | main Gilam yuvish 74400; additional Dogʻlarni ketkazish 20000; delivery Yetkazib berish 15000; additional Antibakterial ishlov 18600 (the delivery line came with the customer's delivery choice) |
| S3.7 | Calculate the final amount; washing and new lines are refused until the customer confirms | ✅ pass | "Mijoz tasdigʻi kutilmoqda" | POST …/finalize 200; washing 422 (The customer must confirm the final price before washing.); new line 422 (Items cannot be added after the order has been finally priced.) | final_total 74 400 + 20 000 + 18 600 + 15 000 = 128 000 (estimate: 107 000 when placed, 125 600 with the staff's line); final_priced_at set; customer notified order.final_priced, pushed |

### S4 — Customer confirms the final price

| Step | | Result | Screen | API | SQL |
|---|---|---|---|---|---|
| S4.1 | Receive final price: the home banner and the order show estimate, final price and the difference | ✅ pass | banner "…: yakuniy narx tayyor — tasdiqlang"; estimate 125 600 soʻm, final 128 000 soʻm, difference 2 400 soʻm | GET customer/orders/1 200 (no internal note, no staff actions) | estimated_total 125 600 (the staff's line included), final_total 128 000, not confirmed yet |
| S4.2 | The customer confirms the final price; the staff are told | ✅ pass | dialog "Yakuniy narx 128 000 soʻm. Tasdiqlaysizmi?" → "Narx tasdiqlandi…" | POST customer/orders/1/confirm-final 200 | final_confirmed_at set by the customer; order.price_confirmed → users 2, 3, 4, pushed |

### S5 — Employee: washing → payments → delivery → completed

| Step | | Result | Screen | API | SQL |
|---|---|---|---|---|---|
| S5.1 | Update washing status: the employee opens the customer's confirmation from the notifications; washing → drying → ready | ✅ pass | "Bildirishnomalar": "Mijoz narxni tasdiqladi" → the order; each status in the workflow bar | GET organization/orders/{id} 200 (confirmed, advance_to washing); 3 × POST …/status 200 | history pending,accepted,received,measuring,measuring,measuring,washing,drying,ready |
| S5.2 | Receive payment: 50 000 in cash; more than the remaining amount is refused | ✅ pass | 200 000 refused with the server's reason shown ("The payment exceeds the remaining amount (128000 UZS)."); 50 000 cash recorded | overpayment 422; POST …/payments 201 | paid 50 000, remaining 78 000; one cash payment; nothing recorded for the refused 200 000 |
| S5.3 | An employee without payment permissions cannot record one; the rest by card | ✅ pass | "Butun qoldiqni kiritish" → 78 000 by card | employee B: POST …/payments 403; POST …/payments 201 | paid 128 000, remaining 0; cash 50 000 + card 78 000 |
| S5.4 | Delivery: out for delivery → delivered and completed | ✅ pass | no actions left on the completed order | 2 × POST …/status 200 | completed_at set; history pending(created),accepted,received,measuring,measuring(final_priced),measuring(final_price_confirmed),washing,drying,ready,delivering,completed |

### S6 — Customer: track, notifications; a second order declined

| Step | | Result | Screen | API | SQL |
|---|---|---|---|---|---|
| S6.1 | Login, then track order: signed out and in again with phone and password; the completed order in history, every status and the payments | ✅ pass | "Chiqish" → "Kirish" with phone + password → "Salom, Malika"; history tab: GW-2026-000001; timeline with every status; paid 128 000 soʻm | POST auth/login 200 (customer); GET customer/orders/1 200 completed | last_login_at now; 11 history rows; paid 128 000, remaining 0 |
| S6.2 | Notifications: every event of the order; one opens its order; then all marked read | ✅ pass | final price and both payments listed; "Toʻlov qabul qilindi: 78 000 soʻm" opens the order; "Hammasini oʻqilgan deb belgilash" | GET customer/orders/{id} 200 and POST notifications/{id}/read 200 from the tap; POST notifications/read-all 200 (marked 9) | 10 notifications, 0 unread: order.accepted, order.received, order.final_priced, order.washing, order.drying, order.ready, payment.received, payment.received, order.delivering, order.completed; the same 10 pushes logged for the customer's device |
| S6.3 | A second order, self drop-off (2.00 × 1.50 m) | ✅ pass | self drop-off; "Buyurtma yuborildi!" | POST customer/factories/{id}/orders 201 | order GW-2026-000002: pending, no pickup or delivery, estimate 36 000 |
| S6.4 | The factory measures 2.10 × 1.50 and prices it; the customer declines the final price with a reason | ✅ pass | banner → order → "Rad etish" → reason → cancelled with the reason shown | POST …/accept 200; POST …/status 200; POST …/status 200; GET … 200; POST …/items/5/measurement 200; POST …/finalize 200; POST customer/orders/2/cancel 200 | order B cancelled, reason kept, owes nothing (remaining 0); last history event final_price_declined; order.price_declined → owner, A, B |

### S7 — Owner: customers, a debt, expenses, figures, prices, subscription, employees

| Step | | Result | Screen | API | SQL |
|---|---|---|---|---|---|
| S7.1 | Manage customers: the app customer with statistics from the API | ✅ pass | Malika · Ilova foydalanuvchisi; total paid 128 000 soʻm | GET organization/customers/1/statistics 200 | source app; 2 orders (1 completed, 1 cancelled); 128 000 paid |
| S7.2 | A walk-in customer and a manual order for them, accepted and left unpaid | ✅ pass | new customer Sardor Aliyev; new order 4.00 × 2.50 m quoted 120 000 soʻm; accepted | POST organization/customers 201; POST organization/orders 201; POST …/accept 200 | order GW-2026-000003: manual, accepted, remaining 120 000; customer is a walk-in (no app account) |
| S7.3 | Manage expenses: rent with a receipt photo | ✅ pass | Ijara, 300 000 soʻm, the receipt attached | POST organization/expenses 201 (multipart) | expense rent 300 000; media image/png 44436 bytes at factories/1/expenses/1/af55fb1b-8a7e-4b5b-8b86-e4c78bf4c3ee.png; the object exists in bucket fsc-1792323984 |
| S7.4 | Dashboard: money today, the outstanding balance — screen = API = SQL | ✅ pass | "Qabul qilingan pul 128 000 soʻm", "Mijozlar qarzi 1 ta buyurtma 120 000 soʻm" | GET organization/dashboard 200 (cash 128 000, receivables 1 / 120 000) | payments 128 000, refunds 0; open orders with a remaining amount: 1, 120 000 (order B cancelled owes nothing) |
| S7.5 | View revenue, profit and reports: today and this month by method, expenses, operating result ("Natija"), a quarter | ✅ pass | Bugun: Qabul qilingan pul 128 000, Sof tushum 128 000, Xarajatlar −300 000, Natija −172 000 ("buxgalteriya foydasi emas"); Naqd 50 000, Karta 78 000; the same for Oy and Chorak | GET organization/dashboard 200: Oy → /organization/dashboard?period=month; Chorak → /organization/dashboard?period=quarter (quarter = advanced reports, in the plan) | payments 128 000 − expenses 300 000 = −172 000 |
| S7.6 | View payments: the journal of the two payments | ✅ pass | "2 ta toʻlov" | GET organization/payments 200: 2 rows | cash 50 000, card 78 000 |
| S7.7 | Analytics and a CSV export of the payments | ✅ pass | Tahlil loads (trend, services, customers) | GET organization/analytics/* 200; GET organization/exports/payments 200 text/csv | CSV 2 rows = the 2 payments; BOM present |
| S7.8 | Manage prices: a new carpet price takes effect; the finished order keeps its price | ✅ pass | current price 13 000 soʻm / m², history 12 000 → 13 000 | POST organization/services/{id}/prices 201 | 12 000 closed, 13 000 current; order A line still 12 000 (snapshot) |
| S7.9 | Manage subscription: the plan, the trial and the limits (view only, P1) | ✅ pass | "Sinov davri", FSC Start, "Xodimlar: 2 / 5", the features, "…Ilova ichida toʻlov yoʻq." | GET organization/subscription 200 | subscription trialing on plan FSC_START |
| S7.10 | Manage employees: block an employee's access (sessions end at once), then restore it | ✅ pass | "Kirishni bloklash" → blocked; "Faollashtirish" → active | POST …/suspend 200; the employee's token → 401; POST …/activate 200 | users.status suspended with 0 tokens, then active |

### S8 — Super Admin: sign-in with the code, figures, subscription payment, plans, audit, suspension

| Step | | Result | Screen | API | SQL |
|---|---|---|---|---|---|
| S8.1 | Super Admin signs in again: password, then the authenticator code (two-factor on) | ✅ pass | password → "Ikki bosqichli tekshiruv" → code → signed in | POST auth/login 202 → POST auth/two-factor/challenge 200 (through the admin web's server) | two_factor_last_used_step = 59744151 |
| S8.2 | Dashboard: the platform's figures = API = SQL | ✅ pass | dashboard | GET admin/dashboard: factories {"total":1,"active":1,"suspended":0} | factories total 1, active 1 |
| S8.3 | Manage subscriptions: record a subscription payment; the owner is told | ✅ pass | "Toʻlov qayd etildi."; the payment in the subscription history | POST admin/factories/{id}/subscription/payments 201 (through the admin web) | 150 000 by bank transfer, plan snapshot 1; audit subscription_payment.recorded; owner notified and pushed |
| S8.4 | View platform revenue: the ledger and the dashboard agree with SQL | ✅ pass | ledger: 1 row, total 150 000 | GET admin/subscription-payments and admin/dashboard: 150 000 | Σ subscription_payments = 150000 |
| S8.5 | Manage plans: a new price for the plan; the running term keeps its price | ✅ pass | "Tarif saqlandi." | PATCH admin/subscription-plans/{id} 200 | plan price 160 000; the factory's subscription keeps 150 000 (snapshot) |
| S8.6 | View audit logs: platform entries in full, factory-internal ones withheld | ✅ pass | platform: plan updated, payment recorded, factory created; factory entries "Yashirilgan" | GET admin/audit-logs?scope=factory: no customer name or phone | 60 audit entries in all |
| S8.7 | Manage factories: suspended → gone from the directory, the staff refused; activated → back | ⚠️ finding | admin: suspended badge, then active; owner's app: signed out with the staff "no access" message; signs in again after activation | nearby without the factory; organization/orders 403 (You do not have an active factory membership.); nearby with it again | status suspended then active; audit factory.suspended, factory.activated |

### S9 — Everyone: languages, an outage, tenant isolation, sign-out; the ledgers

| Step | | Result | Screen | API | SQL |
|---|---|---|---|---|---|
| S9.1 | uz ⇄ ru on each client | ✅ pass | admin web "Предприятия" ⇄ "Korxonalar"; customer app "Здравствуйте, Malika" ⇄ "Salom, Malika"; organization app "Ещё" ⇄ "Koʻproq" | — | — |
| S9.2 | An unreachable API: a new screen shows the error, retry recovers | ✅ pass | "Server javob bermadi. Qayta urinib koʻring." while the API container is paused; the list again after "Qayta urinib koʻrish" | after unpausing: GET /organization/customers?page=1&per_page=20 200 | — |
| S9.3 | Tenant isolation: another factory's owner gets 404 for this factory's order and customer | ✅ pass | — | GET order 404, GET customer 404, POST payment 404 | order C still unpaid |
| S9.4 | Sign out everywhere: the sessions end on the server | ✅ pass | welcome / sign-in screens on every client | — | tokens customer/owner/employee before 2/4/2, after 1/3/1 (the check's own API sessions stay until the run is removed) |
| S9.5 | Notifications: per recipient exactly the expected set, stored and pushed; nobody else | ✅ pass | — | push.sent in the queue worker's log: the same types per device, 26 in all, none elsewhere | notifications: customer 13, owner 5, employeeA 4, employeeB 4 — each the expected types; 0 for anyone else |
| S9.6 | Audit: an entry for every write BUSINESS_RULES §19 lists | ✅ pass | — | — | 67 entries: admin.two_factor_enabled 1, customer.address_created 1, customer.created 2, customer.profile_updated 2, employee.activated 1, employee.created 2, employee.permissions_changed 3, employee.suspended 1, expense.created 1, factory.activated 1, factory.created 2, factory.suspended 1, order.created 3, order.final_confirmed 1, order.final_priced 2, order.item_added 6, order.measurement_recorded 5, order.status_changed 13, owner.created 2, payment.recorded 2, service.created 4, service.price_changed 5, subscription.assigned 2, subscription.renewed 1, subscription_payment.recorded 1, subscription_plan.created 1, subscription_plan.updated 1 |


### Screens

Twelve of the run's 59 screenshots, each taken at the end of its step
(`final-system-check/`; every name, phone number and amount was made up
for the run).

| S0.5 · Super Admin: the factory, its owner and the trial | S8.6 · Super Admin: audit log, factory-internal details withheld |
|---|---|
| <img src="final-system-check/s0-5-admin-factory-created.png" width="400" alt="S0.5: the factory page after it was created"> | <img src="final-system-check/s8-6-admin-audit.png" width="400" alt="S8.6: the audit log"> |

| S1.2 · owner: services and prices | S2.2 · customer: the factory nearby | S2.5 · customer: order placed | S3.4 · employee: measuring | S3.7 · employee: final price |
|---|---|---|---|---|
| <img src="final-system-check/s1-2-owner-services.png" width="150" alt="S1.2"> | <img src="final-system-check/s2-2-customer-nearby.png" width="150" alt="S2.2"> | <img src="final-system-check/s2-5-customer-order-placed.png" width="150" alt="S2.5"> | <img src="final-system-check/s3-4-staff-measuring.png" width="150" alt="S3.4"> | <img src="final-system-check/s3-7-staff-final-price.png" width="150" alt="S3.7"> |

| S4.1 · customer: the final price to confirm | S5.4 · employee: completed and paid | S6.2 · customer: notifications | S7.5 · owner: the quarter's report | S9.1 · customer: home (C7) |
|---|---|---|---|---|
| <img src="final-system-check/s4-1-customer-final-price.png" width="150" alt="S4.1"> | <img src="final-system-check/s5-4-staff-completed.png" width="150" alt="S5.4"> | <img src="final-system-check/s6-2-customer-notifications.png" width="150" alt="S6.2"> | <img src="final-system-check/s7-5-owner-report.png" width="150" alt="S7.5"> | <img src="final-system-check/s9-1-customer-home-c7.png" width="150" alt="S9.1: the declined order GW-2026-000002 shown as cancelled and paid"> |

## 4. A2 — production images and settings, through the TLS edge

**Images.** The five production images (`backend`, `nginx`, `caddy`,
`admin-web`, `ops`) were built from this checkout's Dockerfiles with one
addition only, as in Phase 15 (PHASE_15_QA_FINAL §7): this sandbox's
egress proxy re-signs TLS, so every stage that downloads packages got one
step after its `FROM` that adds the proxy's CA certificates (a BuildKit
secret; plus `NODE_EXTRA_CA_CERTS` in the Node stages). The diff of every
Dockerfile copy was checked: nothing else differs. CI and a real server
build without it. Then `NO_BUILD=1 KEEP=1 deploy/ci/smoke-test.sh` on
those images.

### 4.1 The smoke test

All 18 steps passed ("production smoke test passed"):

| | Step | Result |
|---|---|---|
| 1 | images | the five images above (`NO_BUILD=1`) |
| 2 | start: databases, provisioning, migrations, seed | 33 migrations; the production seed (one Super Admin) |
| 3 | HTTP is redirected to HTTPS | `308 https://api.carpet.test/up` |
| 4 | API over TLS: health, HSTS, the API header set, no server banner | the same headers on a Laravel and an nginx-only response |
| 5 | Super Admin web over TLS | HSTS, CSP nonce |
| 6 | only Caddy is reachable from outside | no other service publishes a port |
| 7 | sign-in through the edge; a forged `X-Forwarded-For` is not believed | the real client address recorded (here the host, 172.30.0.1), the forged one ignored |
| 8 | two-factor is required for the Super Admin | `/admin` 403 `two_factor_setup_required` until set up |
| 9 | runtime | non-root, cached configuration, OPcache without revalidation, Redis password, the application role not a superuser, log rotation |
| 10 | PHP-FPM keeps its database connections | 40 requests, 1 new database session |
| 11 | maintenance mode applies to every container | `down` in one container, `up` from another |
| 12 | `infra:check` | database, Redis, a queue job round trip, the scheduler's heartbeat, object storage (anonymous read refused) |
| 13 | heartbeat | healthy → ping; queue worker stopped → failure and no ping; recovery |
| 14 | backup → off-host → restore | age-encrypted dump, four retention tiers off-host, identical row counts |
| 15 | monthly restore drill (the cron job's script) | 34 tables, 72 rows restored and compared |
| 16 | media copy | the probe object copied off-host |
| 17 | disk check through the cron wrapper | logged |
| 18 | disaster restore of the live database | restored in place, owned by the application role; sign-in and `infra:check` after it |

### 4.2 The journey through `https://api.carpet.test`

The same chain as A1, as API calls (S9.1 and S9.2 are client-only; X1 and X2 are A2's own):

#### S0 — Super Admin: two-factor, plan, factory

| Step | | Result | API | SQL / logs |
|---|---|---|---|---|
| S0.1 | Super Admin signs in with the password over TLS; two-factor is required before anything else | ✅ pass | POST auth/login 200; GET admin/dashboard 403 two_factor_setup_required; GET auth/two-factor required, off | 1 Super Admin, two_factor_confirmed_at NULL |
| S0.2 | Two-factor set-up: key, first code, ten recovery codes; sign-in is then password + code | ✅ pass | POST auth/two-factor 200 (key), POST auth/two-factor/confirm 200 (10 codes); sign-in 202 → challenge 200; GET admin/dashboard 200; a recovery code 200 once, then 422; the set-up session after confirming: GET auth/me 200 | two_factor_confirmed_at set; audit admin.two_factor_enabled |
| S0.3 | Dashboard of an empty platform | ✅ pass | GET admin/dashboard 200, factories.total 0 | 0 factories, 0 subscription payments |
| S0.4 | Create a plan with a 14-day trial and every feature | ✅ pass | POST admin/subscription-plans 201 | plan 1: 150 000 a month, 14 trial days, {"exports":true,"analytics":true,"max_employees":5,"advanced_reports":true}; audit subscription_plan.created |
| S0.5 | Create the factory with its owner, coordinates and the trial plan (P2) | ✅ pass | POST admin/factories 201 (factory 1, subscription trialing) | factory active; owner factory_owner; trialing on plan 1; audit factory.created, owner.created, subscription.assigned |

#### S1 — Owner sets up the factory

| Step | | Result | API | SQL / logs |
|---|---|---|---|---|
| S1.1 | Owner signs in; empty dashboard; a push device | ✅ pass | GET organization/context 200; GET organization/dashboard 200 (0 soʻm, 0 orders); POST devices 201 | one device for the owner's session |
| S1.2 | Manage services and prices: four services with their prices | ✅ pass | 4 × POST organization/services 201 | Gilam yuvish main sqm 12000; Dogʻlarni ketkazish additional fixed 20000; Antibakterial ishlov additional sqm 3000; Yetkazib berish delivery fixed 15000 |
| S1.3 | Settings: accepting app orders, pickup and delivery on | ✅ pass | GET organization/settings 200: orders, pickup, delivery on | factories.accepts_* true |
| S1.4 | Manage employees: an order worker with payments, a second one without | ✅ pass | 2 × POST organization/employees 201; each signs in; POST devices | A: customers.view, orders.measure, orders.status_update, orders.update, orders.view, payments.create, payments.view, pricing.view; B: orders.status_update, orders.view |

#### S2 — Customer: register → nearby → order

| Step | | Result | API | SQL / logs |
|---|---|---|---|---|
| S2.1 | Customer registers with a new phone (no SMS code: D4) | ✅ pass | POST auth/register 201 (token); POST devices 201 | customer, active, phone not verified, one profile |
| S2.2 | Find nearby factory with its distance | ✅ pass | GET factories/nearby 200: distance_km 0.7 | great-circle distance 0.700 km |
| S2.3 | Select factory: its services and prices | ✅ pass | GET factories/1 200: {"Gilam yuvish":12000,"Dogʻlarni ketkazish":20000,"Antibakterial ishlov":3000,"Yetkazib berish":15000} | the same current prices |
| S2.4 | The server calculates the estimate: 3.00 × 2.00 m carpet + stain removal | ✅ pass | POST factories/{id}/estimate 200: 92 000 | stores nothing |
| S2.5 | Delivery to a new address, place the order; order.new to the staff through the queue worker | ✅ pass | POST customer/addresses 201; POST customer/factories/{id}/orders 201 (GW-2026-000001) | pending, app; main:72000,additional:20000,delivery:15000 = 107 000; 1 history row; audit order.created; factory customer (app, linked); order.new → users 2, 3, 4; push.sent for their devices in the queue container's log |

#### S3 — Employee: accept → measure → add services → final price

| Step | | Result | API | SQL / logs |
|---|---|---|---|---|
| S3.1 | The employee: one unread notification; the order waits for acceptance | ✅ pass | GET notifications/unread-count 1; GET organization/orders/{id} pending | — |
| S3.2 | Accept → received at the factory → measuring | ✅ pass | accept 200, status received 200, status measuring 200 | history pending,accepted,received,measuring; order.accepted, order.received to the customer |
| S3.3 | Measure the carpet: 3.10 × 2.00 m | ✅ pass | POST …/items/{item}/measurement 200 | 6.2000 m² × 12 000 = 74 400 |
| S3.4 | Finding C1 at the API: the server offers "add items" (orders.update) but the service list needs services.view | ⚠️ finding | GET organization/orders/{id}: staff_actions.edit_items true; GET organization/services 403 | — |
| S3.5 | The owner grants services.view | ✅ pass | PUT organization/employees/{id}/permissions 200 (granted services.view); GET organization/services 200 for the employee | employee_permissions + services.view |
| S3.6 | Add the antibacterial line during measuring (P3), measured too | ✅ pass | POST …/items 201; POST …/measurement 200 | Gilam yuvish 74400; Dogʻlarni ketkazish 20000; Yetkazib berish 15000; Antibakterial ishlov 18600 |
| S3.7 | Final amount; washing and new lines refused until the customer confirms | ✅ pass | finalize 200; washing 422; new line 422 (Items cannot be added after the order has been finally priced.) | final 74 400 + 20 000 + 18 600 + 15 000 = 128 000; order.final_priced to the customer, pushed |

#### S4 — Customer confirms the final price

| Step | | Result | API | SQL / logs |
|---|---|---|---|---|
| S4.1 | The customer sees estimate, final price and the difference; no staff-only fields | ✅ pass | GET customer/orders/{id} 200: final 128 000, awaiting confirmation, can_confirm_final | estimated_total 125 600 (staff line included), final_total 128 000 |
| S4.2 | The customer confirms; the staff are told | ✅ pass | POST customer/orders/{id}/confirm-final 200 | final_confirmed_at set; order.price_confirmed → 2, 3, 4, pushed |

#### S5 — Employee: washing → payments → delivery → completed

| Step | | Result | API | SQL / logs |
|---|---|---|---|---|
| S5.1 | Washing → drying → ready | ✅ pass | 3 × POST …/status 200 | history pending,accepted,received,measuring,measuring,measuring,washing,drying,ready |
| S5.2 | A 50 000 cash payment; more than the remaining amount is refused | ✅ pass | 200 000: 422 (The payment exceeds the remaining amount (128000 UZS).); 50 000 cash: 201 | paid 50 000, remaining 78 000 |
| S5.3 | The employee without payment permissions is refused; the rest by card (and its retry is not recorded twice) | ✅ pass | employee B 403; card 201; the same Idempotency-Key again 201 with the same payment id 2 (replayed) | cash 50 000 + card 78 000 = 128 000, remaining 0; two payment.received |
| S5.4 | Out for delivery → delivered and completed | ✅ pass | 2 × POST …/status 200 | history pending(created),accepted,received,measuring,measuring(final_priced),measuring(final_price_confirmed),washing,drying,ready,delivering,completed; order.delivering, order.completed to the customer (queue worker) |

#### S6 — Customer: track, notifications; a second order declined

| Step | | Result | API | SQL / logs |
|---|---|---|---|---|
| S6.1 | Track order: completed, paid in full | ✅ pass | GET customer/orders/{id} completed; GET customer/orders?state=closed lists it | paid 128 000, remaining 0 |
| S6.2 | Notifications: every event of the order, the same pushes, then all read | ✅ pass | GET notifications: 10 items; POST notifications/read-all 200 (marked 10) | order.accepted, order.received, order.final_priced, order.washing, order.drying, order.ready, payment.received, payment.received, order.delivering, order.completed; the same 10 push.sent for the customer's device; 0 unread |
| S6.3 | A second order, self drop-off (2.00 × 1.50 m) | ✅ pass | POST customer/factories/{id}/orders 201 | pending, no pickup or delivery, 36 000 |
| S6.4 | Measured 2.10 × 1.50 and priced; the customer declines the final price with a reason | ✅ pass | accept, received, measuring, measurement, finalize 200; POST customer/orders/{id}/cancel 200 | cancelled with the reason, owes nothing; final_price_declined; order.price_declined → owner, A, B |

#### S7 — Owner: customers, a debt, expenses, figures, prices, subscription, employees

| Step | | Result | API | SQL / logs |
|---|---|---|---|---|
| S7.1 | Manage customers: the app customer with statistics | ✅ pass | GET organization/customers/1/statistics 200: 2 orders (1 completed, 1 cancelled), paid 128 000 | factory customer source app |
| S7.2 | A walk-in customer and a manual order for them, accepted and left unpaid | ✅ pass | POST organization/customers 201; POST organization/orders 201; accept 200 | manual, accepted, 120 000 unpaid; walk-in |
| S7.3 | Manage expenses: rent with a receipt (multipart) in the S3 bucket | ✅ pass | POST organization/expenses 201 (multipart), receipt URL signed: true | expense rent 300 000; media image/png; the object is in bucket carpet-media |
| S7.4 | Dashboard: cash today and the outstanding balance = SQL | ✅ pass | GET organization/dashboard: cash_collected 128000, receivables 120000 (1) | payments 128 000; 1 open order owing 120 000 |
| S7.5 | Revenue, expenses and the operating result: today, this month, this quarter | ✅ pass | today: net 128000, expenses 300000, result -172000; month: net 128000, expenses 300000, result -172000; quarter: net 128000, expenses 300000, result -172000 | 128 000 − 300 000 = −172 000; cash 50 000, card 78 000 |
| S7.6 | Payments journal: the two payments | ✅ pass | GET organization/payments: 2 rows, net 128 000 | cash 50 000, card 78 000 |
| S7.7 | Analytics and a CSV export of the payments | ✅ pass | GET organization/analytics/trend 200 (net 128 000, expenses 300 000); GET organization/exports/payments 200 text/csv; charset=UTF-8 | CSV: BOM, header + 2 payment rows |
| S7.8 | A new carpet price takes effect; the finished order keeps its price | ✅ pass | POST organization/services/{id}/prices 201; GET factories/{id}: 13 000 | 12 000 closed, 13 000 current; order A keeps 12 000 |
| S7.9 | Subscription: trial, plan and limits (view only, P1) | ✅ pass | GET organization/subscription 200: trialing, FSC Start, employees 2 / 5 | subscription trialing |
| S7.10 | Block an employee (sessions end at once), then restore | ✅ pass | suspend 200 → the employee's token 401; activate 200 → signs in again | suspended with 0 tokens, then active |

#### S8 — Super Admin: sign-in with the code, figures, subscription payment, plans, audit, suspension

| Step | | Result | API | SQL / logs |
|---|---|---|---|---|
| S8.1 | Super Admin signs in again: password, then the authenticator code | ✅ pass | POST auth/login 202 → POST auth/two-factor/challenge 200 | two_factor_last_used_step = 59744132 |
| S8.2 | Dashboard: the platform's figures = SQL | ✅ pass | GET admin/dashboard: factories {"total":1,"active":1,"suspended":0}, trialing 1 | factories 1, active 1 |
| S8.3 | Record a subscription payment (idempotent); the owner is told | ✅ pass | POST admin/factories/{id}/subscription/payments 201; the same key again 201 (replayed, nothing new) | 1 payment 150 000 bank transfer on plan FSC_START; audit subscription_payment.recorded; the owner notified and pushed (nobody else) |
| S8.4 | Platform revenue: the ledger and the dashboard = SQL | ✅ pass | GET admin/subscription-payments totals 150000; GET admin/dashboard payments_received 150000 | Σ = 150000 |
| S8.5 | A new plan price; the running term keeps its price | ✅ pass | PATCH admin/subscription-plans/{id} 200 | plan 160 000; the term keeps 150 000 |
| S8.6 | Audit logs: platform entries in full, factory-internal ones withheld | ✅ pass | scope=platform: 8 entries with details; scope=factory: 52 entries, all withheld | 60 audit entries |
| S8.7 | Suspend the factory: hidden from the directory, the staff refused; activate: back | ✅ pass | suspend 200 → nearby without it, owner GET organization/orders 403 (You do not have an active factory membership.), employee GET notifications 403; activate 200 → listed, the owner's token works again | audit factory.suspended, factory.activated |

#### S9 — Everyone: languages, an outage, tenant isolation, sign-out; the ledgers

| Step | | Result | API | SQL / logs |
|---|---|---|---|---|
| S9.3 | Tenant isolation: another factory's owner gets 404 | ✅ pass | GET order 404, GET customer 404, POST payment 404 | order C unpaid |
| S9.4 | Sign out: the sessions end on the server | ✅ pass | customer: logout 200, then 401; tokens 1 → 0; devices left 0; owner: logout 200, then 401; tokens 1 → 0; devices left 0; employee A: logout 200, then 401; tokens 1 → 0; devices left 0; Super Admin: logout 200, then 401; tokens 4 → 3; devices left 0 | — |

#### The production stack around the journey

| Step | | Result | API | SQL / logs |
|---|---|---|---|---|
| X1 | G4: 120 requests a minute per user — the 121st is refused with Retry-After | ✅ pass | 125 × GET auth/me in 1636 ms: 120 × 200, request 121 and later 429, Retry-After 59 s | a probe account of its own; the journey's users never reached the limit |
| X2 | Queue worker, scheduler and persistent connections after the journey | ✅ pass | 316 API requests through Caddy in all | failed_jobs 0; 26 push.sent lines in the queue container; the application role's connections: 7 open, 3 of them since before the journey; 60 more requests opened 0 new sessions (persistent connections) · `ops:heartbeat`: "database, redis, queue, storage ok; heartbeat sent"; `infra:check`: database, Redis, queue worker (probe job), scheduler (last heartbeat 46 s ago), object storage (anonymous read refused) — all OK |

### 4.3 Around the journey

| | Result |
|---|---|
| Every response the edge served for the journey (nginx's JSON access log, `/api/*`) | **316**: 262 × 200, 28 × 201, 4 × 202, 5 × 401, 5 × 403, 3 × 404, 4 × 422, 5 × 429 — the same counts the client saw; **no 5xx** |
| The refusals, each expected | 202 = the Super Admin's password steps (S0.2 ×3, S8.1); 401 = a suspended employee's token (S7.10) and four tokens after sign-out (S9.4); 403 = `/admin` before two-factor (S0.1), the service list without `services.view` (S3.4, C1), a payment without `payments.create` (S5.3), the suspended factory (S8.7 ×2); 404 = another factory's records (S9.3 ×3); 422 = a reused recovery code (S0.2), washing before the confirmation and a line after the final price (S3.7), the overpayment (S5.2); 429 = X1 only |
| **120 requests a minute per user** (G4, X1) | 125 × `GET auth/me` in 1.6 s with a probe account: 120 answered, the 121st and every later one 429 with `Retry-After: 59`; no user of the journey came near the limit |
| Queue worker container | every notification of A1's matrix again (26 `push.sent`, per device, nobody else); `failed_jobs` 0 |
| Scheduler container | `ops:heartbeat` after the journey: "database, redis, queue, storage ok; heartbeat sent"; `infra:check` all OK, the scheduler's last heartbeat 46 s old |
| Persistent connections | the application role's connections: 7 open after the journey, 3 of them open since before it; 60 more requests opened **0** new sessions |
| Server-side errors | `app`: exactly 3 `ERROR` lines — the three refusals of S3.7 and S5.2 (C6); `queue` 0; `scheduler` 0 |
| Idempotency through the edge | a payment and a subscription payment sent twice with one `Idempotency-Key`: the second answered with the first's record, nothing doubled (S5.3, S8.3) |

## 5. Findings

Nothing below was fixed in the check (audit §9: "nothing is fixed
without approval"); the owner's decisions are in §11. The check worked
around each one as a user would and went on. None loses data or money,
none is a security problem.

| | Severity | Where | What happens | Evidence | Proposed fix (not done) |
|---|---|---|---|---|---|
| **C1** | Medium | organization app, employee permissions | An employee with `orders.update` sees **"Qoʻshish"** (the server sends `staff_actions.edit_items: true`), but the add sheet lists the services from `GET organization/services`, which needs `services.view`: the sheet shows "Bu amal uchun ruxsatingiz yoʻq". PERMISSIONS.md lists "add items" under `orders.update` alone, and the employee form does not add `services.view` with it. The owner had to grant "Xizmatlarni koʻrish" (S3.5) | A1 S3.4 (screen, `GET organization/services` 403), S3.5; A2 S3.4 (`edit_items` true, services 403) | either the employee form adds `services.view` when `orders.update` is ticked (today each box changes only itself), or the add sheet gets its list from an endpoint `orders.update` may read |
| **C2** | Low | organization app, suspended factory | The owner and the staff of a suspended factory are signed out with **"Bu ilova korxona xodimlari uchun. Hisobingizda faol korxona ruxsati yoʻq — egasiga murojaat qiling."** — the owner is told to contact the owner. Every organization endpoint answers a plain 403 ("You do not have an active factory membership.", no `code`), so the app's own notice for this case ("Korxona vaqtincha toʻxtatilgan. Platforma maʼmuriyatiga murojaat qiling.", home screen, `factoryStatus == 'suspended'`) never shows | A1 S8.7 (screen; `GET organization/orders` 403) | the API answers a suspended factory's members with a `code` (e.g. `factory_suspended`) and the app shows its existing notice for it |
| **C3** | Low | both apps, notifications screen | Opening a notification marks it read and navigates to the order (`context.go`). The list's provider is disposed during the navigation; when the mark-read request returns, `markRead` calls `ref.invalidate(unreadCountProvider)` on the disposed `Ref` and Riverpod throws. Nothing visible: the order opens and the notification is read on the server, but the error is uncaught — on phones with crash reporting (16c) every such tap would send an error report | A1 S5.1 (staff) and S6.2 (customer): page error, decoded from the source maps to `notifications.dart:51` (organization) / `notification_providers.dart:49` (customer) | keep the controller alive while the request runs (`ref.keepAlive()`, closed afterwards), so the badge is still refreshed; a bare `if (!ref.mounted) return;` (as `order_providers.dart` does) would leave the badge one too high |
| **C4** | Low | organization app, an existing order | The app edits only the internal note of an existing order. Turning delivery or pickup on (or off) and changing the addresses — which the API allows while the order is pending or accepted (`PATCH organization/orders/{order}`) — are not in the app, nor in its deferred list (ORGANIZATION_MOBILE_APP §11). Factory step "Add delivery" is therefore possible in the app only on an order that already has delivery (the customer chose it, or the staff chose it when creating a manual order); a delivery line needs pickup or delivery | code: `order_repository.dart` (the only `PATCH` sends `internal_note`); A1 placed delivery from the customer app (S2.5) | a "Fulfilment" edit on the order screen while pending or accepted, or a recorded decision that it stays out |
| **C5** | Low | both apps, an open order screen | A push in the foreground, or tapping it, refreshes the order lists, the badge and the notifications, but not the order screen that is already open: the staff's screen kept "Mijoz tasdigʻi kutilmoqda" after the customer confirmed (A1, before S5.1), the customer's would keep "waiting" after the final price arrives. Pull-to-refresh or reopening shows the new state | an earlier A1 attempt stopped at S5.1 on it — the open screen still offered no washing (§10); code: both `main_shell.dart` `_refresh()` (the customer app's `refreshOrders` takes an `orderId` that is not passed) | also invalidate `orderDetailProvider(push.orderId)` on a foreground push and on opening one; confirm on phones (D6) |
| **C6** | Informational | backend logs | A business-rule refusal (`DomainRuleViolation`, answered 422 like a validation error) is still *reported*: Laravel writes it to the application log at `ERROR` with its exception, while validation, authorization and 404s are never logged. GlitchTip already ignores it (`config/sentry.php` `ignore_exceptions`, PHASE_16C_COMPLETION), so this is log noise only — but an `ERROR` count in the logs then means nothing | A1 API container log: exactly 3 `ERROR` entries = the 3 refusals provoked on purpose (S3.7 ×2, S5.2); A2: the same three in the production `app` container (§4.3) | `$exceptions->dontReport(DomainRuleViolation::class)` in `bootstrap/app.php`, or log it at `info` |
| **C7** | Low | the API and both apps, a cancelled order | A cancelled or rejected order that was never paid is reported as **paid**. Its payable amount is 0 (`Order::payableTotal()`), so `OrderPaymentState::of(0, 0)` is `paid`: PRICING_ENGINE.md §8 defines `unpaid` only for a payable amount above 0. The customer's home and order list show the green "Toʻlangan" next to "Bekor qilindi", and so do the organization app's order cards (both lists carry `payment_state`); the organization's "paid" filter (`remaining_amount = 0 AND credit_amount = 0`) lists these orders too. Found after the run, in its screenshot of S9.1: no step looked at the payment badge of a cancelled order | A1 S9.1 screenshot (§3: GW-2026-000002, declined in S6.4, "Bekor qilindi" and "Toʻlangan"); code: `OrderPaymentState::of`, `Order::payableTotal`, the `payment_state` filter of `Organization\OrderController` | a cancelled or rejected order with nothing paid gets no payment state, so the apps show no payment badge, and the "paid" filter leaves it out; one with money paid stays `overpaid` (the credit to refund) |

Not findings: the web-only browser errors of §7, the blocked map tiles
(the production tile provider is Q12), and the driver's own limits
(the check registers the push devices by API, §1).

## 6. Money, by hand

Order A (customer app, delivery), PRICING_ENGINE §4:
`total = subtotal + additional + delivery − discount + minimum adjustment`.

| | Estimate (placed) | Estimate after the staff's line | Final (measured) |
|---|---|---|---|
| Gilam yuvish, 12 000 / m² | 3.00 × 2.00 = 6.00 m² → 72 000 | 72 000 | 3.10 × 2.00 = 6.20 m² → 74 400 |
| Dogʻlarni ketkazish, fixed | 20 000 | 20 000 | 20 000 |
| Antibakterial ishlov, 3 000 / m² (added while measuring, P3) | — | 3.10 × 2.00 = 6.20 m² → 18 600 | 6.20 m² → 18 600 |
| Yetkazib berish, fixed (the delivery choice) | 15 000 | 15 000 | 15 000 |
| **Total** | **107 000** | **125 600** | **128 000** |

Difference shown to the customer: 128 000 − 125 600 = **+2 400 soʻm**
(the re-measured carpet: 0.20 m² × 12 000). Payments 50 000 cash +
78 000 card = 128 000; remaining 0. Every figure = the API = SQL.

Owner's day (S7): cash 128 000 (cash 50 000, card 78 000), expenses
300 000 (rent, with a receipt), operating result 128 000 − 300 000 =
**−172 000** ("Natija … buxgalteriya foydasi emas"); receivables:
order C, 4.00 × 2.50 m = 10 m² × 12 000 = **120 000** (order B was
declined and owes nothing). Platform (S8): one subscription payment of
150 000 = the ledger = the dashboard.

## 7. Errors seen in the browser

Every console message, page error and failed request of the four
browser contexts was kept and sorted; Flutter stacks were decoded with the
builds' source maps. A1 evidence run:

| | Admin web | Organization app — owner | Organization app — employee | Customer app |
|---|---|---|---|---|
| Unexplained console or page errors | **0** | **0** | **0** | **0** |
| C3 (mark-read after the screen closed) | — | — | 1 (S5.1) | 1 (S6.2) |
| Web-only focus error | — | 1 (S1.2) | — | 1 (S2.5) |
| … its repetitions | — | 8 (S1.2, S1.4, S7.2, S7.3) | — | — |
| Map tiles blocked on purpose (Q12) | — | — | — | 32 |
| Fallback fonts the sandbox proxy refused | — | 1 | — | 1 |
| API responses 5xx / 429 | — | 0 / 0 (98 responses) | 0 / 0 (29) | 0 / 0 (61) |
| API refusals (all expected) | — | S8.7 403 (suspended) | S3.4 403 (C1), S5.2 422 (overpayment) | — |

- **Web-only focus error** — "Null check operator used on a null
  value": `RenderObject.getTransformTo` ← `FocusNode.rect` ←
  `ReadingOrderTraversalPolicy.sort` ← `_findInitialFocus`, started by the
  web engine's view-focus event (`_ViewState.didChangeViewFocus`, DOM
  `focusin` / `focusout`) while a form route closes and its render objects
  are already detached. Android has no such event, so it cannot occur on
  the phones; nothing is visible on the web either. Release builds print
  every later Flutter error of the same session as one line ("Another
  exception was thrown: Instance of 'minified:…'", no stack): the owner's
  8 come only after that first error, at the same kind of moment (a form
  closing: new service, new employee, new customer, new expense).
- The admin web's 189 failed requests are Next.js link prefetches
  (`?_rsc=`) aborted when the page changed (`net::ERR_ABORTED`) — not
  errors. The owner's aborted `organization/customers` is S9.2's request
  to the paused API.
- **Server side** (the API and queue worker containers' JSON logs): no
  exception except the three business-rule refusals the chain provoked on
  purpose (S3.7 washing before the confirmation, S3.7 a line after the final
  price, S5.2 the overpayment), each logged at `ERROR` (C6). `failed_jobs`
  0.

## 8. Steps reported as decided (F1)

| | Step | Status |
|---|---|---|
| J1 | Customer: upload photo | deferred (ORDER_MANAGEMENT O7) — not run, not passed |
| J2 | Customer: pay | in-app payment deferred (D3, PHASE_13 D10); what exists ran: the factory records cash and card payments (S5), the customer sees payable, paid, remaining and `payment.received` (S6) |
| J3 | Customer: review | deferred (CUSTOMER_MOBILE_APP C1) — not run, not passed |
| J4 | Super Admin: manage platform settings | deferred (SUPER_ADMIN_WEB C4 / D5) — not run, not passed |
| P1 | Owner: manage subscription | view only, as decided — S7.9 |
| P2 | Super Admin: create owner | part of creating the factory — S0.5 |
| P3 | Factory: add services / delivery | before the final price; the refusal after it — S3.6, S3.7 |

## 9. D — after the first deploy (checklist)

Only what the sandbox cannot prove (audit §11). The owner runs it on the
real server before real users, after DEPLOYMENT.md §6 steps 1–7, with a
test factory and a test customer named as such (the owner decides
beforehand whether the pre-check backup is restored before go-live or the
test records are suspended).

| # | Check | Pass when |
|---|---|---|
| D1 | Real domains and certificates (Q4) | `https://api.<domain>/up` and `https://admin.<domain>/login` answer with a publicly trusted certificate; HTTP redirects to HTTPS; HSTS present |
| D2 | The Super Admin's real two-factor set-up | on the owner's phone; sign-in asks for the code; the ten recovery codes are in the password manager, not on that phone |
| D3 | The A1 chain once, on real phones (release builds, `https://api.<domain>`) | S0–S8 with the test factory and test customer: the same screens, amounts and states as §3 |
| D4 | Location | the customer app asks for the location once; the test factory is listed nearby with its distance |
| D5 | Camera and gallery | the customer's avatar and an expense receipt from the camera and from the gallery |
| D6 | FCM push (Q12 Firebase) | each push of S9.5 (§3) arrives on the phone, in the right language; tapping it opens the order (or the subscription screen) with **fresh** data — also while the app is open on that order (C5) |
| D7 | Notifications screen | opening a notification causes no crash report (C3, once its fix is released) |
| D8 | CSV share | the payments export opens in a spreadsheet app with Cyrillic and ʻ / ʼ intact |
| D9 | A poor connection | airplane mode on an open screen → the offline banner; a new screen → the error state; back online → retry recovers (A1 S9.2) |
| D10 | Off-host backups and a restore drill | `ops-backup`, then the drill (BACKUP_RESTORE.md §4); the time it took noted |
| D11 | Telegram alerts and the external monitor | a test alert arrives; stopping the queue worker raises the heartbeat alert, starting it clears it |
| D12 | GlitchTip, if its DSNs are set (Q7) | one test event from the API, the admin web and each app |
| D13 | Map tiles (Q12) | the production tile provider draws the map in both apps (A1 had the markers only) |

## 10. How to run it again

The runner is in [`deploy/final-check/`](../../deploy/final-check/README.md)
(the owner's decision, §11); its README says what it needs and how to run
it. Its files:

- `a1.sh` (`build`, `up`, `check <run>`, `down <run>`): the web builds, the
  A1 environment of §1, the scenarios, the removal;
- `fsc-lib.js`: SQL on the run's database only (it refuses any database not
  named `carpet_platform_fsc_<digits>`), API calls, TOTP, the Flutter
  accessibility-tree helpers, the error sorting of §7;
- `fsc.js`: S0–S9 and the ledgers;
- `a2.js`: the same chain as API calls through Caddy, after
  `KEEP=1 deploy/ci/smoke-test.sh`;
- `a2-run.sh`, and `a2-build.sh` (the Dockerfile copies of §4, needed only
  behind a TLS-intercepting proxy);
- `report.py`: a run's results as the tables of §3 and §4.

The runner as committed differs from the one of these runs in only four
things:

- it finds the checkout from its own location;
- everything it writes goes to `$FSC_OUT`, outside the repository;
- Playwright, Chromium and the admin web's dictionaries are found the
  repository's way;
- the receipt is a PNG of the repository.

It was run once more as committed, on the same code, with the same
results:

- A1 run `1792332989`: 54 steps, 52 passed, the 2 findings, 0 failed; the
  same API responses per client (98, 29, 61) and the same console errors
  (§7);
- A2 run `a2-1792333860`: the smoke test passed; 52 steps, 51 passed, the
  1 finding, 0 failed; the same 316 responses at the edge, status by
  status.

A1 takes 12 minutes; A2 about 10 minutes for the image build, 4 for the
smoke test and 2 for the journey. Every run starts from S0 on a new
throwaway database or a new smoke-test stack (audit R3), never resumed.

Two things the driver had to learn, for whoever runs it next:

- the apps group money digits with a no-break space (U+00A0) in the
  accessibility tree: "74 400 soʻm" must also be looked for as
  `74\u00a0400 soʻm`;
- a screen that is already open keeps its data (C5): the driver goes
  where a user would — the notification, the list, or the app reopened.

Earlier attempts that stopped, each on the driver, not on the product
(root-caused, the driver fixed, the run repeated from S0):

| Attempt | Stopped at | Cause | Driver change |
|---|---|---|---|
| A1 | S3.3 | "74 400 soʻm" was on screen with a no-break space; the attribute selector looked for a plain one | text matching accepts U+00A0 between digits |
| A1 | S5.1 | the employee's order screen, open since S3, still showed "Mijoz tasdigʻi kutilmoqda" after the customer confirmed (C5) | the employee opens the order from the notification, as told |
| A1 | S6.1 | a reopened customer app starts on its home screen, not at the URL it had | navigate from home, as a user does |
| A2 | S1.3 | the API created the factory with pickup and delivery off: the admin web's form sends them on (its boxes start ticked), the API's and the database's defaults are off | send what the form sends |
| A2 | S0.2 | 429 on the Super Admin's sixth sign-in within a minute (the smoke test's last one included): `auth-login` allows 5 a minute per account and address — the limit working | wait out that minute first |
| A2 | S6.2 | compared before the queue worker had stored the last two notifications | wait for the queued notifications and pushes |
| A2 | S9.4 | a wrong table name in the driver's own SQL (`devices`; the table is `device_tokens`) | fixed |

## 11. The owner's decisions (2026-10-18)

1. **Findings** (§5): C1, C2, C3, C5 and C6 are fixed in a pull request
   of their own after this report, each with its tests. C1 is fixed by
   letting `orders.update` read the services list: PERMISSIONS.md lists
   adding services under `orders.update`, and the prices are public in
   the directory anyway. C4 stays out of this version
   (ORGANIZATION_MOBILE_APP.md §11). **C7** was found after these
   decisions; the owner decided the same day to fix it with the others.
   The fixes, with their tests and mutants (FC1–FC10), went in through
   one pull request after this report. C3's fix keeps the notification
   list alive until its mark-read is answered (`ref.keepAlive()`), so
   the badge is still re-read. C7's gives such an order no payment state
   (`null`). The apps already show none for an unknown state, so C1,
   C2's code, C6 and C7 need no app release; C2's notice, C3 and C5 come
   with the apps' next release (D6, D7). Two steps of the runner expected
   the old behaviour, S3.4 (C1) and S8.7 (C2); since 2026-12-23 they
   expect the fixes (deploy/final-check/README.md). The tables of §3 and
   §4 keep the results of the runs of 2026-10-18.
2. **This report** goes in with twelve of the run's screenshots (§3)
   through the audit's pull request.
3. **The runner** is in the repository: `deploy/final-check/` (§10).
4. **D** (§9) comes after the first deploy.
