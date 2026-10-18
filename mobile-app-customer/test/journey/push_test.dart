import 'dart:async';

import 'package:carpet_customer/features/notifications/application/notification_providers.dart';
import 'package:carpet_customer/features/orders/presentation/order_detail_screen.dart';
import 'package:carpet_mobile_core/push/push_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/fake_push.dart';
import '../support/test_app.dart';

/// Push on the device side (PHASE_13 D17): register after sign-in, refresh
/// in the foreground, open the order on tap, unregister before sign-out.
void main() {
  testWidgets('a signed-in start asks for permission and registers the token with the app language', (tester) async {
    final h = await pumpApp(tester, language: 'ru');

    expect(h.push.permissionRequests, 1);
    final sent = h.backend.sent('POST devices').single.data as Map<String, dynamic>;
    expect(sent, {'token': 'fcm-test-token-0001', 'platform': 'android', 'locale': 'ru'});
  });

  testWidgets('permission denied or no Firebase: nothing is registered, the app works', (tester) async {
    for (final push in [FakePushMessaging(allowed: false), FakePushMessaging(available: false)]) {
      final h = await pumpApp(tester, push: push);
      expect(h.backend.sent('POST devices'), isEmpty);
      expect(find.byTooltip('Bildirishnomalar'), findsOneWidget);
    }
  });

  testWidgets('signed out: no permission prompt and no registration', (tester) async {
    final h = await pumpApp(tester, signedIn: false);
    expect(h.push.permissionRequests, 0);
    expect(h.backend.sent('POST devices'), isEmpty);
  });

  testWidgets('a rotated token and a language change re-register', (tester) async {
    final h = await pumpApp(tester);
    h.push.rotate('fcm-test-token-0002');
    await tester.pumpAndSettle();
    expect((h.backend.sent('POST devices').last.data as Map)['token'], 'fcm-test-token-0002');

    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Til'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Русский'));
    await tester.pumpAndSettle();
    expect((h.backend.sent('POST devices').last.data as Map)['locale'], 'ru');
  });

  testWidgets('a foreground message refreshes the badge', (tester) async {
    final h = await pumpApp(tester);
    final before = h.backend.sent('GET notifications/unread-count').length;
    h.push.receive({'notification_id': 'x', 'type': 'order.ready', 'order_id': '8'});
    await tester.pumpAndSettle();
    expect(h.backend.sent('GET notifications/unread-count').length, greaterThan(before));
  });

  testWidgets('tapping a push opens the order and marks the notification read', (tester) async {
    final backend = FakeBackend.withFixtures();
    final first = (fixtureData('stored_notifications')['items'] as List<dynamic>).first as Map<String, dynamic>;
    final h = await pumpApp(tester, backend: backend);

    h.push.tap({'notification_id': first['id'] as String, 'type': 'order.washing', 'order_id': '7'});
    await tester.pumpAndSettle();

    expect(find.byType(OrderDetailScreen), findsOneWidget);
    expect(backend.sent('GET customer/orders/7'), isNotEmpty);
    expect(backend.sent('POST notifications/${first['id']}/read'), hasLength(1));
  });

  testWidgets('a push about the open order reloads its screen', (tester) async {
    // FINAL_SYSTEM_CHECK C5: the open order kept "waiting" after the final price arrived.
    final h = await pumpApp(tester);
    h.push.tap({'type': 'order.washing', 'order_id': '8'});
    await tester.pumpAndSettle();
    expect(find.byType(OrderDetailScreen), findsOneWidget);
    final loads = h.backend.sent('GET customer/orders/8').length;

    h.push.receive({'notification_id': 'x', 'type': 'order.final_priced', 'order_id': '8'});
    await tester.pumpAndSettle();
    expect(h.backend.sent('GET customer/orders/8').length, greaterThan(loads), reason: 'foreground push');

    final again = h.backend.sent('GET customer/orders/8').length;
    h.push.receive({'notification_id': 'y', 'type': 'order.ready', 'order_id': '999999'});
    await tester.pumpAndSettle();
    expect(h.backend.sent('GET customer/orders/8'), hasLength(again), reason: 'another order: this one stays');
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

  testWidgets('a push that launched the app opens its order after start', (tester) async {
    final push = FakePushMessaging(initial: const PushData({'type': 'order.ready', 'order_id': '8'}));
    await pumpApp(tester, push: push);
    expect(find.byType(OrderDetailScreen), findsOneWidget);
  });

  testWidgets('signing out removes the device before the session ends', (tester) async {
    final h = await pumpApp(tester);
    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Chiqish'), 200);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Chiqish'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Chiqish'));
    await tester.pumpAndSettle();

    final routes = [for (final r in h.backend.requests) '${r.method} ${r.path}'];
    expect(routes.indexOf('DELETE devices'), lessThan(routes.indexOf('POST auth/logout')));
    expect((h.backend.sent('DELETE devices').single.data as Map)['token'], 'fcm-test-token-0001');
    expect(h.push.deletions, 1);
  });
}
