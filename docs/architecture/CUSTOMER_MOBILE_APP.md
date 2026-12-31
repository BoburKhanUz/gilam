# Customer Mobile App (Phase 8) — Design

The first customer-facing client: a Flutter app (`mobile-app-customer/`)
for people in Uzbekistan who want their carpets washed. It is a **client**
of the Laravel API (`/api/v1`) — it renders what the backend computes and
never becomes a second business engine (MASTER_ARCHITECTURE §2, D2).

Companion documents: `docs/mobile/` (README, UX_FLOW, API_INTEGRATION,
LOCALIZATION, TESTING). API contracts: `docs/api/v1/*.md`,
`docs/api/openapi.yaml`.

## 0. Audit and contradictions

What existed before Phase 8: an empty `mobile-app-customer/` directory
(`.gitkeep`), and the Phase 2–7 customer API — auth, profile, avatar,
addresses, order list/placement/detail/cancel/confirm, public directory
(nearby, profile), public estimate. No client code anywhere.

| # | Conflict | Resolution |
|---|---|---|
| C1 | IMPLEMENTATION_PLAN Phase 8 verifies "… → track → **pay → review**" | Payment gateways are D3 / Phase 13 and reviews have no backend. Phase 8 **shows payment state only** (no fake Click/Payme/Uzum flows) and has **no reviews / ratings** (`rating` is always `null` and is not displayed). The journey ends at "track + see what is paid / owed". **Since then:** reviews of completed orders exist (§11a) |
| C2 | Phase 8 wants notifications; IMPLEMENTATION_PLAN puts FCM push and notification history in Phase 13 | Phase 8 ships an **in-app feed derived from the order status history** (new read-only endpoint G4). No push, no server-side read state: "read" is a device-local last-seen marker. The client architecture (repository + provider + screen) stays unchanged when Phase 13 adds stored notifications and FCM |
| C3 | Suggested bottom tabs include **Manzillar** (addresses) | Addresses are used while ordering and managed rarely; a fifth primary tab for a settings list costs the directory its tab. Final tabs: **Bosh sahifa · Korxonalar · Buyurtmalar · Profil** with a raised **Buyurtma** button in the middle; notifications open from the bell on the home screen, addresses live in Profil and in the order flow's address step |
| C4 | D6: "OpenStreetMap + MapLibre on clients" | `flutter_map` (pure Dart) with **OSM raster tiles**; no native MapLibre SDK, no API key. The tile URL is build configuration (`MAP_TILE_URL`); the public OSM server is for development only — production needs a tile provider (decision required). Moving to MapLibre vector tiles later is contained in one widget |
| C5 | Phase 8 prompt: phone OTP "ready", CUSTOMER_MANAGEMENT D4: phone change refused until OTP | Phase 8 had no OTP. Now the customer signs in with a code (§8), which verifies the phone; the profile still shows it **read-only** with its verification state, because the API has no way to change it yet |
| C6 | "Forgot password if supported" | Not supported by the backend (AUTHENTICATION.md §8). The login screen shows no reset link (no dead ends); documented |
| C7 | Prompt: Telegram / WhatsApp contact | The public factory resource has `phone` and `secondary_phone` only. The app offers phone calls; no invented messenger links |
| C8 | Prompt examples show `so'm` with an ASCII apostrophe | UI uses the official Latin orthography (`soʻm`, U+02BB) — visually the same, typographically correct; tests assert the exact characters |

Nothing in Phases 2–7 is changed silently: backend additions are listed
in §19 (G1–G6) and are additive.

## 1. Product scope (3.1)

In scope: sign in with a code / sign out; profile, avatar, language;
address book with map picker; factory discovery (search, nearby, map) and
public profiles; live estimates; placing orders (services, sizes,
pickup / delivery, addresses, note); order tracking with the real
timeline; final-price confirmation or decline; cancellation where allowed;
payment state (paid / remaining / credit); order history; in-app activity
feed; calling the factory; change password.

Out of scope (later phases, no fake UI): paying in the app (Phase 13
gateways), promotions, push notifications (Phase 13),
changing the phone number, password reset, chat.

## 2. Target users (3.2)

Households in Tashkent and regional cities with 1–5 carpets
(gilam, palas, blankets) who today phone a factory. Mostly Android,
mid-range phones, often shared mobile data (CGNAT) and patchy coverage;
Uzbek (Latin) or Russian speakers; comfortable with Click / Payme style
apps; expect prices in soʻm, phone-number-first sign-in, and "call the
factory" as the fallback for anything unclear.

## 3. Uzbekistan-specific requirements (3.3)

- Money: `189 980 soʻm` / `189 980 сум` — groups of three separated by a
  non-breaking space, no decimals, never `$` or `UZS`. Signed differences
  `+6 840 soʻm` / `−6 840 soʻm`.
- Phones: input and display `+998 XX XXX XX XX`; the national part is 9
  digits; the field accepts pasted `+998…`, `998…` or `8…`-less forms and
  sends E.164 (the backend normalizes and remains the validator).
- Sizes in metres with a decimal **point or comma** accepted (`3,6` →
  `3.6`), area in m².
- Dates and times in `Asia/Tashkent`, 24-hour clock, day-month order.
- Uzbek Latin first, Russian second (§16).
- Map centred on Tashkent when location is unavailable.
- Low-bandwidth friendly: small payloads, cached reads, no heavy images.

## 4. UX principles (3.4)

1. **The server's numbers, clearly labelled.** Every amount comes from the
   API; estimates are always marked *Taxminiy narx* with the note that the
   final price is set after measuring.
2. **One primary action per screen** (a single filled button).
3. **Never a blank screen**: skeleton → content | empty | error + retry.
4. **Status is text + icon**, colour only reinforces it.
5. **Short forms**, sensible defaults (default address preselected,
   pickup/delivery offered only when the factory offers them).
6. **Honest states**: unverified phone, offline, stale cache, "coming
   later" are stated, never simulated.
7. **Call the factory** is always one tap away on an order.

## 5. Navigation architecture (3.5)

`go_router` with a `StatefulShellRoute` (four tabs keep their own stacks; the
raised order button between them is an action, not a tab)
and an auth redirect:

```
/splash                      decides: token? → /home : /welcome
/welcome  /login  /login/code  /login/telegram  (signed-out stack)
/your-name                   the name of a new account
/home                        tab 1  Bosh sahifa
/factories                   tab 2  Korxonalar (list | map)
  /factories/:id             factory profile
/orders                      tab 3  Buyurtmalar (Faol | Tarix)
  /orders/:id                detail + timeline + actions
/notifications               Bildirishnomalar (bell on the home screen)
/profile                     tab 4  Profil
  /profile/edit  /profile/language  /profile/password  /profile/privacy
  /addresses  /addresses/new  /addresses/:id
/new-order/:factoryId        full-screen wizard (outside the tabs)
```

Deep links map 1:1 (`/orders/42`), ready for push payloads in Phase 13.
A 401 anywhere clears the session and redirects to `/welcome`.

## 6. Screen inventory (3.6)

| Area | Screens |
|---|---|
| Auth | Splash, Welcome, Login (phone number), SMS code, Sign-in with Telegram, Name (new account) |
| Main | Home, Factory directory (list + map), Factory profile |
| Orders | Orders (active / history), Order detail (status, final-price card, timeline, items, totals, payment, actions), Order wizard (services & sizes with live estimate → fulfilment & address → review), Order placed, Cancel / decline reason sheet |
| Addresses | Address list, Address form (add / edit) with map picker, Address picker (in the wizard) |
| Profile | Profile, Edit profile, Avatar sheet (camera / gallery / remove, upload progress, retry), Language, Change password, Privacy |
| Notifications | Activity feed |

Every screen implements loading, empty, error (with retry) and, for
mutations, in-progress and success feedback.

## 7. User journeys (3.7)

1. **First order:** Welcome → phone number → SMS code → name → Home →
   *Buyurtma berish* → pick a factory (nearby or search) → profile →
   *Buyurtma berish* → add carpets with sizes (live estimate) → choose
   pickup / delivery → add address on the map → review → place → order
   detail ("Kutilmoqda").
2. **Tracking:** Home "Faol buyurtma" card or Orders → detail timeline;
   the activity feed lists each status change.
3. **Final price:** the order reaches measuring and is finally priced →
   Home banner + feed item + detail card *Yakuniy narx tayyor* → confirm
   (order proceeds to washing) or decline with a reason (order cancelled).
4. **Changed my mind:** detail → *Bekor qilish* (only when
   `customer_actions.can_cancel`) → reason → cancelled.
5. **Pay:** detail shows paid / remaining / credit and the payment state;
   payment happens with the factory (cash / card) until gateways exist.

## 8. Authentication flow (3.8)

- **SMS code:** the phone number → *Davom etish* (`POST auth/sms/start`) →
  the 6-digit code, typed or pasted; the sixth digit sends it
  (`POST auth/sms/verify`). A new number gets an account at once and one
  question, the name. Design: [SMS_LOGIN.md](SMS_LOGIN.md).
- **Refusals:** 429 → wait message with `Retry-After`; a suspended customer
  → "Hisobingiz bloklangan"; a factory owner, employee or Super Admin reads
  "Bu hisob korxona ilovasi uchun…" / "Bu hisob administrator paneli
  uchun…" and gets no token.
- **Telegram:** *Telegram orqali kirish* under the number → three steps,
  *Telegramni ochish* (`POST auth/telegram/start`, opens the bot) → the
  6-digit code, typed or pasted; the sixth digit sends it
  (`POST auth/telegram/verify`). It also makes the account of a new number.
  An account made with a code has no password: Profile hides *Parolni oʻzgartirish* and
  an e-mail change asks for none (`has_password`). Design:
  [TELEGRAM_LOGIN.md](TELEGRAM_LOGIN.md).
- **Session:** the token and its `expires_at` live in
  `flutter_secure_storage` (Android Keystore / iOS Keychain). On start the
  app restores the token and calls `auth/me`; an expired or revoked token
  (401) returns to Welcome. There is no refresh token (30-day expiry).
- **Logout:** `POST auth/logout` (best effort), then wipe secure storage
  and every cache.

## 9. Order creation flow (3.9)

Backed by `POST customer/factories/{factory}/orders` and the public
estimate. Steps:

1. **Factory** — chosen from the directory or preselected from its
   profile; closed / paused factories (`accepts_orders = false`) cannot
   start the wizard.
2. **Services & sizes** — the factory's `main` services (cleaning) with
   the right input per unit (sqm: length × width; piece: quantity;
   fixed: nothing), plus `additional` services; `delivery`-kind services
   are added in step 3 only when pickup / delivery is chosen. At least one
   cleaning item is required (backend rule mirrored only as a disabled
   button + message; the server decides).
3. **Fulfilment & address** — "Olib ketish" (pickup) and / or "Yetkazib
   berish" (delivery) only if the factory offers them; each needs one of
   the customer's own saved addresses (picker, default preselected, "add
   new" inline).
4. **Review** — the **server estimate** breakdown, the note "Yakuniy narx
   oʻlchovdan keyin aniqlanadi", optional note to the factory, *Buyurtma
   berish*.
5. **Placed** — order number, status, "Buyurtmani koʻrish".

The live estimate is requested (debounced 500 ms, cancelling in-flight
requests) whenever the item list changes; 429 shows "biroz kuting". Money
fields are never sent. A network loss disables *Buyurtma berish*.

## 10. Order tracking flow (3.10)

The timeline is built from `history` (actual transitions with times) and
the order's **possible remaining path** derived from the lifecycle in
ORDER_MANAGEMENT §4 for display only: done steps (✓ with time), the
current step (●), upcoming steps (○). Upcoming steps respect the order's
`pickup_required` / `delivery_required`. Cancelled / rejected orders show
the terminal step with its reason and no upcoming steps. The measuring
step shows a "Narx tasdiqlanishi kutilmoqda" sub-state when
`awaiting_final_confirmation` is true, and "Narx tasdiqlandi" after the
`final_price_confirmed` history event. No status is invented; unknown
future statuses from the API render generically.

## 11. Final-price confirmation flow (3.11)

When the order detail says `awaiting_final_confirmation: true` (and
`customer_actions.can_confirm_final`):

- A prominent card at the top of the detail (and a Home banner): *Yakuniy
  narx tayyor* — estimated total, final total, difference (signed, from
  the API's `difference`), the final measurements of each item, and the
  full final breakdown on tap.
- *Narxni tasdiqlash* → confirmation dialog → `POST …/confirm-final` →
  refreshed detail ("Narx tasdiqlandi").
- *Rad etish* (only when `customer_actions.cancel_declines_final_price`)
  → reason sheet (3–500 chars, required) → `POST …/cancel` → cancelled.
- There is no path around it: the detail keeps showing the card until the
  server state changes; the app never changes status locally.

## 11a. Reviewing a completed order

While `customer_actions.can_review` is true the detail asks *Xizmat sizga
yoqdimi?*: five stars (each at least 44 dp, read out as "5 yulduzdan 4
tasi") and *Bahoni yuborish*, enabled once a star is chosen →
`POST …/review`. Afterwards the card shows the given stars; they cannot be
changed (BUSINESS_RULES §18). `order_already_reviewed` (another phone was
faster) is explained and the order reloads.

## 12. Address management (3.12)

List (default first), add, edit, delete, make default. The form has
title (chips: Uy, Ish, Boshqa + free text), full address, apartment,
entrance, floor, delivery notes, and a **map picker** (required
coordinates; "use my location" via `geolocator`, falls back to Tashkent).
Backend rules (≤ 20, one default, first is default, deleting the default
promotes the oldest) are **not** re-implemented: the UI reflects the
server's response and shows its errors (e.g. the 21st address).

## 13. Factory discovery (3.13)

- **Nearby** (with location permission): `GET factories/nearby` — distance,
  open now, pickup / delivery badges, minimum order.
- **Search / browse** (always available): `GET factories?search=&city=`
  (G1) — for users who deny location or look for a known name.
- **Starting an order** (the *Buyurtma* button): asks for the location each
  time it is not known, then offers the companies that take orders within
  50 km. Distance and `price_per_sqm_from` weigh together: 10 % above the
  lowest price counts as one more kilometre; companies without such a price
  are last. Nobody around takes orders, or no location → the cheapest ones
  (`GET factories?sort=price`). A refusal explains why it is needed (*Ruxsat
  berish*, or the phone's settings) but never blocks ordering: the app stores
  do not allow that, and somebody may order for another address. Quality
  counts in both lists: each star below five weighs as much as five
  kilometres. The average is taken as if five more customers had given four
  stars, so one review decides little and a company without reviews is
  neither punished nor preferred.
- **Map** tab: markers of the loaded factories, tap → card → profile.
- **Profile:** logo, name, open now, address, distance (if known), phones
  (tap to call), working hours (week, today highlighted), services with
  current prices by unit, pickup / delivery, minimum order, *Buyurtma
  berish*. Only fields of the public allow-list are used; `rating`
  (★ average and number of reviews, here and on the cards) is shown only when
  it exists.

## 14. Pricing presentation (3.14)

- Service prices: `12 000 soʻm / m²`, `35 000 soʻm / dona`,
  `20 000 soʻm`.
- Estimate / final breakdown: one row per line from the API
  (`7.35 m² × 12 000` → `88 200 soʻm`), then subtotal groups, discount (if
  any), **minimum-order top-up shown explicitly** ("Minimal buyurtma
  uchun qoʻshimcha 25 000 soʻm" with the minimum), delivery, total.
- The client multiplies nothing: the `m² × price` text is built from the
  line's `quantity` and `unit_price` strings and the amount shown is the
  API's `amount`.
- Payment: *Toʻlanmagan / Qisman toʻlangan / Toʻlangan / Ortiqcha
  toʻlangan* from the API's `payment.state` / `payment_state`; paid,
  remaining and credit ("Sizga qaytariladi") shown as returned.

## 15. Notification strategy (3.15)

- Phase 8: `GET customer/notifications` (G4) — the customer-visible
  events of their orders (created, accepted, rejected, pickup, received,
  measuring, final price confirmed / declined, washing, drying, ready,
  delivering, completed, cancelled), newest first, paginated, each with
  the order number and time; the reason for cancelled / rejected.
- Unread = newer than the device's last-seen marker (stored locally);
  the tab shows a badge; opening the feed marks all as seen.
- The feed refreshes on app resume and pull-to-refresh. No background
  polling, no fake push.
- Phase 13 (as built): the tab lists stored notifications
  (`GET notifications`) with the server's read state; the badge is the
  server unread count; a tap marks read and opens the order; FCM push is
  registered after sign-in (permission asked then), foreground messages
  refresh the list and badge, taps deep-link to `/orders/{id}`. The
  device-local last-seen marker is gone. Details:
  `docs/mobile/PUSH_NOTIFICATIONS.md`.

## 16. Localization (3.16)

`flutter_localizations` + `gen_l10n` ARB files: `app_uz.arb` (template),
`app_ru.arb`; `app_en.arb` can be added without code changes. Locale
resolution: saved choice → profile `preferred_locale` → device locale
(uz / ru) → Uzbek. Changing the language updates the app immediately and
`PATCH customer/profile {preferred_locale}` when signed in. Status names,
payment states, units, errors, dates and plurals are localized; factory
and service names are shown as the factory entered them. No UI string is
hard-coded in widgets (an analyzer-backed test scans for literals).
Details: `docs/mobile/LOCALIZATION.md`.

## 17. Accessibility (3.17)

Material 3 with text scaling respected (layouts tested at 1.3×; all screens checked once at 1.6× on 320 dp), 44 dp
minimum targets, WCAG AA contrast for text on the brand colours,
`Semantics` labels on icon buttons, status chips and the timeline, focus
order following reading order, no information by colour alone (icons +
words), reduced motion honoured (`MediaQuery.disableAnimations`).

## 18. Offline / cache strategy (3.18)

- Read-through cache (`shared_preferences`, JSON) for profile, addresses,
  the last factory list and the first page of orders; shown immediately
  with a "offline — maʼlumotlar yangilanmagan boʻlishi mumkin" banner when
  the network fails, replaced when the network answers.
- Signed avatar / logo URLs expire (30 min) and are never cached
  long-term; images fall back to initials / placeholders.
- **Mutations never run from cache**: placing, confirming, declining,
  cancelling, address and profile changes require a live request; buttons
  are disabled offline and errors say so. No offline queue.
- Logout and 401 wipe the cache.

## 19. API integration architecture (3.19)

```
Widget ─watch→ Provider (Riverpod) ─→ Repository ─→ ApiClient (dio) ─→ /api/v1
                       │                    │            ├ AuthInterceptor (Bearer, 401 → session end)
                       │                    │            ├ envelope unwrapping → data map
                       │                    │            └ DioException → ApiException (typed)
                       │                    └─ DTOs (fromJson, tolerant of added fields)
                       └─ AsyncValue<loading | data | error>
```

Repositories: `AuthRepository`, `ProfileRepository`, `AddressRepository`,
`FactoryRepository`, `EstimateRepository`, `OrderRepository`,
`NotificationRepository`. DTOs follow the OpenAPI schemas exactly; unknown
fields are ignored, missing optional fields are null. Details:
`docs/mobile/API_INTEGRATION.md`.

**Backend gaps closed in Phase 8** (additive; OpenAPI + markdown updated;
tested):

| # | Gap | Addition |
|---|---|---|
| G1 | Directory only by coordinates | `GET factories` — public, paginated, `search` (name, city, district), `city` |
| G2 | Order list needs client-side payment logic, no active/history split | `payment_state`, `awaiting_final_confirmation` on `CustomerOrder`; `?state=open\|closed` |
| G3 | Cancel / confirm availability would be re-implemented in the app | `customer_actions` on the customer order view, computed by `OrderWorkflow` |
| G4 | No notifications API | `GET customer/notifications` (derived feed, read-only) |
| G5 | Blocked-customer / paused-factory refusals only as English text | optional `code` on those 422 errors: `customer_blocked`, `factory_not_accepting_orders` |
| G6 | No factory phone on an order (factory may be delisted later) | `factory.phone` on the order detail |

## 20. Error handling (3.20)

`ApiException` kinds → user messages (localized):

| Kind | Message (uz) |
|---|---|
| network / timeout | Internet aloqasi mavjud emas. *Qayta urinib koʻrish* |
| 401 | session ends → Welcome ("Qaytadan kiring") |
| 403 | Bu amalga ruxsat yoʻq / Hisobingiz bloklangan |
| 404 | Topilmadi (factory: "Ushbu xizmat hozircha buyurtma qabul qilmayapti") |
| 422 validation | field messages under the fields + "Maʼlumotlarni tekshiring." |
| 422 rule | localized by `code` when present (`customer_blocked` → "Buyurtma berish hozircha mavjud emas.", `factory_not_accepting_orders` → "Ushbu xizmat hozircha buyurtma qabul qilmayapti."), otherwise a generic line **plus the server's message** |
| 429 | Juda koʻp urinish. Biroz kuting |
| 5xx | Serverda xatolik. Keyinroq urinib koʻring |

The `X-Request-Id` of a failed response is kept on the exception (shown
in debug builds only) for support.

## 21. Security (3.21)

Token only in secure storage; never logged (the dio log interceptor exists
only in development and redacts `Authorization`); passwords never stored;
no secrets in source (all configuration via `--dart-define`); production
builds require `https://` API URLs and disable cleartext traffic
(`network_security_config` allows cleartext only for the development
flavour's local hosts); no analytics of personal data; caches wiped on
logout / 401; the app never sends ids or money the API forbids (and the
API refuses them anyway).

## 22. Analytics / events (3.22)

`AnalyticsSink` interface with a no-op implementation (debug builds log
event names only). Events: `app_opened`, `sign_up_completed`,
`login_completed`, `factory_viewed`, `estimate_requested`,
`order_started`, `order_created`, `order_cancelled`, `final_price_viewed`,
`final_price_confirmed`, `final_price_declined`, `order_reviewed`, `address_created`,
`language_changed`. Parameters are ids and enums only (factory id, item
count, status) — never names, phones, addresses, amounts or free text.

## 23. Future payment integration boundaries (3.23)

The order detail's payment block renders `payment` from the API. A
`PaymentMethodsSection` slot exists but renders nothing until the backend
exposes gateway endpoints (D3: Payme, Click, Uzum, card). No gateway SDK,
URL or deep link is included in Phase 8.

## 24. Testing strategy (3.24)

Flutter: unit (money / phone / measurement formatting, DTO parsing from
contract fixtures, error mapping, timeline building, locale resolution),
widget (login, factory card, order card, estimate breakdown, timeline,
final-price card, address form), a headless end-to-end journey through
the real app widget tree against a contract-faithful fake API, and a live
contract test that runs the real repositories against the Docker API.
Backend: Laravel feature tests for G1–G6; the full suite stays green.
Details: `docs/mobile/TESTING.md`.

## 25. Acceptance criteria (3.25)

The 28 criteria of the Phase 8 instructions, verified as: build (APK),
automated tests (unit / widget / journey / contract), backend suite,
OpenAPI lint, docs sync, and a live run against the development stack.
Section "Verification" below records the outcome.

## 26. Verification (Phase 8 gate)

- **Flutter:** `flutter analyze` clean; `dart format` clean (page width
  120); **68 tests** passing — unit (formatting, config, error mapping,
  DTO parsing of captured API responses, draft and timeline logic,
  localization completeness / orthography / no hard-coded strings),
  widget (cards, breakdown incl. minimum top-up and Russian, timeline,
  final-price card, badges) and full-app journeys (sign-in, registration,
  session expiry, logout, language; the complete
  login → factory → estimate → address → order → detail → final price →
  confirmation journey; decline, cancel availability, payments / credit,
  blocked customer, offline cache, address creation, notifications).
- **Live contract test** (the app's repositories against the Docker API):
  passed — profile, addresses, directory (browse, profile, nearby),
  estimate, order list and details (payment state and actions consistent
  with the list), place → cancel, feed.
- **Release APK** (`flutter build apk --release`, staging config):
  `uz.carpetplatform.customer` 0.8.0, label "Gilam yuvish" / "Чистка
  ковров", permissions INTERNET + location, `usesCleartextTraffic=false`.
- **Visual check:** the web build driven through its accessibility tree
  against the development API (20 screens, uz + ru); findings fixed
  before the gate: tab labels wrapping ("Xabarlar" / "События" as tab
  labels), no exit from a deep-linked wizard (close button added),
  add-service chips announced as checkboxes (now buttons), a historic
  "final price ready" feed item worded as a call to action. Screenshots:
  `docs/mobile/screenshots/`.
- **Backend:** 468 tests passing (9 new for G1–G6); 14/14 mutants of the
  new rules caught (one survivor found a missing test — added);
  OpenAPI valid; docs sync green; no migrations; tenant isolation
  unchanged (all new customer data is scoped by `forCustomer`).
