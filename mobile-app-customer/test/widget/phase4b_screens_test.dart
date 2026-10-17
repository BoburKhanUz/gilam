import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/core/theme/app_theme.dart';
import 'package:carpet_customer/features/notifications/presentation/notifications_screen.dart';
import 'package:carpet_customer/shared/widgets/map_view.dart';
import 'package:carpet_customer/shared/widgets/state_views.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Phase 4b: addresses warn about an unmoved pin without blocking, the
/// notifications list is grouped by Tashkent day, and the shared list
/// footer / loading placeholder say what they do.
void main() {
  Future<void> go(WidgetTester tester, String location) async {
    ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider).go(location);
    await tester.pumpAndSettle();
  }

  group('notificationDay uses the Tashkent calendar day', () {
    // 12:00 in Tashkent (UTC+5).
    final now = DateTime.utc(2026, 10, 16, 7);

    test('today, yesterday, earlier', () {
      expect(notificationDay(DateTime.utc(2026, 10, 16, 6), now), NotificationDay.today);
      expect(notificationDay(DateTime.utc(2026, 10, 15, 7), now), NotificationDay.yesterday);
      expect(notificationDay(DateTime.utc(2026, 10, 14, 7), now), NotificationDay.earlier);
    });

    test('the day turns at Tashkent midnight, not UTC midnight', () {
      // 19:30 UTC on the 15th is 00:30 on the 16th in Tashkent.
      expect(notificationDay(DateTime.utc(2026, 10, 15, 19, 30), now), NotificationDay.today);
      // 18:30 UTC on the 15th is 23:30 on the 15th in Tashkent.
      expect(notificationDay(DateTime.utc(2026, 10, 15, 18, 30), now), NotificationDay.yesterday);
    });
  });

  testWidgets('notifications: one heading per day in server order; unread rows are not tinted', (tester) async {
    final backend = FakeBackend.withFixtures();
    final body = deepCopy(fixture('stored_notifications'));
    final items = ((body['data'] as Map<String, dynamic>)['items'] as List<dynamic>).cast<Map<String, dynamic>>();
    final now = DateTime.now().toUtc();
    for (final (i, item) in items.indexed) {
      // Two today, two yesterday, the rest earlier — still newest first.
      final age = i < 2 ? Duration(minutes: i) : (i < 4 ? Duration(days: 1, minutes: i) : Duration(days: 3 + i));
      item['created_at'] = now.subtract(age).toIso8601String();
    }
    backend.json('GET notifications', body);
    await pumpApp(tester, backend: backend);
    await go(tester, Routes.notifications);

    final headings = ['Bugun', 'Kecha', 'Avvalroq'];
    var previousY = -1.0;
    for (final heading in headings) {
      expect(find.text(heading), findsOneWidget, reason: '$heading appears once');
      final y = tester.getTopLeft(find.text(heading)).dy;
      expect(y, greaterThan(previousY), reason: '$heading is in order');
      previousY = y;
    }
    final tiles = tester.widgetList<ListTile>(
      find.descendant(of: find.byType(NotificationTile), matching: find.byType(ListTile)),
    );
    expect(tiles.every((t) => t.tileColor == null), isTrue, reason: 'unread is the bold title and the dot');
  });

  testWidgets('notifications: the final-price icon uses the theme status colours', (tester) async {
    await pumpApp(tester);
    await go(tester, Routes.notifications);

    final tile = find.ancestor(
      of: find.textContaining('Yakuniy narx aniqlandi:').first,
      matching: find.byType(ListTile),
    );
    final icon = tester.widget<Icon>(find.descendant(of: tile, matching: find.byIcon(Icons.price_check_rounded)));
    expect(icon.color, StatusColors.light.onAttentionContainer);
  });

  testWidgets('the paged-list footer says Yana yuklash and the skeleton is announced as loading', (tester) async {
    var loads = 0;
    await pumpLocalized(tester, LoadMoreFooter(loading: false, error: null, onLoadMore: () => loads++));
    await tester.tap(find.text('Yana yuklash'));
    expect(loads, 1);
    expect(find.text('Barchasi'), findsNothing);

    final semantics = tester.ensureSemantics();
    // Reduced motion: the placeholder stops pulsing, so the tree settles.
    await pumpLocalized(
      tester,
      Builder(
        builder: (context) => MediaQuery(
          data: MediaQuery.of(context).copyWith(disableAnimations: true),
          child: const SkeletonBox(height: 40),
        ),
      ),
    );
    expect(find.bySemanticsLabel('Yuklanmoqda'), findsOneWidget);
    expect(find.bySemanticsLabel('Hisoblanmoqda…'), findsNothing);
    semantics.dispose();
  });

  testWidgets('new address: the unmoved pin is a warning that goes away when the map moves', (tester) async {
    await pumpApp(tester);
    await go(tester, Routes.addressNew);
    expect(find.byKey(const Key('pin-unmoved-warning')), findsOneWidget);

    await tester.drag(find.byType(AppMap), const Offset(-120, 60));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('pin-unmoved-warning')), findsNothing);
  });

  testWidgets('editing an address never shows the unmoved-pin warning', (tester) async {
    await pumpApp(tester);
    await go(tester, Routes.addressEdit(1));
    expect(find.byKey(const Key('pin-unmoved-warning')), findsNothing);
  });

  testWidgets('dark theme: addresses, the address form and notifications render without errors', (tester) async {
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.dark;
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);
    await pumpApp(tester, size: const Size(880, 1760));

    for (final location in [Routes.addresses, Routes.addressNew, Routes.addressEdit(1), Routes.notifications]) {
      await go(tester, location);
      expect(tester.takeException(), isNull, reason: location);
    }
    expect(
      tester.widget<Icon>(find.byIcon(Icons.price_check_rounded).first).color,
      StatusColors.dark.onAttentionContainer,
    );
  });
}
