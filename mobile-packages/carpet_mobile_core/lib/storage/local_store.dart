import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

/// Non-secret, per-device data: the read-only cache (first pages, profile,
/// context …) and the chosen language. Never tokens or passwords.
class LocalStore {
  LocalStore(this._prefs);

  final SharedPreferences _prefs;
  static const _cachePrefix = 'cache.';

  String? get languageCode => _prefs.getString('settings.language');
  Future<void> setLanguageCode(String code) => _prefs.setString('settings.language', code);

  /// Cached JSON with the time it was stored.
  CachedJson? readCache(String key) {
    final raw = _prefs.getString('$_cachePrefix$key');
    if (raw == null) return null;
    try {
      final decoded = jsonDecode(raw) as Map<String, dynamic>;

      return CachedJson(decoded['value'], DateTime.parse(decoded['stored_at'] as String));
    } on Object {
      return null;
    }
  }

  Future<void> writeCache(String key, Object? value) => _prefs.setString(
    '$_cachePrefix$key',
    jsonEncode({'value': value, 'stored_at': DateTime.now().toUtc().toIso8601String()}),
  );

  /// Everything personal goes on sign-out; the language choice stays.
  Future<void> clearPersonalData() async {
    for (final key in _prefs.getKeys().where((k) => k.startsWith(_cachePrefix)).toList()) {
      await _prefs.remove(key);
    }
    // Pre-Phase 13 device-local unread marker (read state is on the server now).
    await _prefs.remove('notifications.last_seen_id');
  }
}

class CachedJson {
  const CachedJson(this.value, this.storedAt);

  final Object? value;
  final DateTime storedAt;
}
