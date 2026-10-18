import 'package:flutter/foundation.dart';

import '../../../core/errors/api_exception.dart';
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

  /// [login] is a phone (any common format) or an e-mail. A Super Admin
  /// with two-factor authentication gets a challenge instead of a token
  /// (Phase 16b): refused here, no token exists (Phase 16c).
  Future<AuthResult> login({required String login, required String password}) async {
    final data = await _api.post(
      'auth/login',
      anonymous: true,
      body: {
        'login': login.contains('@') ? login.trim() : (UzPhone.toE164(login) ?? login.trim()),
        'password': password,
        'device_name': deviceName,
      },
    );
    if (data.containsKey('two_factor')) {
      throw const ApiException(ApiErrorKind.forbidden, statusCode: 202, code: ApiException.twoFactorChallenge);
    }

    return AuthResult.fromJson(data);
  }

  Future<AppUser> me() async => AppUser.fromJson((await _api.get('auth/me'))['user'] as Map<String, dynamic>);

  Future<void> logout() => _api.post('auth/logout');

  Future<void> changePassword({required String current, required String password, required String confirmation}) =>
      _api.post(
        'auth/change-password',
        body: {'current_password': current, 'password': password, 'password_confirmation': confirmation},
      );
}
