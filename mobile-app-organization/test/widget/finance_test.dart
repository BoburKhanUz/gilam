import 'package:carpet_mobile_core/utils/money.dart';
import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:carpet_organization/features/expenses/presentation/expense_detail_screen.dart';
import 'package:carpet_organization/features/orders/presentation/orders_screen.dart';
import 'package:carpet_organization/shared/widgets/state_views.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/fake_order_server.dart';
import '../support/test_app.dart';

/// Phase 10 screens (FINANCE_ANALYTICS.md §10): every figure and every date
/// is the server's; the app formats and navigates.
void main() {
  final uz = l10n('uz');
  final ru = l10n('ru');
  String som(int amount) => uz.money(Money.group(amount));
  final dashboardMonth = fixtureData('dashboard_month')['dashboard'] as Map<String, dynamic>;
  final expenseId = fixtureData('expense')['expense']['id'] as int;
  final creditOrder = fixtureData('order_credit')['order'] as Map<String, dynamic>;

  Future<void> tapKey(WidgetTester tester, String key) async {
    await scrollTo(tester, find.byKey(Key(key)));
    await tester.tap(find.byKey(Key(key)));
    await tester.pumpAndSettle();
  }

  group('report', () {
    testWidgets('period chips and ‹ › ask the server; nothing is computed on the device', (tester) async {
      final h = await pumpApp(tester);
      await goTo(tester, Routes.report);
      expect(h.backend.sent('GET organization/dashboard').last.queryParameters, {'period': 'today'});

      await tester.tap(find.byKey(const Key('period-month')));
      await tester.pumpAndSettle();
      expect(h.backend.sent('GET organization/dashboard').last.queryParameters, {'period': 'month'});
      final period = dashboardMonth['period'] as Map<String, dynamic>;
      await tester.tap(find.byKey(const Key('period-previous')));
      await tester.pumpAndSettle();
      expect(h.backend.sent('GET organization/dashboard').last.queryParameters, {
        'period': 'month',
        'date': (period['previous'] as Map)['from'],
      });
    });

    testWidgets('six sections with the server figures; four methods in order', (tester) async {
      await pumpApp(tester);
      await goTo(tester, Routes.report);
      await tester.tap(find.byKey(const Key('period-month')));
      await tester.pumpAndSettle();
      for (final title in [
        uz.moneySection,
        uz.byPaymentMethod,
        uz.expensesByCategory,
        uz.navOrders,
        uz.receivables,
        uz.creditsToRefund,
      ]) {
        await scrollTo(tester, find.text(title).first);
        expect(find.text(title), findsWidgets, reason: title);
      }
      await scrollTo(tester, find.byKey(const Key('method-online')));
      for (final m in dashboardMonth['by_method'] as List<dynamic>) {
        final row = find.byKey(Key('method-${m['method']}'));
        expect(row, findsOneWidget);
        expect(find.descendant(of: row, matching: find.text(som(m['net'] as int))), findsOneWidget);
      }
      await scrollTo(tester, find.text(uz.operatingResult));
      expect(find.text(som(dashboardMonth['operating_result'] as int)), findsWidgets);
    });

    testWidgets('credits drill down to the overpaid orders', (tester) async {
      final backend = FakeBackend.withFixtures();
      final month = deepCopy(fixture('dashboard_month'));
      (month['data']['dashboard'] as Map)['credits'] = {'outstanding': 37020, 'orders_with_credit': 1};
      backend.on('GET organization/dashboard', (_) => FakeResponse(200, month));
      final h = await pumpApp(tester, backend: backend);
      await goTo(tester, Routes.report);
      await tapKey(tester, 'drill-overpaid');
      expect(find.byType(OrdersScreen), findsOneWidget);
      expect(h.backend.sent('GET organization/orders').last.queryParameters['payment_state'], 'overpaid');
    });

    testWidgets('zero period: no expenses, no average, nothing to drill into', (tester) async {
      final backend = FakeBackend.withFixtures();
      backend.on('GET organization/dashboard', (_) => FakeResponse.ok({'dashboard': zeroDashboard()}));
      await pumpApp(tester, backend: backend);
      await goTo(tester, Routes.report);
      await scrollTo(tester, find.text(uz.noExpensesInPeriod));
      expect(find.text(uz.noExpensesInPeriod), findsOneWidget);
      await scrollTo(tester, find.text(uz.averageOrder));
      expect(find.text('—'), findsOneWidget);
      expect(find.byKey(const Key('drill-overpaid')), findsNothing);
      expect(find.byKey(const Key('drill-unpaid')), findsNothing);
    });

    testWidgets('huge amounts fit a 320 dp screen in both languages', (tester) async {
      for (final language in ['uz', 'ru']) {
        final backend = FakeBackend.withFixtures();
        backend.on(
          'GET organization/dashboard',
          (_) => FakeResponse.ok({'dashboard': zeroDashboard(big: 999999999999)}),
        );
        await pumpApp(tester, backend: backend, language: language, size: const Size(880, 1760));
        await goTo(tester, Routes.report);
        await scrollTo(tester, find.byKey(const Key('drill-overpaid')));
        expect(tester.takeException(), isNull, reason: language);
      }
    });

    testWidgets('loading then error then retry', (tester) async {
      final backend = FakeBackend.withFixtures();
      var fail = true;
      backend.on(
        'GET organization/dashboard',
        (_) => fail ? FakeResponse.error(500, 'Server Error') : FakeResponse(200, fixture('dashboard')),
      );
      await pumpApp(tester, backend: backend);
      containerOf(tester).read(routerProvider).go(Routes.report);
      await tester.pump();
      await tester.pump();
      expect(find.byType(SkeletonList), findsWidgets, reason: 'loading');
      await tester.pumpAndSettle();
      expect(find.text(uz.errorServer), findsOneWidget);
      fail = false;
      await tester.tap(find.text(uz.retry));
      await tester.pumpAndSettle();
      expect(find.text(uz.errorServer), findsNothing);
      expect(find.text(uz.moneySection), findsOneWidget);
    });
  });

  group('expenses', () {
    testWidgets('list shows the server totals; filters go to the server', (tester) async {
      final h = await pumpApp(tester);
      await goTo(tester, Routes.expenses);
      final page = fixture('expenses_page')['data'] as Map<String, dynamic>;
      expect(h.backend.sent('GET organization/expenses').last.queryParameters['period'], 'month');
      final total = find.byKey(const Key('expenses-total'));
      expect(
        find.descendant(of: total, matching: find.text(som((page['totals'] as Map)['amount'] as int))),
        findsOneWidget,
      );
      await tester.ensureVisible(find.byKey(const Key('category-rent')));
      await tester.tap(find.byKey(const Key('category-rent')));
      await tester.pumpAndSettle();
      expect(h.backend.sent('GET organization/expenses').last.queryParameters['category'], 'rent');
      await tester.tap(find.text(uz.allTime));
      await tester.pumpAndSettle();
      expect(h.backend.sent('GET organization/expenses').last.queryParameters.containsKey('period'), isFalse);
    });

    testWidgets('empty list explains; no add button without expenses.create', (tester) async {
      final backend = FakeBackend.withFixtures(context: employeeContext(['expenses.view']));
      backend.on('GET organization/expenses', (_) {
        final page = FakeResponse.page([]);
        (page.body['data'] as Map)['totals'] = {'amount': 0, 'count': 0, 'by_category': []};
        (page.body['data'] as Map)['period'] = (fixture('expenses_page')['data'] as Map)['period'];
        return page;
      });
      await pumpApp(tester, backend: backend);
      await goTo(tester, Routes.expenses);
      expect(find.text(uz.expensesEmpty), findsOneWidget);
      expect(find.byKey(const Key('expense-add')), findsNothing);
    });

    testWidgets('form: category is required; the body carries only the editable fields', (tester) async {
      final h = await pumpApp(tester);
      h.backend.on('POST organization/expenses', (r) => FakeResponse(201, fixture('expense')));
      await goTo(tester, Routes.newExpense);
      await tester.enterText(find.byKey(const Key('expense-amount')), '1250000');
      await tester.tap(find.byKey(const Key('expense-submit')));
      await tester.pumpAndSettle();
      expect(find.text(uz.chooseCategory), findsOneWidget);
      expect(h.backend.sent('POST organization/expenses'), isEmpty);

      await tester.tap(find.byKey(const Key('form-category-electricity')));
      await tester.enterText(find.byKey(const Key('expense-description')), 'Sentabr hisobi');
      await tapKey(tester, 'expense-submit');
      final body = h.backend.sent('POST organization/expenses').single.data as Map;
      expect(body.keys.toSet(), {'category', 'amount', 'spent_on', 'description'});
      expect([body['category'], body['amount'], body['description']], ['electricity', 1250000, 'Sentabr hisobi']);
      expect(RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(body['spent_on'] as String), isTrue);
      expect(find.byType(ExpenseDetailScreen), findsOneWidget);
    });

    testWidgets('detail: delete asks first', (tester) async {
      final h = await pumpApp(tester);
      h.backend.on('DELETE organization/expenses/$expenseId', (_) => FakeResponse.ok({}));
      await goTo(tester, Routes.expense(expenseId));
      await tester.tap(find.byKey(const Key('expense-delete')));
      await tester.pumpAndSettle();
      expect(find.text(uz.deleteExpenseMessage), findsOneWidget);
      expect(h.backend.sent('DELETE organization/expenses/$expenseId'), isEmpty);
      await tester.tap(find.byKey(const Key('expense-delete-confirm')));
      await tester.pumpAndSettle();
      expect(h.backend.sent('DELETE organization/expenses/$expenseId'), hasLength(1));
    });

    testWidgets('detail: a viewer cannot edit, delete or change the receipt', (tester) async {
      final viewer = FakeBackend.withFixtures(context: employeeContext(['expenses.view']));
      await pumpApp(tester, backend: viewer);
      await goTo(tester, Routes.expense(expenseId));
      expect(find.byKey(const Key('expense-edit')), findsNothing);
      expect(find.byKey(const Key('expense-delete')), findsNothing);
      expect(find.byKey(const Key('receipt-replace')), findsNothing);
    });
  });

  group('refund', () {
    testWidgets('only with staff_actions.refund; the sheet starts at the server maximum', (tester) async {
      final backend = FakeBackend.withFixtures();
      final server = FakeOrderServer(backend, creditOrder);
      final max = (creditOrder['staff_actions'] as Map)['refund']['max_amount'] as int;
      await pumpApp(tester, backend: backend);
      await goTo(tester, Routes.order(server.id));
      await tapKey(tester, 'action-refund');
      expect(find.text(uz.refundableAmount(som(max))), findsOneWidget);
      final field = tester.widget<EditableText>(
        find.descendant(of: find.byKey(const Key('refund-amount')), matching: find.byType(EditableText)),
      );
      expect(field.controller.text.replaceAll(' ', ''), '$max');
      await tester.tap(find.byKey(const Key('refund-method-card')));
      await tester.pumpAndSettle();
      await tapKey(tester, 'refund-submit');
      expect(find.byType(AlertDialog), findsOneWidget, reason: 'money leaves the till: confirm first');
      await tester.tap(find.descendant(of: find.byType(AlertDialog), matching: find.byType(FilledButton)));
      await tester.pumpAndSettle();
      final body = backend.sent('POST organization/orders/${server.id}/refunds').single.data as Map;
      expect([body['amount'], body['method']], [max, 'card']);
      expect(find.text(uz.refundRecorded), findsOneWidget);
      expect(find.byKey(const Key('action-refund')), findsNothing, reason: 'the credit is settled');
    });

    testWidgets('no refund action where the server offers none', (tester) async {
      await pumpApp(tester);
      for (final state in ['pending', 'completed']) {
        await goTo(tester, Routes.order(fixtureData('order_$state')['order']['id'] as int));
        expect(find.byKey(const Key('action-refund')), findsNothing, reason: state);
      }
    });

    testWidgets('a refused refund reads in the user language', (tester) async {
      final backend = FakeBackend.withFixtures();
      final server = FakeOrderServer(backend, creditOrder);
      backend.on('POST organization/orders/${server.id}/refunds', (_) => FakeResponse(422, fixture('error_no_credit')));
      await pumpApp(tester, backend: backend, language: 'ru');
      await goTo(tester, Routes.order(server.id));
      await tapKey(tester, 'action-refund');
      await tapKey(tester, 'refund-submit');
      await tester.tap(find.descendant(of: find.byType(AlertDialog), matching: find.byType(FilledButton)));
      await tester.pumpAndSettle();
      expect(find.textContaining(ru.errorNoCredit), findsOneWidget);
    });
  });

  group('analytics', () {
    testWidgets('trend, services and customers from the server; share is its basis points', (tester) async {
      final h = await pumpApp(tester);
      await goTo(tester, Routes.analytics);
      expect(h.backend.sent('GET organization/analytics/trend').last.queryParameters['period'], 'month');
      final trend = fixtureData('analytics_trend')['trend'] as Map<String, dynamic>;
      final first = (trend['series'] as List).first as Map;
      expect(find.byKey(Key('trend-${first['bucket_start']}')), findsOneWidget);
      final services = fixtureData('analytics_services')['services'] as Map<String, dynamic>;
      if ((services['items'] as List).isNotEmpty) {
        final s = (services['items'] as List).first as Map;
        final card = find.byKey(Key('service-${s['service_id']}-${s['pricing_unit']}'));
        await scrollTo(tester, card);
        expect(find.descendant(of: card, matching: find.text(som(s['amount'] as int))), findsOneWidget);
      }
      await scrollTo(tester, find.text(uz.returningCustomers));
      expect(find.text(uz.returningCustomers), findsOneWidget);
    });

    testWidgets('top customers only when the server sends them; long names fit 320 dp', (tester) async {
      final backend = FakeBackend.withFixtures(context: employeeContext(['analytics.view']));
      final withheld = deepCopy(fixture('analytics_customers'));
      (withheld['data']['customers'] as Map)['top_by_billed'] = null;
      backend.on('GET organization/analytics/customers', (_) => FakeResponse(200, withheld));
      await pumpApp(tester, backend: backend);
      await goTo(tester, Routes.analytics);
      await scrollTo(tester, find.text(uz.customersWithBalance));
      expect(find.text(uz.topCustomers), findsNothing);

      final long = deepCopy(fixture('analytics_customers'));
      (long['data']['customers'] as Map)['top_by_billed'] = [
        {
          'factory_customer_id': 6,
          'name': 'Abdurahmonov Muhammadalixon Shavkatbek oʻgʻli (Chilonzor filiali, 3-korpus, 12-xonadon)',
          'phone': '+998901234567',
          'orders': 123,
          'billed': 999999999999,
        },
      ];
      final owner = FakeBackend.withFixtures();
      owner.on('GET organization/analytics/customers', (_) => FakeResponse(200, long));
      await pumpApp(tester, backend: owner, language: 'ru', size: const Size(880, 1760));
      await goTo(tester, Routes.analytics);
      await scrollTo(tester, find.byKey(const Key('top-customer-6')));
      expect(tester.takeException(), isNull);
    });

    testWidgets('employees see only the finance entries they hold', (tester) async {
      final backend = FakeBackend.withFixtures(context: employeeContext(['orders.view', 'reports.view']));
      await pumpApp(tester, backend: backend);
      await goTo(tester, Routes.more);
      expect(find.text(uz.report), findsOneWidget);
      expect(find.text(uz.analytics), findsNothing);
      expect(find.text(uz.expenses), findsNothing);
      await goTo(tester, Routes.analytics);
      expect(find.text(uz.trend), findsNothing, reason: 'deep link needs analytics.view');
      await goTo(tester, Routes.expenses);
      expect(find.byKey(const Key('expenses-total')), findsNothing, reason: 'deep link needs expenses.view');
    });
  });
}

/// A dashboard with every figure [big] (0 = an empty day) in the real shape.
Map<String, dynamic> zeroDashboard({int big = 0}) {
  final d = deepCopy(fixtureData('dashboard')['dashboard'] as Map<String, dynamic>);
  for (final key in ['billed_order_value', 'cash_collected', 'refunds', 'net_cash', 'expenses', 'operating_result']) {
    d[key] = big;
  }
  d['average_order_value'] = big == 0 ? null : big;
  d['orders'] = {'created': big, 'completed': big, 'cancelled': big, 'rejected': big};
  d['receivables'] = {'outstanding': big, 'orders_with_balance': big};
  d['credits'] = {'outstanding': big, 'orders_with_credit': big};
  d['by_method'] = [
    for (final m in ['cash', 'card', 'bank_transfer', 'online'])
      {'method': m, 'collected': big, 'refunds': big, 'net': big},
  ];
  d['expenses_by_category'] = big == 0
      ? []
      : [
          {'category': 'equipment_repair', 'amount': big, 'count': big},
        ];

  return d;
}
