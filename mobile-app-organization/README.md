# Carpet Platform — Organization app

The factory's operational app (owners and permitted employees): today's work
queue, orders from acceptance to completion, measurements and final prices,
payments, customers, services and prices, employees, factory settings.
A pure client of the Laravel API (`/api/v1/organization/*`).

- Design: [`docs/architecture/ORGANIZATION_MOBILE_APP.md`](../docs/architecture/ORGANIZATION_MOBILE_APP.md)
- Guides: [`docs/mobile/organization/`](../docs/mobile/organization/README.md)
- Shared client core: [`mobile-packages/carpet_mobile_core`](../mobile-packages/carpet_mobile_core/README.md)

```bash
flutter pub get
flutter analyze
flutter test                       # unit, widget, journeys (live tests skip without env)
flutter run --dart-define=APP_ENV=development   # local Docker API (emulator → 10.0.2.2:8080)
```

Build configuration, signing, testing and screenshots: see the guides.
