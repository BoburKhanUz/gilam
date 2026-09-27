# Customer app — UX flows and design system

Product rules: [`CUSTOMER_MOBILE_APP.md`](../architecture/CUSTOMER_MOBILE_APP.md) §4–§15.

## Navigation

```
Splash ──(token? /auth/me)──┬── Welcome ── Login / Register ──┐
                            └──────────────────────────────────┴──▶ Shell (bottom navigation)
Shell tabs:  Bosh sahifa │ Xizmatlar │ Buyurtmalar │ Bildirishnomalar │ Profil
             /home         /factories   /orders      /notifications     /profile
                           └ /factories/:id           └ /orders/:id     ├ edit · language · password · privacy
                                                                        └ addresses
Full screen: /new-order/:factoryId → /order-placed/:id ;  /address/new · /address/:id
```

Any 401 → Welcome ("Sessiya tugadi"). Deep links are the paths above.

## Journeys

| # | Journey | Screens |
|---|---|---|
| 1 | First order | Welcome → Register → Home → Xizmatlar (search / nearby / map) → Factory → Wizard (services & sizes, live server estimate) → Fulfilment & address (map pin) → Review → Placed → Order |
| 2 | Track | Home "Faol buyurtma" / Orders → Order: status, timeline (✓ done with time · ● current · ○ upcoming), items, totals, payment |
| 3 | Final price | Home banner / feed item / Order card "Yakuniy narx tayyor": estimate vs final vs difference, final sizes → confirm (dialog) or decline (reason sheet) |
| 4 | Cancel | Order → "Buyurtmani bekor qilish" (only when the server allows) → reason → cancelled; otherwise "call the factory" |
| 5 | Money | Order → Payment: state, payable, paid, remaining or "Sizga qaytariladi" (credit); no in-app payment yet |
| 6 | Account | Profile → edit (name, e-mail with current password), avatar (camera / gallery / remove, progress, retry), addresses, language, password, logout |

## Order wizard

1. **Xizmatlar** — cleaning services as chips; each added line gets the right
   input: m² → *Uzunligi × Eni* (metres, comma or point), piece → stepper,
   fixed → nothing. Extras as checkboxes. The area and amount under each line
   and the whole breakdown come from `POST factories/{id}/estimate`
   (debounced; the last result stays visible while recalculating).
   *Davom etish* needs ≥ 1 cleaning line with valid sizes.
2. **Topshirish** — "Uydan olib ketish" / "Uyga yetkazib berish" only when
   the factory offers them; each needs one of my addresses (default
   preselected, "Manzil qoʻshish" inline). The factory's pickup/delivery
   charge is added as its listed service and priced by the server.
3. **Tasdiqlash** — summary, server estimate ("Taxminiy narx" + "Yakuniy
   narx oʻlchovdan keyin aniqlanadi."), minimum-order top-up shown
   explicitly, note to the factory, *Buyurtma berish*. Errors show the
   localized message plus the server's detail.

## States (every screen)

| State | Pattern |
|---|---|
| Loading | pulsing skeleton blocks (static when animations are reduced) |
| Empty | icon + title + hint (+ action) |
| Error | icon + localized message (+ server detail for rule refusals) + *Qayta urinib koʻrish* |
| Offline with cache | the cached list + "Internet yoʻq — maʼlumotlar yangilanmagan boʻlishi mumkin." banner; actions that change data are unavailable |
| Mutation | button shows progress and ignores taps; snackbar on success; server state re-read after errors |

## Design system

| Token | Value |
|---|---|
| Primary | `#0B6E99` (Material 3 seed) — trust, water |
| Attention | amber 700 `#B45309` — "action needed" (final price) |
| Success / danger | green 700 / red 700 (AA on white) |
| Radius | cards 16, buttons 14, inputs 12, chips 20 |
| Spacing | 4 · 8 · 12 · 16 · 24 · 32 |
| Buttons | filled primary 52 dp high, one per screen; outlined secondary |
| Touch targets | ≥ 48 dp |
| Type | Material 3 scale, system font (Latin + Cyrillic), text scaling respected |

Status chips always combine an icon and words; the timeline uses ✓ / ● / ○
icons as well as colour. Money is right-aligned in breakdowns; totals are
bold. Dark theme follows the system.
