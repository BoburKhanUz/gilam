# Organization mobile app — guide

The factory staff app in `mobile-app-organization/` (Flutter, Android + iOS +
web build for checks). Design and decisions:
[`docs/architecture/ORGANIZATION_MOBILE_APP.md`](../../architecture/ORGANIZATION_MOBILE_APP.md).

| Guide | Contents |
|---|---|
| [UX_FLOW.md](UX_FLOW.md) | Journeys: sign-in, work queue, order workflow, measurement, final price, payment, customers; Phase 10 report, expenses, refund, analytics |
| [SCREEN_MAP.md](SCREEN_MAP.md) | Every screen, its route, its permission and its endpoints |
| [API_INTEGRATION.md](API_INTEGRATION.md) | Client architecture, endpoints used, errors, pagination, cache |
| [PERMISSIONS.md](PERMISSIONS.md) | The backend permission keys and what each shows in the app |
| [LOCALIZATION.md](LOCALIZATION.md) | Uzbek (Latin) / Russian, money, phones, time |
| [TESTING.md](TESTING.md) | Unit, widget, journeys A–H, live contract tests, screenshots |

## Run

```bash
cd mobile-app-organization
flutter pub get
flutter run --dart-define=APP_ENV=development    # local Docker API
```

Development defaults: Android emulator → `http://10.0.2.2:8080/api/v1`,
web → `http://localhost:8080/api/v1` (run web with `-d chrome --web-port
8099`: the API allows browser calls only from `CORS_ALLOWED_ORIGINS`,
`http://localhost:8099` in Docker development, Phase 14). Sign in with a factory owner or
employee account of the local stack (demo seed accounts are documented only
in the seeders and never in these guides).

## Configuration (`--dart-define`)

| Key | Values |
|---|---|
| `APP_ENV` | `development` (default), `staging`, `production` |
| `API_BASE_URL` | required outside development, **https only** |
| `ERROR_DSN` | optional: GlitchTip crash and error reports (Phase 16c), **https** outside development; empty: none |

The app has no map, so it needs no tile provider. An invalid configuration
shows a "misconfigured" screen instead of starting. No production URL, key
or credential exists in the source.

## Builds

```bash
flutter build apk --debug                                   # development (local stack)
flutter build apk --release \
  --dart-define=APP_ENV=production \
  --dart-define=API_BASE_URL=https://<api-host>/api/v1
flutter build web --release --no-web-resources-cdn --dart-define=APP_ENV=development   # visual checks
```

Application id `uz.carpetplatform.organization`, labels "Gilam korxona" /
"Ковры: предприятие". Release builds are HTTPS-only
(`usesCleartextTraffic="false"`); cleartext is enabled only in the debug /
profile manifests for the local stack. Permissions: INTERNET and
notifications. Store releases: [RELEASE_CHECKLIST.md](../RELEASE_CHECKLIST.md).

**Signing:** `android/key.properties` (git-ignored, same format as the
customer app: `storeFile`, `storePassword`, `keyAlias`, `keyPassword`).
Without it (or with an incomplete one / a missing keystore) a release
build **fails before compiling** (Phase 15, QF9) — it is never signed with
the debug key; see [the customer app's notes](../README.md#release-signing).

## Shared code

`mobile-packages/carpet_mobile_core` (path dependency, also used by the
customer app): configuration, typed API errors, the API client and pages,
secure token and local storage, the read-through cache, money / phone /
Tashkent-time formatting, JSON and paging helpers. It has no user-facing
strings; each app localizes.
