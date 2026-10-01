import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/network/idempotency.dart';
import 'package:carpet_mobile_core/storage/local_store.dart';
import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:carpet_organization/features/orders/data/order_models.dart';
import 'package:carpet_organization/features/orders/data/order_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../support/fake_backend.dart';
import '../support/fake_order_server.dart';
import '../support/test_app.dart';

/// Phase 15 (QF2): order payments and manual orders are idempotent — a
/// retry after a timeout reuses the key, so nothing is recorded twice.
void main() {
  final uz = l10n('uz');
  final uuid = RegExp(r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$');

  Future<void> tapKey(WidgetTester tester, String key) async {
    await scrollTo(tester, find.byKey(Key(key)));
    await tester.tap(find.byKey(Key(key)));
    await tester.pumpAndSettle();
  }

  Future<void> payInFull(WidgetTester tester) async {
    await tapKey(tester, 'action-payment');
    await tester.tap(find.text(uz.payFullRemaining));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('payment-submit')));
    await tester.pumpAndSettle();
  }

  testWidgets('a timed-out payment, entered again, is recorded once with the same key', (tester) async {
    final backend = FakeBackend.withFixtures();
    final json = deepCopy(fixtureData('order_ready')['order'] as Map<String, dynamic>);
    (json['payment'] as Map<String, dynamic>)
      ..['paid_amount'] = 0
      ..['remaining_amount'] = 135720
      ..['credit_amount'] = 0
      ..['state'] = 'unpaid';
    (json['staff_actions'] as Map<String, dynamic>)['record_payment'] = true;
    final server = FakeOrderServer(backend, json);
    final route = 'POST organization/orders/${server.id}/payments';
    final record = backend.routes[route]!;
    var calls = 0;
    // The first attempt reached the server but its answer was lost.
    backend.on(route, (r) => ++calls == 1 ? FakeResponse.timeout() : record(r));
    await pumpApp(tester, backend: backend);
    await goTo(tester, Routes.order(server.id));

    await payInFull(tester);
    expect(find.text(uz.errorTimeoutSafeRetry), findsOneWidget, reason: 'the user is told that retrying is safe');
    expect(server.payments, isEmpty);

    await payInFull(tester);
    expect(server.payments, hasLength(1));
    expect(server.payment['remaining_amount'], 0);

    final sent = backend.sent(route);
    expect(sent, hasLength(2));
    expect(sent.first.headers['Idempotency-Key'], matches(uuid));
    expect(sent.last.headers['Idempotency-Key'], sent.first.headers['Idempotency-Key']);
    expect(sent.last.data, sent.first.data);
  });

  test('a manual order retried after a timeout reuses its key; the next order gets a new one', () async {
    SharedPreferences.setMockInitialValues({});
    final backend = FakeBackend.withFixtures();
    var calls = 0;
    backend.on('POST organization/orders', (_) {
      calls++;
      return calls == 1 ? FakeResponse.timeout() : FakeResponse.ok(fixtureData('order_ready'), status: 201);
    });
    final dio = Dio(BaseOptions(baseUrl: 'http://localhost:8080/api/v1/', contentType: Headers.jsonContentType))
      ..httpClientAdapter = backend;
    final repository = OrderRepository(
      ApiClient(dio, tokens: TokenHolder()..token = 't', onUnauthorized: () {}),
      LocalStore(await SharedPreferences.getInstance()),
    );
    final submission = IdempotentSubmission();
    Future<OrderDetail> create() => repository.create(
      customerId: 2,
      lines: const [OrderLineInput(serviceId: 1, length: '3.00', width: '2.00')],
      pickup: false,
      delivery: false,
      submission: submission,
    );

    await expectLater(create(), throwsA(isA<ApiException>().having((e) => e.kind, 'kind', ApiErrorKind.timeout)));
    await create();
    await create();

    final keys = backend.sent('POST organization/orders').map((r) => r.headers['Idempotency-Key']).toList();
    expect(keys, hasLength(3));
    expect(keys[1], keys[0], reason: 'the retry of the same order');
    expect(keys[2], isNot(keys[1]), reason: 'after success, another order is a new write');
  });
}
