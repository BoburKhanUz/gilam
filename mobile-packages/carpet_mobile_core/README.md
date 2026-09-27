# carpet_mobile_core

Client core shared by `mobile-app-customer` and `mobile-app-organization`
(path dependency; Phase 9, docs/architecture/ORGANIZATION_MOBILE_APP.md §6):

| Library | Contents |
|---|---|
| `config/app_config.dart` | `--dart-define` build configuration (https outside development, no production URL in code) |
| `errors/api_exception.dart` | Typed API failures (`ApiErrorKind`, field errors, rule `code`, request id) |
| `network/api_client.dart`, `network/api_page.dart` | The only HTTP path: envelope unwrapping, bearer token, 401 hook, pages |
| `storage/token_storage.dart` | Secure token storage (Keystore / Keychain) + in-memory test double |
| `storage/local_store.dart`, `storage/read_through.dart` | Non-secret prefs and the read-only offline cache |
| `utils/money.dart`, `utils/uz_phone.dart`, `utils/tashkent_time.dart`, `utils/measurement_input.dart` | Uzbekistan formatting (`189 980 soʻm`, `+998 90 123 45 67`, Asia/Tashkent) |
| `models/json.dart`, `models/paged.dart` | Strict JSON readers; paged lists for Riverpod notifiers |

Rules: no user-facing strings (each app localizes), no business logic
(the backend decides money, workflow and permissions).

```bash
flutter test
```
