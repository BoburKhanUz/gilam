import 'package:flutter/foundation.dart';

import '../../../core/network/api_client.dart';
import '../../../core/utils/uz_phone.dart';
import 'auth_models.dart';

/// `auth/*` (docs/api/v1/auth.md).
class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  static String get deviceName => 'Customer app (${kIsWeb ? 'web' : defaultTargetPlatform.name})';

  Future<AuthResult> register({
    required String name,
    required String phone,
    String? email,
    required String password,
    required String passwordConfirmation,
  }) async => AuthResult.fromJson(
    await _api.post(
      'auth/register',
      anonymous: true,
      body: {
        'name': name.trim(),
        'phone': UzPhone.toE164(phone) ?? phone,
        if (email != null && email.trim().isNotEmpty) 'email': email.trim(),
        'password': password,
        'password_confirmation': passwordConfirmation,
        'device_name': deviceName,
      },
    ),
  );

  /// [login] is a phone (any common format) or an e-mail.
  Future<AuthResult> login({required String login, required String password}) async => AuthResult.fromJson(
    await _api.post(
      'auth/login',
      anonymous: true,
      body: {
        'login': login.contains('@') ? login.trim() : (UzPhone.toE164(login) ?? login.trim()),
        'password': password,
        'device_name': deviceName,
      },
    ),
  );

  Future<AppUser> me() async => AppUser.fromJson((await _api.get('auth/me'))['user'] as Map<String, dynamic>);

  Future<void> logout() => _api.post('auth/logout');

  Future<void> changePassword({required String current, required String password, required String confirmation}) =>
      _api.post(
        'auth/change-password',
        body: {'current_password': current, 'password': password, 'password_confirmation': confirmation},
      );
}
