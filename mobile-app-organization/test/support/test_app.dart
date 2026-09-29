import 'package:carpet_mobile_core/config/app_config.dart';
import 'package:carpet_mobile_core/storage/local_store.dart';
import 'package:carpet_mobile_core/storage/token_storage.dart';
import 'package:carpet_organization/app.dart';
import 'package:carpet_organization/core/providers.dart';
import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:carpet_organization/features/notifications/data/notifications.dart';
import 'package:carpet_organization/l10n/app_localizations.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_backend.dart';
import 'fake_push.dart';

final testConfig = AppConfig(
  environment: AppEnvironment.staging, // no DEV banner in widget trees
  apiBaseUrl: _base,
  mapTileUrl: '',
);
final _base = Uri.parse('http://api.test/api/v1');

class TestHarness {
  TestHarness({required this.backend, required this.tokens, required this.store, required this.push});

  final FakeBackend backend;
  final FakePushMessaging push;
  final MemoryTokenStorage tokens;
  final LocalStore store;
}

Future<List<Override>> testOverrides({
  required FakeBackend backend,
  MemoryTokenStorage? tokens,
  String? language,
  FakePushMessaging? push,
}) async {
  SharedPreferences.setMockInitialValues({'settings.language': ?language});
  final prefs = await SharedPreferences.getInstance();
  final dio = Dio(BaseOptions(baseUrl: '$_base/', contentType: Headers.jsonContentType))..httpClientAdapter = backend;

  return [
    appConfigProvider.overrideWithValue(testConfig),
    localStoreProvider.overrideWithValue(LocalStore(prefs)),
    tokenStorageProvider.overrideWithValue(tokens ?? MemoryTokenStorage()),
    dioProvider.overrideWithValue(dio),
    pushMessagingProvider.overrideWithValue(push ?? FakePushMessaging()),
  ];
}

MemoryTokenStorage signedInTokens() =>
    MemoryTokenStorage()..value = StoredToken('cp_test_token', DateTime.now().add(const Duration(days: 29)));

/// The whole app with a fake backend (phone-sized by default).
Future<TestHarness> pumpApp(
  WidgetTester tester, {
  FakeBackend? backend,
  bool signedIn = true,
  String? language,
  Size size = const Size(1080, 2400),
  List<Override> overrides = const [],
  FakePushMessaging? push,
}) async {
  final b = backend ?? FakeBackend.withFixtures();
  final fakePush = push ?? FakePushMessaging();
  final tokens = signedIn ? signedInTokens() : MemoryTokenStorage();
  final base = await testOverrides(backend: b, tokens: tokens, language: language, push: fakePush);
  final prefs = await SharedPreferences.getInstance();
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 2.75;
  addTearDown(tester.view.reset);

  await tester.pumpWidget(
    ProviderScope(retry: (_, _) => null, overrides: [...base, ...overrides], child: const OrganizationApp()),
  );
  await tester.pumpAndSettle();

  return TestHarness(backend: b, tokens: tokens, store: LocalStore(prefs), push: fakePush);
}

ProviderContainer containerOf(WidgetTester tester) =>
    ProviderScope.containerOf(tester.element(find.byType(Scaffold).first));

Future<void> goTo(WidgetTester tester, String location) async {
  containerOf(tester).read(routerProvider).go(location);
  await tester.pumpAndSettle(
    const Duration(milliseconds: 100),
    EnginePhase.sendSemanticsUpdate,
    const Duration(seconds: 20),
  );
}

/// One widget inside the app's theme and localizations (no router).
Future<void> pumpLocalized(WidgetTester tester, Widget child, {Locale locale = const Locale('uz')}) async {
  await tester.pumpWidget(
    ProviderScope(
      retry: (_, _) => null,
      overrides: [appConfigProvider.overrideWithValue(testConfig)],
      child: MaterialApp(
        locale: locale,
        supportedLocales: AppLocalizations.supportedLocales,
        localizationsDelegates: const [
          AppLocalizations.delegate,
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        home: Scaffold(body: SingleChildScrollView(child: child)),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

AppLocalizations l10n(String code) => lookupAppLocalizations(Locale(code));

/// Scrolls the main list (from its top) until [finder] is visible.
Future<void> scrollTo(WidgetTester tester, Finder finder) async {
  final scrollable = find.byType(Scrollable).hitTestable().first;
  tester.state<ScrollableState>(scrollable).position.jumpTo(0);
  await tester.pumpAndSettle();
  await tester.scrollUntilVisible(finder, 300, scrollable: scrollable);
  await tester.pumpAndSettle();
}
