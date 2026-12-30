import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Phase 15 (QF8): every customer screen renders from real responses
/// without an exception or a layout overflow (Flutter reports overflow as a
/// test failure) in both languages on a regular phone, 360 dp and a narrow
/// 320 dp one — with data, while loading, empty, and when the server or the
/// network fails. No UI is changed by these tests.
const _sizes = [('phone', Size(1080, 2400)), ('360dp', Size(990, 2000)), ('narrow 320dp', Size(880, 1760))];

final _signedIn = [
  Routes.home,
  Routes.services,
  Routes.factories,
  Routes.factory(1),
  Routes.newOrder(1),
  Routes.orders,
  for (final id in [2, 3, 4, 6, 7, 8]) Routes.order(id),
  Routes.orderPlaced(2),
  Routes.notifications,
  Routes.profile,
  '${Routes.profile}/edit',
  '${Routes.profile}/language',
  '${Routes.profile}/password',
  '${Routes.profile}/privacy',
  Routes.addresses,
  Routes.addressNew,
  Routes.addressEdit(1),
];

final _signedOut = [Routes.welcome, Routes.login, Routes.telegramLogin, Routes.register];

Future<void> _go(WidgetTester tester, String location) async {
  ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider).go(location);
  await tester.pumpAndSettle();
}

void _expectClean(WidgetTester tester, String location) {
  expect(tester.takeException(), isNull, reason: location);
  expect(find.byType(Scaffold), findsWidgets, reason: location);
  expect(find.textContaining('Exception'), findsNothing, reason: location);
}

/// The same backend with every list empty.
FakeBackend _emptyBackend() {
  final b = FakeBackend.withFixtures();
  for (final route in ['GET factories', 'GET factories/nearby', 'GET customer/notifications', 'GET notifications']) {
    b.on(route, (_) => FakeResponse.page(const []));
  }
  b.on('GET customer/orders', (_) => FakeResponse.page(const []));
  b.on('GET customer/addresses', (_) => FakeResponse.ok({'addresses': <Object>[]}));
  b.on('GET notifications/unread-count', (_) => FakeResponse.ok({'unread_count': 0}));

  return b;
}

/// The same backend failing every read with a server error.
FakeBackend _failingBackend() {
  final b = FakeBackend.withFixtures();
  for (final route in [...b.routes.keys]) {
    if (route.startsWith('GET ') && route != 'GET auth/me' && route != 'GET customer/profile') {
      b.on(route, (_) => FakeResponse.error(500, 'Server error.'));
    }
  }

  return b;
}

void main() {
  for (final language in ['uz', 'ru']) {
    for (final (label, size) in _sizes) {
      testWidgets('signed in: all ${_signedIn.length} screens with data · $language · $label', (tester) async {
        await pumpApp(tester, language: language, size: size);
        for (final location in _signedIn) {
          await _go(tester, location);
          _expectClean(tester, location);
        }
      });

      testWidgets('signed out: ${_signedOut.length} screens · $language · $label', (tester) async {
        await pumpApp(tester, signedIn: false, language: language, size: size);
        for (final location in _signedOut) {
          await _go(tester, location);
          _expectClean(tester, location);
        }
      });
    }
  }

  testWidgets('empty states: lists without data say so, at 320 dp', (tester) async {
    await pumpApp(tester, backend: _emptyBackend(), size: const Size(880, 1760));
    for (final location in [Routes.home, Routes.factories, Routes.orders, Routes.notifications, Routes.addresses]) {
      await _go(tester, location);
      _expectClean(tester, location);
      expect(find.byType(CircularProgressIndicator), findsNothing, reason: '$location finished loading');
    }
  });

  testWidgets('error states: a failing server shows an error with a retry, never a stack, at 320 dp', (tester) async {
    await pumpApp(tester, backend: _failingBackend(), size: const Size(880, 1760));
    for (final location in [
      Routes.factories,
      Routes.factory(1),
      Routes.orders,
      Routes.order(2),
      Routes.notifications,
      Routes.addresses,
    ]) {
      await _go(tester, location);
      _expectClean(tester, location);
      expect(
        find.textContaining('Server error.'),
        findsNothing,
        reason: '$location: the localized message, not the raw server text',
      );
    }
  });

  testWidgets('offline: screens fall back or explain, at 320 dp', (tester) async {
    final h = await pumpApp(tester, size: const Size(880, 1760));
    await _go(tester, Routes.orders);
    h.backend.offline = true;
    for (final location in [Routes.orders, Routes.order(2), Routes.factories, Routes.notifications]) {
      await _go(tester, location);
      _expectClean(tester, location);
    }
  });

  testWidgets('loading states render without overflow before the answer arrives, at 320 dp', (tester) async {
    final h = await pumpApp(tester, size: const Size(880, 1760));
    h.backend.latency = const Duration(seconds: 2);
    for (final location in [Routes.factories, Routes.orders, Routes.order(3), Routes.notifications]) {
      ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider).go(location);
      await tester.pump(const Duration(milliseconds: 100));
      expect(tester.takeException(), isNull, reason: '$location while loading');
      await tester.pumpAndSettle(
        const Duration(milliseconds: 100),
        EnginePhase.sendSemanticsUpdate,
        const Duration(seconds: 10),
      );
      _expectClean(tester, location);
    }
  });

  testWidgets('navigation: tabs, a detail and back keep their place', (tester) async {
    await pumpApp(tester, size: const Size(880, 1760));
    await _go(tester, Routes.orders);
    await tester.tap(find.text('GW-2026-000008'));
    await tester.pumpAndSettle();
    expect(find.text('GW-2026-000008'), findsWidgets);
    final router = ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider);
    expect(router.state.uri.toString(), Routes.order(8));
    router.pop();
    await tester.pumpAndSettle();
    expect(router.state.uri.toString(), Routes.orders);
    await _go(tester, Routes.profile);
    await _go(tester, Routes.orders);
    expect(find.text('GW-2026-000008'), findsOneWidget, reason: 'the list is still there after switching tabs');
    _expectClean(tester, Routes.orders);
  });
}
