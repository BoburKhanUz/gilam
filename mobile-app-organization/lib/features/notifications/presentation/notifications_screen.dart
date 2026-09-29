import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/notifications/stored_notification.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../data/notifications.dart';

/// Bildirishnomalar (Phase 13): stored on the server with their read state;
/// the same events arrive as push when the build has Firebase (D17).
class NotificationsScreen extends ConsumerWidget {
  const NotificationsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final value = ref.watch(notificationsProvider);
    final unread = ref.watch(unreadCountProvider).value ?? 0;

    return Scaffold(
      appBar: AppBar(
        title: Text(l.notifications),
        actions: [
          if (unread > 0)
            IconButton(
              tooltip: l.notificationsMarkAllRead,
              icon: const Icon(Icons.done_all_rounded),
              onPressed: () async {
                try {
                  await ref.read(notificationsProvider.notifier).markAllRead();
                } on ApiException catch (e) {
                  if (context.mounted) context.showError(e);
                }
              },
            ),
        ],
      ),
      body: AsyncBody(
        value: value,
        onRetry: () => ref.invalidate(notificationsProvider),
        data: (page) => RefreshIndicator(
          onRefresh: () async {
            ref.invalidate(notificationsProvider);
            ref.invalidate(unreadCountProvider);
          },
          child: page.items.isEmpty
              ? ListView(
                  children: [
                    const SizedBox(height: 80),
                    MessageView(
                      icon: Icons.notifications_none_rounded,
                      title: l.notificationsEmpty,
                      message: l.notificationsHint,
                    ),
                  ],
                )
              : ListView.separated(
                  itemCount: page.items.length + (page.hasMore ? 1 : 0),
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, i) => i == page.items.length
                      ? LoadMoreFooter(
                          loading: page.loadingMore,
                          error: page.loadMoreError,
                          onLoadMore: () => ref.read(notificationsProvider.notifier).loadMore(),
                        )
                      : NotificationTile(
                          notification: page.items[i],
                          onTap: () {
                            final n = page.items[i];
                            ref.read(notificationsProvider.notifier).markRead(n);
                            final route = routeOf(n.type, n.orderId);
                            if (route != null) context.go(route);
                          },
                        ),
                ),
        ),
      ),
    );
  }
}

/// Where a notification (or its push) leads: the order, or the
/// subscription screen. The router's permission guard still applies.
String? routeOf(String? type, int? orderId) {
  if (type == null) return null;
  if (type.startsWith('subscription.')) return Routes.subscription;

  return orderId == null ? null : Routes.order(orderId);
}

class NotificationTile extends StatelessWidget {
  const NotificationTile({super.key, required this.notification, required this.onTap});

  final StoredNotification notification;
  final VoidCallback onTap;

  /// Text from the type and its parameters (D7), in the app's language.
  String _text(BuildContext context) {
    final l = context.l10n;
    final n = notification;
    final date = n.endsAt == null ? '' : context.date(n.endsAt!);

    return switch (n.type) {
      'order.new' => l.activityNewAppOrder,
      'order.price_confirmed' => l.activityCustomerConfirmed,
      'order.price_declined' => l.activityCustomerDeclined,
      'order.cancelled_by_customer' => l.activityCustomerCancelled,
      'subscription.expiring' => l.notifSubscriptionExpiring(n.days ?? 0, date),
      'subscription.expired' => l.notifSubscriptionExpired,
      'subscription.payment_recorded' => l.notifSubscriptionPaid(context.money(n.amount ?? 0), date),
      _ => l.notifUnknown,
    };
  }

  IconData get _icon => switch (notification.type) {
    'order.new' => Icons.add_shopping_cart_rounded,
    'order.price_confirmed' => Icons.price_check_rounded,
    'order.price_declined' || 'order.cancelled_by_customer' => Icons.cancel_outlined,
    'subscription.payment_recorded' => Icons.payments_outlined,
    _ when notification.isSubscription => Icons.workspace_premium_outlined,
    _ => Icons.notifications_outlined,
  };

  @override
  Widget build(BuildContext context) {
    final n = notification;
    final unread = !n.isRead;
    final warning = n.type == 'subscription.expiring' || n.type == 'subscription.expired';

    return ListTile(
      onTap: onTap,
      tileColor: unread ? context.colors.primaryContainer.withValues(alpha: 0.25) : null,
      leading: CircleAvatar(
        backgroundColor: warning ? AppColors.attention.withValues(alpha: 0.15) : context.colors.surfaceContainerHighest,
        child: Icon(_icon, color: warning ? AppColors.attention : context.colors.primary),
      ),
      title: Text(_text(context), style: TextStyle(fontWeight: unread ? FontWeight.w700 : FontWeight.w500)),
      subtitle: Text([if (n.orderNumber != null) n.orderNumber!, context.dateTime(n.createdAt)].join(' · ')),
      trailing: unread
          ? Semantics(
              label: context.l10n.unreadLabel,
              child: Icon(Icons.circle, size: 10, color: context.colors.primary),
            )
          : null,
    );
  }
}
