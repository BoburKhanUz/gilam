import 'dart:async';

import 'package:carpet_mobile_core/push/push_messaging.dart';

/// A device with push available: tests allow / deny permission, rotate the
/// token and deliver foreground messages or taps.
class FakePushMessaging implements PushMessaging {
  FakePushMessaging({
    this.available = true,
    this.allowed = true,
    this.currentToken = 'fcm-test-token-0001',
    this.initial,
  });

  final bool available;
  bool allowed;
  String? currentToken;
  PushData? initial;
  int permissionRequests = 0;
  int deletions = 0;
  final _refreshes = StreamController<String>.broadcast();
  final _foreground = StreamController<PushData>.broadcast();
  final _opened = StreamController<PushData>.broadcast();

  void rotate(String token) => _refreshes.add(currentToken = token);
  void receive(Map<String, String> data) => _foreground.add(PushData(data));
  void tap(Map<String, String> data) => _opened.add(PushData(data));

  @override
  Future<bool> initialize() async => available;

  @override
  Future<bool> requestPermission() async {
    permissionRequests++;

    return allowed;
  }

  @override
  Future<String?> token() async => currentToken;

  @override
  Stream<String> get tokenRefreshes => _refreshes.stream;

  @override
  Stream<PushData> get foregroundMessages => _foreground.stream;

  @override
  Stream<PushData> get openedMessages => _opened.stream;

  @override
  Future<PushData?> initialMessage() async {
    final message = initial;
    initial = null;

    return message;
  }

  @override
  Future<void> deleteToken() async => deletions++;
}
