# Push notifications and stored notifications (both apps, Phase 13)

Source of truth: `docs/architecture/PHASE_13_NOTIFICATIONS_INTEGRATIONS.md`
(D1, D7, D8, D17, D19). API: `docs/api/v1/notifications.md`.

## What the apps show

| | Customer app | Organization app |
|---|---|---|
| Where | bell on the home screen → `/notifications` | bell in the Home app bar → `/notifications` |
| Data | `GET notifications` (stored, 12 months) | same endpoint — the server decides what each member receives |
| Unread | server `read_at`; badge = `GET notifications/unread-count` | same (bell badge) |
| Tap | marks read, opens `/orders/{order_id}` | marks read; order types → `/orders/{id}`, `subscription.*` → `/more/subscription` (router permission guard applies) |
| Mark all read | app-bar action | app-bar action |
| Texts | rendered by the app from `type` + `data`, in the app language | same |

The pre-Phase 13 feeds stay: `GET customer/notifications` (no longer used by
the customer app, kept unchanged for compatibility) and `GET
organization/activity` (Ko‘proq → Faoliyat, all past order events). Stored
notifications start with Phase 13 events; nothing was back-filled (D8).

## Push on the device (D17)

Shared code: `mobile-packages/carpet_mobile_core/lib/push/`.

- `PushMessaging` — the device side; `FirebasePushMessaging` (FCM) or
  `DisabledPushMessaging`. Tests use a fake.
- `PushRegistrar` — registers the FCM token with `POST devices`
  (`token`, `platform`, `locale` = the app language):
  - after sign-in and on every app start with a session (the main shell mounts only when signed in);
  - the **permission prompt** (Android 13+ `POST_NOTIFICATIONS`) comes at that moment — never before sign-in;
  - again when FCM rotates the token or the user changes the language (push texts follow it);
  - `DELETE devices` + FCM token deletion **before** sign-out, while the session is still valid. The server also deletes a session's devices when the session ends (logout, password change, suspension);
  - on a 401 the local state is only forgotten (the server already removed the device).
- Push is best-effort: a failure never blocks sign-in, sign-out or the app.
- **Foreground** messages show no system banner (no local-notifications
  package): they refresh the badge, the list and the order lists.
- **Background / terminated**: Android shows the notification; a tap opens
  the order (or the subscription screen), marks it read and refreshes.
- The app also refreshes the badge on resume (push can be off or missed).

Push content (server-rendered, D19): the order number, the factory name
(customer side) and the event; staff pushes never contain customer names,
phones or addresses. The `data` payload carries only `notification_id`,
`type` and `order_id`.

## Firebase configuration (build-time, never committed)

1. The owner creates **one Firebase project** with two Android apps:
   `uz.carpetplatform.customer` and `uz.carpetplatform.organization`.
2. Download each app's `google-services.json` and place it at
   `mobile-app-<app>/android/app/google-services.json` on the build machine
   (git-ignored in both apps and at the repository root).
3. Build as usual (`flutter build apk --release …`). The Gradle build applies
   the `com.google.gms.google-services` plugin **only when the file
   exists**.

Without the file the apps build and run normally with push disabled
(`Firebase.initializeApp()` fails once, is logged in debug, and the
registrar does nothing); the in-app list and badge still work.

The apps contain **no server credentials**: the FCM service-account JSON is
used only by the backend (`FIREBASE_CREDENTIALS_PATH`, a mounted secret —
see `.env.example`). `google-services.json` holds public client identifiers,
but it is still kept out of the repository so each environment uses its own
Firebase project.

iOS push is deferred (needs an Apple account, APNs key and the iOS toolchain).

## Testing

- `carpet_mobile_core/test/notifications_test.dart` — API client (paging,
  unread count, read / read-all, device register / remove bodies) and the
  registrar (permission, no Firebase, rotation, language change, sign-out
  order, server failures, expired session).
- Customer `test/journey/push_test.dart` + the notifications journey in
  `order_journey_test.dart`; organization `test/journey/notifications_test.dart`
  — against contract fixtures captured from the development stack
  (`stored_notifications.json`, `notifications_unread_count.json`, …).
- Real FCM delivery is **environment-dependent**: it needs the Firebase
  project, the service-account secret on the server (`PUSH_DRIVER=fcm`),
  the `google-services.json` files in the builds and a physical device or
  emulator with Google Play services. The backend side of delivery is
  verified with the `log` driver (Docker) and a faked FCM HTTP transport
  (backend tests).

## Screens (Flutter web build against the Docker API, demo data)

Customer (`docs/mobile/screenshots/p13-*`): home with the unread badge on
Xabarlar, the list (unread highlighted, uz / ru, 360 and 320 dp), loading,
error and empty states. Organization
(`docs/mobile/organization/screenshots/p13-*`): the Home bell with the
unread count, the owner's list (new app orders, customer confirmations,
subscription payments; uz / ru, 360 and 320 dp), an employee's list (order
notices only), error and empty states. Captured with 28 screenshots in
total, no horizontal overflow. In development builds the DEV banner covers
the top-right corner (the bell and the mark-all-read action); release
builds have no banner.
