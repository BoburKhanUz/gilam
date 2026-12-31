import 'package:carpet_customer/core/utils/money.dart';
import 'package:carpet_customer/features/factories/application/location_service.dart';
import 'package:carpet_customer/features/factories/application/order_companies.dart';
import 'package:carpet_customer/features/factories/data/factory_models.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Which companies "Korxonani tanlang" offers, and in what order.
void main() {
  final sample = (fixtureData('factories_page')['items'] as List).first as Map<String, dynamic>;
  Map<String, dynamic> company(int id, String name, {double? km, int? price, bool open = true}) => {
    ...sample,
    'id': id,
    'display_name': name,
    'accepts_orders': open,
    'distance_km': ?km,
    'price_per_sqm_from': price,
  };
  const here = LocationResult(LocationStatus.granted, 41.31, 69.28);
  final sheet = find.byType(BottomSheet);
  Finder inSheet(String text) => find.descendant(of: sheet, matching: find.text(text));

  FakeBackend backendWith({required List<Map<String, dynamic>> near, List<Map<String, dynamic>> all = const []}) =>
      FakeBackend.withFixtures()
        ..on(
          'GET factories/nearby',
          (_) => FakeResponse.ok({
            'factories': near,
            'search': {'latitude': 41.31, 'longitude': 69.28, 'radius_km': 50},
          }),
        )
        ..on('GET factories', (_) => FakeResponse.page(all));

  Future<void> open(WidgetTester tester) async {
    await tester.tap(find.text('Buyurtma'));
    await tester.pumpAndSettle();
  }

  test('distance and price weigh together: 10 % dearer is one kilometre farther', () {
    List<int> order(List<Map<String, dynamic>> companies) =>
        nearAndCheapFirst(companies.map(PublicFactory.fromJson)).map((f) => f.id).toList();

    expect(
      order([
        company(1, 'Uzoq va arzon', km: 9, price: 10000),
        company(2, 'Yaqin va qimmat', km: 1, price: 20000),
        company(3, 'Yaqin va arzon', km: 2, price: 11000),
        company(4, 'Narxsiz', km: 0.5),
      ]),
      [3, 1, 2, 4],
    );
    expect(order([company(1, 'B', km: 3), company(2, 'A', km: 1)]), [2, 1], reason: 'without prices the nearest');
    expect(order([]), isEmpty);
  });

  testWidgets('an order asks for the location and offers near and cheap companies first', (tester) async {
    final location = FakeLocation(here);
    final backend = backendWith(
      near: [
        company(1, 'Yaqin qimmat', km: 1, price: 24000),
        company(2, 'Yaqin arzon', km: 2, price: 12000),
        company(3, 'Qabul qilmaydi', km: 0.1, price: 9000, open: false),
      ],
    );
    await pumpApp(tester, backend: backend, location: location);
    expect(location.asked, 0, reason: 'opening the app asks nothing');
    await open(tester);

    expect(inSheet('Yaqin va arzonlari birinchi'), findsOneWidget);
    expect(inSheet('${Money.group(12000)} soʻm / m² dan'), findsOneWidget);
    expect(inSheet('Qabul qilmaydi'), findsNothing);
    expect(tester.getTopLeft(inSheet('Yaqin arzon')).dy, lessThan(tester.getTopLeft(inSheet('Yaqin qimmat')).dy));
  });

  testWidgets('nobody around takes orders: the cheapest of the others are offered', (tester) async {
    final backend = backendWith(
      near: [company(1, 'Yopilgan', km: 1, price: 9000, open: false)],
      all: [company(2, 'Uzoqdagi', price: 15000), company(3, 'Yana biri', price: 16000)],
    );
    await pumpApp(tester, backend: backend, location: FakeLocation(here));
    await open(tester);

    expect(inSheet('Uzoqdagi'), findsOneWidget);
    expect(inSheet('Eng arzonlari birinchi'), findsOneWidget);
    expect(inSheet('Hech narsa topilmadi'), findsNothing);
  });

  testWidgets('a refusal is asked about each time and never hides the companies', (tester) async {
    final location = FakeLocation();
    final backend = backendWith(near: [company(1, 'Yaqindagi', km: 1)], all: [company(2, 'Istalgan')]);
    await pumpApp(tester, backend: backend, location: location);
    await open(tester);
    expect(location.asked, 1);
    expect(inSheet('Istalgan'), findsOneWidget);

    location.result = here;
    await tester.tap(inSheet('Ruxsat berish'));
    await tester.pumpAndSettle();
    expect(location.asked, 2);
    expect(inSheet('Yaqindagi'), findsOneWidget);
    expect(inSheet('Ruxsat berish'), findsNothing);
  });

  testWidgets('refused for good: the settings open, and coming back looks again', (tester) async {
    final location = FakeLocation(const LocationResult(LocationStatus.blocked));
    final backend = backendWith(near: [company(1, 'Yaqindagi', km: 1)], all: [company(2, 'Istalgan')]);
    await pumpApp(tester, backend: backend, location: location);
    await open(tester);

    await tester.tap(inSheet('Sozlamalarni ochish'));
    expect(location.opened, [LocationStatus.blocked]);
    location.result = here;
    for (final state in [AppLifecycleState.inactive, AppLifecycleState.hidden, AppLifecycleState.paused]) {
      tester.binding.handleAppLifecycleStateChanged(state);
    }
    for (final state in [AppLifecycleState.hidden, AppLifecycleState.inactive, AppLifecycleState.resumed]) {
      tester.binding.handleAppLifecycleStateChanged(state);
    }
    await tester.pumpAndSettle();
    expect(inSheet('Yaqindagi'), findsOneWidget);
  });

  for (final language in ['uz', 'ru']) {
    testWidgets('the longest sheet fits a 320 dp phone · $language', (tester) async {
      final backend = backendWith(
        near: const [],
        all: [
          for (var i = 1; i < 9; i++) company(i, 'Juda uzun nomli gilam yuvish korxonasi $i', km: 12.4, price: 125000),
        ],
      );
      await pumpApp(
        tester,
        backend: backend,
        language: language,
        size: const Size(880, 1760),
        location: FakeLocation(const LocationResult(LocationStatus.disabled)),
      );
      await tester.tap(find.text(language == 'uz' ? 'Buyurtma' : 'Заказать'));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(sheet, findsOneWidget);
    });
  }
}
