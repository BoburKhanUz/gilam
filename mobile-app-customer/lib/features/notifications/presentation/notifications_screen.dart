import 'package:carpet_mobile_core/notifications/stored_notification.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../orders/data/order_models.dart';
import '../application/notification_providers.dart';

/// My notifications (Phase 13): stored on the server with their read state;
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
        // Opened with push (Home bell, Profile): the back arrow. Opened
        // directly with nothing underneath: a way home instead of a dead end.
        leading: context.canPop()
            ? null
            : IconButton(
                tooltip: l.navHome,
                icon: const Icon(Icons.home_outlined),
                onPressed: () => context.go(Routes.home),
              ),
        title: Text(l.navNotifications),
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
                            if (n.orderId != null) context.go(Routes.order(n.orderId!));
                          },
                        ),
                ),
        ),
      ),
    );
  }
}

class NotificationTile extends StatelessWidget {
  const NotificationTile({super.key, required this.notification, required this.onTap});

  final StoredNotification notification;
  final VoidCallback onTap;

  OrderStatus? get _status {
    final status = notification.data['status'];

    return status == null ? null : OrderStatus.of(status);
  }

  /// Text from the type and its parameters (D7), in the app's language.
  String _text(BuildContext context) {
    final l = context.l10n;
    final n = notification;
    final amount = n.amount == null ? '' : context.money(n.amount!);

    return switch (n.type) {
      'order.final_priced' => l.notifFinalPriced(amount),
      'payment.received' => l.notifPaymentReceived(amount),
      _ when _status != null && n.type.startsWith('order.') => l.notifStatus(context.statusLabel(_status!)),
      _ => l.notifUnknown,
    };
  }

  @override
  Widget build(BuildContext context) {
    final n = notification;
    final unread = !n.isRead;
    final attention = n.type == 'order.final_priced';
    final status = _status;

    return ListTile(
      onTap: onTap,
      tileColor: unread ? context.colors.primaryContainer.withValues(alpha: 0.25) : null,
      leading: CircleAvatar(
        backgroundColor: attention
            ? AppColors.attention.withValues(alpha: 0.15)
            : context.colors.surfaceContainerHighest,
        child: Icon(
          attention
              ? Icons.price_check_rounded
              : n.type == 'payment.received'
              ? Icons.payments_outlined
              : status == null
              ? Icons.notifications_outlined
              : StatusBadge.iconOf(status),
          color: attention ? AppColors.attention : context.colors.primary,
        ),
      ),
      title: Text(_text(context), style: TextStyle(fontWeight: unread ? FontWeight.w700 : FontWeight.w500)),
      subtitle: Text(
        [
          [n.orderNumber, n.factoryName].whereType<String>().join(' · '),
          if (n.reason != null) context.l10n.cancellationReason(n.reason!),
          context.dateTime(n.createdAt),
        ].where((line) => line.isNotEmpty).join('\n'),
      ),
      isThreeLine: true,
      trailing: unread
          ? Semantics(
              label: context.l10n.unreadLabel,
              child: Icon(Icons.circle, size: 10, color: context.colors.primary),
            )
          : null,
    );
  }
}
