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
  const AppConfig({required this.environment, required this.apiBaseUrl, required this.mapTileUrl, this.errorDsn});

  final AppEnvironment environment;

  /// Ends with `/api/v1`, e.g. `https://api.example.uz/api/v1`.
  final Uri apiBaseUrl;

  /// Raster tile template with `{z}/{x}/{y}` (OpenStreetMap-compatible, D6);
  /// empty for an app without maps.
  final String mapTileUrl;

  /// The GlitchTip project's DSN for crash and error reports (Phase 16c);
  /// null: nothing is reported.
  final String? errorDsn;

  bool get isProduction => environment == AppEnvironment.production;

  /// Development builds show a small "DEV" badge and may log requests.
  bool get isDevelopment => environment == AppEnvironment.development;

  static const _osmTiles = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

  static AppConfig fromEnvironment({bool usesMap = true}) => resolve(
    env: const String.fromEnvironment('APP_ENV', defaultValue: 'development'),
    apiBaseUrl: const String.fromEnvironment('API_BASE_URL'),
    mapTileUrl: const String.fromEnvironment('MAP_TILE_URL'),
    errorDsn: const String.fromEnvironment('ERROR_DSN'),
    isWeb: kIsWeb,
    usesMap: usesMap,
  );

  /// Pure so it can be tested: development gets local defaults (Android
  /// emulator → host 10.0.2.2, web → localhost); staging and production
  /// must name an https API and their own tile provider. An error DSN is
  /// optional; when given it must be a DSN, over https outside development.
  static AppConfig resolve({
    required String env,
    required String apiBaseUrl,
    required String mapTileUrl,
    required bool isWeb,
    bool usesMap = true,
    String errorDsn = '',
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

    final dsn = errorDsn.trim();
    if (dsn.isNotEmpty) {
      final parsed = Uri.tryParse(dsn);
      final project = parsed?.pathSegments.where((s) => s.isNotEmpty).lastOrNull;
      if (parsed == null || parsed.host.isEmpty || parsed.userInfo.isEmpty || int.tryParse(project ?? '') == null) {
        throw const ConfigException('ERROR_DSN is not a DSN (https://<key>@<host>/<project id>).');
      }
      if (!isDev && parsed.scheme != 'https') {
        throw const ConfigException('ERROR_DSN must use https outside development.');
      }
    }

    return AppConfig(
      environment: environment,
      apiBaseUrl: Uri.parse(base.endsWith('/') ? base.substring(0, base.length - 1) : base),
      mapTileUrl: tiles,
      errorDsn: dsn.isEmpty ? null : dsn,
    );
  }
}
