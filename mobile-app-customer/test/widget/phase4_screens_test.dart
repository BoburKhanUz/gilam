import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/features/auth/presentation/welcome_screen.dart';
import 'package:carpet_customer/features/home/presentation/home_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Phase 4a: the signed-out screens and the small Profile screens keep
/// their behaviour under the redesign.
void main() {
  Future<void> go(WidgetTester tester, String location) async {
    ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider).go(location);
    await tester.pumpAndSettle();
  }

  testWidgets('welcome explains an ended session in its banner and keeps its action', (tester) async {
    final backend = FakeBackend.withFixtures();
    await pumpApp(tester, backend: backend);
    expect(find.byType(HomeScreen), findsOneWidget);

    backend.on('GET customer/profile', (_) => FakeResponse.error(401, 'Unauthenticated.'));
    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();

    expect(find.byType(WelcomeScreen), findsOneWidget);
    expect(find.text('Sessiya tugadi. Qaytadan kiring.'), findsOneWidget);
    expect(find.widgetWithText(FilledButton, 'Kirish'), findsOneWidget);
  });

  testWidgets('dark theme: the signed-out and small Profile screens render without errors', (tester) async {
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.dark;
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);

    await pumpApp(tester, signedIn: false, size: const Size(880, 1760));
    for (final location in [Routes.welcome, Routes.login, Routes.telegramLogin, Routes.privacy]) {
      await go(tester, location);
      expect(tester.takeException(), isNull, reason: location);
    }

    await pumpApp(tester, size: const Size(880, 1760));
    for (final location in ['/profile/language', '/profile/password', '/profile/privacy']) {
      await go(tester, location);
      expect(tester.takeException(), isNull, reason: location);
      expect(Theme.of(tester.element(find.byType(Scaffold).last)).brightness, Brightness.dark);
    }
  });

  testWidgets('language: both choices in one group, picking one switches the app', (tester) async {
    await pumpApp(tester);
    await go(tester, '/profile/language');

    expect(find.byType(RadioListTile<String>), findsNWidgets(2));
    expect(find.descendant(of: find.byType(Card), matching: find.byType(RadioListTile<String>)), findsNWidgets(2));
    await tester.tap(find.text('Русский'));
    await tester.pumpAndSettle();
    expect(find.text('Язык'), findsOneWidget);
  });
}
