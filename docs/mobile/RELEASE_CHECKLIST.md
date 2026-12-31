# Mobile release checklist (Google Play)

Phase 16c, package G ([`PHASE_16C_COMPLETION.md`](../architecture/PHASE_16C_COMPLETION.md) §3).
Android only; iOS is not released yet. Steps marked **owner** need the
owner's accounts or decisions; everything else is in the repository.

## 1. The apps

| | Customer app | Organization app |
|---|---|---|
| Directory | `mobile-app-customer/` | `mobile-app-organization/` |
| Application id | `uz.carpetplatform.customer` | `uz.carpetplatform.organization` |
| Android | 7.0+ (minSdk 24), targetSdk 36 | same |
| Accounts | sign-up in the app (phone, optional e-mail) | staff accounts, created by the factory owner |
| Permissions | internet, notifications, location (foreground only, "use my location" and when an order starts) | internet, notifications |

## 2. One-time setup (owner)

1. **Google Play Console** developer account. A *personal* account created
   after 13 November 2023 must run a closed test with at least 12 testers
   for 14 days before it can publish to production; an *organization*
   account (needs a D-U-N-S number) does not.
2. Create both apps in Play Console (default language Uzbek, Russian as a
   translation). Keep **Play App Signing** on (the default): Google holds
   the app signing key; we hold only the **upload key**.
3. Upload key — once, on the owner's computer:

   ```bash
   keytool -genkeypair -v -keystore upload-keystore.jks -storetype PKCS12 \
     -alias upload -keyalg RSA -keysize 4096 -validity 10000
   ```

   Keep the keystore and its password in the password manager and an
   offline copy. Never commit it. A lost or leaked upload key is replaced
   through Play Console (App integrity → request upload key reset).
4. GitHub → Settings → Environments → **`mobile-release`** (add required
   reviewers if wanted):
   - secrets `ANDROID_UPLOAD_KEYSTORE_BASE64` (`base64 -w0 upload-keystore.jks`),
     `ANDROID_UPLOAD_KEYSTORE_PASSWORD`, `ANDROID_UPLOAD_KEY_ALIAS` (`upload`),
     `ANDROID_UPLOAD_KEY_PASSWORD`, `CUSTOMER_APP_GOOGLE_SERVICES_JSON`,
     `ORGANIZATION_APP_GOOGLE_SERVICES_JSON` (the contents of each app's
     `google-services.json`);
   - variables `MOBILE_API_BASE_URL` (`https://<API_DOMAIN>/api/v1`),
     `MOBILE_MAP_TILE_URL`, `CUSTOMER_APP_ERROR_DSN`, `ORGANIZATION_APP_ERROR_DSN`.
5. **Firebase:** both Android apps registered in the project (by their
   application ids); the server side is in [PUSH_NOTIFICATIONS.md](PUSH_NOTIFICATIONS.md)
   and DEPLOYMENT.md. Without `google-services.json` a build has no push.
6. **GlitchTip:** projects `customer-app` and `organization-app`; their DSNs
   as shown by GlitchTip (`https://<key>@<ERRORS_DOMAIN>/<id>`) are the two
   `*_ERROR_DSN` variables ([MONITORING.md](../operations/MONITORING.md) §2.4).
   Without one, that app reports no crashes.
7. **Map tiles** (decision Q12): a provider that allows production traffic
   from apps; its URL template (`{z}/{x}/{y}`) is `MOBILE_MAP_TILE_URL`. If
   the URL carries a key, restrict it to the app in the provider's console.
8. **Privacy policy URL** (Q12): a public page, required by Play for both
   apps. It covers what §5 lists, crash reports to our own GlitchTip,
   push delivery through Firebase, and how to have an account deleted.

## 3. Versions

`pubspec.yaml` → `version: X.Y.Z+N`. `X.Y.Z` is what users see. `N`, the
Play **version code**, is `X·1000000 + Y·10000 + Z·100 + B`, where `B`
(0–99) counts the builds of that version:

| Version | First build | Second build of the same version |
|---|---|---|
| 1.0.0 | `1.0.0+1000000` | `1.0.0+1000001` |
| 1.2.3 | `1.2.3+1020300` | `1.2.3+1020301` |

Minor and patch stay below 100; `test/unit/version_test.dart` in each app
fails otherwise, so a wrong code never reaches a bundle. Every upload needs
a higher code than any earlier upload of that app, on any track. Crash
reports carry the release `<application id>@X.Y.Z+N`.

## 4. Building the bundles

**On GitHub:** Actions → **Mobile release bundles** → Run workflow (from
`main`, after CI is green). For each app it runs the tests, checks the
settings, builds `flutter build appbundle --release` with
`APP_ENV=production`, the API URL, the tile URL and the error DSN, signs
it with the upload key, deletes the key from the runner and keeps
`app-release.aab` as a workflow artifact (30 days). Uploading is a person's
step (§6).

**Locally** (the same result): `android/key.properties` as in the
[README](README.md#release-signing), `google-services.json` in
`android/app/`, then in each app directory

```bash
flutter test
flutter build appbundle --release \
  --dart-define=APP_ENV=production \
  --dart-define=API_BASE_URL=https://<api-host>/api/v1 \
  --dart-define=MAP_TILE_URL='https://<tiles-host>/{z}/{x}/{y}.png' \
  --dart-define=ERROR_DSN=https://<key>@<errors-host>/<id>
# → build/app/outputs/bundle/release/app-release.aab
```

(`MAP_TILE_URL` is not needed for the organization app.) Without complete
release signing the build stops before compiling; it is never signed with
the debug key (Phase 15, QF9).

## 5. Data safety form

Answers from what the code sends (Phase 16c audit). Everything goes to our
own servers over HTTPS only (`usesCleartextTraffic="false"`); nothing is
sold or used for advertising; there are no ads and no analytics SDK.
Firebase (push) and GlitchTip (our own server) process data on our behalf,
which Play does not count as *sharing*.

**Customer app**

| Play category | Data | Required? | Purpose |
|---|---|---|---|
| Personal info → Name, Phone number | the account | yes | account, app functionality |
| Personal info → Email address | the account | optional | account |
| Personal info → User IDs | our account id | yes | account |
| Personal info → Address | saved addresses | optional | app functionality (pick-up, delivery) |
| Location → Precise / Approximate | nearby factories ("use my location", starting an order); a saved address's map point | optional | app functionality |
| Photos | profile photo | optional | app functionality |
| Financial info → Purchase history | orders and their payments | yes (to order) | app functionality |
| App info and performance → Crash logs, Diagnostics | error reports (§1.4 of the 16c design: no personal data) | yes | app functionality |
| Device or other IDs | the push token; on a native crash, the error SDK's random installation id | yes | push, crash diagnostics |

**Organization app**

| Play category | Data | Required? | Purpose |
|---|---|---|---|
| Personal info → Name, Phone number, Email address, User IDs | the staff member's account | yes | account |
| Personal info → Name, Phone number, Address | the factory's customers, entered by staff | — | app functionality (the factory's records) |
| Photos, Files and docs | expense receipts, the factory logo | optional | app functionality |
| Financial info → Other | payments, expenses, reports of the factory | yes | app functionality |
| App info and performance → Crash logs, Diagnostics | error reports, as above | yes | app functionality |
| Device or other IDs | push token; installation id on a native crash | yes | push, crash diagnostics |

Data deletion: see §7.

## 6. Store listing and other forms (owner)

- **Listing** in Uzbek and Russian: app name (≤ 30 characters), short
  description (≤ 80), full description (≤ 4000), icon 512 × 512 PNG,
  feature graphic 1024 × 500, at least 2 phone screenshots (each side
  320–3840 px). Screenshots from a production-like build with sample data;
  the texts describe only what the app does.
- **Category:** customer app — e.g. Lifestyle or House & home; organization
  app — Business.
- **Content rating** (IARC questionnaire): no violence, gambling or user
  content shared publicly → the lowest ratings.
- **Target audience:** 18+ (not for children).
- **App access:** both apps need a sign-in — give the reviewers a customer
  and a staff account made for them on production (never a real person's).
- **Ads:** none. **Permissions:** location is foreground only (no
  declaration); notifications at sign-in.
- **Tracks:** internal testing first (up to 100 testers, minutes to go
  live), then closed testing, then production with a staged rollout
  (e.g. 10 % → 50 % → 100 %) while watching GlitchTip and Android vitals.

## 7. Open before the first production release (owner decisions)

- **Account deletion (customer app).** Play requires apps that create
  accounts to let users ask for their account and data to be deleted, in
  the app and on a web page. Neither the API nor the apps have it: it needs
  a decision on what is deleted and what the factories keep for their
  records (orders, payments), and its own implementation.
- **Organization app:** staff accounts are created by owners, not by
  sign-up; confirm in the form whether the deletion rule applies (an owner
  can already remove an employee).
- The privacy policy URL, map tiles and the Play account (§2).

## 8. Before each release: test pass

On a real Android phone, from the internal-testing install:

- Customer: sign up, sign in by phone and by e-mail, nearby factories with
  "use my location", place an order, push arrives on a status change,
  Russian, offline banner, sign out.
- Organization: sign in as owner and as an employee with few permissions,
  accept an order through to completion, record a payment, an expense with
  a receipt photo, an Excel export, the subscription screen.
- Both: a Super Admin account is refused; with two-factor authentication on
  (required in production) the message is "this account is for the
  administrator panel".
- GlitchTip: the app's project shows only expected events; any event has
  the release `<application id>@X.Y.Z+N` and no personal data.

## 9. After release

- Watch the GlitchTip projects and Play Console → Android vitals (crash
  and ANR rates) during the rollout; halt it there if needed.
- The next release: bump the version (§3), build (§4), upload, roll out.
