import 'package:carpet_customer/core/analytics/analytics.dart';
import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/features/auth/presentation/welcome_screen.dart';
import 'package:carpet_customer/features/home/presentation/home_screen.dart';
import 'package:carpet_customer/features/orders/application/order_providers.dart';
import 'package:carpet_customer/features/orders/presentation/order_detail_screen.dart';
import 'package:carpet_customer/features/orders/presentation/order_placed_screen.dart';
import 'package:carpet_customer/shared/widgets/labeled_field.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

const nbsp = ' ';

/// The order the fake server holds for id 2, derived from real responses.
Map<String, dynamic> orderJson(String fixtureName, {int id = 2, void Function(Map<String, dynamic>)? change}) {
  final data = deepCopy(fixtureData(fixtureName));
  final order = data['order'] as Map<String, dynamic>;
  order['id'] = id;
  order['order_number'] = 'GW-2026-000042';
  change?.call(order);

  return data;
}

ProviderContainer containerOf(WidgetTester tester) =>
    ProviderScope.containerOf(tester.element(find.byType(Scaffold).first));

/// The estimate is debounced in a provider that starts on the next frame: step the clock.
Future<void> settleEstimate(WidgetTester tester) async {
  for (var i = 0; i < 4; i++) {
    await tester.pump(const Duration(milliseconds: 300));
  }
  await tester.pumpAndSettle();
}

Future<void> openOrder(WidgetTester tester, int id) async {
  final router = containerOf(tester).read(routerProvider);
  router.go('/orders/$id');
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('login → factory → estimate → address → order → detail → final price → confirmation', (tester) async {
    final backend = FakeBackend.withFixtures();
    backend.on(
      'POST auth/sms/start',
      (_) => FakeResponse.ok({
        'sms_login': {'request': 'a-secret', 'expires_at': '2099-01-01T00:00:00+00:00', 'resend_in': 60},
      }, status: 201),
    );
    backend.on(
      'POST auth/sms/verify',
      (_) => FakeResponse.ok({
        'user': fixtureData('me')['user'],
        'token': {'type': 'Bearer', 'access_token': 'cp_journey', 'expires_at': '2099-01-01T00:00:00+00:00'},
        'new_account': false,
      }),
    );
    backend.on(
      'POST customer/factories/1/orders',
      (_) => FakeResponse.ok(
        orderJson(
          'order_pending',
          change: (o) {
            o['delivery_required'] = true;
            o['delivery_address'] = fixtureData('order_awaiting')['order']['delivery_address'];
          },
        ),
        status: 201,
      ),
    );
    backend.json('GET customer/orders/2', {'success': true, 'message': 'OK', 'data': orderJson('order_pending')});
    final h = await pumpApp(tester, backend: backend, signedIn: false);

    // 1. Sign in.
    expect(find.byType(WelcomeScreen), findsOneWidget);
    await tester.tap(find.text('Kirish'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField), '900000021');
    await tester.tap(find.widgetWithText(FilledButton, 'Davom etish'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('sms-code')), '482915');
    await tester.pumpAndSettle();
    expect(find.byType(HomeScreen), findsOneWidget);

    // 2. Find the factory and open its profile.
    await tester.tap(find.text('Korxonalar').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Toza Gilam').first);
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('12${nbsp}000 soʻm / m²'),
      300,
      scrollable: find.byType(Scrollable).hitTestable().first,
    );
    expect(find.text('Xizmatlar va narxlar'), findsOneWidget);

    // 3. Start an order; add a carpet with its sizes → live server estimate.
    await tester.tap(find.widgetWithText(FilledButton, 'Buyurtma berish'));
    await tester.pumpAndSettle();
    expect(find.text('Yangi buyurtma'), findsOneWidget);
    await tester.tap(find.byKey(const Key('add-service-1')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('length-1')), '3,60');
    await tester.enterText(find.byKey(const Key('width-1')), '2.20');
    await settleEstimate(tester);
    expect(find.text('Maydon: 7.92 m²'), findsOneWidget, reason: 'area from the server line, not computed locally');
    await tester.scrollUntilVisible(
      find.text('130${nbsp}040 soʻm'),
      300,
      scrollable: find.byType(Scrollable).hitTestable().first,
    );
    expect(find.text('130${nbsp}040 soʻm'), findsOneWidget, reason: 'the server estimate total');
    final estimate = backend.sent('POST factories/1/estimate').last.data as Map<String, dynamic>;
    expect(estimate['items'], [
      {'service_id': 1, 'length': '3.60', 'width': '2.20'},
    ]);

    // 4. Delivery to the default address.
    await tester.tap(find.byKey(const Key('wizard-next')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('delivery-switch')));
    await tester.pumpAndSettle();
    expect(find.textContaining('Home · '), findsOneWidget, reason: 'the default address is preselected');
    await tester.scrollUntilVisible(
      find.byKey(const Key('order-note')),
      300,
      scrollable: find.byType(Scrollable).hitTestable().first,
    );
    await tester.enterText(find.byKey(const Key('order-note')), 'Iltimos, oldindan qoʻngʻiroq qiling');
    await tester.pumpAndSettle(); // provider changes reach listeners on the next frame
    await tester.tap(find.byKey(const Key('wizard-next')));
    await tester.pumpAndSettle();

    // 5. Review and place (the delivery charge line is now priced too).
    await settleEstimate(tester);
    expect(find.text('Taxminiy hisob'), findsOneWidget);
    expect(find.text('Yakuniy narx oʻlchovdan keyin aniqlanadi.'), findsOneWidget);
    await tester.tap(find.widgetWithText(FilledButton, 'Buyurtma berish'));
    await tester.pumpAndSettle();

    final placed = backend.sent('POST customer/factories/1/orders').single.data as Map<String, dynamic>;
    expect(placed['items'], [
      {'service_id': 1, 'length': '3.60', 'width': '2.20'},
      {'service_id': 5},
    ], reason: "the factory's delivery charge line is priced by the server");
    expect(placed['delivery_required'], isTrue);
    expect(placed['pickup_required'], isFalse);
    expect(placed['delivery_address_id'], isA<int>());
    expect(placed['customer_note'], 'Iltimos, oldindan qoʻngʻiroq qiling');
    for (final forbidden in ['total', 'price', 'amount', 'factory_id', 'customer_id', 'status']) {
      expect(placed.containsKey(forbidden), isFalse, reason: forbidden);
    }
    expect(find.byType(OrderPlacedScreen), findsOneWidget);
    expect(find.text('GW-2026-000042'), findsOneWidget);

    // 6. The order detail: pending, cancellable.
    await tester.tap(find.text('Buyurtmani koʻrish'));
    await tester.pumpAndSettle();
    expect(find.byType(OrderDetailScreen), findsOneWidget);
    await tester.scrollUntilVisible(
      find.byKey(const Key('cancel-order')),
      300,
      scrollable: find.byType(Scrollable).hitTestable().first,
    );
    expect(find.byKey(const Key('cancel-order')), findsOneWidget);

    // 7. The factory measures and prices it: the final price card appears.
    backend.json('GET customer/orders/2', {'success': true, 'message': 'OK', 'data': orderJson('order_awaiting')});
    containerOf(tester).invalidate(orderDetailProvider(2));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('Narx tasdiqlanishi kutilmoqda'),
      -300,
      scrollable: find.byType(Scrollable).hitTestable().first,
    );
    expect(find.text('Narx tasdiqlanishi kutilmoqda'), findsOneWidget);
    expect(find.text('+6${nbsp}840 soʻm'), findsWidgets);
    expect(find.byKey(const Key('cancel-order')), findsNothing, reason: 'while awaiting, cancelling means declining');

    // 8. Confirm.
    final confirmed = orderJson(
      'order_awaiting',
      change: (o) {
        o['awaiting_final_confirmation'] = false;
        o['final_confirmed_at'] = '2026-09-27T12:00:00+00:00';
        o['customer_actions'] = {'can_cancel': false, 'cancel_declines_final_price': false, 'can_confirm_final': false};
        (o['history'] as List<dynamic>).add({
          'from_status': 'measuring',
          'to_status': 'measuring',
          'event': 'final_price_confirmed',
          'note': null,
          'actor_role': 'customer',
          'created_at': '2026-09-27T12:00:00+00:00',
        });
      },
    );
    backend.on('POST customer/orders/2/confirm-final', (_) {
      backend.json('GET customer/orders/2', {'success': true, 'message': 'OK', 'data': confirmed});

      return FakeResponse.ok(confirmed);
    });
    await tester.ensureVisible(find.byKey(const Key('confirm-final')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('confirm-final')));
    await tester.pumpAndSettle();
    await tester.tap(
      find.descendant(of: find.byType(AlertDialog), matching: find.widgetWithText(FilledButton, 'Narxni tasdiqlash')),
    );
    await tester.pumpAndSettle();

    expect(backend.sent('POST customer/orders/2/confirm-final'), hasLength(1));
    expect(find.text('Narx tasdiqlanishi kutilmoqda'), findsNothing);
    expect(find.text('Narx tasdiqlandi. Yuvish tez orada boshlanadi.'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('Narx tasdiqlandi'),
      -300,
      scrollable: find.byType(Scrollable).hitTestable().first,
    );
    expect(find.text('Narx tasdiqlandi'), findsOneWidget, reason: 'timeline sub-state from the history event');
    expect(
      h.analytics.events.map((e) => e.$1),
      containsAll([
        AnalyticsEvent.orderStarted,
        AnalyticsEvent.estimateRequested,
        AnalyticsEvent.orderCreated,
        AnalyticsEvent.finalPriceViewed,
        AnalyticsEvent.finalPriceConfirmed,
      ]),
    );
  });

  testWidgets('declining the final price asks for a reason and cancels', (tester) async {
    final backend = FakeBackend.withFixtures();
    backend.json('GET customer/orders/2', {'success': true, 'message': 'OK', 'data': orderJson('order_awaiting')});
    backend.on('POST customer/orders/2/cancel', (_) => FakeResponse.ok(orderJson('order_cancelled')));
    await pumpApp(tester, backend: backend);
    await openOrder(tester, 2);

    await tester.tap(find.byKey(const Key('decline-final')));
    await tester.pumpAndSettle();
    expect(find.text('Narxni rad etish'), findsOneWidget);
    await tester.enterText(find.byType(TextFormField), 'ab');
    await tester.tap(find.widgetWithText(FilledButton, 'Rad etish'));
    await tester.pumpAndSettle();
    expect(find.text('Kamida 3 ta belgi yozing.'), findsOneWidget);
    expect(backend.sent('POST customer/orders/2/cancel'), isEmpty);

    await tester.enterText(find.byType(TextFormField), 'Juda qimmat');
    await tester.tap(find.widgetWithText(FilledButton, 'Rad etish'));
    await tester.pumpAndSettle();
    expect(
      (backend.sent('POST customer/orders/2/cancel').single.data as Map<String, dynamic>)['reason'],
      'Juda qimmat',
    );
  });

  testWidgets('no cancel button where the server does not allow it; the phone of the factory is offered', (
    tester,
  ) async {
    await pumpApp(tester);
    await openOrder(tester, 7);
    await tester.scrollUntilVisible(
      find.text('Bekor qilish uchun korxonaga qoʻngʻiroq qiling.'),
      300,
      scrollable: find.byType(Scrollable).hitTestable().first,
    );
    expect(find.byKey(const Key('cancel-order')), findsNothing);
    expect(find.byTooltip('Korxonaga qoʻngʻiroq'), findsOneWidget);
  });

  testWidgets('payment state, remaining and credit come from the server', (tester) async {
    await pumpApp(tester);
    await openOrder(tester, 8);
    await tester.scrollUntilVisible(
      find.text('Sizga qaytariladi'),
      300,
      scrollable: find.byType(Scrollable).hitTestable().first,
    );
    expect(find.text('Ortiqcha toʻlangan'), findsWidgets);
    expect(find.text('8${nbsp}280 soʻm'), findsOneWidget);
    await openOrder(tester, 6);
    await tester.scrollUntilVisible(find.text('Qolgan'), 300, scrollable: find.byType(Scrollable).hitTestable().first);
    expect(find.text('Qisman toʻlangan'), findsWidgets);
    expect(find.text('80${nbsp}040 soʻm'), findsOneWidget);
  });

  testWidgets('a blocked customer gets the specific message, the server detail is kept', (tester) async {
    final backend = FakeBackend.withFixtures();
    backend.on(
      'POST customer/factories/1/orders',
      (_) => FakeResponse.error(422, 'This customer is blocked by the factory.', code: 'customer_blocked'),
    );
    await pumpApp(tester, backend: backend);
    containerOf(tester).read(routerProvider).go('/new-order/1');
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('add-service-3')));
    await tester.pumpAndSettle();
    await settleEstimate(tester);
    await tester.tap(find.byKey(const Key('wizard-next')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('wizard-next')));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Buyurtma berish'));
    await tester.pumpAndSettle();
    expect(find.text('Buyurtma berish hozircha mavjud emas.'), findsOneWidget);
  });

  testWidgets('offline: cached orders with a banner; no mutation from cache', (tester) async {
    final backend = FakeBackend.withFixtures();
    await pumpApp(tester, backend: backend);
    await tester.tap(find.text('Buyurtmalar'));
    await tester.pumpAndSettle();
    expect(find.text('GW-2026-000008'), findsOneWidget);

    backend.offline = true;
    containerOf(tester).invalidate(ordersProvider);
    await tester.pumpAndSettle();
    expect(find.text('Internet yoʻq — maʼlumotlar yangilanmagan boʻlishi mumkin.'), findsOneWidget);
    expect(find.text('GW-2026-000008'), findsOneWidget, reason: 'read-only cache');

    await tester.tap(find.text('GW-2026-000008'));
    await tester.pumpAndSettle();
    expect(find.text('Internet aloqasi mavjud emas.'), findsOneWidget, reason: 'order detail (actions) is always live');
    expect(find.text('Qayta urinib koʻrish'), findsOneWidget);
    expect(find.byKey(const Key('confirm-final')), findsNothing);
  });

  testWidgets('adding an address sends the map pin coordinates; server rules are not re-implemented', (tester) async {
    final backend = FakeBackend.withFixtures();
    final created = deepCopy(fixtureData('addresses'))['addresses'][0] as Map<String, dynamic>;
    backend.on('POST customer/addresses', (_) => FakeResponse.ok({'address': created}, status: 201));
    await pumpApp(tester, backend: backend);
    containerOf(tester).read(routerProvider).go('/profile/addresses');
    await tester.pumpAndSettle();
    expect(find.text('Asosiy'), findsOneWidget);

    await tester.tap(find.text('Manzil qoʻshish'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(ChoiceChip, 'Ish'));
    await tester.enterText(
      find.descendant(of: find.widgetWithText(LabeledField, 'Manzil'), matching: find.byType(TextFormField)),
      'Toshkent, Yunusobod 4, 12-uy',
    );
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'Saqlash'));
    await tester.tap(find.widgetWithText(FilledButton, 'Saqlash'));
    await tester.pumpAndSettle();

    final body = backend.sent('POST customer/addresses').single.data as Map<String, dynamic>;
    expect(body['title'], 'Ish');
    expect(body['address_line'], 'Toshkent, Yunusobod 4, 12-uy');
    expect(body['latitude'], closeTo(41.311, 0.01), reason: 'Tashkent default pin');
    expect(body.containsKey('is_default'), isFalse, reason: 'the server decides the default');
  });

  testWidgets('notifications: server list and badge; a tap marks read and opens the order; mark all read', (
    tester,
  ) async {
    final backend = FakeBackend.withFixtures();
    var unread = fixtureData('notifications_unread_count')['unread_count'] as int;
    backend.on('GET notifications/unread-count', (_) => FakeResponse.ok({'unread_count': unread}));
    final priced = (fixtureData('stored_notifications')['items'] as List<dynamic>)
        .cast<Map<String, dynamic>>()
        .firstWhere((n) => n['type'] == 'order.final_priced');
    final orderId = (priced['data'] as Map<String, dynamic>)['order_id'] as int;
    backend.json('GET customer/orders/$orderId', fixture('order_awaiting'));
    backend.on('POST notifications/${priced['id']}/read', (_) {
      unread--;

      return FakeResponse.ok({'notification': priced, 'unread_count': unread});
    });

    await pumpApp(tester, backend: backend);
    expect(find.text('$unread'), findsOneWidget, reason: 'the badge is the server unread count');
    await tester.tap(find.byTooltip('Bildirishnomalar'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Yakuniy narx aniqlandi:'), findsWidgets);
    expect(find.textContaining('Toʻlov qabul qilindi: 50'), findsWidgets);

    await tester.tap(find.textContaining('Yakuniy narx aniqlandi:').first);
    await tester.pumpAndSettle();
    expect(backend.sent('POST notifications/${priced['id']}/read'), hasLength(1));
    expect(find.byType(OrderDetailScreen), findsOneWidget);

    // The order covers the tabs: back to them, then Home.
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Bosh sahifa'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Bildirishnomalar'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Hammasini oʻqilgan deb belgilash'));
    unread = 0;
    await tester.pumpAndSettle();
    expect(backend.sent('POST notifications/read-all'), hasLength(1));
    expect(find.byTooltip('Hammasini oʻqilgan deb belgilash'), findsNothing);
  });
}
