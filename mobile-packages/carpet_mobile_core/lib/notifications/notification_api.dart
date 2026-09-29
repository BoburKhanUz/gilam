import '../network/api_client.dart';
import '../network/api_page.dart';
import 'stored_notification.dart';

/// A page of notifications with the user's unread count.
class NotificationPage {
  const NotificationPage(this.page, this.unreadCount);

  final ApiPage<StoredNotification> page;
  final int unreadCount;
}

/// `notifications` and `devices` (Phase 13) — the same for customers, owners
/// and employees: the server decides what each user receives.
class NotificationApi {
  NotificationApi(this._api);

  final ApiClient _api;

  Future<NotificationPage> page({int page = 1, int perPage = 30}) async {
    final result = await _api.getPage(
      'notifications',
      StoredNotification.fromJson,
      query: {'page': page, 'per_page': perPage},
    );

    return NotificationPage(result, (result.extra['unread_count'] as num?)?.toInt() ?? 0);
  }

  Future<int> unreadCount() async => ((await _api.get('notifications/unread-count'))['unread_count'] as num).toInt();

  /// Returns the unread count after marking.
  Future<int> markRead(String id) async =>
      ((await _api.post('notifications/$id/read'))['unread_count'] as num?)?.toInt() ?? 0;

  Future<void> markAllRead() => _api.post('notifications/read-all');

  /// Binds this device's push token to the current session (and user).
  Future<void> registerDevice({required String token, required String platform, required String locale}) =>
      _api.post('devices', body: {'token': token, 'platform': platform, 'locale': locale});

  Future<void> removeDevice(String token) => _api.delete('devices', body: {'token': token});
}
