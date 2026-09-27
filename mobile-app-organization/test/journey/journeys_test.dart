import 'package:dio/dio.dart';
import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:carpet_organization/features/auth/presentation/login_screen.dart';
import 'package:carpet_organization/features/customers/presentation/customer_detail_screen.dart';
import 'package:carpet_organization/features/orders/presentation/order_card.dart';
import 'package:carpet_organization/features/orders/presentation/order_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/fake_order_server.dart';
import '../support/test_app.dart';

/// Phase 9 journeys A–F through the real UI. The order's workflow is played
/// by FakeOrderServer (built from captured responses); the live contract
/// test runs A–C against the real API.
void main() {
  final uz = l10n('uz');
  Map<String, dynamic> order(String state) => fixtureData('order_$state')['order'] as Map<String, dynamic>;

  Future<void> tapKey(WidgetTester tester, String key) async {
    await scrollTo(tester, find.byKey(Key(key)));
    await tester.tap(find.byKey(Key(key)));
    await tester.pumpAndSettle();
  }

  Future<void> confirmDialog(WidgetTester tester) async {
    await tester.tap(find.descendant(of: find.byType(AlertDialog), matching: find.byType(FilledButton)));
    await tester.pumpAndSettle();
  }

  testWidgets('A: login → dashboard → orders → detail → accept → progress', (tester) async {
    final backend = FakeBackend.withFixtures();
    backend.on(
      'POST auth/login',
      (_) => FakeResponse(200, {
        'success': true,
        'message': 'Login successful.',
        'data': {
          'user': fixtureData('me')['user'],
          'token': {'type': 'Bearer', 'access_token': 'cp_journey', 'expires_at': '2099-01-01T00:00:00+00:00'},
        },
      }),
    );
    final server = FakeOrderServer(backend, order('pending'));
    final h = await pumpApp(tester, backend: backend, signedIn: false);

    expect(find.byType(LoginScreen), findsOneWidget);
    await tester.enterText(find.byType(TextFormField).first, '900000001');
    await tester.enterText(find.byType(TextFormField).last, 'demo-pass-1');
    await tester.tap(find.text(uz.signIn));
    await tester.pumpAndSettle();
    expect(backend.sent('POST auth/login').single.data, containsPair('login', '+998900000001'), reason: 'E.164');
    expect(h.tokens.value?.token, 'cp_journey', reason: 'secure storage');

    // Dashboard → the work queue tile → the filtered list → the order.
    expect(find.text('Toza Gilam'), findsOneWidget);
    await tester.tap(find.byKey(const Key('attention-needs_acceptance')));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(OrderCard).first);
    await tester.pumpAndSettle();
    expect(find.byType(OrderDetailScreen), findsOneWidget);

    await tapKey(tester, 'action-accept');
    expect(server.status, 'accepted');
    expect(find.text(uz.orderAccepted), findsOneWidget);
    // This order needs pickup: the server offers exactly that next step.
    expect(find.byKey(const Key('action-advance-received')), findsNothing);
    await tapKey(tester, 'action-advance-pickup');
    await tapKey(tester, 'action-advance-received');
    await tapKey(tester, 'action-advance-measuring');
    expect(server.status, 'measuring');
    expect(find.byKey(const Key('action-accept')), findsNothing);
    expect(find.byKey(const Key('action-advance-washing')), findsNothing, reason: 'not priced yet');
  });

  testWidgets('B: measuring → measurement → final price → customer confirmation state', (tester) async {
    final backend = FakeBackend.withFixtures();
    final server = FakeOrderServer(backend, order('pending'));
    for (final (action, body) in [
      ('accept', null),
      ('status', 'pickup'),
      ('status', 'received'),
      ('status', 'measuring'),
    ]) {
      backend.routes['POST organization/orders/${server.id}/$action']!(
        RequestOptionsFor.post(body == null ? null : {'status': body}),
      );
    }
    await pumpApp(tester, backend: backend);
    await goTo(tester, Routes.order(server.id));
    expect(find.byKey(const Key('action-finalize')), findsNothing, reason: 'items not measured yet');

    final sqm = server.items.firstWhere((i) => i['pricing_unit'] == 'sqm');
    await tapKey(tester, 'measure-${sqm['id']}');
    await tester.enterText(find.byKey(const Key('measure-length')), '3,6');
    await tester.enterText(find.byKey(const Key('measure-width')), '2.2');
    await tester.tap(find.text(uz.saveMeasurement));
    await tester.pumpAndSettle();
    expect(backend.sent('POST organization/orders/${server.id}/items/${sqm['id']}/measurement').single.data, {
      'length': '3.6',
      'width': '2.2',
    });
    final piece = server.items.firstWhere((i) => i['pricing_unit'] == 'piece');
    await tapKey(tester, 'measure-${piece['id']}');
    await tester.enterText(find.byKey(const Key('measure-quantity')), '2');
    await tester.tap(find.text(uz.saveMeasurement));
    await tester.pumpAndSettle();

    await tapKey(tester, 'action-finalize');
    await confirmDialog(tester);
    expect(server.order['final'], isNotNull);
    expect(find.text(uz.awaitingCustomerHint), findsOneWidget);
    expect(find.byKey(const Key('action-advance-washing')), findsNothing);
    expect(find.byKey(Key('measure-${sqm['id']}')), findsNothing, reason: 'no re-measuring after final pricing');

    await tapKey(tester, 'action-confirm-final');
    await confirmDialog(tester);
    expect(find.byKey(const Key('action-advance-washing')), findsOneWidget);
    expect(find.text(uz.awaitingCustomerHint), findsNothing);
  });

  testWidgets('C: payment → remaining → complete', (tester) async {
    final backend = FakeBackend.withFixtures();
    final json = deepCopy(order('ready'));
    (json['payment'] as Map<String, dynamic>)
      ..['paid_amount'] = 0
      ..['remaining_amount'] = 135720
      ..['credit_amount'] = 0
      ..['state'] = 'unpaid';
    (json['staff_actions'] as Map<String, dynamic>)['record_payment'] = true;
    final server = FakeOrderServer(backend, json);
    await pumpApp(tester, backend: backend);
    await goTo(tester, Routes.order(server.id));

    await tapKey(tester, 'action-payment');
    await tester.enterText(find.byKey(const Key('payment-amount')), '200000');
    await tester.tap(find.byKey(const Key('payment-submit')));
    await tester.pumpAndSettle();
    expect(find.textContaining('135720'), findsOneWidget, reason: "the server's overpayment message is shown");
    expect(server.payments, isEmpty);
    expect(find.byKey(const Key('action-payment')), findsOneWidget, reason: 'nothing changed');

    await tapKey(tester, 'action-payment');
    await tester.tap(find.text(uz.payFullRemaining));
    await tester.pumpAndSettle();
    await tester.tap(find.text(uz.methodCard));
    await tester.tap(find.byKey(const Key('payment-submit')));
    await tester.pumpAndSettle();
    expect(backend.sent('POST organization/orders/${server.id}/payments').last.data, {
      'amount': 135720,
      'method': 'card',
    });
    expect(server.payment['remaining_amount'], 0);
    expect(find.byKey(const Key('action-payment')), findsNothing);

    await tapKey(tester, 'action-advance-completed');
    expect(server.status, 'completed');
    expect(find.byKey(const Key('action-cancel')), findsNothing);
  });

  testWidgets('D: customer search → detail → history → order', (tester) async {
    final backend = FakeBackend.withFixtures();
    await pumpApp(tester, backend: backend);
    await tester.tap(find.text(uz.navCustomers));
    await tester.pumpAndSettle();
    final customer = fixtureData('customer')['customer'] as Map<String, dynamic>;
    await tester.enterText(find.byType(TextField).first, (customer['name'] as String).substring(0, 4));
    await tester.pump(const Duration(milliseconds: 500));
    await tester.pumpAndSettle();
    expect(
      backend.sent('GET organization/customers').last.queryParameters['search'],
      (customer['name'] as String).substring(0, 4),
    );
    await tester.tap(find.text(customer['name'] as String).first);
    await tester.pumpAndSettle();
    expect(find.byType(CustomerDetailScreen), findsOneWidget);
    await scrollTo(tester, find.text(uz.orderHistory));
    final history = fixtureData('customer_orders')['items'] as List<dynamic>;
    final first = history.first as Map<String, dynamic>;
    await scrollTo(tester, find.text(first['order_number'] as String));
    await tester.tap(find.text(first['order_number'] as String));
    await tester.pumpAndSettle();
    expect(find.byType(OrderDetailScreen), findsOneWidget);
  });

  testWidgets('E: a 403 changes nothing and says so', (tester) async {
    final backend = FakeBackend.withFixtures();
    final pending = order('pending');
    backend.on(
      'POST organization/orders/${pending['id']}/accept',
      (_) => FakeResponse.error(403, 'This action is unauthorized.'),
    );
    await pumpApp(tester, backend: backend);
    await goTo(tester, Routes.order(pending['id'] as int));
    final contextCalls = backend.sent('GET organization/context').length;

    await tapKey(tester, 'action-accept');
    expect(find.text(uz.errorForbidden), findsOneWidget);
    expect(
      find.byKey(const Key('action-accept'), skipOffstage: false),
      findsOneWidget,
      reason: 'still pending, still offered',
    );
    expect(find.text(uz.orderAccepted), findsNothing);
    expect(backend.sent('GET organization/context').length, greaterThan(contextCalls), reason: 'permissions re-read');
  });

  testWidgets('F: another factory’s order is simply not found', (tester) async {
    final backend = FakeBackend.withFixtures();
    backend.json('GET organization/orders/999999', fixture('error_not_found'), status: 404);
    await pumpApp(tester, backend: backend);
    await goTo(tester, Routes.order(999999));
    expect(find.text(uz.errorNotFound), findsOneWidget);
    expect(find.byKey(const Key('action-accept')), findsNothing);
    expect(find.byKey(const Key('action-cancel')), findsNothing);
  });
}

/// Server-side setup calls for FakeOrderServer (no HTTP).
abstract final class RequestOptionsFor {
  static RequestOptions post(Object? data) => RequestOptions(method: 'POST', data: data);
}
