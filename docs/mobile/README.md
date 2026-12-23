# Customer mobile app (`mobile-app-customer/`)

Flutter client of the Laravel API for customers in Uzbekistan (Phase 8).
Design and decisions: [`../architecture/CUSTOMER_MOBILE_APP.md`](../architecture/CUSTOMER_MOBILE_APP.md).
Also: [UX_FLOW](UX_FLOW.md) · [API_INTEGRATION](API_INTEGRATION.md) ·
[LOCALIZATION](LOCALIZATION.md) · [TESTING](TESTING.md).

The app never computes money, statuses or permissions: it shows what the
API returns and sends only what the API accepts.

Since Phase 9 its client core (configuration, API client and typed errors,
token / local storage, read-through cache, money / phone / Tashkent-time
formatting, JSON and paging helpers) lives in the shared package
[`mobile-packages/carpet_mobile_core`](../../mobile-packages/carpet_mobile_core/README.md);
`lib/core/...` and `lib/shared/models/...` re-export it, so imports are
unchanged. The factory staff app is documented in
[`organization/`](organization/README.md).

## Screens (development API, demo data)

| Home | Factory | Wizard + live estimate | Final price |
|---|---|---|---|
| ![](screenshots/03-home.png) | ![](screenshots/05-factory.png) | ![](screenshots/13-wizard-estimate.png) | ![](screenshots/07-final-price.png) |
| **Payment / credit** | **Activity feed** | **Final price (ru)** | **Home (ru)** |
| ![](screenshots/11-overpaid-payment.png) | ![](screenshots/15-notifications.png) | ![](screenshots/19-final-price-ru.png) | ![](screenshots/20-home-ru.png) |

## Toolchain

| | Version |
|---|---|
| Flutter | 3.47.5 (stable), Dart 3.13: the apps' `pubspec.yaml` pin this release, `pub get` refuses another |
| Android | compile/target SDK from Flutter (36), min SDK from Flutter; JDK 17+ |
| iOS | architecture-ready (permissions and localizations in `Info.plist`); not built in CI yet |

## Run against the local stack

1. Start the backend (`docker compose up -d` in the repository root) with
   demo data: `php artisan db:seed --class=DemoDataSeeder` (local only;
   needs `DEMO_USER_PASSWORD` in the environment — the password is never
   written in docs or code). `DemoOrderScenariosSeeder` adds orders in the
   states the app shows (awaiting final-price confirmation, washing +
   partially paid, ready + overpaid).
2. `cd mobile-app-customer && flutter pub get`
3. Android emulator: `flutter run` (development default API:
   `http://10.0.2.2:8080/api/v1`). Physical phone on the same Wi-Fi:
   `flutter run --dart-define=API_BASE_URL=http://<your-LAN-IP>:8080/api/v1`
   (nginx listens on all interfaces in development). Web:
   `flutter run -d chrome --web-port 8099` (default
   `http://localhost:8080/api/v1`; the API allows browser calls only from
   the origins in `CORS_ALLOWED_ORIGINS` — Docker development allows
   `http://localhost:8099`, Phase 14).
4. Sign in as the demo customer (`customer@demo.local` or `+998 90 000 00 21`).

## Configuration (`--dart-define`, never secrets)

| Key | development | staging / production |
|---|---|---|
| `APP_ENV` | `development` (default) — shows a DEV banner, debug analytics log | `staging` / `production` |
| `API_BASE_URL` | defaults to the local stack | **required**, must be `https://…/api/v1` |
| `MAP_TILE_URL` | public OpenStreetMap tiles | **required** — a tile provider allowed for production traffic (`{z}/{x}/{y}`) |
| `ERROR_DSN` | empty (nothing reported); a local GlitchTip may be `http://` | optional — the GlitchTip project's DSN, **https** (Phase 16c) |

An invalid configuration shows a "misconfigured" screen instead of starting.
No production URL exists in the source.

## Builds

```bash
flutter build apk --debug                                   # development (local stack)
flutter build apk --release \
  --dart-define=APP_ENV=production \
  --dart-define=API_BASE_URL=https://<api-host>/api/v1 \
  --dart-define=MAP_TILE_URL=https://<tiles-host>/{z}/{x}/{y}.png
```

Release builds are HTTPS-only (`usesCleartextTraffic="false"`); cleartext is
enabled only in the debug/profile manifests for the local stack. Store
releases: [RELEASE_CHECKLIST.md](RELEASE_CHECKLIST.md) (signed bundles,
version codes, the Play forms).

**Signing:** create `android/key.properties` (git-ignored):

```properties
storeFile=/secure/path/upload-keystore.jks
storePassword=…
keyAlias=upload
keyPassword=…
```

<a id="release-signing"></a>**Release signing (Phase 15, QF9):** `flutter build apk --release` and
`flutter build appbundle` **fail before compiling** when `key.properties` is
missing, lacks one of the four values, or names a keystore that does not
exist — a release build is never signed with the debug key. Debug and
profile builds need no signing. A relative `storeFile` is resolved against
`android/app/`. Never commit the keystore or the passwords (`*.jks`,
`key.properties` are git-ignored); CI uses a throwaway keystore created per
run. The same applies to the organization app (`uz.carpetplatform.organization`).
Application id: `uz.carpetplatform.customer`.

**Push (optional):** place the Firebase `google-services.json` at
`android/app/google-services.json` (git-ignored) before building; without it
the app builds with push disabled. See [PUSH_NOTIFICATIONS.md](PUSH_NOTIFICATIONS.md).

## Structure

```
lib/
├── core/         config, errors, network (ApiClient), storage, localization,
│                 routing (go_router), theme, utils (money, phone, time), analytics
├── features/     auth · home · factories · estimates · orders · addresses ·
│   └── <feature>/{data (DTOs + repositories), application (providers), presentation}
├── shared/       widgets (state views, badges, form fields, map), models (json, paged)
├── l10n/         app_uz.arb (template), app_ru.arb + generated localizations
├── app.dart      MaterialApp.router
└── main.dart     configuration, ProviderScope
```

## State management: Riverpod 3 (no code generation)

Chosen after the audit (no existing Flutter code or conventions): providers
give dependency injection and `AsyncValue` (loading / error / data) per
screen, are overridden in tests without mocks frameworks, and avoid global
mutable singletons. Automatic retry is off (errors surface immediately with
a retry button). Screen data providers are `autoDispose`; the session is the
only long-lived state.

## Dependencies (each justified)

`flutter_riverpod` (state/DI), `go_router` (navigation, deep links, auth
redirect), `dio` (interceptors, timeouts, upload progress),
`flutter_secure_storage` (token in Keystore/Keychain), `shared_preferences`
(read-only cache, language), `intl` (dates),
`url_launcher` (call a factory), `image_picker` (avatar), `geolocator`
("use my location"), `flutter_map` + `latlong2` (OpenStreetMap, D6 — no
API key). Through `carpet_mobile_core`: `firebase_core` +
`firebase_messaging` (push, Phase 13 — see [PUSH_NOTIFICATIONS.md](PUSH_NOTIFICATIONS.md))
and `sentry_flutter` (crash and error reports to our own GlitchTip, Phase 16c:
errors only, no user, no breadcrumbs, no screenshots; off without
`ERROR_DSN` — `carpet_mobile_core/lib/errors/error_reporting.dart`).
No analytics or payment SDK.

## Demo mode

Demo = the development build against the development backend seeded with
the demo data above; nothing fake is compiled into the app. Staging and
production builds show no DEV banner and never contain demo data.
