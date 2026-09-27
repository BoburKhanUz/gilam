import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// A stored session: the Sanctum token and its expiry.
class StoredToken {
  const StoredToken(this.token, this.expiresAt);

  final String token;
  final DateTime? expiresAt;

  bool isExpired(DateTime now) => expiresAt != null && !now.isBefore(expiresAt!);
}

/// Token persistence. The production implementation uses the platform's
/// secure storage (Keystore / Keychain); tests use [MemoryTokenStorage].
abstract class TokenStorage {
  Future<StoredToken?> read();
  Future<void> write(StoredToken token);
  Future<void> clear();
}

class SecureTokenStorage implements TokenStorage {
  SecureTokenStorage([FlutterSecureStorage? storage]) : _storage = storage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _storage;
  static const _tokenKey = 'auth.token';
  static const _expiryKey = 'auth.expires_at';

  @override
  Future<StoredToken?> read() async {
    final token = await _storage.read(key: _tokenKey);
    if (token == null || token.isEmpty) return null;
    final expiry = await _storage.read(key: _expiryKey);

    return StoredToken(token, expiry == null ? null : DateTime.tryParse(expiry));
  }

  @override
  Future<void> write(StoredToken token) async {
    await _storage.write(key: _tokenKey, value: token.token);
    if (token.expiresAt != null) {
      await _storage.write(key: _expiryKey, value: token.expiresAt!.toIso8601String());
    }
  }

  @override
  Future<void> clear() async {
    await _storage.delete(key: _tokenKey);
    await _storage.delete(key: _expiryKey);
  }
}

class MemoryTokenStorage implements TokenStorage {
  StoredToken? value;

  @override
  Future<StoredToken?> read() async => value;

  @override
  Future<void> write(StoredToken token) async => value = token;

  @override
  Future<void> clear() async => value = null;
}
