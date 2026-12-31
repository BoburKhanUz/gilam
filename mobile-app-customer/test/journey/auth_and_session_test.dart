import 'dart:convert';

import 'package:carpet_customer/core/analytics/analytics.dart';
import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/features/auth/presentation/login_screen.dart';
import 'package:carpet_customer/features/auth/presentation/name_screen.dart';
import 'package:carpet_customer/features/auth/presentation/welcome_screen.dart';
import 'package:carpet_customer/features/home/presentation/home_screen.dart';
import 'package:carpet_customer/features/profile/presentation/privacy_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

const _secret = 'a-secret-of-sixty-four-characters';

FakeResponse _sent({int resendIn = 48}) => FakeResponse.ok({
  'sms_login': {'request': _secret, 'expires_at': '2099-01-01T00:00:00+00:00', 'resend_in': resendIn},
}, status: 201);

FakeResponse _signedIn({bool newAccount = false, String role = 'customer', String token = 'cp_new_token'}) =>
    FakeResponse.ok({
      'user': {...fixtureData('me')['user'] as Map<String, dynamic>, 'role': role},
      'token': {'type': 'Bearer', 'access_token': token, 'expires_at': '2099-01-01T00:00:00+00:00'},
      'new_account': newAccount,
    });

Future<void> _openLogin(WidgetTester tester) async {
  await tester.tap(find.text('Kirish'));
  await tester.pumpAndSettle();
}

Future<void> _askForCode(WidgetTester tester, [String phone = '90 000 00 21']) async {
  await tester.enterText(find.byType(TextFormField), phone);
  await tester.tap(find.widgetWithText(FilledButton, 'Davom etish'));
  await tester.pumpAndSettle();
}

Future<void> _type(WidgetTester tester, String code) async {
  await tester.enterText(find.byKey(const Key('sms-code')), code);
  await tester.pumpAndSettle();
}

/// Sign-in with a code by SMS (docs/architecture/SMS_LOGIN.md) and the session's end.
void main() {
  FakeBackend smsBackend() => FakeBackend.withFixtures()
    ..on('POST auth/sms/start', (_) => _sent())
    ..on('POST auth/sms/verify', (_) => _signedIn());

  testWidgets('signed out → welcome; phone validation; wrong code; then success', (tester) async {
    final backend = smsBackend();
    var attempts = 0;
    backend.on(
      'POST auth/sms/verify',
      (_) => ++attempts == 1
          ? FakeResponse.error(
              422,
              'The given data was invalid.',
              errors: {
                'code': ['The code is not valid.'],
              },
            )
          : _signedIn(),
    );
    final h = await pumpApp(tester, backend: backend, signedIn: false);

    expect(find.byType(WelcomeScreen), findsOneWidget);
    await _openLogin(tester);
    expect(find.byType(TextFormField), findsOneWidget, reason: 'a phone only: no password, no e-mail');
    await _askForCode(tester, '90 123');
    expect(find.text('Raqamni toʻliq kiriting: +998 XX XXX XX XX'), findsOneWidget);
    expect(backend.sent('POST auth/sms/start'), isEmpty);

    await _askForCode(tester);
    final started = backend.sent('POST auth/sms/start').single.data as Map<String, dynamic>;
    expect(started['phone'], '+998900000021', reason: 'sent as E.164');
    expect(started['locale'], 'uz');
    expect(find.textContaining('+998\u00a090\u00a0000\u00a000\u00a021', findRichText: true), findsOneWidget);
    expect(find.text('Kodni 0:48 dan keyin qayta soʻrash mumkin.'), findsOneWidget);
    expect(find.text('Kodni qayta yuborish'), findsNothing);

    await _type(tester, '11111');
    expect(backend.sent('POST auth/sms/verify'), isEmpty);
    await _type(tester, '111111');
    expect(find.text('Kod notoʻgʻri yoki eskirgan. Tekshirib, qayta kiriting.'), findsOneWidget);
    await _type(tester, '4');
    expect(find.byKey(const Key('sms-error')), findsNothing, reason: 'the error was about the earlier code');

    await _type(tester, '482915');
    expect(find.byType(HomeScreen), findsOneWidget);
    expect(backend.sent('POST auth/sms/verify').last.data, {'request': _secret, 'code': '482915'});
    expect(h.tokens.value?.token, 'cp_new_token', reason: 'kept in (secure) token storage');
    expect(h.analytics.events.map((e) => e.$1), contains(AnalyticsEvent.loginCompleted));
    expect(
      jsonEncode(h.analytics.events.map((e) => e.$2).toList()),
      allOf(isNot(contains('+998')), isNot(contains(_secret))),
      reason: 'no personal data in analytics',
    );
  });

  testWidgets('a new customer is asked for a name, and nothing else opens before it', (tester) async {
    final backend = smsBackend()..on('POST auth/sms/verify', (_) => _signedIn(newAccount: true));
    var saves = 0;
    final profile = fixture('profile');
    backend.on(
      'PATCH customer/profile',
      (_) => ++saves == 1 ? FakeResponse.error(500, 'Server error.') : FakeResponse(200, profile),
    );
    final h = await pumpApp(tester, backend: backend, signedIn: false);
    await _openLogin(tester);
    await _askForCode(tester);
    await _type(tester, '482915');

    expect(find.byType(NameScreen), findsOneWidget);
    expect(h.analytics.events.map((e) => e.$1), contains(AnalyticsEvent.signUpCompleted));
    ProviderScope.containerOf(tester.element(find.byType(NameScreen))).read(routerProvider).go(Routes.home);
    await tester.pumpAndSettle();
    expect(find.byType(NameScreen), findsOneWidget);

    await tester.tap(find.text('Boshlash'));
    await tester.pumpAndSettle();
    expect(find.text('Ismingizni kiriting.'), findsOneWidget);
    await tester.enterText(find.byType(TextFormField), ' Dilnoza ');
    await tester.tap(find.text('Boshlash'));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('name-error')), findsOneWidget);

    await tester.tap(find.text('Boshlash'));
    await tester.pumpAndSettle();
    expect(find.byType(HomeScreen), findsOneWidget);
    expect(backend.sent('PATCH customer/profile').last.data, {'name': 'Dilnoza'});
    expect(h.store.readCache('needs_name')?.value, isFalse, reason: 'not asked again after a restart');
  });

  testWidgets('going back keeps the code on its way; another message only after the wait', (tester) async {
    final backend = smsBackend();
    await pumpApp(tester, backend: backend, signedIn: false);
    await _openLogin(tester);
    await _askForCode(tester);
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    await _askForCode(tester);
    expect(backend.sent('POST auth/sms/start'), hasLength(1));
    expect(find.byKey(const Key('sms-code')), findsOneWidget);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    backend.on('POST auth/sms/start', (_) => _sent(resendIn: 0));
    await _askForCode(tester, '90 000 00 22');
    expect(backend.sent('POST auth/sms/start'), hasLength(2));
    expect(find.text('Kod kelmadimi?'), findsOneWidget);

    backend.on('POST auth/sms/start', (_) => _sent());
    await tester.tap(find.text('Kodni qayta yuborish'));
    await tester.pumpAndSettle();
    expect((backend.sent('POST auth/sms/start').last.data as Map<String, dynamic>)['phone'], '+998900000022');
    expect(find.textContaining('dan keyin qayta'), findsOneWidget);
  });

  testWidgets('no SMS provider, too many messages, no network and an expired code are explained', (tester) async {
    final backend = smsBackend();
    await pumpApp(tester, backend: backend, signedIn: false);
    await _openLogin(tester);
    for (final (answer, message) in [
      (
        FakeResponse.error(503, 'Not sent.', code: 'sms_login_unavailable'),
        'SMS hozircha ishlamayapti. Telegram orqali kiring.',
      ),
      (FakeResponse.error(429, 'Too many requests.'), 'Juda koʻp urinish. Biroz kuting.'),
    ]) {
      backend.on('POST auth/sms/start', (_) => answer);
      await _askForCode(tester);
      expect(find.text(message), findsOneWidget);
    }

    backend.on('POST auth/sms/start', (_) => _sent());
    await _askForCode(tester);
    backend.offline = true;
    await _type(tester, '482915');
    expect(find.text(l10n('uz').errorNetwork), findsOneWidget);
    backend
      ..offline = false
      ..on('POST auth/sms/verify', (_) => FakeResponse.error(401, 'Expired.', code: 'sms_login_expired'));
    await tester.tap(find.text('Tasdiqlash'));
    await tester.pumpAndSettle();
    expect((backend.sent('POST auth/sms/verify').last.data as Map<String, dynamic>)['code'], '482915');
    expect(find.text('Kod eskirdi. Yangi kod soʻrang.'), findsOneWidget);
  });

  testWidgets('the privacy text opens before signing in; a code link without a phone begins with the phone', (
    tester,
  ) async {
    await pumpApp(tester, backend: smsBackend(), signedIn: false);
    await _openLogin(tester);
    await tester.tap(find.textContaining('Davom etsangiz', findRichText: true));
    await tester.pumpAndSettle();
    expect(find.byType(PrivacyScreen), findsOneWidget);

    ProviderScope.containerOf(tester.element(find.byType(PrivacyScreen))).read(routerProvider).go(Routes.smsCode);
    await tester.pumpAndSettle();
    expect(find.byType(LoginScreen), findsOneWidget);
  });

  for (final (code, message) in [
    ('staff_account', 'Bu hisob korxona ilovasi uchun. Ilovaga mijoz hisobingiz bilan kiring.'),
    ('admin_account', 'Bu hisob administrator paneli uchun. Ilovaga mijoz hisobingiz bilan kiring.'),
    (null, 'Hisobingiz bloklangan.'),
  ]) {
    testWidgets('refused after the right code: $code', (tester) async {
      final backend = smsBackend()..on('POST auth/sms/verify', (_) => FakeResponse.error(403, 'No.', code: code));
      final h = await pumpApp(tester, backend: backend, signedIn: false);
      await _openLogin(tester);
      await _askForCode(tester);
      await _type(tester, '482915');
      expect(find.text(message), findsOneWidget);
      expect(h.tokens.value, isNull);
    });
  }

  for (final (role, message) in [
    ('factory_owner', 'Bu hisob korxona ilovasi uchun. Ilovaga mijoz hisobingiz bilan kiring.'),
    ('employee', 'Bu hisob korxona ilovasi uchun. Ilovaga mijoz hisobingiz bilan kiring.'),
    ('super_admin', 'Bu hisob administrator paneli uchun. Ilovaga mijoz hisobingiz bilan kiring.'),
  ]) {
    testWidgets('a token of a $role account is refused by the app itself and revoked (Phase 16c)', (tester) async {
      final backend = smsBackend()
        ..on('POST auth/sms/verify', (_) => _signedIn(role: role, token: 'cp_other_app_token'));
      final h = await pumpApp(tester, backend: backend, signedIn: false);
      await _openLogin(tester);
      await _askForCode(tester);
      await _type(tester, '482915');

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

  testWidgets('phone, code and name fit 320 dp with large text in both languages', (tester) async {
    tester.platformDispatcher.textScaleFactorTestValue = 1.6;
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
    for (final language in ['uz', 'ru']) {
      final l = l10n(language);
      final backend = smsBackend()..on('POST auth/sms/verify', (_) => _signedIn(newAccount: true));
      await pumpApp(tester, backend: backend, signedIn: false, language: language, size: const Size(880, 1760));
      await tester.scrollUntilVisible(find.text(l.signIn), 100, scrollable: find.byType(Scrollable).first);
      await tester.tap(find.text(l.signIn));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      await tester.enterText(find.byType(TextFormField), '900000021');
      await tester.testTextInput.receiveAction(TextInputAction.done);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      await _type(tester, '482915');
      expect(find.byType(NameScreen), findsOneWidget);
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox());
    }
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
