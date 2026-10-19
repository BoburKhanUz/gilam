import 'dart:async';

import 'package:carpet_mobile_core/push/push_messaging.dart';
import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:carpet_organization/features/auth/application/session_controller.dart';
import 'package:carpet_organization/features/notifications/data/notifications.dart';
import 'package:carpet_organization/features/notifications/presentation/notifications_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/fake_push.dart';
import '../support/test_app.dart';

List<Map<String, dynamic>> _stored() =>
    (fixtureData('stored_notifications')['items'] as List<dynamic>).cast<Map<String, dynamic>>();

String _location(WidgetTester tester) =>
    containerOf(tester).read(routerProvider).routerDelegate.currentConfiguration.uri.toString();

/// Bildirishnomalar and push in the organization app (PHASE_13 D17).
void main() {
  testWidgets('the bell shows the server unread count and opens the list rendered from type + parameters', (
    tester,
  ) async {
    await pumpApp(tester);
    final unread = fixtureData('notifications_unread_count')['unread_count'] as int;
    expect(find.descendant(of: find.byType(Badge), matching: find.text('$unread')), findsOneWidget);

    await tester.tap(find.byTooltip('Bildirishnomalar'));
    await tester.pumpAndSettle();
    expect(find.byType(NotificationsScreen), findsOneWidget);
    expect(find.text('Ilovadan yangi buyurtma'), findsWidgets);
    expect(find.text('Mijoz narxni tasdiqladi'), findsWidgets);
    expect(find.textContaining('Obuna toʻlovi qayd etildi: 199'), findsWidgets);
  });

  testWidgets('a new-order notification opens the order and is marked read', (tester) async {
    final h = await pumpApp(tester);
    final order = _stored().firstWhere((n) => n['type'] == 'order.new');
    await tester.tap(find.byTooltip('Bildirishnomalar'));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Ilovadan yangi buyurtma').first);
    await tester.pumpAndSettle();

    expect(_location(tester), '/orders/${(order['data'] as Map)['order_id']}');
    expect(h.backend.sent('POST notifications/${order['id']}/read'), hasLength(1));
  });

  test('a slow mark-read outlives the list it was tapped in: no error, the badge re-read', () async {
    // FINAL_SYSTEM_CHECK C3: the tap navigates away, the list's provider goes, the answer comes later.
    TestWidgetsFlutterBinding.ensureInitialized();
    final backend = FakeBackend.withFixtures();
    final container = ProviderContainer(
      overrides: await testOverrides(backend: backend, tokens: signedInTokens()),
    );
    addTearDown(container.dispose);
    container.listen(unreadCountProvider, (_, _) {}); // the bell
    final list = container.listen(notificationsProvider, (_, _) {});
    final unread = (await container.read(notificationsProvider.future)).items.firstWhere((n) => !n.isRead);
    final slow = backend.holds['POST notifications/${unread.id}/read'] = Completer<void>();

    final marking = container.read(notificationsProvider.notifier).markRead(unread);
    list.close();
    await Future<void>.delayed(Duration.zero); // an unwatched list is disposed here
    final counts = backend.sent('GET notifications/unread-count').length;
    slow.complete();
    await marking;
    await container.read(unreadCountProvider.future);

    expect(backend.sent('POST notifications/${unread.id}/read'), hasLength(1));
    expect(backend.sent('GET notifications/unread-count').length, greaterThan(counts), reason: 'the badge re-read');
  });

  testWidgets('a push about the open order reloads its screen', (tester) async {
    // FINAL_SYSTEM_CHECK C5: the open order showed the old state until pulled down.
    final h = await pumpApp(tester);
    final id = (fixtureData('order_pending')['order'] as Map<String, dynamic>)['id'];
    await goTo(tester, '/orders/$id');
    final loads = h.backend.sent('GET organization/orders/$id').length;

    h.push.receive({'type': 'order.price_confirmed', 'order_id': '$id'});
    await tester.pumpAndSettle();
    expect(h.backend.sent('GET organization/orders/$id').length, greaterThan(loads), reason: 'foreground push');

    final again = h.backend.sent('GET organization/orders/$id').length;
    h.push.receive({'type': 'order.new', 'order_id': '999999'});
    await tester.pumpAndSettle();
    expect(h.backend.sent('GET organization/orders/$id'), hasLength(again), reason: 'another order: this one stays');
  });

  testWidgets('a subscription notice opens Obuna; mark all read clears the badge', (tester) async {
    final h = await pumpApp(tester);
    await tester.tap(find.byTooltip('Bildirishnomalar'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Hammasini oʻqilgan deb belgilash'));
    h.backend.json('GET notifications/unread-count', {
      'success': true,
      'message': 'OK',
      'data': {'unread_count': 0},
    });
    await tester.pumpAndSettle();
    expect(h.backend.sent('POST notifications/read-all'), hasLength(1));

    await tester.tap(find.textContaining('Obuna toʻlovi qayd etildi:').first);
    await tester.pumpAndSettle();
    expect(_location(tester), Routes.subscription);
  });

  testWidgets('push: registered after start in the app language; a tap routes; sign-out unregisters first', (
    tester,
  ) async {
    final h = await pumpApp(tester, language: 'ru');
    expect(h.push.permissionRequests, 1);
    expect(h.backend.sent('POST devices').single.data, {
      'token': 'fcm-test-token-0001',
      'platform': 'android',
      'locale': 'ru',
    });

    final before = h.backend.sent('GET notifications/unread-count').length;
    h.push.receive({'type': 'order.new', 'order_id': '1'});
    await tester.pumpAndSettle();
    expect(h.backend.sent('GET notifications/unread-count').length, greaterThan(before), reason: 'foreground refresh');

    h.push.tap({'type': 'subscription.expiring'});
    await tester.pumpAndSettle();
    expect(_location(tester), Routes.subscription);

    final signOut = containerOf(tester).read(sessionProvider.notifier).signOut();
    await tester.pumpAndSettle();
    await signOut;
    final routes = [for (final r in h.backend.requests) '${r.method} ${r.path}'];
    expect(routes.indexOf('DELETE devices'), lessThan(routes.indexOf('POST auth/logout')));
    expect(h.push.deletions, 1);
  });

  testWidgets('no permission or no Firebase: nothing registered, the bell still works', (tester) async {
    for (final push in [FakePushMessaging(allowed: false), FakePushMessaging(available: false)]) {
      final h = await pumpApp(tester, push: push);
      expect(h.backend.sent('POST devices'), isEmpty);
      expect(find.byTooltip('Bildirishnomalar'), findsOneWidget);
    }
  });

  testWidgets('a push that launched the app opens its order', (tester) async {
    await pumpApp(tester, push: FakePushMessaging(initial: const PushData({'type': 'order.new', 'order_id': '5'})));
    expect(_location(tester), '/orders/5');
  });

  test('routes: orders by id, subscription notices to Obuna, unknown nowhere', () {
    expect(routeOf('order.price_declined', 12), '/orders/12');
    expect(routeOf('subscription.expired', null), Routes.subscription);
    expect(routeOf('order.new', null), isNull);
    expect(routeOf(null, 3), isNull);
  });
}
