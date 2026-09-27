import 'package:carpet_customer/core/config/app_config.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('development defaults point at the local stack', () {
    final android = AppConfig.resolve(env: 'development', apiBaseUrl: '', mapTileUrl: '', isWeb: false);
    expect(android.apiBaseUrl.toString(), 'http://10.0.2.2:8080/api/v1');
    expect(android.isDevelopment, isTrue);
    expect(android.mapTileUrl, contains('openstreetmap'));
    expect(
      AppConfig.resolve(env: 'development', apiBaseUrl: '', mapTileUrl: '', isWeb: true).apiBaseUrl.host,
      'localhost',
    );
  });

  test('production needs its own https API and tile provider — no hard-coded production URL', () {
    expect(
      () => AppConfig.resolve(env: 'production', apiBaseUrl: '', mapTileUrl: 'https://t/{z}/{x}/{y}.png', isWeb: false),
      throwsA(isA<ConfigException>()),
    );
    expect(
      () => AppConfig.resolve(
        env: 'production',
        apiBaseUrl: 'http://api.example.uz/api/v1',
        mapTileUrl: 'https://t/{z}/{x}/{y}.png',
        isWeb: false,
      ),
      throwsA(isA<ConfigException>()),
    );
    expect(
      () => AppConfig.resolve(
        env: 'production',
        apiBaseUrl: 'https://api.example.uz/api/v1',
        mapTileUrl: '',
        isWeb: false,
      ),
      throwsA(isA<ConfigException>()),
    );
    expect(
      () => AppConfig.resolve(env: 'staging', apiBaseUrl: 'http://x/api/v1', mapTileUrl: 'https://t', isWeb: false),
      throwsA(isA<ConfigException>()),
    );

    final prod = AppConfig.resolve(
      env: 'production',
      apiBaseUrl: 'https://api.example.uz/api/v1/',
      mapTileUrl: 'https://t/{z}/{x}/{y}.png',
      isWeb: false,
    );
    expect(prod.isProduction, isTrue);
    expect(prod.isDevelopment, isFalse);
    expect(prod.apiBaseUrl.toString(), 'https://api.example.uz/api/v1');
  });

  test('unknown environment and invalid URLs are refused', () {
    expect(
      () => AppConfig.resolve(env: 'prod', apiBaseUrl: '', mapTileUrl: '', isWeb: false),
      throwsA(isA<ConfigException>()),
    );
    expect(
      () => AppConfig.resolve(env: 'development', apiBaseUrl: 'not a url', mapTileUrl: '', isWeb: false),
      throwsA(isA<ConfigException>()),
    );
  });
}
