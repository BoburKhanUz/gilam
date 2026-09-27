import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'analytics/analytics.dart';
import 'config/app_config.dart';
import 'network/api_client.dart';
import 'storage/local_store.dart';
import 'storage/token_storage.dart';
import '../features/auth/application/session_controller.dart';
import 'localization/locale_controller.dart';

/// Overridden in main() / tests.
final appConfigProvider = Provider<AppConfig>((ref) => throw UnimplementedError('appConfigProvider'));
final localStoreProvider = Provider<LocalStore>((ref) => throw UnimplementedError('localStoreProvider'));
final tokenStorageProvider = Provider<TokenStorage>((ref) => SecureTokenStorage());
final analyticsProvider = Provider<AnalyticsSink>((ref) => const NoopAnalytics());

final tokenHolderProvider = Provider<TokenHolder>((ref) => TokenHolder());

/// Replaced in tests with a Dio whose adapter serves contract fixtures.
final dioProvider = Provider<Dio>((ref) => ApiClient.createDio(ref.watch(appConfigProvider).apiBaseUrl));

final apiClientProvider = Provider<ApiClient>(
  (ref) => ApiClient(
    ref.watch(dioProvider),
    tokens: ref.watch(tokenHolderProvider),
    // Read lazily: the session is resolved when a 401 actually happens.
    onUnauthorized: () => ref.read(sessionProvider.notifier).onUnauthorized(),
    languageCode: () => ref.read(localeProvider).languageCode,
  ),
);
