import 'dart:convert';

import 'package:carpet_customer/core/analytics/analytics.dart';
import 'package:carpet_customer/features/home/presentation/home_screen.dart';
import 'package:carpet_customer/features/auth/presentation/welcome_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

FakeResponse _authOk() => FakeResponse(200, {
  'success': true,
  'message': 'Login successful.',
  'data': {
    'user': fixtureData('me')['user'],
    'token': {'type': 'Bearer', 'access_token': 'cp_new_token', 'expires_at': '2099-01-01T00:00:00+00:00'},
  },
});

void main() {
  testWidgets('signed out → welcome; phone validation; wrong password; then success', (tester) async {
    final backend = FakeBackend.withFixtures();
    var attempts = 0;
    backend.on('POST auth/login', (r) => ++attempts == 1 ? FakeResponse.error(401, 'Invalid credentials.') : _authOk());
    final h = await pumpApp(tester, backend: backend, signedIn: false);

    expect(find.byType(WelcomeScreen), findsOneWidget);
    await tester.tap(find.text('Kirish'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextFormField).first, '90 123');
    await tester.enterText(find.byType(TextFormField).last, 'secret123');
    await tester.tap(find.widgetWithText(FilledButton, 'Kirish'));
    await tester.pumpAndSettle();
    expect(find.text('Raqamni toʻliq kiriting: +998 XX XXX XX XX'), findsOneWidget);
    expect(backend.sent('POST auth/login'), isEmpty);

    await tester.enterText(find.byType(TextFormField).first, '90 000 00 21');
    await tester.tap(find.widgetWithText(FilledButton, 'Kirish'));
    await tester.pumpAndSettle();
    expect(find.text('Telefon raqam yoki parol notoʻgʻri.'), findsOneWidget);

    await tester.tap(find.widgetWithText(FilledButton, 'Kirish'));
    await tester.pumpAndSettle();
    expect(find.byType(HomeScreen), findsOneWidget);

    final body = backend.sent('POST auth/login').last.data as Map<String, dynamic>;
    expect(body['login'], '+998900000021', reason: 'sent as E.164');
    expect(body.keys, isNot(contains('role')));
    expect(h.tokens.value?.token, 'cp_new_token', reason: 'kept in (secure) token storage');
    expect(h.analytics.events.map((e) => e.$1), contains(AnalyticsEvent.loginCompleted));
    expect(
      jsonEncode(h.analytics.events.map((e) => e.$2).toList()),
      isNot(contains('+998')),
      reason: 'no personal data in analytics',
    );
  });

  testWidgets('a Super Admin with two-factor authentication is sent to the admin panel, no token kept (Phase 16c)', (
    tester,
  ) async {
    final backend = FakeBackend.withFixtures();
    backend.on(
      'POST auth/login',
      (_) => const FakeResponse(202, {
        'success': true,
        'message': 'Enter the code from your authenticator app.',
        'data': {
          'two_factor': {
            'challenge': 'pZ4-a-challenge-of-sixty-four-characters',
            'expires_at': '2099-01-01T00:05:00+05:00',
          },
        },
      }),
    );
    final h = await pumpApp(tester, backend: backend, signedIn: false);

    await tester.tap(find.text('Kirish'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).first, '90 000 00 21');
    await tester.enterText(find.byType(TextFormField).last, 'secret123');
    await tester.tap(find.widgetWithText(FilledButton, 'Kirish'));
    await tester.pumpAndSettle();

    expect(find.text('Bu hisob administrator paneli uchun. Ilovaga mijoz hisobingiz bilan kiring.'), findsOneWidget);
    expect(find.byType(HomeScreen), findsNothing);
    expect(h.tokens.value, isNull, reason: 'there is no token');
    expect(backend.sent('GET auth/me'), isEmpty);
  });

  for (final (role, message) in [
    ('factory_owner', 'Bu hisob korxona ilovasi uchun. Ilovaga mijoz hisobingiz bilan kiring.'),
    ('employee', 'Bu hisob korxona ilovasi uchun. Ilovaga mijoz hisobingiz bilan kiring.'),
    ('super_admin', 'Bu hisob administrator paneli uchun. Ilovaga mijoz hisobingiz bilan kiring.'),
  ]) {
    testWidgets('a $role account is told where it belongs and its new token is revoked (Phase 16c)', (tester) async {
      final backend = FakeBackend.withFixtures();
      backend.on(
        'POST auth/login',
        (_) => FakeResponse(200, {
          'success': true,
          'message': 'Login successful.',
          'data': {
            'user': {...fixtureData('me')['user'] as Map<String, dynamic>, 'role': role},
            'token': {
              'type': 'Bearer',
              'access_token': 'cp_other_app_token',
              'expires_at': '2099-01-01T00:00:00+00:00',
            },
          },
        }),
      );
      final h = await pumpApp(tester, backend: backend, signedIn: false);

      await tester.tap(find.text('Kirish'));
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextFormField).first, '90 000 00 21');
      await tester.enterText(find.byType(TextFormField).last, 'secret123');
      await tester.tap(find.widgetWithText(FilledButton, 'Kirish'));
      await tester.pumpAndSettle();

      expect(find.text(message), findsOneWidget);
      expect(find.text('Hisobingiz bloklangan.'), findsNothing, reason: 'the account is not blocked');
      expect(find.byType(HomeScreen), findsNothing);
      final logout = backend.sent('POST auth/logout');
      expect(logout, hasLength(1), reason: 'the token the API just issued is revoked');
      expect(logout.single.headers['Authorization'], 'Bearer cp_other_app_token');
      expect(h.tokens.value, isNull, reason: 'nothing is kept on the device');
      expect(backend.sent('GET auth/me'), isEmpty);
    });
  }

  testWidgets('registration sends only customer fields; server field errors land under the field', (tester) async {
    final backend = FakeBackend.withFixtures();
    var attempts = 0;
    backend.on(
      'POST auth/register',
      (r) => ++attempts == 1
          ? FakeResponse.error(
              422,
              'The given data was invalid.',
              errors: {
                'phone': ['The phone has already been taken.'],
              },
            )
          : _authOk(),
    );
    await pumpApp(tester, backend: backend, signedIn: false);

    await tester.tap(find.text('Roʻyxatdan oʻtish'));
    await tester.pumpAndSettle();
    final fields = find.byType(TextFormField);
    await tester.enterText(fields.at(0), 'Nodira Karimova');
    await tester.enterText(fields.at(1), '901112233');
    await tester.enterText(fields.at(3), 'parol1234');
    await tester.enterText(fields.at(4), 'parol1234');
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'Roʻyxatdan oʻtish'));
    await tester.tap(find.widgetWithText(FilledButton, 'Roʻyxatdan oʻtish'));
    await tester.pumpAndSettle();
    expect(find.text('The phone has already been taken.'), findsOneWidget);

    await tester.tap(find.widgetWithText(FilledButton, 'Roʻyxatdan oʻtish'));
    await tester.pumpAndSettle();
    expect(find.byType(HomeScreen), findsOneWidget);
    final body = backend.sent('POST auth/register').last.data as Map<String, dynamic>;
    expect(body['phone'], '+998901112233');
    expect(body.keys.toSet(), {'name', 'phone', 'password', 'password_confirmation', 'device_name'});
  });

  testWidgets('a 401 on any request ends the session and explains it', (tester) async {
    final backend = FakeBackend.withFixtures();
    final h = await pumpApp(tester, backend: backend);
    expect(find.byType(HomeScreen), findsOneWidget);

    backend.on('GET customer/profile', (_) => FakeResponse.error(401, 'Unauthenticated.'));
    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();

    expect(find.byType(WelcomeScreen), findsOneWidget);
    expect(find.text('Sessiya tugadi. Qaytadan kiring.'), findsOneWidget);
    expect(h.tokens.value, isNull, reason: 'token wiped');
  });

  testWidgets('an expired stored token never reaches the API', (tester) async {
    final backend = FakeBackend.withFixtures();
    await pumpApp(tester, backend: backend, signedIn: false);
    expect(backend.requests.where((r) => r.headers.containsKey('Authorization')), isEmpty);
  });

  testWidgets('logout revokes the token and clears personal cache', (tester) async {
    final backend = FakeBackend.withFixtures();
    final h = await pumpApp(tester, backend: backend);
    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Chiqish'), 200);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Chiqish'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Chiqish'));
    await tester.pumpAndSettle();

    expect(find.byType(WelcomeScreen), findsOneWidget);
    expect(backend.sent('POST auth/logout'), hasLength(1));
    expect(h.tokens.value, isNull);
    expect(h.store.readCache('profile'), isNull);
  });

  testWidgets('Russian: language switch is immediate and saved to the profile', (tester) async {
    final backend = FakeBackend.withFixtures();
    backend.json('PATCH customer/profile', fixture('profile'));
    await pumpApp(tester, backend: backend);
    expect(find.text('Buyurtma berish'), findsWidgets);

    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Til'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Русский'));
    await tester.pumpAndSettle();

    expect(find.text('Язык'), findsOneWidget);
    expect((backend.sent('PATCH customer/profile').single.data as Map<String, dynamic>)['preferred_locale'], 'ru');
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Главная'));
    await tester.pumpAndSettle();
    expect(find.text('Оформить заказ'), findsOneWidget);
    expect(find.textContaining('сум'), findsWidgets);
    expect(find.textContaining('soʻm'), findsNothing);
  });
}
