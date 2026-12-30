import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/features/auth/presentation/register_screen.dart';
import 'package:carpet_customer/features/auth/presentation/welcome_screen.dart';
import 'package:carpet_customer/features/home/presentation/home_screen.dart';
import 'package:carpet_customer/shared/widgets/form_fields.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Phase 4a: the signed-out screens and the small Profile screens keep
/// their behaviour under the redesign; e-mail sign-in names the e-mail, and
/// the register password rule is shown while typing.
void main() {
  Future<void> go(WidgetTester tester, String location) async {
    ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider).go(location);
    await tester.pumpAndSettle();
  }

  testWidgets('e-mail sign-in: wrong credentials name the e-mail, and the e-mail is what is sent', (tester) async {
    final backend = FakeBackend.withFixtures();
    backend.on('POST auth/login', (_) => FakeResponse.error(401, 'Invalid credentials.'));
    await pumpApp(tester, backend: backend, signedIn: false);

    await tester.tap(find.text('Kirish'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('E-mail'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextFormField).first, 'aziza@example.com');
    await tester.enterText(find.byType(TextFormField).last, 'secret123');
    await tester.tap(find.widgetWithText(FilledButton, 'Kirish'));
    await tester.pumpAndSettle();

    expect(find.text('E-mail yoki parol notoʻgʻri.'), findsOneWidget);
    expect(find.text('Telefon raqam yoki parol notoʻgʻri.'), findsNothing);
    expect((backend.sent('POST auth/login').single.data as Map<String, dynamic>)['login'], 'aziza@example.com');
  });

  testWidgets('switching sign-in method clears the previous error', (tester) async {
    final backend = FakeBackend.withFixtures();
    backend.on('POST auth/login', (_) => FakeResponse.error(401, 'Invalid credentials.'));
    await pumpApp(tester, backend: backend, signedIn: false);
    await tester.tap(find.text('Kirish'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextFormField).first, '90 000 00 21');
    await tester.enterText(find.byType(TextFormField).last, 'secret123');
    await tester.tap(find.widgetWithText(FilledButton, 'Kirish'));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('login-error')), findsOneWidget);

    await tester.tap(find.text('E-mail'));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('login-error')), findsNothing);
  });

  testWidgets('register: the password checklist follows typing; the validator still decides', (tester) async {
    final backend = FakeBackend.withFixtures();
    await pumpApp(tester, backend: backend, signedIn: false);
    await tester.tap(find.text('Roʻyxatdan oʻtish'));
    await tester.pumpAndSettle();
    expect(find.byType(RegisterScreen), findsOneWidget);
    expect(find.byType(TextFormField), findsNWidgets(5));

    bool met(String rule) =>
        tester
            .widget<Icon>(
              find.descendant(
                of: find.ancestor(of: find.text(rule), matching: find.byType(Row)).first,
                matching: find.byType(Icon),
              ),
            )
            .icon ==
        Icons.check_circle_rounded;
    final rules = ['Kamida 8 ta belgi', 'Kamida bitta harf', 'Kamida bitta raqam'];
    final password = find.byType(PasswordField).first;
    final semantics = tester.ensureSemantics();

    for (final rule in rules) {
      expect(met(rule), isFalse, reason: '$rule starts unmet');
    }

    await tester.enterText(password, 'abc');
    await tester.pump();
    expect([for (final r in rules) met(r)], [false, true, false]);

    await tester.enterText(password, 'abcdefgh');
    await tester.pump();
    expect([for (final r in rules) met(r)], [true, true, false]);

    // Still short of the rule: submitting shows the validator's message and sends nothing.
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'Roʻyxatdan oʻtish'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Roʻyxatdan oʻtish'));
    await tester.pumpAndSettle();
    expect(find.text('Kamida 8 ta belgi, harf va raqam.'), findsOneWidget);
    expect(backend.sent('POST auth/register'), isEmpty);

    await tester.enterText(password, 'abcdefg1');
    await tester.pumpAndSettle();
    expect([for (final r in rules) met(r)], [true, true, true]);
    expect(tester.getSemantics(find.text('Kamida bitta raqam')), isSemantics(hasCheckedState: true, isChecked: true));
    semantics.dispose();
  });

  testWidgets('welcome explains an ended session in its banner and keeps both actions', (tester) async {
    final backend = FakeBackend.withFixtures();
    await pumpApp(tester, backend: backend);
    expect(find.byType(HomeScreen), findsOneWidget);

    backend.on('GET customer/profile', (_) => FakeResponse.error(401, 'Unauthenticated.'));
    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();

    expect(find.byType(WelcomeScreen), findsOneWidget);
    expect(find.text('Sessiya tugadi. Qaytadan kiring.'), findsOneWidget);
    expect(find.widgetWithText(FilledButton, 'Roʻyxatdan oʻtish'), findsOneWidget);
    expect(find.widgetWithText(OutlinedButton, 'Kirish'), findsOneWidget);
  });

  testWidgets('dark theme: the signed-out and small Profile screens render without errors', (tester) async {
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.dark;
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);

    await pumpApp(tester, signedIn: false, size: const Size(880, 1760));
    for (final location in [Routes.welcome, Routes.login, Routes.telegramLogin, Routes.register]) {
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
