import 'package:carpet_mobile_core/config/app_config.dart';
import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/storage/local_store.dart';
import 'package:carpet_mobile_core/storage/token_storage.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../features/auth/application/session_controller.dart';
import 'localization/locale_controller.dart';

/// Overridden in main() / tests.
final appConfigProvider = Provider<AppConfig>((ref) => throw UnimplementedError('appConfigProvider'));
final localStoreProvider = Provider<LocalStore>((ref) => throw UnimplementedError('localStoreProvider'));
final tokenStorageProvider = Provider<TokenStorage>((ref) => SecureTokenStorage());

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
