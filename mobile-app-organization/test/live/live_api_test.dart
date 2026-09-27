@Tags(['live'])
library;

import 'dart:io';

import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/storage/local_store.dart';
import 'package:carpet_organization/features/auth/data/auth_repository.dart';
import 'package:carpet_organization/features/catalog/data/catalog_repository.dart';
import 'package:carpet_organization/features/customers/data/customer_repository.dart';
import 'package:carpet_organization/features/orders/data/order_models.dart';
import 'package:carpet_organization/features/orders/data/order_repository.dart';
import 'package:carpet_organization/shared/models/enums.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// The app's real repositories against a running API
/// (docs/mobile/organization/TESTING.md):
///
///   LIVE_API_BASE_URL=http://localhost:8080/api/v1 LIVE_LOGIN=(an owner) LIVE_PASSWORD=… \
///   [LIVE_EMPLOYEE_LOGIN=… LIVE_EMPLOYEE_PASSWORD=…]   an employee WITHOUT orders.status_update
///   [LIVE_OTHER_LOGIN=… LIVE_OTHER_PASSWORD=…]         the owner of ANOTHER factory
///   flutter test test/live
///
/// Credentials come from the environment only. Creates one manual order and
/// takes it to completion (journeys A–C), so run it on a development stack.
void main() {
  final env = Platform.environment;
  final base = env['LIVE_API_BASE_URL'];
  final skip = base == null || env['LIVE_LOGIN'] == null || env['LIVE_PASSWORD'] == null
      ? 'set LIVE_API_BASE_URL, LIVE_LOGIN, LIVE_PASSWORD'
      : null;

  late LocalStore store;

  setUp(() async {
    SharedPreferences.setMockInitialValues({});
    store = LocalStore(await SharedPreferences.getInstance());
  });

  Future<(ApiClient, AuthRepository)> signIn(String login, String password) async {
    final tokens = TokenHolder();
    final api = ApiClient(ApiClient.createDio(Uri.parse(base!)), tokens: tokens, onUnauthorized: () {});
    final auth = AuthRepository(api);
    tokens.token = (await auth.login(login: login, password: password)).token;

    return (api, auth);
  }

  Future<ApiException> refused(Future<Object?> Function() call) async {
    try {
      await call();
    } on ApiException catch (e) {
      return e;
    }
    fail('expected the API to refuse');
  }

  test('A–D: owner journey against the live API', () async {
    final (api, auth) = await signIn(env['LIVE_LOGIN']!, env['LIVE_PASSWORD']!);
    try {
      final context = await auth.context();
      expect(context.isOwner, isTrue);
      final orders = OrderRepository(api, store);

      // The work queue and the list filter share one definition.
      final summary = (await orders.summary()).value;
      final queue = (await orders.list(const OrderFilter(attention: Attention.needsAcceptance))).value;
      expect(queue.total, summary.count(Attention.needsAcceptance));

      // A: a manual order → accept → progress (the server's staff_actions drive every step).
      final customers = CustomerRepository(api, store);
      final customer = (await customers.list(const CustomerFilter(type: 'walk_in', status: 'active')))
          .value
          .items
          .first;
      final services = (await CatalogRepository(api).list(status: 'active')).items;
      final carpet = services.firstWhere(
        (s) => s.unit == PricingUnit.sqm && s.kind == ServiceKind.main && s.currentPrice != null,
      );
      var order = await orders.create(
        customerId: customer.id,
        lines: [OrderLineInput(serviceId: carpet.id, length: '3.00', width: '2.00')],
        pickup: false,
        delivery: false,
        internalNote: 'Live contract test (Phase 9)',
      );
      expect([order.status, order.actions.accept, order.source], [OrderStatus.pending, isTrue, 'manual']);
      order = await orders.accept(order.id);
      expect(order.actions.advanceTo, [OrderStatus.received], reason: 'no pickup on this order');
      order = await orders.advance(order.id, OrderStatus.received);
      order = await orders.advance(order.id, OrderStatus.measuring);
      expect([order.actions.measure, order.actions.finalize, order.actions.advanceTo], [isTrue, isFalse, isEmpty]);

      // B: measurement → final price → confirmation state.
      final item = order.items.firstWhere((i) => i.serviceId == carpet.id);
      order = await orders.measure(order.id, item.id, length: '3.10', width: '2.00');
      expect(
        order.items.firstWhere((i) => i.id == item.id).finalMeasurement?.quantity,
        '6.2000',
        reason: 'area from the server',
      );
      expect(order.actions.finalize, isTrue);
      order = await orders.finalize(order.id);
      expect(
        [order.isFinallyPriced, order.awaitingFinalConfirmation, order.actions.confirmFinal],
        [isTrue, isTrue, isTrue],
      );
      expect(order.actions.advanceTo, isEmpty, reason: 'washing waits for the customer');
      expect((await refused(() => orders.advance(order.id, OrderStatus.washing))).kind, ApiErrorKind.rule);
      order = await orders.confirmFinal(order.id);
      expect(order.actions.advanceTo, [OrderStatus.washing]);

      // C: payment → remaining → complete.
      for (final to in [OrderStatus.washing, OrderStatus.drying, OrderStatus.ready]) {
        order = await orders.advance(order.id, to);
      }
      final remaining = order.payment.remainingAmount;
      expect(remaining, greaterThan(0));
      final over = await refused(
        () => orders.recordPayment(order.id, amount: remaining + 1, method: PaymentMethod.cash),
      );
      expect([over.kind, over.message], [ApiErrorKind.rule, contains('$remaining')]);
      order = await orders.recordPayment(order.id, amount: remaining, method: PaymentMethod.card);
      expect([order.payment.remainingAmount, order.actions.recordPayment], [0, isFalse]);
      order = await orders.advance(order.id, OrderStatus.completed);
      expect([order.status, order.actions.any], [OrderStatus.completed, isFalse]);
      final journal = await orders.journal(method: PaymentMethod.card);
      expect(journal.items.map((p) => p.orderId), contains(order.id));
      expect((journal.extra['totals'] as Map)['payments'], greaterThanOrEqualTo(remaining));

      // D: customer search → detail → history.
      final found = (await customers.list(CustomerFilter(search: customer.name.substring(0, 3)))).value.items;
      expect(found.map((c) => c.id), contains(customer.id));
      final stats = await customers.statistics(customer.id);
      expect(stats.completed, greaterThanOrEqualTo(1));
      expect((await customers.orders(customer.id)).items.map((o) => o.id), contains(order.id));

      // F (same factory, unknown id): 404.
      expect((await refused(() => orders.show(99999999))).kind, ApiErrorKind.notFound);

      if (env['LIVE_OTHER_LOGIN'] != null && env['LIVE_OTHER_PASSWORD'] != null) {
        // F: another factory's owner cannot see this order (tenant isolation → 404).
        final (otherApi, _) = await signIn(env['LIVE_OTHER_LOGIN']!, env['LIVE_OTHER_PASSWORD']!);
        final other = OrderRepository(otherApi, store);
        expect((await refused(() => other.show(order.id))).kind, ApiErrorKind.notFound);
        expect(
          (await refused(() => other.recordPayment(order.id, amount: 1, method: PaymentMethod.cash))).kind,
          ApiErrorKind.notFound,
        );
        await AuthRepository(otherApi).logout();
      }
    } finally {
      await auth.logout();
    }
  }, skip: skip);

  test('E: an employee without the permission is refused and nothing changes', () async {
    final login = env['LIVE_EMPLOYEE_LOGIN'];
    final password = env['LIVE_EMPLOYEE_PASSWORD'];
    if (login == null || password == null) {
      markTestSkipped('set LIVE_EMPLOYEE_LOGIN, LIVE_EMPLOYEE_PASSWORD');
      return;
    }
    final (api, auth) = await signIn(login, password);
    try {
      final context = await auth.context();
      expect(context.isOwner, isFalse);
      expect(context.can('orders.status_update'), isFalse, reason: 'use an employee without orders.status_update');
      final orders = OrderRepository(api, store);
      final pending = (await orders.list(const OrderFilter(status: OrderStatus.pending))).value.items;
      if (pending.isEmpty) {
        markTestSkipped('no pending order to try');
        return;
      }
      final before = await orders.show(pending.first.id);
      expect(before.actions.accept, isFalse, reason: 'the hint already says no');
      expect((await refused(() => orders.accept(before.id))).kind, ApiErrorKind.forbidden);
      final after = await orders.show(before.id);
      expect([after.status, after.history.length], [before.status, before.history.length], reason: 'no mutation');
      if (!context.can('payments.view')) {
        expect((await refused(() => orders.journal())).kind, ApiErrorKind.forbidden);
      }
    } finally {
      await auth.logout();
    }
  }, skip: skip);
}
