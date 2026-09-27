# UX flows

Principles: the backend decides (prices, totals, remaining, credit, which
actions are possible, permissions); the app shows exactly that. One
mutation at a time (buttons disabled while it runs); every result is the
server's updated order. Errors never change anything locally: 403 →
"Bu amal uchun ruxsatingiz yoʻq", 422 → the server's own message, 404 →
"Maʼlumot topilmadi".

## Sign-in and session

1. Splash restores the stored token (secure storage) and loads `auth/me` +
   `organization/context`. Offline start: the cached user and context,
   read-only.
2. Sign in with phone (`+998 XX XXX XX XX`, sent as E.164) or e-mail and
   password. Customers and the Super Admin are refused ("this app is for
   factory staff"); an employee without an active membership sees why.
   There is no self-registration, OTP or password reset: the owner resets
   an employee's password.
3. Any 401 signs out ("Sessiya tugadi"). Coming back to the foreground
   re-reads the context, so changed permissions apply at once.

## Home — the work queue

The factory's name and the member's role on top. Work-queue tiles from
`orders/summary` (one server definition each): Qabul qilishni kutmoqda,
Oʻlchash kerak, Mijoz tasdigʻi kutilmoqda, Yuvishga tayyor, Yetkazib
berishga tayyor, Olib ketishni kutmoqda, Toʻlov kutilmoqda. A tile opens
the order list with the same server filter (`attention=`). Status counts
below; "Bugun" money only with `reports.view`. Without any permission:
"Sizga hali ruxsat berilmagan — egasiga murojaat qiling".

## Order workflow (journeys A–C)

- **List:** search (number, customer name, phone digits; debounced 400 ms,
  server-side), filters (work queue, status, payment state), 20 per page.
- **Detail:** header (number — copyable, date, source, status and payment
  badges, pickup / delivery), the workflow indicator (pending → accepted →
  (pickup) → received → measuring → washing → drying → ready →
  (delivering) → completed; done ✓, current prominent, future muted),
  actions, final price card, customer (call, open), items, money, payments,
  details (addresses, notes), timeline with actors.
- **Actions** are exactly `staff_actions`: Qabul qilish; Rad etish /
  Bekor qilish (reason sheet — only "not empty" locally, the backend's
  length rule comes back as its message); the next status verbs
  ("Olib ketishga chiqildi", "Korxonaga keltirildi", "Oʻlchashni boshlash",
  "Yuvishni boshlash", …); Oʻlchash per item; Yakuniy narxni hisoblash
  (confirm dialog); Mijoz nomidan tasdiqlash (confirm dialog, e.g. agreed
  by phone); Toʻlovni qayd etish. With no action for this member: "Hozir
  bu buyurtma boʻyicha siz bajarishingiz mumkin boʻlgan amal yoʻq".
- **Measurement:** m² items → length × width (decimal comma accepted), piece
  items → quantity; fixed items need none (the server prices them at
  finalization). The area and amount shown afterwards are the server's.
- **Final price:** estimate, final, difference (signed, coloured with a
  word), "Mijoz tasdigʻi kutilmoqda" while waiting; washing is offered only
  after confirmation.
- **Payment:** amount in whole soʻm (grouped as typed), "Butun qoldiqni
  kiritish", method (Naqd, Karta, Bank oʻtkazmasi, Onlayn — recorded
  manually, no gateway), optional receipt number. The "not more than the
  remaining amount" rule is the server's; overpayment on an order is shown
  as credit and never moved to another order.

## New order

Customer (search, or create a walk-in customer) → items (service + estimated
size) → the server's quote (`pricing/preview`, with `pricing.view`;
otherwise "the server calculates the price when the order is created") →
pickup / delivery with an address → internal note → create → the new
order's detail.

## Customers (journey D)

Search (name, phone, e-mail) and filters (debtors, app users, walk-in,
blocked); detail with contact (tap to call), the server's statistics,
recent orders ("Barchasi" opens the order list for this customer),
payments; block with a reason / unblock; new order for the customer.
A factory never sees a customer's address book — only the record's own
address and the addresses on its orders.

## Payments tab

Journal (Bugun / 7 kun / 30 kun / Hammasi × method) with the server's
totals (received, refunds, net) and each payment's customer and order;
"Toʻlov kutilmoqda" lists orders with money due now.

## Koʻproq

Faoliyat (what customers did: new app orders, confirmations, declines,
cancellations — in-app; push comes in Phase 13), services and prices
(history, new price effective now — existing orders keep theirs),
employees (permissions, access), factory profile, settings, working hours,
report, language, password, sign out. Each item only with its permission.

## Offline

A banner on data from the cache (first pages of orders and customers, the
work queue, the session). Order details are always live, so no action can
run from stale data.
