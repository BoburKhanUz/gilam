/// A push message's data (`notification_id`, `type`, `order_id`): what
/// the app needs to refresh its list or open the right screen.
class PushData {
  const PushData(this.values);

  final Map<String, String> values;

  String? get type => values['type'];
  String? get notificationId => values['notification_id'];
  int? get orderId => int.tryParse(values['order_id'] ?? '');
}

/// The device side of push (Phase 13, D17). [FirebasePushMessaging] when the
/// build carries a Firebase configuration; [DisabledPushMessaging] otherwise
/// (and in tests) — the in-app list and badge work either way.
abstract interface class PushMessaging {
  /// False when push is unavailable (no Firebase configuration, web).
  Future<bool> initialize();

  /// Asks the user (Android 13+ `POST_NOTIFICATIONS`); true when allowed.
  Future<bool> requestPermission();

  Future<String?> token();

  Stream<String> get tokenRefreshes;

  /// Messages received while the app is in the foreground (no system banner).
  Stream<PushData> get foregroundMessages;

  /// Notifications the user tapped while the app was in the background.
  Stream<PushData> get openedMessages;

  /// The notification that launched the app, if any.
  Future<PushData?> initialMessage();

  Future<void> deleteToken();
}

class DisabledPushMessaging implements PushMessaging {
  const DisabledPushMessaging();

  @override
  Future<bool> initialize() async => false;

  @override
  Future<bool> requestPermission() async => false;

  @override
  Future<String?> token() async => null;

  @override
  Stream<String> get tokenRefreshes => const Stream.empty();

  @override
  Stream<PushData> get foregroundMessages => const Stream.empty();

  @override
  Stream<PushData> get openedMessages => const Stream.empty();

  @override
  Future<PushData?> initialMessage() async => null;

  @override
  Future<void> deleteToken() async {}
}
