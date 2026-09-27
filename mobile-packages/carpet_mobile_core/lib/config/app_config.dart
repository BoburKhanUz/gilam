import 'package:flutter/foundation.dart';

/// Build-time configuration (`--dart-define`), never secrets and never a
/// hard-coded production URL (docs/mobile/README.md).
enum AppEnvironment { development, staging, production }

class ConfigException implements Exception {
  const ConfigException(this.message);

  final String message;

  @override
  String toString() => 'ConfigException: $message';
}

class AppConfig {
  const AppConfig({required this.environment, required this.apiBaseUrl, required this.mapTileUrl});

  final AppEnvironment environment;

  /// Ends with `/api/v1`, e.g. `https://api.example.uz/api/v1`.
  final Uri apiBaseUrl;

  /// Raster tile template with `{z}/{x}/{y}` (OpenStreetMap-compatible, D6);
  /// empty for an app without maps.
  final String mapTileUrl;

  bool get isProduction => environment == AppEnvironment.production;

  /// Development builds show a small "DEV" badge and may log requests.
  bool get isDevelopment => environment == AppEnvironment.development;

  static const _osmTiles = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

  static AppConfig fromEnvironment({bool usesMap = true}) => resolve(
    env: const String.fromEnvironment('APP_ENV', defaultValue: 'development'),
    apiBaseUrl: const String.fromEnvironment('API_BASE_URL'),
    mapTileUrl: const String.fromEnvironment('MAP_TILE_URL'),
    isWeb: kIsWeb,
    usesMap: usesMap,
  );

  /// Pure so it can be tested: development gets local defaults (Android
  /// emulator → host 10.0.2.2, web → localhost); staging and production
  /// must name an https API and their own tile provider.
  static AppConfig resolve({
    required String env,
    required String apiBaseUrl,
    required String mapTileUrl,
    required bool isWeb,
    bool usesMap = true,
  }) {
    final environment = AppEnvironment.values.where((e) => e.name == env).firstOrNull;
    if (environment == null) {
      throw ConfigException('Unknown APP_ENV "$env".');
    }
    final isDev = environment == AppEnvironment.development;

    var base = apiBaseUrl.trim();
    if (base.isEmpty) {
      if (!isDev) {
        throw ConfigException('API_BASE_URL is required for ${environment.name} builds.');
      }
      base = isWeb ? 'http://localhost:8080/api/v1' : 'http://10.0.2.2:8080/api/v1';
    }
    final uri = Uri.tryParse(base);
    if (uri == null || !uri.hasScheme || uri.host.isEmpty) {
      throw ConfigException('API_BASE_URL "$base" is not a valid URL.');
    }
    if (!isDev && uri.scheme != 'https') {
      throw const ConfigException('API_BASE_URL must use https outside development.');
    }

    var tiles = mapTileUrl.trim();
    if (tiles.isEmpty && usesMap) {
      if (!isDev) {
        throw ConfigException(
          'MAP_TILE_URL is required for ${environment.name} builds '
          '(the public OpenStreetMap server is for development only).',
        );
      }
      tiles = _osmTiles;
    }

    return AppConfig(
      environment: environment,
      apiBaseUrl: Uri.parse(base.endsWith('/') ? base.substring(0, base.length - 1) : base),
      mapTileUrl: tiles,
    );
  }
}
