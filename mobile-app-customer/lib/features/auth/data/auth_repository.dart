import 'package:flutter/foundation.dart';

import '../../../core/network/api_client.dart';
import 'auth_models.dart';

/// `auth/*` (docs/api/v1/auth.md).
class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  static String get deviceName => 'Customer app (${kIsWeb ? 'web' : defaultTargetPlatform.name})';

  /// Sends a code to [phone] (E.164) by SMS, in [locale]
  /// (docs/architecture/SMS_LOGIN.md).
  Future<SmsLogin> startSmsLogin({required String phone, required String locale}) async {
    final data = await _api.post(
      'auth/sms/start',
      anonymous: true,
      body: {'phone': phone, 'locale': locale, 'device_name': deviceName},
    );

    return SmsLogin.fromJson(data['sms_login'] as Map<String, dynamic>);
  }

  Future<AuthResult> verifySmsLogin({required String request, required String code}) async => AuthResult.fromJson(
    await _api.post('auth/sms/verify', anonymous: true, body: {'request': request, 'code': code}),
  );

  /// A sign-in the Telegram bot will send a code for
  /// (docs/architecture/TELEGRAM_LOGIN.md); the bot answers in [locale].
  Future<TelegramLogin> startTelegramLogin({required String locale}) async {
    final data = await _api.post(
      'auth/telegram/start',
      anonymous: true,
      body: {'locale': locale, 'device_name': deviceName},
    );

    return TelegramLogin.fromJson(data['telegram_login'] as Map<String, dynamic>);
  }

  Future<AuthResult> verifyTelegramLogin({required String request, required String code}) async => AuthResult.fromJson(
    await _api.post('auth/telegram/verify', anonymous: true, body: {'request': request, 'code': code}),
  );

  Future<AppUser> me() async => AppUser.fromJson((await _api.get('auth/me'))['user'] as Map<String, dynamic>);

  Future<void> logout() => _api.post('auth/logout');

  Future<void> changePassword({required String current, required String password, required String confirmation}) =>
      _api.post(
        'auth/change-password',
        body: {'current_password': current, 'password': password, 'password_confirmation': confirmation},
      );
}
