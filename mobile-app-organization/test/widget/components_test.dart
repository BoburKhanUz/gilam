import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:carpet_organization/features/orders/data/order_models.dart';
import 'package:carpet_organization/features/orders/presentation/order_card.dart';
import 'package:carpet_organization/features/orders/presentation/orders_screen.dart';
import 'package:carpet_organization/shared/widgets/select_button.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

int orderId(String state) => fixtureData('order_$state')['order']['id'] as int;

List<String> tabLabels(WidgetTester tester) =>
    tester.widgetList<NavigationDestination>(find.byType(NavigationDestination)).map((d) => d.label).toList();

void main() {
  final uz = l10n('uz');

  testWidgets('owner: five tabs; the factory comes from the server context', (tester) async {
    await pumpApp(tester);
    expect(tabLabels(tester), [uz.navHome, uz.navOrders, uz.navCustomers, uz.navPayments, uz.navMore]);
    expect(find.text('Toza Gilam'), findsOneWidget);
  });

  testWidgets('employee with orders.* only: no Mijozlar / To‘lovlar tabs, no finance on home', (tester) async {
    final backend = FakeBackend.withFixtures(
      context: employeeContext(['orders.view', 'orders.update', 'orders.measure']),
    );
    await pumpApp(tester, backend: backend);
    expect(tabLabels(tester), [uz.navHome, uz.navOrders, uz.navMore]);
    expect(find.text(uz.cashCollected), findsNothing, reason: 'reports.view is needed for money');
    expect(backend.sent('GET organization/dashboard'), isEmpty);
    expect(find.text(uz.attentionNeedsAcceptance), findsOneWidget, reason: 'the work queue needs orders.view only');
    expect(find.text(uz.newOrder), findsNothing, reason: 'orders.create is missing');
  });

  testWidgets('employee without permissions: home explains, only Ko‘proq besides', (tester) async {
    final backend = FakeBackend.withFixtures(context: employeeContext([]));
    await pumpApp(tester, backend: backend);
    expect(tabLabels(tester), [uz.navHome, uz.navMore]);
    expect(find.text(uz.noPermissionsTitle), findsOneWidget);
    expect(backend.sent('GET organization/orders/summary'), isEmpty);
    await goTo(tester, Routes.customers);
    expect(find.text(uz.noPermissionsTitle), findsOneWidget, reason: 'deep link falls back to home');
  });

  testWidgets('order actions are exactly the server staff_actions', (tester) async {
    await pumpApp(tester);
    await goTo(tester, Routes.order(orderId('pending')));
    for (final key in ['action-accept', 'action-reject', 'action-cancel', 'action-payment']) {
      expect(find.byKey(Key(key)), findsOneWidget, reason: key);
    }
    expect(find.byKey(const Key('action-finalize')), findsNothing);
    expect(find.byKey(const Key('action-confirm-final')), findsNothing);

    await goTo(tester, Routes.order(orderId('awaiting')));
    expect(find.text(uz.awaitingCustomerHint), findsOneWidget);
    expect(find.byKey(const Key('action-confirm-final')), findsOneWidget);
    expect(find.byKey(const Key('action-advance-washing')), findsNothing, reason: 'washing waits for confirmation');
    expect(find.byKey(const Key('action-accept')), findsNothing);

    await goTo(tester, Routes.order(orderId('ready')));
    expect(find.byKey(const Key('action-advance-completed')), findsOneWidget);
    expect(find.byKey(const Key('action-payment')), findsNothing, reason: 'overpaid: nothing to collect');
    await scrollTo(tester, find.text(uz.creditHint));
    expect(find.text(uz.credit), findsOneWidget);

    await goTo(tester, Routes.order(orderId('completed')));
    expect(find.byKey(const Key('action-cancel')), findsNothing);
    expect(find.text(uz.noActionsForYou), findsNothing, reason: 'closed orders need no explanation');
  });

  testWidgets('a work-queue tile opens the orders the server filters', (tester) async {
    final h = await pumpApp(tester);
    await tester.tap(find.byKey(const Key('attention-needs_acceptance')));
    await tester.pumpAndSettle();
    expect(find.byType(OrdersScreen), findsOneWidget);
    expect(h.backend.sent('GET organization/orders').last.queryParameters['attention'], 'needs_acceptance');
    expect(find.text(uz.attentionNeedsAcceptance), findsOneWidget, reason: 'the active filter is shown and removable');
  });

  testWidgets('order search is server-side and debounced', (tester) async {
    final h = await pumpApp(tester);
    await goTo(tester, Routes.orders);
    final before = h.backend.sent('GET organization/orders').length;
    await tester.enterText(find.byType(TextField).first, 'G');
    await tester.pump(const Duration(milliseconds: 100));
    await tester.enterText(find.byType(TextField).first, 'GW-2026');
    await tester.pump(const Duration(milliseconds: 100));
    await tester.enterText(find.byType(TextField).first, 'GW-2026-0006');
    await tester.pump(const Duration(milliseconds: 500));
    await tester.pumpAndSettle();
    final sent = h.backend.sent('GET organization/orders').skip(before).toList();
    expect(sent, hasLength(1));
    expect(sent.single.queryParameters['search'], 'GW-2026-0006');
    expect(sent.single.queryParameters['per_page'], 20, reason: 'pages, never everything');
  });

  testWidgets('filter options are buttons announced as selected, not checkboxes', (tester) async {
    final handle = tester.ensureSemantics();
    await pumpLocalized(
      tester,
      Row(
        children: [
          SelectButton(label: 'A', selected: true, onPressed: () {}),
          SelectButton(label: 'B', selected: false, onPressed: () {}),
        ],
      ),
    );
    expect(
      tester.getSemantics(find.text('A')),
      matchesSemantics(
        label: 'A',
        isButton: true,
        hasSelectedState: true,
        isSelected: true,
        isInMutuallyExclusiveGroup: true,
        hasTapAction: true,
        hasFocusAction: true,
        isFocusable: true,
        hasEnabledState: true,
        isEnabled: true,
        // No hasCheckedState: never announced as a checkbox.
      ),
    );
    handle.dispose();
  });

  testWidgets('long names, long order numbers and large amounts fit a 320 dp screen', (tester) async {
    final json = deepCopy((fixture('orders_page')['data']['items'] as List<dynamic>).first as Map<String, dynamic>);
    json['order_number'] = 'GW-2026-000000123456789';
    (json['customer'] as Map)['name'] = 'Abdurahmonov Muhammadalixon Shavkatbek oʻgʻli (Chilonzor filiali, 3-korpus)';
    json['estimated_total'] = 1234567890;
    json['final_total'] = 987654321;
    json['remaining_amount'] = 987654321;
    tester.view.physicalSize = const Size(880, 1760);
    tester.view.devicePixelRatio = 2.75;
    addTearDown(tester.view.reset);
    for (final locale in const [Locale('uz'), Locale('ru')]) {
      await pumpLocalized(
        tester,
        OrderCard(order: OrderRow.fromJson(json), onTap: () {}),
        locale: locale,
      );
      expect(tester.takeException(), isNull);
      expect(find.textContaining('987${' '}654${' '}321'), findsWidgets);
    }
  });

  testWidgets('offline: cached first page with a banner; order details are never served from cache', (tester) async {
    final h = await pumpApp(tester);
    await goTo(tester, Routes.orders); // caches the first page
    h.backend.offline = true;
    // Pull-to-refresh while offline: the list falls back to the cached first page.
    await tester.fling(find.byType(OrderCard).first, const Offset(0, 400), 1000);
    await tester.pumpAndSettle();
    expect(find.text(uz.offlineBanner), findsWidgets);
    expect(find.byType(OrderCard), findsWidgets);
    await goTo(tester, Routes.order(orderId('pending')));
    expect(find.byKey(const Key('action-accept')), findsNothing, reason: 'no action from stale data');
    expect(find.text(uz.errorNetwork), findsOneWidget);
  });
}
