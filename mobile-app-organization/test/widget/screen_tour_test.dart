import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Every screen renders from real responses without an exception or a
/// layout overflow (Flutter reports overflow as a test failure), in both
/// languages, on a regular phone and a narrow 320 dp one.
void main() {
  final customerId = fixtureData('customer')['customer']['id'] as int;
  final serviceId = fixtureData('service')['service']['id'] as int;
  final employeeId = fixtureData('employee')['employee']['id'] as int;
  final expenseId = fixtureData('expense')['expense']['id'] as int;
  final creditOrderId = fixtureData('order_credit')['order']['id'] as int;
  final orderIds = [
    for (final s in ['pending', 'awaiting', 'washing', 'ready', 'completed', 'cancelled', 'rejected'])
      fixtureData('order_$s')['order']['id'] as int,
  ];
  final locations = [
    Routes.home,
    Routes.orders,
    for (final id in orderIds) Routes.order(id),
    Routes.customers,
    Routes.customer(customerId),
    Routes.editCustomer(customerId),
    Routes.newCustomer,
    Routes.newOrder,
    Routes.payments,
    Routes.more,
    Routes.services,
    Routes.service(serviceId),
    Routes.newService,
    Routes.employees,
    Routes.employee(employeeId),
    Routes.newEmployee,
    Routes.factory,
    Routes.settings,
    Routes.workingHours,
    Routes.districts,
    Routes.report,
    Routes.analytics,
    Routes.expenses,
    Routes.expense(expenseId),
    Routes.newExpense,
    Routes.editExpense(expenseId),
    Routes.order(creditOrderId),
    Routes.activity,
    Routes.language,
    Routes.password,
    Routes.subscription,
  ];

  for (final language in ['uz', 'ru']) {
    for (final (label, size) in [('phone', const Size(1080, 2400)), ('narrow 320dp', const Size(880, 1760))]) {
      testWidgets('all ${locations.length} screens · $language · $label', (tester) async {
        await pumpApp(tester, language: language, size: size);
        for (final location in locations) {
          await goTo(tester, location);
          expect(tester.takeException(), isNull, reason: location);
          expect(find.byType(Scaffold), findsWidgets, reason: location);
          expect(find.textContaining('Exception'), findsNothing, reason: location);
        }
      });
    }
  }
}
