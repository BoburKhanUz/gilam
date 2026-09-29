import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import 'push_messaging.dart';

/// FCM on Android (D1). Firebase reads the app's `google-services.json`,
/// supplied at build time and never committed; without it initialization
/// fails and push stays off. No server credentials live in the app.
class FirebasePushMessaging implements PushMessaging {
  bool _ready = false;

  FirebaseMessaging get _messaging => FirebaseMessaging.instance;

  @override
  Future<bool> initialize() async {
    if (_ready) return true;
    if (kIsWeb) return false;
    try {
      if (Firebase.apps.isEmpty) await Firebase.initializeApp();
      // Foreground messages refresh the app; no system banner (D17).
      await _messaging.setForegroundNotificationPresentationOptions();
      _ready = true;
    } on Object catch (e) {
      debugPrint('Push disabled: Firebase is not configured for this build ($e).');
      _ready = false;
    }

    return _ready;
  }

  @override
  Future<bool> requestPermission() async {
    if (!_ready) return false;
    final settings = await _messaging.requestPermission();

    return settings.authorizationStatus == AuthorizationStatus.authorized ||
        settings.authorizationStatus == AuthorizationStatus.provisional;
  }

  @override
  Future<String?> token() async => _ready ? _messaging.getToken() : null;

  @override
  Stream<String> get tokenRefreshes => _ready ? _messaging.onTokenRefresh : const Stream.empty();

  @override
  Stream<PushData> get foregroundMessages => _ready ? FirebaseMessaging.onMessage.map(_data) : const Stream.empty();

  @override
  Stream<PushData> get openedMessages =>
      _ready ? FirebaseMessaging.onMessageOpenedApp.map(_data) : const Stream.empty();

  @override
  Future<PushData?> initialMessage() async {
    if (!_ready) return null;
    final message = await _messaging.getInitialMessage();

    return message == null ? null : _data(message);
  }

  @override
  Future<void> deleteToken() async {
    if (_ready) await _messaging.deleteToken();
  }

  static PushData _data(RemoteMessage message) => PushData({for (final e in message.data.entries) e.key: '${e.value}'});
}
