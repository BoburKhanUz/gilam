import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/features/orders/presentation/order_placed_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Phase 15 (QF2): placing an order is idempotent — a retry after a timeout
/// reuses the key, so the server returns the first order instead of a second.
final _uuid = RegExp(r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$');

ProviderContainer _container(WidgetTester tester) =>
    ProviderScope.containerOf(tester.element(find.byType(Scaffold).first));

Future<void> _settleEstimate(WidgetTester tester) async {
  for (var i = 0; i < 4; i++) {
    await tester.pump(const Duration(milliseconds: 300));
  }
  await tester.pumpAndSettle();
}

Future<void> _fillWizard(WidgetTester tester) async {
  _container(tester).read(routerProvider).go('/new-order/1');
  await tester.pumpAndSettle();
  await tester.tap(find.byKey(const Key('add-service-3')));
  await tester.pumpAndSettle();
  await _settleEstimate(tester);
  await tester.tap(find.byKey(const Key('wizard-next')));
  await tester.pumpAndSettle();
  await tester.tap(find.byKey(const Key('wizard-next')));
  await tester.pumpAndSettle();
}

Map<String, dynamic> _placed() {
  final data = deepCopy(fixtureData('order_pending'));
  (data['order'] as Map<String, dynamic>)['id'] = 2;

  return data;
}

void main() {
  testWidgets('a timed-out order is retried with the same key and placed once', (tester) async {
    final backend = FakeBackend.withFixtures();
    var calls = 0;
    backend.on('POST customer/factories/1/orders', (_) {
      calls++;
      // The first attempt reached the server but its answer was lost.
      return calls == 1 ? FakeResponse.timeout() : FakeResponse.ok(_placed(), status: 201);
    });
    backend.json('GET customer/orders/2', {'success': true, 'message': 'OK', 'data': _placed()});
    await pumpApp(tester, backend: backend);

    await _fillWizard(tester);
    await tester.tap(find.widgetWithText(FilledButton, 'Buyurtma berish'));
    await tester.pumpAndSettle();
    expect(
      find.textContaining('qayta yuborish xavfsiz: u ikki marta yozilmaydi'),
      findsOneWidget,
      reason: 'the user is told that retrying is safe',
    );
    expect(find.byType(OrderPlacedScreen), findsNothing);

    await tester.tap(find.widgetWithText(FilledButton, 'Buyurtma berish'));
    await tester.pumpAndSettle();
    expect(find.byType(OrderPlacedScreen), findsOneWidget);

    final sent = backend.sent('POST customer/factories/1/orders');
    expect(sent, hasLength(2));
    final keys = sent.map((r) => r.headers['Idempotency-Key'] as String?).toList();
    expect(keys.first, matches(_uuid));
    expect(keys.last, keys.first, reason: 'the retry reuses the key of the same order');
    expect(sent.last.data, sent.first.data);
  });

  testWidgets('a new order after a successful one gets a new key', (tester) async {
    final backend = FakeBackend.withFixtures();
    backend.on('POST customer/factories/1/orders', (_) => FakeResponse.ok(_placed(), status: 201));
    backend.json('GET customer/orders/2', {'success': true, 'message': 'OK', 'data': _placed()});
    await pumpApp(tester, backend: backend);

    await _fillWizard(tester);
    await tester.tap(find.widgetWithText(FilledButton, 'Buyurtma berish'));
    await tester.pumpAndSettle();
    await _fillWizard(tester);
    await tester.tap(find.widgetWithText(FilledButton, 'Buyurtma berish'));
    await tester.pumpAndSettle();

    final keys = backend.sent('POST customer/factories/1/orders').map((r) => r.headers['Idempotency-Key']).toList();
    expect(keys, hasLength(2));
    expect(keys.first, isNot(keys.last));
    await tester.pump(const Duration(seconds: 2));
  });
}
