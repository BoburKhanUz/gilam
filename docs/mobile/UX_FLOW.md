# Customer app — UX flows and design system

Product rules: [`CUSTOMER_MOBILE_APP.md`](../architecture/CUSTOMER_MOBILE_APP.md) §4–§15.

## Navigation

```
Splash ──(token? /auth/me)──┬── Welcome ── Phone ── Code ─────┐
                            └──────────────────────────────────┴──▶ Shell (bottom navigation)
Tab bar:     Bosh sahifa │ Korxonalar │  (+) Buyurtma  │ Buyurtmalar │ Profil
             /home         /factories    order button    /orders       /profile
             │             └ /factories/:id              └ /orders/:id ├ edit · language · password · privacy
             └ bell → /notifications                                   └ addresses
Full screen: /new-order/:factoryId → /order-placed/:id ;  /address/new · /address/:id
```

The raised **Buyurtma** button is not a tab: it opens the sheet "Korxonani
tanlang" with the companies that accept orders now (and "Barcha korxonalar"),
near and cheap ones first; it asks for the location each time, and explains
why when refused (CUSTOMER_MOBILE_APP.md §13),
then the wizard. The badge on **Buyurtmalar** counts the orders waiting for the
customer to confirm the final price.

Any 401 → Welcome ("Sessiya tugadi"). Deep links are the paths above.

## Journeys

| # | Journey | Screens |
|---|---|---|
| 1 | First order | Welcome → phone number → code (SMS, or the Telegram bot) → name (new account) → Home → *Buyurtma* button (pick a company) or Korxonalar (search / nearby / map) → Factory → Wizard (services & sizes, live server estimate) → Fulfilment & address (map pin) → Review → Placed → Order |
| 2 | Track | Home "Faol buyurtma" / Orders → Order: status, timeline (✓ done with time · ● current · ○ upcoming), items, totals, payment |
| 3 | Final price | Home banner / feed item / Order "Narx tasdiqlanishi kutilmoqda": final price, estimate and difference, final sizes → confirm (dialog) or decline (reason sheet) |
| 4 | Cancel | Order → "Buyurtmani bekor qilish" (only when the server allows) → reason → cancelled; otherwise "call the factory" |
| 5 | Money | Order → Payment: state, payable, paid, remaining or "Sizga qaytariladi" (credit); no in-app payment yet |
| 6 | Review | Completed order → five stars → "Bahoni yuborish" → "Sizning bahoyingiz"; once, never changed |
| 7 | Account | Profile → edit (name, e-mail with current password), avatar (camera / gallery / remove, progress, retry), addresses, language, password (only an account that has one), logout |

## District (SERVICE_AREAS.md)

Every list of companies — Home, Korxonalar, the order sheet — is for one
district, chosen as region → district and kept on the phone until sign-out:

| District | What the customer sees |
|---|---|
| not chosen | "Gilamni qayerdan olib ketamiz?" and *Tumanni tanlash*; no companies |
| open | the companies that serve it, near and cheap ones first when the location is known |
| closed | "Hududingizda hali ishlamayapmiz", *Ochilganda xabar bering* (stored on the server) and *Boshqa tuman tanlash*; never companies from elsewhere |

The district is chosen by hand: the platform has no district borders, so the
phone's location only orders the list. An address names its district too (the
chosen one unless changed); the server checks it when the order is placed.
The `district.opened` notification switches to that district and opens
Korxonalar.

## Order wizard

1. **Xizmatlar** — cleaning services as buttons; each added line gets the right
   input: m² → *Uzunligi × Eni* (metres, comma or point), piece → stepper,
   fixed → nothing. Extras as cards with a check. The total stands on the bar at the bottom. The area and amount under each line
   and the whole breakdown come from `POST factories/{id}/estimate`
   (debounced; the last result stays visible while recalculating).
   *Davom etish* needs ≥ 1 cleaning line with valid sizes.
2. **Topshirish** — "Uydan olib ketish" / "Uyga yetkazib berish" only when
   the factory offers them; each needs one of my addresses (default
   preselected, "Tanlash" opens the address book). Note to the factory. The factory's pickup/delivery
   charge is added as its listed service and priced by the server.
3. **Tasdiqlash** — summary, server estimate ("Taxminiy narx" + "Yakuniy
   narx oʻlchovdan keyin aniqlanadi."), minimum-order top-up shown
   explicitly, *Buyurtma berish*. Errors show the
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
| Navy (primary) | `#1E2A78` — headers, main buttons, selected tab |
| Red (accent) | `#C4372B` — the order button, badges, "needs you" marks; never for ordinary buttons |
| Attention | amber container `#FFF1D0` with `#6B4400` text — "action needed" (final price) |
| Success / danger | green `#17794A` / red `#A32A20` (AA on white) |
| Dark theme | background `#0D1022`, cards `#171B33`, primary `#B4BDFF`; the brand navy and red stay on the hero, badges and the order button |
| Carpet motif | diamond pattern on navy surfaces, drawn in code (`shared/widgets/brand.dart`) |
| Radius | see `Radii` in `app_theme.dart`; chips and the "add service" buttons are pills |
| Spacing | 4 · 8 · 12 · 16 · 24 · 32 |
| Buttons | filled primary 52 dp high, one per screen; outlined secondary |
| Touch targets | main actions 52 dp, everything else ≥ 44 dp |
| Type | Manrope for headings, Onest for text (bundled, SIL OFL; Onest supplies `ʻ` and the Uzbek Cyrillic letters Manrope lacks), Poppins ExtraBold Italic for the name "GilamGo" beside the sign, text scaling respected |

Status chips always carry words, never colour alone; the timeline uses ✓ / ● / ○
icons as well as colour. Money is right-aligned in breakdowns; totals are
bold. Dark theme follows the system.
