import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_page.dart';
import '../../../core/providers.dart';
import '../../../shared/models/paged.dart';
import '../data/notification_models.dart';
import '../data/notification_repository.dart';

final notificationRepositoryProvider = Provider((ref) => NotificationRepository(ref.watch(apiClientProvider)));

class NotificationsController extends AsyncNotifier<Paged<AppNotification>> with PagedLoading<AppNotification> {
  @override
  Future<Paged<AppNotification>> build() async {
    final page = await ref.watch(notificationRepositoryProvider).page();

    return Paged(items: page.items, page: 1, hasMore: page.hasMore);
  }

  @override
  Future<ApiPage<AppNotification>> fetchPage(int page) => ref.read(notificationRepositoryProvider).page(page: page);

  /// Opening the feed marks everything up to the newest event as seen (device-local).
  Future<void> markAllSeen() async {
    final newest = state.value?.items.firstOrNull?.id;
    if (newest == null) return;
    final store = ref.read(localStoreProvider);
    if (newest > store.lastSeenNotificationId) await store.setLastSeenNotificationId(newest);
    ref.invalidate(unreadCountProvider);
  }
}

final notificationsProvider = AsyncNotifierProvider.autoDispose<NotificationsController, Paged<AppNotification>>(
  NotificationsController.new,
);

/// Events newer than this device's last-seen marker (first page only).
final unreadCountProvider = FutureProvider.autoDispose<int>((ref) async {
  final page = await ref.watch(notificationRepositoryProvider).page();
  final lastSeen = ref.read(localStoreProvider).lastSeenNotificationId;

  return page.items.where((n) => n.id > lastSeen).length;
});
