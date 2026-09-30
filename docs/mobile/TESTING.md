# Customer app — testing

Flutter tests complement, never replace, the Laravel suite (which still
owns every business rule).

| Layer | Where | What |
|---|---|---|
| Unit | `test/unit/` | Android manifest: app data excluded from cloud backup and device transfer (Phase 14, D10); money / phone / measurement / Tashkent time formatting; configuration rules; `ApiException` mapping and friendly messages; DTO parsing of **real API responses**; order draft (what is sent), timeline building; localization completeness, orthography and the "no hard-coded strings" scan |
| Widget | `test/widget/` | factory card, order card, estimate breakdown (incl. minimum top-up, Russian), timeline, final-price card, status / payment badges |
| Journey | `test/journey/` | the whole app (router, providers, screens) against a contract-faithful fake backend: sign-in / registration / session expiry / logout / language; **login → factory → estimate → address → order → detail → final price → confirmation**; decline with reason; cancel availability; payment and credit; blocked customer; offline cache; address creation; stored notifications (server badge, tap → read + order, mark all read); push (`push_test.dart`: permission after sign-in, registration with the app language, rotation, language change, foreground refresh, tap and launch → order, removal before sign-out, no Firebase / no permission) |
| Live contract | `test/live/` | the real repositories against a running API (profile, addresses, directory, estimate, order list/detail, place + cancel, feed). Skipped unless configured |

```bash
cd mobile-app-customer
flutter analyze
dart format --set-exit-if-changed lib test
flutter test                                   # unit + widget + journey (live skipped)
LIVE_API_BASE_URL=http://localhost:8080/api/v1 LIVE_LOGIN=customer@demo.local LIVE_PASSWORD=… \
  flutter test test/live                       # needs the Docker stack + demo data
```

## Contract fixtures

`test/fixtures/*.json` are responses captured from the development API
(demo customer). Refresh them after an API change with
`tool/capture_fixtures.py` (same environment variables as the live test);
the script refuses to store tokens or signed URLs. The fake backend
(`test/support/fake_backend.dart`) serves these fixtures and records every
request, so tests assert exactly what the app sends (e.g. no money fields,
E.164 phones, reasons).

## Notes

- The estimate is debounced in a provider that starts on the next frame:
  journey tests advance the clock in steps (`settleEstimate`).
- Images and map tiles are not loaded in tests (`mapTileUrl` is empty).
- On-device checks (camera, GPS permission dialogs, secure storage) need an
  Android device or emulator; the build itself is verified by
  `flutter build apk`.
