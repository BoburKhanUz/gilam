@Tags(['live'])
library;

import 'dart:io';

import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/storage/local_store.dart';
import 'package:carpet_organization/features/analytics/data/analytics_repository.dart';
import 'package:carpet_organization/features/auth/data/auth_repository.dart';
import 'package:carpet_organization/features/catalog/data/catalog_repository.dart';
import 'package:carpet_organization/features/customers/data/customer_repository.dart';
import 'package:carpet_organization/features/expenses/data/expense_models.dart';
import 'package:carpet_organization/features/expenses/data/expense_repository.dart';
import 'package:carpet_organization/features/factory/data/factory_repository.dart';
import 'package:carpet_organization/features/orders/data/order_models.dart';
import 'package:carpet_organization/features/orders/data/order_repository.dart';
import 'package:carpet_organization/shared/models/enums.dart';
import 'package:carpet_organization/shared/models/report_period.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Phase 10 against a running API (same environment as live_api_test.dart;
/// credentials from the environment only). Records one expense (deleted
/// again at the end) and one small cancelled order whose credit it refunds,
/// so run it on a development stack. Every figure compared is the server's.
void main() {
  final env = Platform.environment;
  final base = env['LIVE_API_BASE_URL'];
  final skip = base == null || env['LIVE_LOGIN'] == null || env['LIVE_PASSWORD'] == null
      ? 'set LIVE_API_BASE_URL, LIVE_LOGIN, LIVE_PASSWORD'
      : null;
  const today = PeriodQuery.today();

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

  test('G–J: expenses, refunds, periods and analytics against the live API', () async {
    final (api, auth) = await signIn(env['LIVE_LOGIN']!, env['LIVE_PASSWORD']!);
    final expenses = ExpenseRepository(api);
    final factory = FactoryRepository(api);
    final orders = OrderRepository(api, store);
    final analytics = AnalyticsRepository(api);
    ExpenseRecord? created;
    try {
      // G: an expense today reaches the dashboard, the list and the trend.
      final before = await factory.dashboard(today);
      expect(before.period.type, PeriodType.today);
      expect(before.byMethod.map((m) => m.method), PaymentMethod.recordable, reason: 'four methods, fixed order');
      created = await expenses.create(
        ExpenseInput(
          category: ExpenseCategory.detergent,
          amount: 12345,
          spentOn: before.period.from,
          description: 'Live contract test (Phase 10)',
        ),
      );
      expect([created.amount, created.spentOn, created.createdBy], [12345, before.period.from, isNotNull]);
      final after = await factory.dashboard(today);
      expect(after.expenses, before.expenses + 12345);
      expect(after.operatingResult, after.netCash - after.expenses, reason: 'the server keeps its own identity');
      final list = await expenses.list(period: today, category: ExpenseCategory.detergent);
      expect(list.items.map((e) => e.id), contains(created.id));
      final trend = await analytics.trend(today);
      expect([trend.bucket, trend.series.length, trend.totals.expenses], ['day', 1, after.expenses]);

      // The journal and the dashboard agree for the same server period.
      final journal = await orders.journal(period: today);
      expect((journal.extra['totals'] as Map)['net'], after.netCash);
      expect((journal.extra['period'] as Map)['from'], after.period.from);

      // H: ‹ › use the server's own previous / next periods.
      final month = await factory.dashboard(const PeriodQuery(PeriodType.month));
      final previous = await factory.dashboard(month.period.previousQuery);
      expect(previous.period.to.compareTo(month.period.from), lessThan(0));
      expect(month.period.next, isNull, reason: 'the next month has not started');

      // I: a cancelled order's payment becomes credit; the refund is capped by it.
      final customer = (await CustomerRepository(api, store).list(const CustomerFilter(status: 'active')))
          .value
          .items
          .first;
      final carpet = (await CatalogRepository(api).list(status: 'active')).items
          .firstWhere((s) => s.unit == PricingUnit.sqm && s.kind == ServiceKind.main && s.currentPrice != null);
      var order = await orders.create(
        customerId: customer.id,
        lines: [OrderLineInput(serviceId: carpet.id, length: '2.00', width: '1.50')],
        pickup: false,
        delivery: false,
        internalNote: 'Live contract test (Phase 10 refund)',
      );
      expect(order.actions.refund, isFalse, reason: 'nothing paid yet');
      order = await orders.recordPayment(order.id, amount: 10000, method: PaymentMethod.cash);
      order = await orders.cancel(order.id, 'Live contract test');
      expect([order.payment.creditAmount, order.actions.refundMax], [10000, 10000]);
      final over = await refused(() => orders.refund(order.id, amount: 10001, method: PaymentMethod.cash));
      expect([over.kind, over.code], [ApiErrorKind.rule, 'refund_exceeds_credit']);
      order = await orders.refund(order.id, amount: 10000, method: PaymentMethod.cash, notes: 'Returned at desk');
      expect([order.payment.creditAmount, order.actions.refund], [0, isFalse]);
      final none = await refused(() => orders.refund(order.id, amount: 1, method: PaymentMethod.cash));
      expect(none.code, 'no_credit');
      final settled = await factory.dashboard(today);
      expect(settled.refunds, after.refunds + 10000);
      expect(settled.byMethod.first.refunds, after.byMethod.first.refunds + 10000);
      final refunds = await orders.journal(period: today);
      expect(refunds.items.where((p) => p.orderId == order.id && p.isRefund).map((p) => p.amount), [10000]);

      // J: analytics answer for the same period.
      final services = await analytics.services(today);
      expect(services.billedOrderValue, settled.billedOrderValue);
      final customers = await analytics.customers(today);
      expect(customers.active, greaterThanOrEqualTo(1));
      expect(customers.top, isNotNull, reason: 'the owner holds customers.view');

      if (env['LIVE_OTHER_LOGIN'] != null && env['LIVE_OTHER_PASSWORD'] != null) {
        // Another factory's owner: 404 on this factory's records, never its money.
        final (otherApi, otherAuth) = await signIn(env['LIVE_OTHER_LOGIN']!, env['LIVE_OTHER_PASSWORD']!);
        final otherExpenses = ExpenseRepository(otherApi);
        expect((await refused(() => otherExpenses.show(created!.id))).kind, ApiErrorKind.notFound);
        expect(
          (await refused(
            () => OrderRepository(otherApi, store).refund(order.id, amount: 1, method: PaymentMethod.cash),
          )).kind,
          ApiErrorKind.notFound,
        );
        final theirs = await otherExpenses.list(period: today);
        expect(theirs.items.map((e) => e.id), isNot(contains(created.id)));
        await otherAuth.logout();
      }
    } finally {
      if (created != null) await expenses.delete(created.id);
      await auth.logout();
    }
  }, skip: skip);

  test('K: an employee without finance permissions is refused', () async {
    final login = env['LIVE_EMPLOYEE_LOGIN'];
    final password = env['LIVE_EMPLOYEE_PASSWORD'];
    if (login == null || password == null) {
      markTestSkipped('set LIVE_EMPLOYEE_LOGIN, LIVE_EMPLOYEE_PASSWORD');
      return;
    }
    final (api, auth) = await signIn(login, password);
    try {
      final context = await auth.context();
      if (!context.can('expenses.view')) {
        expect((await refused(() => ExpenseRepository(api).list())).kind, ApiErrorKind.forbidden);
      }
      if (!context.can('analytics.view')) {
        expect((await refused(() => AnalyticsRepository(api).trend(today))).kind, ApiErrorKind.forbidden);
      }
      if (!context.can('reports.view')) {
        expect((await refused(() => FactoryRepository(api).dashboard(today))).kind, ApiErrorKind.forbidden);
      }
    } finally {
      await auth.logout();
    }
  }, skip: skip);
}
