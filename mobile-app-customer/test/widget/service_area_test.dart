import 'dart:async';

import 'package:carpet_customer/core/errors/api_exception.dart';
import 'package:carpet_customer/core/errors/error_messages.dart';
import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/features/factories/application/location_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Companies only for the customer's own, open district (SERVICE_AREAS.md).
void main() {
  final l = l10n('uz');
  Map<String, dynamic> district(String code) =>
      [for (final r in regionsWithOpen(null)) ...(r['districts'] as List<dynamic>).cast<Map<String, dynamic>>()]
          .firstWhere((d) => d['code'] == code);
  final asaka = district('asaka')['id'] as int;
  final nukus = district('nukus-city')['id'] as int;
  final company = ((fixtureData('factories_page')['items'] as List).first as Map<String, dynamic>)['display_name'];
  final sheet = find.byType(BottomSheet);
  Finder inSheet(String text) => find.descendant(of: sheet.last, matching: find.text(text));

  void go(WidgetTester tester, String location) =>
      ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider).go(location);

  Future<void> choose(WidgetTester tester, String region, String name) async {
    for (final text in [region, name]) {
      final list = find.descendant(of: sheet.last, matching: find.byType(Scrollable)).first;
      await tester.scrollUntilVisible(inSheet(text), 200, scrollable: list);
      await tester.pumpAndSettle();
      await tester.tap(inSheet(text));
      await tester.pumpAndSettle();
    }
  }

  testWidgets('a new customer is asked for the district first; every list is then for it', (tester) async {
    final location = FakeLocation(const LocationResult(LocationStatus.granted, 40.64, 72.23));
    final h = await pumpApp(tester, district: null, location: location);
    expect(find.text(l.areaQuestion), findsOneWidget);
    expect(h.backend.sent('GET factories'), isEmpty, reason: 'nothing to show from elsewhere');

    await tester.tap(find.text(l.orderAction));
    await tester.pumpAndSettle();
    expect(location.asked, 0, reason: 'the location helps only once there is a district');
    await tester.tap(find.descendant(of: sheet, matching: find.text(l.areaChoose)));
    await tester.pumpAndSettle();
    await choose(tester, 'Andijon viloyati', 'Asaka tumani');

    expect(inSheet('Asaka tumani, Andijon viloyati'), findsOneWidget);
    expect(h.backend.sent('GET factories/nearby').last.queryParameters['district_id'], asaka);
    for (final request in h.backend.sent('GET factories')) {
      expect(request.queryParameters['district_id'], asaka);
    }
    expect(h.store.readCache('district')?.value, asaka, reason: 'remembered on this phone');
  });

  testWidgets('a closed district shows no company and offers to tell when it opens', (tester) async {
    var waiting = <int>[];
    final backend = FakeBackend.withFixtures()
      ..on('GET customer/district-waitlist', (_) => FakeResponse.ok({'district_ids': waiting}))
      ..on('POST customer/district-waitlist/$nukus', (_) {
        waiting = [nukus];

        return FakeResponse.ok({'district_ids': waiting}, status: 201);
      })
      ..on('DELETE customer/district-waitlist/$nukus', (_) {
        waiting = [];

        return FakeResponse.ok({'district_ids': waiting});
      });
    await pumpApp(tester, backend: backend, district: nukus);
    go(tester, Routes.factories);
    await tester.pumpAndSettle();

    expect(find.text(l.areaClosedTitle), findsOneWidget);
    expect(find.text('$company'), findsNothing);
    expect(backend.sent('GET factories'), isEmpty);

    await tester.tap(find.text(l.areaTellMe));
    await tester.pumpAndSettle();
    expect(find.text(l.areaWaiting('Nukus shahri')), findsOneWidget);
    await tester.tap(find.text(l.areaStopWaiting));
    await tester.pumpAndSettle();
    expect(find.text(l.areaTellMe), findsOneWidget);
  });

  testWidgets('it opened meanwhile: the companies appear instead of an error', (tester) async {
    var open = false;
    final backend = FakeBackend.withFixtures()
      ..on('GET regions', (_) => FakeResponse.ok({'regions': regionsWithOpen(open ? 'karakalpakstan' : null)}))
      ..on('POST customer/district-waitlist/$nukus', (_) {
        open = true;

        return FakeResponse.error(422, 'The district is already open.', code: 'district_already_open');
      });
    await pumpApp(tester, backend: backend, district: nukus);
    go(tester, Routes.factories);
    await tester.pumpAndSettle();
    await tester.tap(find.text(l.areaTellMe));
    await tester.pumpAndSettle();
    expect(find.text(l.areaClosedTitle), findsNothing);
    expect(find.text('$company'), findsWidgets);
  });

  testWidgets('the "it opened" notification says where and shows its companies', (tester) async {
    final notification = {
      ...(fixtureData('stored_notifications')['items'] as List<dynamic>).first as Map<String, dynamic>,
      'type': 'district.opened',
      'data': {'district_id': asaka, 'district_uz': 'Asaka tumani', 'district_ru': 'Асакинский район'},
    };
    final backend = FakeBackend.withFixtures()..on('GET notifications', (_) => FakeResponse.page([notification]));
    final h = await pumpApp(tester, backend: backend);
    go(tester, Routes.notifications);
    await tester.pumpAndSettle();
    await tester.tap(find.text(l.notifDistrictOpened('Asaka tumani')));
    await tester.pumpAndSettle();
    expect(find.text('Asaka tumani, Andijon viloyati'), findsOneWidget);
    expect(h.backend.sent('GET factories').last.queryParameters['district_id'], asaka);
  });

  testWidgets('an address carries its district: the chosen one, or another picked in the form', (tester) async {
    final backend = FakeBackend.withFixtures()
      ..on(
        'POST customer/addresses',
        (r) => FakeResponse.ok({
          'address': {...r.data as Map<String, dynamic>, 'id': 9, 'is_default': false},
        }, status: 201),
      );
    await pumpApp(tester, backend: backend);
    // Pushed, as the app does: saving goes back to where it was opened.
    final router = ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider);
    unawaited(router.push(Routes.addressNew));
    await tester.pumpAndSettle();
    final field = find.byKey(const Key('address-district'));
    await tester.ensureVisible(field);
    expect(find.descendant(of: field, matching: find.text('Andijon shahri, Andijon viloyati')), findsOneWidget);

    await tester.tap(field);
    await tester.pumpAndSettle();
    await choose(tester, 'Andijon viloyati', 'Asaka tumani');
    await tester.enterText(
      find.byWidgetPredicate((w) => w is TextField && w.decoration?.hintText == l.addressLineHint),
      'Navoiy koʻchasi 5',
    );
    await tester.tap(find.text(l.save));
    await tester.pumpAndSettle();
    expect((backend.sent('POST customer/addresses').single.data as Map)['district_id'], asaka);
  });

  testWidgets('an address without a district is not saved', (tester) async {
    final h = await pumpApp(tester, district: null);
    go(tester, Routes.addressNew);
    await tester.pumpAndSettle();
    await tester.tap(find.text(l.save));
    await tester.pumpAndSettle();
    expect(find.text(l.areaDistrictRequired), findsOneWidget);
    expect(h.backend.sent('POST customer/addresses'), isEmpty);
  });

  test('the server refusing an address is explained in words', () {
    String text(String code) =>
        ErrorMessage.of(l, ApiException(ApiErrorKind.rule, code: code), context: ErrorContext.placeOrder).text;
    expect(text('district_not_open'), l.errorDistrictNotOpen);
    expect(text('district_not_served'), l.errorDistrictNotServed);
    expect(text('district_required'), l.errorDistrictRequired);
  });

  for (final language in ['uz', 'ru']) {
    testWidgets('question, picker and closed district fit a 320 dp phone · $language', (tester) async {
      final t = l10n(language);
      await pumpApp(tester, district: null, language: language, size: const Size(880, 1760));
      go(tester, Routes.factories);
      await tester.pumpAndSettle();
      await tester.tap(find.text(t.areaChoose));
      await tester.pumpAndSettle();
      final region = language == 'uz' ? 'Qoraqalpogʻiston Respublikasi' : 'Республика Каракалпакстан';
      await choose(tester, region, language == 'uz' ? 'Nukus shahri' : 'город Нукус');
      expect(find.text(t.areaClosedTitle), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }
}
