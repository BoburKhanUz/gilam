import 'dart:async';

import 'package:flutter/foundation.dart';

import '../notifications/notification_api.dart';
import 'push_messaging.dart';

/// Registers this device's push token for the signed-in session (D17):
/// after sign-in (asking for permission then) and on every app start with a
/// session, again when the token rotates or the language changes; removed
/// before sign-out. Push is best-effort: nothing here ever blocks or fails
/// the sign-in, the sign-out or the app.
class PushRegistrar {
  PushRegistrar({required this._api, required this._messaging, required this._locale, String? platform})
    : _platform = platform ?? (defaultTargetPlatform == TargetPlatform.iOS ? 'ios' : 'android');

  final NotificationApi _api;
  final PushMessaging _messaging;
  final String Function() _locale;
  final String _platform;

  StreamSubscription<String>? _refreshes;
  String? _registered;

  /// The token the server knows for this session (never logged or shown).
  @visibleForTesting
  String? get registeredToken => _registered;

  Future<void> start() async {
    try {
      if (!await _messaging.initialize()) return;
      if (!await _messaging.requestPermission()) return;
      final token = await _messaging.token();
      if (token == null || token.isEmpty) return;
      await _register(token);
      _refreshes ??= _messaging.tokenRefreshes.listen((t) => unawaited(_register(t)));
    } on Object catch (e) {
      debugPrint('Push registration skipped: $e');
    }
  }

  /// The app language changed: push texts follow it.
  Future<void> localeChanged() async {
    final token = _registered;
    if (token != null) await _register(token);
  }

  /// Before sign-out, while the session is still valid. The server also
  /// removes the session's devices when the session ends.
  Future<void> stop() async {
    _stopListening();
    final token = _registered;
    _registered = null;
    if (token == null) return;
    try {
      await _api.removeDevice(token);
      await _messaging.deleteToken();
    } on Object catch (e) {
      debugPrint('Push token removal skipped: $e');
    }
  }

  /// The session already ended on the server (401), which removed its
  /// devices: only the local state goes.
  Future<void> forget() async {
    _stopListening();
    _registered = null;
  }

  /// Not awaited: a subscription cancels at once, and sign-out must not
  /// wait on the stream's zone.
  void _stopListening() {
    unawaited(_refreshes?.cancel());
    _refreshes = null;
  }

  Future<void> _register(String token) async {
    try {
      await _api.registerDevice(token: token, platform: _platform, locale: _locale());
      _registered = token;
    } on Object catch (e) {
      debugPrint('Push registration failed: $e');
    }
  }
}
