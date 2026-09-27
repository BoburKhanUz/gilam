import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:carpet_organization/features/activity/data/activity.dart';
import 'package:carpet_organization/features/auth/data/auth_models.dart';
import 'package:carpet_organization/features/catalog/data/catalog_models.dart';
import 'package:carpet_organization/features/customers/data/customer_models.dart';
import 'package:carpet_organization/features/employees/data/employee_models.dart';
import 'package:carpet_organization/features/factory/data/factory_models.dart';
import 'package:carpet_organization/features/orders/data/order_models.dart';
import 'package:carpet_organization/shared/models/enums.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';

/// Every model reads the real captured responses (a renamed or retyped field fails here).
void main() {
  test('session: user and tenant context (the factory comes from the server)', () {
    final user = AppUser.fromJson(fixtureData('me')['user'] as Map<String, dynamic>);
    expect(user.isStaff, isTrue);
    final context = OrgContext.fromJson(fixtureData('context'));
    expect(context.factoryName, 'Toza Gilam');
    expect(context.isOwner, isTrue);
    expect(context.can('orders.status_update'), isTrue);
    expect(context.can('orders.manage'), isFalse, reason: 'no invented keys');
    expect(OrgContext.fromJson(context.toJson()).permissions, context.permissions);
  });

  test('summary: status counts and work-queue categories', () {
    final s = OrderSummaryCounts.fromJson(fixtureData('summary')['summary'] as Map<String, dynamic>);
    expect(s.byStatus.keys, containsAll(OrderStatus.values.where((v) => v != OrderStatus.unknown)));
    expect(s.attention.keys.toSet(), Attention.values.toSet());
    expect(s.count(Attention.needsAcceptance), 1);
    expect(OrderSummaryCounts.fromJson(s.toJson()).attention, s.attention);
  });

  test('order list rows carry the Phase 9 flags', () {
    final page = ApiPage.parse(fixture('orders_page'), OrderRow.fromJson);
    expect(page.items, isNotEmpty);
    final awaiting = page.items.firstWhere((o) => o.awaitingFinalConfirmation);
    expect(awaiting.finallyPriced, isTrue);
    expect(awaiting.status, OrderStatus.measuring);
    for (final row in page.items) {
      expect(OrderRow.fromJson(row.toJson()).orderNumber, row.orderNumber);
    }
  });

  test('every captured order state parses, with the server staff_actions', () {
    for (final state in ['pending', 'awaiting', 'washing', 'ready', 'completed', 'cancelled', 'rejected']) {
      final o = OrderDetail.fromJson(fixtureData('order_$state')['order'] as Map<String, dynamic>);
      expect(o.items, isNotEmpty, reason: state);
      expect(o.history, isNotEmpty, reason: state);
      if (state == 'pending') {
        expect(
          [o.actions.accept, o.actions.reject, o.actions.cancel, o.actions.advanceTo],
          [true, true, true, isEmpty],
        );
      }
      if (state == 'awaiting') {
        expect(
          [o.awaitingFinalConfirmation, o.actions.confirmFinal, o.actions.measure, o.isFinallyPriced],
          [true, true, false, true],
        );
      }
      if (state == 'ready') {
        expect(o.actions.advanceTo, [OrderStatus.completed]);
        expect(o.payment.creditAmount, greaterThan(0), reason: 'the demo ready order is overpaid');
      }
      if (['completed', 'cancelled', 'rejected'].contains(state)) {
        expect(o.actions.any, isFalse, reason: state);
      }
      final payments = fixtureData('order_${state}_payments')['payments'] as List<dynamic>;
      for (final p in payments) {
        expect(PaymentRecord.fromJson(p as Map<String, dynamic>).amount, greaterThan(0));
      }
    }
  });

  test('customers, statistics and history', () {
    final page = ApiPage.parse(fixture('customers_page'), Customer.fromJson);
    expect(page.items, isNotEmpty);
    final c = Customer.fromJson(fixtureData('customer')['customer'] as Map<String, dynamic>);
    expect(c.ordersCount, greaterThan(0));
    expect(Customer.fromJson(c.toJson()).outstanding, c.outstanding);
    final s = CustomerStatistics.fromJson(fixtureData('customer_statistics')['statistics'] as Map<String, dynamic>);
    expect(s.total, c.ordersCount + s.cancelled + s.rejected - (c.ordersCount - s.open - s.completed));
    expect(ApiPage.parse(fixture('customer_orders'), CustomerOrder.fromJson).items, isNotEmpty);
    expect(ApiPage.parse(fixture('customer_payments'), PaymentRecord.fromJson).items, isNotEmpty);
  });

  test('catalogue, price history, employees and permissions', () {
    final services = ApiPage.parse(fixture('services_page'), Service.fromJson).items;
    expect(services.map((s) => s.unit).toSet(), containsAll([PricingUnit.sqm, PricingUnit.piece, PricingUnit.fixed]));
    final prices = (fixtureData('service_prices')['prices'] as List<dynamic>)
        .map((p) => ServicePrice.fromJson(p as Map<String, dynamic>))
        .toList();
    expect(prices.where((p) => p.isCurrent), hasLength(1));
    expect(ApiPage.parse(fixture('employees_page'), Employee.fromJson).items, isNotEmpty);
    final employee = Employee.fromJson(fixtureData('employee')['employee'] as Map<String, dynamic>);
    expect(employee.permissions, isNotNull);
    final catalogue = (fixtureData('permissions_catalogue')['permissions'] as List<dynamic>).map(
      (p) => GrantablePermission.fromJson(p as Map<String, dynamic>),
    );
    expect(
      catalogue.map((p) => p.key),
      isNot(contains('employees.create')),
      reason: 'owner-only keys are not grantable',
    );
  });

  test('factory, settings, working hours, dashboard, journal and activity', () {
    expect(
      FactoryProfile.fromJson(fixtureData('profile')['factory'] as Map<String, dynamic>).displayName,
      'Toza Gilam',
    );
    expect(FactorySettings.fromJson(fixtureData('settings')['settings'] as Map<String, dynamic>).acceptsOrders, isTrue);
    final hours = (fixtureData('working_hours')['working_hours'] as List<dynamic>)
        .map((d) => WorkingDay.fromJson(d as Map<String, dynamic>))
        .toList();
    expect(hours.map((d) => d.day).toSet(), hasLength(hours.length));
    final d = Dashboard.fromJson(fixtureData('dashboard')['dashboard'] as Map<String, dynamic>);
    expect(d.netCash, d.cashCollected - d.refunds);
    final journal = ApiPage.parse(fixture('journal'), PaymentRecord.fromJson);
    expect(journal.items.first.customerName, isNotNull);
    expect((journal.extra['totals'] as Map)['net'], isA<int>());
    final activity = ApiPage.parse(fixture('activity_customers'), ActivityEvent.fromJson);
    expect(activity.items.every((e) => e.byCustomer), isTrue);
    expect(Quote.fromJson(fixtureData('pricing_preview')['calculation'] as Map<String, dynamic>).total, greaterThan(0));
  });
}
