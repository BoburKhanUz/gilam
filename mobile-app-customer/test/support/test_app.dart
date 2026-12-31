import 'package:carpet_customer/app.dart';
import 'package:carpet_customer/core/analytics/analytics.dart';
import 'package:carpet_customer/core/config/app_config.dart';
import 'package:carpet_customer/core/providers.dart';
import 'package:carpet_customer/core/storage/local_store.dart';
import 'package:carpet_customer/core/storage/token_storage.dart';
import 'package:carpet_customer/features/auth/presentation/telegram_login_screen.dart';
import 'package:carpet_customer/features/factories/application/factory_providers.dart';
import 'package:carpet_customer/features/factories/application/location_service.dart';
import 'package:carpet_customer/features/notifications/application/notification_providers.dart';
import 'package:carpet_customer/l10n/app_localizations.dart';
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

/// The district chosen on the phone unless a test says otherwise; open in the fixtures.
const andijanCity = 1;

class FakeLocation implements LocationService {
  FakeLocation([this.result = const LocationResult(LocationStatus.denied)]);

  LocationResult result;

  @override
  Future<LocationResult> current({required bool ask}) async {
    if (ask) asked++;

    return result;
  }

  int asked = 0;
  final opened = <LocationStatus>[];

  @override
  Future<void> openSettings(LocationStatus status) async => opened.add(status);
}

class TestHarness {
  TestHarness({
    required this.backend,
    required this.tokens,
    required this.analytics,
    required this.store,
    required this.push,
  });

  final FakeBackend backend;
  final FakePushMessaging push;
  final MemoryTokenStorage tokens;
  final RecordingAnalytics analytics;
  final LocalStore store;
}

Future<List<Override>> testOverrides({
  required FakeBackend backend,
  MemoryTokenStorage? tokens,
  RecordingAnalytics? analytics,
  String? language,
  LocationService? location,
  FakePushMessaging? push,
  Future<bool> Function(Uri)? openLink,
  int? district,
}) async {
  SharedPreferences.setMockInitialValues({
    'settings.language': ?language,
    if (district != null) 'cache.district': '{"value":$district,"stored_at":"2026-12-31T00:00:00Z"}',
  });
  final prefs = await SharedPreferences.getInstance();
  final dio = Dio(BaseOptions(baseUrl: '$_base/', contentType: Headers.jsonContentType))..httpClientAdapter = backend;

  return [
    appConfigProvider.overrideWithValue(testConfig),
    localStoreProvider.overrideWithValue(LocalStore(prefs)),
    tokenStorageProvider.overrideWithValue(tokens ?? MemoryTokenStorage()),
    analyticsProvider.overrideWithValue(analytics ?? RecordingAnalytics()),
    dioProvider.overrideWithValue(dio),
    locationServiceProvider.overrideWithValue(location ?? FakeLocation()),
    pushMessagingProvider.overrideWithValue(push ?? FakePushMessaging()),
    linkOpenerProvider.overrideWithValue(openLink ?? (_) async => true),
  ];
}

MemoryTokenStorage signedInTokens() =>
    MemoryTokenStorage()..value = StoredToken('cp_test_token', DateTime.now().add(const Duration(days: 29)));

/// The whole app with a fake backend.
Future<TestHarness> pumpApp(
  WidgetTester tester, {
  FakeBackend? backend,
  bool signedIn = true,
  String? language,
  LocationService? location,
  FakePushMessaging? push,
  Future<bool> Function(Uri)? openLink,
  Size size = const Size(1080, 2400),
  int? district = andijanCity,
}) async {
  final b = backend ?? FakeBackend.withFixtures();
  final tokens = signedIn ? signedInTokens() : MemoryTokenStorage();
  final analytics = RecordingAnalytics();
  final fakePush = push ?? FakePushMessaging();
  final overrides = await testOverrides(
    push: fakePush,
    backend: b,
    tokens: tokens,
    analytics: analytics,
    language: language,
    location: location,
    openLink: openLink,
    district: district,
  );
  final prefs = await SharedPreferences.getInstance();
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 2.75;
  addTearDown(tester.view.reset);

  await tester.pumpWidget(ProviderScope(retry: (_, _) => null, overrides: overrides, child: const CustomerApp()));
  await tester.pumpAndSettle();

  return TestHarness(backend: b, tokens: tokens, analytics: analytics, store: LocalStore(prefs), push: fakePush);
}

/// One widget inside the app's theme and localizations (no router).
Future<void> pumpLocalized(
  WidgetTester tester,
  Widget child, {
  Locale locale = const Locale('uz'),
  List<Override> overrides = const [],
}) async {
  await tester.pumpWidget(
    ProviderScope(
      retry: (_, _) => null,
      overrides: overrides.isEmpty ? [appConfigProvider.overrideWithValue(testConfig)] : overrides,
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
