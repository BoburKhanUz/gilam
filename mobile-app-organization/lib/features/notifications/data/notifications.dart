import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/models/paged.dart';
import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:carpet_mobile_core/notifications/notification_api.dart';
import 'package:carpet_mobile_core/notifications/stored_notification.dart';
import 'package:carpet_mobile_core/push/firebase_push_messaging.dart';
import 'package:carpet_mobile_core/push/push_messaging.dart';
import 'package:carpet_mobile_core/push/push_registrar.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/localization/locale_controller.dart';
import '../../../core/providers.dart';

final notificationApiProvider = Provider((ref) => NotificationApi(ref.watch(apiClientProvider)));

/// FCM when the build carries a Firebase configuration (D1); tests override it.
final pushMessagingProvider = Provider<PushMessaging>((ref) => FirebasePushMessaging());

final pushRegistrarProvider = Provider(
  (ref) => PushRegistrar(
    api: ref.watch(notificationApiProvider),
    messaging: ref.watch(pushMessagingProvider),
    locale: () => ref.read(localeProvider).languageCode,
  ),
);

/// My stored notifications (Phase 13): new app orders and customer actions
/// for staff with `orders.view`, subscription notices for the owner — the
/// server decides; nothing here filters.
class NotificationsController extends AsyncNotifier<Paged<StoredNotification>> with PagedLoading<StoredNotification> {
  @override
  Future<Paged<StoredNotification>> build() async {
    final result = await ref.watch(notificationApiProvider).page();

    return Paged(items: result.page.items, page: 1, hasMore: result.page.hasMore);
  }

  @override
  Future<ApiPage<StoredNotification>> fetchPage(int page) async =>
      (await ref.read(notificationApiProvider).page(page: page)).page;

  /// Opening a notification marks it read (best-effort: navigation never waits for it).
  /// The list is left while the request runs (the tap navigates), so this controller
  /// stays alive until the answer is in and the badge refreshed (FINAL_SYSTEM_CHECK C3).
  Future<void> markRead(StoredNotification notification) async {
    if (notification.isRead) return;
    _replace((n) => n.id == notification.id ? n.markedRead(DateTime.now()) : n);
    final keepAlive = ref.keepAlive();
    try {
      await ref.read(notificationApiProvider).markRead(notification.id);
    } on ApiException {
      // Stays unread on the server; the next refresh shows it again.
    } finally {
      // Rebuilt meanwhile (a refresh): that ref is gone and the refresh reloads the badge.
      if (ref.mounted) ref.invalidate(unreadCountProvider);
      keepAlive.close();
    }
  }

  /// Throws [ApiException] to the caller (shown as a snackbar).
  Future<void> markAllRead() async {
    await ref.read(notificationApiProvider).markAllRead();
    _replace((n) => n.markedRead(DateTime.now()));
    ref.invalidate(unreadCountProvider);
  }

  void _replace(StoredNotification Function(StoredNotification) change) {
    final current = state.value;
    if (current == null) return;
    state = AsyncData(current.copyWith(items: current.items.map(change).toList()));
  }
}

final notificationsProvider = AsyncNotifierProvider.autoDispose<NotificationsController, Paged<StoredNotification>>(
  NotificationsController.new,
);

/// The server's unread count (the bell badge).
final unreadCountProvider = FutureProvider.autoDispose<int>((ref) => ref.watch(notificationApiProvider).unreadCount());
