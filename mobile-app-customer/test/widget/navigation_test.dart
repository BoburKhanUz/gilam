import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/features/factories/presentation/factory_directory_screen.dart';
import 'package:carpet_customer/features/home/presentation/home_screen.dart';
import 'package:carpet_customer/features/notifications/presentation/notifications_screen.dart';
import 'package:carpet_customer/features/orders/presentation/new_order_screen.dart';
import 'package:carpet_customer/features/orders/presentation/orders_screen.dart';
import 'package:carpet_customer/features/profile/presentation/profile_screen.dart';
import 'package:carpet_customer/shared/widgets/badges.dart';
import 'package:flutter/material.dart';
import 'package:flutter/semantics.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Navigation: four tabs with the order button in the middle, the Home
/// search hand-over, and notifications opened from the Home bell / Profile.
void main() {
  GoRouter routerOf(WidgetTester tester) =>
      ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider);

  for (final (language, labels) in [
    ('uz', ['Bosh sahifa', 'Korxonalar', 'Buyurtma', 'Buyurtmalar', 'Profil']),
    ('ru', ['Главная', 'Компании', 'Заказать', 'Заказы', 'Профиль']),
  ]) {
    for (final (name, size) in [('360dp', const Size(990, 2000)), ('320dp', const Size(880, 1760))]) {
      testWidgets('tabs and the order button in order, each label on one line inside its place · $language · $name', (
        tester,
      ) async {
        await pumpApp(tester, language: language, size: size);
        final tabWidth = size.width / 2.75 / labels.length;

        var previousX = -1.0;
        for (final label in labels) {
          final rect = tester.getRect(find.text(label).last);
          expect(rect.center.dx, greaterThan(previousX), reason: '$label is in order');
          expect(rect.width, lessThanOrEqualTo(tabWidth), reason: '$label fits its tab');
          expect(rect.height, lessThanOrEqualTo(16.5), reason: '$label is one line');
          previousX = rect.center.dx;
        }
        for (final gone in ['Xabarlar', 'События', 'Xizmatlar', 'Услуги']) {
          expect(find.text(gone), findsNothing, reason: '$gone is not a tab');
        }
        expect(tester.takeException(), isNull);
      });
    }
  }

  testWidgets('tabs are selectable buttons for screen readers', (tester) async {
    final semantics = tester.ensureSemantics();
    await pumpApp(tester);

    expect(tester.getSemantics(find.bySemanticsLabel('Bosh sahifa')), isSemantics(isButton: true, isSelected: true));
    expect(tester.getSemantics(find.bySemanticsLabel('Korxonalar')), isSemantics(isButton: true, isSelected: false));
    semantics.dispose();
  });

  testWidgets('every tab can be activated by a screen reader and opens its destination', (tester) async {
    final semantics = tester.ensureSemantics();
    await pumpApp(tester);

    for (final (label, location) in [
      ('Korxonalar', Routes.factories),
      ('Buyurtmalar', Routes.orders),
      ('Profil', Routes.profile),
      ('Bosh sahifa', Routes.home),
    ]) {
      final tab = find.semantics.byPredicate(
        (node) => node.label == label && node.getSemanticsData().hasAction(SemanticsAction.tap),
      );
      expect(tab, findsOne, reason: '$label exposes a tap action');
      tester.semantics.tap(tab);
      await tester.pumpAndSettle();
      expect(routerOf(tester).state.uri.toString(), location, reason: '$label opens $location');
      expect(tester.getSemantics(find.bySemanticsLabel(label).last), isSemantics(isButton: true, isSelected: true));
    }
    semantics.dispose();
  });

  testWidgets('the order button asks for a company and opens its order wizard', (tester) async {
    final semantics = tester.ensureSemantics();
    await pumpApp(tester);
    expect(tester.getSemantics(find.bySemanticsLabel('Buyurtma')), isSemantics(isButton: true, hasTapAction: true));

    await tester.tap(find.text('Buyurtma'));
    await tester.pumpAndSettle();
    expect(find.text('Korxonani tanlang'), findsOneWidget);

    final sheet = find.byType(BottomSheet);
    await tester.tap(find.descendant(of: sheet, matching: find.text('Toza Gilam')).first);
    await tester.pumpAndSettle();
    expect(find.byType(NewOrderScreen), findsOneWidget);
    expect(find.text('Korxonani tanlang'), findsNothing);
    semantics.dispose();
  });

  testWidgets('the company sheet lists only companies that take orders and leads to all of them', (tester) async {
    final backend = FakeBackend.withFixtures();
    final factory = (fixtureData('factories_page')['items'] as List).first as Map<String, dynamic>;
    backend.on(
      'GET factories',
      (_) => FakeResponse.page([
        {...factory, 'id': 1, 'display_name': 'Ochiq korxona', 'accepts_orders': true},
        {...factory, 'id': 2, 'display_name': 'Yopiq korxona', 'accepts_orders': false},
      ]),
    );
    await pumpApp(tester, backend: backend);
    await tester.tap(find.text('Buyurtma'));
    await tester.pumpAndSettle();

    final sheet = find.byType(BottomSheet);
    expect(find.descendant(of: sheet, matching: find.text('Ochiq korxona')), findsOneWidget);
    expect(find.descendant(of: sheet, matching: find.text('Yopiq korxona')), findsNothing);

    await tester.tap(find.descendant(of: sheet, matching: find.byType(TextButton)));
    await tester.pumpAndSettle();
    expect(sheet, findsNothing);
    expect(routerOf(tester).state.uri.toString(), Routes.factories);
  });

  testWidgets('Buyurtmalar shows how many final prices wait for an answer', (tester) async {
    final semantics = tester.ensureSemantics();
    await pumpApp(tester);

    expect(
      tester.getSemantics(find.bySemanticsLabel('Buyurtmalar')).value,
      'Narx tasdigʻini kutayotgan buyurtmalar: 1',
    );
    semantics.dispose();
  });

  testWidgets('Home search opens Korxonalar with the query and searches the existing API', (tester) async {
    final h = await pumpApp(tester);
    String directoryText() => tester
        .widget<TextField>(find.descendant(of: find.byType(FactoryDirectoryScreen), matching: find.byType(TextField)))
        .controller!
        .text;

    await tester.enterText(find.descendant(of: find.byType(HomeScreen), matching: find.byType(TextField)), ' Toza ');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();

    expect(find.byType(FactoryDirectoryScreen), findsOneWidget);
    expect(routerOf(tester).state.uri.toString(), '/factories?q=Toza');
    expect(directoryText(), 'Toza');
    expect(h.backend.sent('GET factories').last.queryParameters['search'], 'Toza');

    // The directory tab stays alive: a second search from Home replaces the first.
    await tester.tap(find.text('Bosh sahifa'));
    await tester.pumpAndSettle();
    await tester.enterText(find.descendant(of: find.byType(HomeScreen), matching: find.byType(TextField)), 'Chilonzor');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();

    expect(directoryText(), 'Chilonzor');
    expect(h.backend.sent('GET factories').last.queryParameters['search'], 'Chilonzor');
  });

  testWidgets('repeating a Home search restores it after the directory field was edited', (tester) async {
    final h = await pumpApp(tester);
    final directoryField = find.descendant(of: find.byType(FactoryDirectoryScreen), matching: find.byType(TextField));
    Future<void> searchFromHome(String text) async {
      await tester.tap(find.text('Bosh sahifa'));
      await tester.pumpAndSettle();
      await tester.enterText(find.descendant(of: find.byType(HomeScreen), matching: find.byType(TextField)), text);
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
    }

    await searchFromHome('Toza Gilam');
    expect(h.backend.sent('GET factories').last.queryParameters['search'], 'Toza Gilam');

    await tester.enterText(directoryField, 'Chilonzor');
    await tester.pump(const Duration(milliseconds: 500)); // the directory's search debounce
    await tester.pumpAndSettle();
    expect(h.backend.sent('GET factories').last.queryParameters['search'], 'Chilonzor');

    await searchFromHome('Toza Gilam');
    expect(tester.widget<TextField>(directoryField).controller!.text, 'Toza Gilam');
    expect(h.backend.sent('GET factories').last.queryParameters['search'], 'Toza Gilam');
    expect(routerOf(tester).state.uri.toString(), '/factories?q=Toza+Gilam', reason: 'no extra URL parameters');
  });

  testWidgets('the Home bell shows the server unread count and opens notifications; back returns Home', (tester) async {
    await pumpApp(tester);
    expect(find.descendant(of: find.byTooltip('Bildirishnomalar'), matching: find.text('4')), findsOneWidget);

    await tester.tap(find.byTooltip('Bildirishnomalar'));
    await tester.pumpAndSettle();
    expect(find.byType(NotificationsScreen), findsOneWidget);
    expect(find.byType(BackButton), findsOneWidget);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.byType(HomeScreen), findsOneWidget);
    expect(routerOf(tester).state.uri.toString(), Routes.home);
  });

  testWidgets('Profile opens notifications on top; back returns to Profile', (tester) async {
    await pumpApp(tester);
    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Bildirishnomalar'));
    await tester.pumpAndSettle();
    expect(find.byType(NotificationsScreen), findsOneWidget);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.byType(ProfileScreen), findsOneWidget);
    expect(routerOf(tester).state.uri.toString(), Routes.profile);
  });

  testWidgets('notifications opened directly (nothing underneath) offer a way home', (tester) async {
    await pumpApp(tester);
    routerOf(tester).go(Routes.notifications);
    await tester.pumpAndSettle();

    expect(find.byType(NotificationsScreen), findsOneWidget);
    expect(find.byType(BackButton), findsNothing);
    await tester.tap(find.byTooltip('Bosh sahifa'));
    await tester.pumpAndSettle();
    expect(find.byType(HomeScreen), findsOneWidget);
  });

  testWidgets('Soʻnggi buyurtmalar → Barchasi opens the orders list', (tester) async {
    await pumpApp(tester);
    await tester.scrollUntilVisible(
      find.text('Soʻnggi buyurtmalar'),
      300,
      scrollable: find.descendant(of: find.byType(HomeScreen), matching: find.byType(Scrollable)).first,
    );
    final seeAll = find.descendant(
      of: find.ancestor(of: find.text('Soʻnggi buyurtmalar'), matching: find.byType(SectionTitle)),
      matching: find.byType(TextButton),
    );
    await tester.ensureVisible(seeAll);
    await tester.pumpAndSettle();
    await tester.tap(seeAll);
    await tester.pumpAndSettle();

    expect(find.byType(OrdersScreen), findsOneWidget);
    expect(routerOf(tester).state.uri.toString(), Routes.orders);
  });
}
