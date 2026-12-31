import 'dart:convert';

import 'package:carpet_customer/core/analytics/analytics.dart';
import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/features/auth/presentation/login_screen.dart';
import 'package:carpet_customer/features/home/presentation/home_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

const _secret = 'a-secret-of-sixty-four-characters';

FakeResponse _started({String expiresAt = '2099-01-01T00:00:00+00:00'}) => FakeResponse.ok({
  'telegram_login': {'request': _secret, 'bot_url': 'https://t.me/test_bot?start=abc', 'expires_at': expiresAt},
}, status: 201);

FakeResponse _signedIn() => FakeResponse.ok({
  'user': fixtureData('me')['user'],
  'token': {'type': 'Bearer', 'access_token': 'cp_telegram', 'expires_at': '2099-01-01T00:00:00+00:00'},
});

/// Sign-in with Telegram (docs/architecture/TELEGRAM_LOGIN.md).
void main() {
  late FakeBackend backend;
  late List<Uri> opened;

  setUp(() {
    backend = FakeBackend.withFixtures()
      ..on('POST auth/telegram/start', (_) => _started())
      ..on('POST auth/telegram/verify', (_) => _signedIn());
    opened = [];
  });

  Future<TestHarness> openScreen(WidgetTester tester, {bool opens = true, String? language}) async {
    final h = await pumpApp(
      tester,
      backend: backend,
      signedIn: false,
      language: language,
      openLink: (uri) async {
        opened.add(uri);

        return opens;
      },
    );
    await tester.tap(find.text(l10n(language ?? 'uz').signIn));
    await tester.pumpAndSettle();
    await tester.tap(find.text(l10n(language ?? 'uz').telegramSignIn));
    await tester.pumpAndSettle();

    return h;
  }

  Future<void> openTelegram(WidgetTester tester) async {
    await tester.tap(find.text('Telegramni ochish'));
    await tester.pumpAndSettle();
  }

  Future<void> type(WidgetTester tester, String code) async {
    await tester.enterText(find.byKey(const Key('telegram-code')), code);
    await tester.pumpAndSettle();
  }

  testWidgets('the bot opens, the sixth digit signs the customer in', (tester) async {
    final h = await openScreen(tester);
    expect(find.text('Raqamingizni yuboring'), findsOneWidget);
    expect(backend.sent('POST auth/telegram/start'), isEmpty, reason: 'nothing starts before Telegram opens');

    await openTelegram(tester);
    expect(opened.single.toString(), 'https://t.me/test_bot?start=abc');
    expect((backend.sent('POST auth/telegram/start').single.data as Map<String, dynamic>)['locale'], 'uz');

    await type(tester, '48291');
    expect(backend.sent('POST auth/telegram/verify'), isEmpty);
    await type(tester, '482915');

    expect(find.byType(HomeScreen), findsOneWidget);
    expect(backend.sent('POST auth/telegram/verify').single.data, {'request': _secret, 'code': '482915'});
    expect(h.tokens.value?.token, 'cp_telegram');
    expect(h.analytics.events.map((e) => e.$1), contains(AnalyticsEvent.loginCompleted));
    expect(jsonEncode(h.analytics.events.map((e) => e.$2).toList()), isNot(contains(_secret)));
  });

  testWidgets('the copied code is pasted; a clipboard without a code says so', (tester) async {
    String? clipboard = 'salom +998901112233';
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
      SystemChannels.platform,
      (call) async => call.method == 'Clipboard.getData' ? {'text': clipboard} : null,
    );
    addTearDown(() => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
    await openScreen(tester);
    await openTelegram(tester);

    await tester.tap(find.text('Nusxalangan kodni qoʻyish'));
    await tester.pumpAndSettle();
    expect(find.textContaining('nusxalanmagan'), findsOneWidget);
    expect(backend.sent('POST auth/telegram/verify'), isEmpty);

    clipboard = 'Kirish kodingiz: 482 915';
    await tester.tap(find.text('Nusxalangan kodni qoʻyish'));
    await tester.pumpAndSettle();
    expect((backend.sent('POST auth/telegram/verify').single.data as Map<String, dynamic>)['code'], '482915');
    expect(find.byType(HomeScreen), findsOneWidget);
  });

  testWidgets('a wrong code can be corrected; an expired sign-in starts again', (tester) async {
    var answer = FakeResponse.error(
      422,
      'The given data was invalid.',
      errors: {
        'code': ['The code is not valid.'],
      },
    );
    backend.on('POST auth/telegram/verify', (_) => answer);
    final h = await openScreen(tester);
    await openTelegram(tester);

    await type(tester, '111111');
    expect(find.text('Kod notoʻgʻri yoki eskirgan. Tekshirib, qayta kiriting.'), findsOneWidget);
    expect(find.text('111111'), findsNothing, reason: 'cleared for the next try');

    // Opening Telegram again keeps the same sign-in.
    await tester.tap(find.text('Telegramni qayta ochish'));
    await tester.pumpAndSettle();
    expect(backend.sent('POST auth/telegram/start'), hasLength(1));
    expect(opened, hasLength(2));

    answer = FakeResponse.error(401, 'The sign-in has expired; start again.', code: 'telegram_login_expired');
    await type(tester, '222222');
    expect(find.text('Kirish vaqti tugadi. Telegramni ochib, qaytadan boshlang.'), findsOneWidget);
    expect(find.byKey(const Key('telegram-code')), findsNothing);
    await openTelegram(tester);
    expect(backend.sent('POST auth/telegram/start'), hasLength(2));
    expect(h.tokens.value, isNull);
  });

  testWidgets('an expired link is replaced when Telegram is opened again', (tester) async {
    backend.on('POST auth/telegram/start', (_) => _started(expiresAt: '2020-01-01T00:00:00+00:00'));
    await openScreen(tester);
    await openTelegram(tester);
    await tester.tap(find.text('Telegramni qayta ochish'));
    await tester.pumpAndSettle();
    expect(backend.sent('POST auth/telegram/start'), hasLength(2));
  });

  for (final (status, code, message) in [
    (403, 'staff_account', 'Bu hisob korxona ilovasi uchun. Ilovaga mijoz hisobingiz bilan kiring.'),
    (403, 'admin_account', 'Bu hisob administrator paneli uchun. Ilovaga mijoz hisobingiz bilan kiring.'),
    (403, null, 'Hisobingiz bloklangan.'),
  ]) {
    testWidgets('refused after the right code: $status $code', (tester) async {
      backend.on('POST auth/telegram/verify', (_) => FakeResponse.error(status, 'No.', code: code));
      final h = await openScreen(tester);
      await openTelegram(tester);
      await type(tester, '482915');
      expect(find.text(message), findsOneWidget);
      expect(h.tokens.value, isNull);
    });
  }

  testWidgets('no Telegram, no bot and no network are explained on the first step', (tester) async {
    await openScreen(tester, opens: false);
    await openTelegram(tester);
    expect(find.textContaining('Telegram ochilmadi'), findsOneWidget);

    backend.on(
      'POST auth/telegram/start',
      (_) => FakeResponse.error(503, 'Not available.', code: 'telegram_login_unavailable'),
    );
    // The first sign-in was never shown to the bot, so a new one is asked for.
    await openTelegram(tester);
    expect(find.textContaining('hozircha ishlamayapti'), findsOneWidget);

    backend.offline = true;
    await openTelegram(tester);
    expect(find.text(l10n('uz').errorNetwork), findsOneWidget);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.byType(LoginScreen), findsOneWidget);
  });

  testWidgets('the bot answers in the app\'s language', (tester) async {
    await openScreen(tester, language: 'ru');
    await tester.tap(find.text('Открыть Telegram'));
    await tester.pumpAndSettle();
    expect((backend.sent('POST auth/telegram/start').single.data as Map<String, dynamic>)['locale'], 'ru');
  });

  testWidgets('both steps fit 320 dp with large text in both languages', (tester) async {
    for (final language in ['uz', 'ru']) {
      tester.platformDispatcher.textScaleFactorTestValue = 1.6;
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
      await pumpApp(tester, backend: backend, signedIn: false, language: language, size: const Size(880, 1760));
      ProviderScope.containerOf(tester.element(find.byType(Scaffold).first))
          .read(routerProvider)
          .go(Routes.telegramLogin);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      await tester.scrollUntilVisible(find.byIcon(Icons.telegram), 100);
      await tester.tap(find.byIcon(Icons.telegram));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('telegram-code')), findsOneWidget);
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox());
    }
  });

  testWidgets('an account without a password: no password row, an e-mail change asks for none', (tester) async {
    final profile = deepCopy(fixture('profile'));
    ((profile['data'] as Map<String, dynamic>)['profile'] as Map<String, dynamic>)['has_password'] = false;
    backend
      ..json('GET customer/profile', profile)
      ..json('PATCH customer/profile', profile);
    await pumpApp(tester, backend: backend);
    final router = ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider);

    router.go(Routes.profile);
    await tester.pumpAndSettle();
    expect(find.text('Parolni oʻzgartirish'), findsNothing);

    router.go('${Routes.profile}/edit');
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).at(3), 'yangi@example.com');
    await tester.pumpAndSettle();
    expect(find.text('Joriy parol'), findsNothing);
    await tester.scrollUntilVisible(find.byType(FilledButton), 100, scrollable: find.byType(Scrollable).last);
    await tester.tap(find.byType(FilledButton));
    await tester.pumpAndSettle();
    expect(backend.sent('PATCH customer/profile').single.data, {'email': 'yangi@example.com'});
  });
}
