import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/providers.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../orders/data/order_models.dart';
import '../application/notification_providers.dart';
import '../data/notification_models.dart';

/// The activity feed of my orders (G4). Unread = newer than this device's
/// last-seen marker; push arrives in Phase 13.
class NotificationsScreen extends ConsumerStatefulWidget {
  const NotificationsScreen({super.key});

  @override
  ConsumerState<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends ConsumerState<NotificationsScreen> {
  /// The marker before this load: items newer than it are highlighted.
  int? _lastSeenOnOpen;

  @override
  void initState() {
    super.initState();
    // Every (re)load of the feed marks what it shows as seen (the tab stays alive in the shell).
    ref.listenManual(notificationsProvider, (previous, next) {
      if (!next.hasValue || next.isLoading || previous?.value == next.value) return;
      setState(() => _lastSeenOnOpen = ref.read(localStoreProvider).lastSeenNotificationId);
      ref.read(notificationsProvider.notifier).markAllSeen();
    }, fireImmediately: true);
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final value = ref.watch(notificationsProvider);

    return Scaffold(
      appBar: AppBar(title: Text(l.navNotifications)),
      body: AsyncBody(
        value: value,
        onRetry: () => ref.invalidate(notificationsProvider),
        data: (page) => RefreshIndicator(
          onRefresh: () async => ref.invalidate(notificationsProvider),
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
                          unread: page.items[i].id > (_lastSeenOnOpen ?? 0),
                          onTap: () => context.go(Routes.order(page.items[i].orderId)),
                        ),
                ),
        ),
      ),
    );
  }
}

class NotificationTile extends StatelessWidget {
  const NotificationTile({super.key, required this.notification, required this.unread, required this.onTap});

  final AppNotification notification;
  final bool unread;
  final VoidCallback onTap;

  String _text(BuildContext context) {
    final l = context.l10n;
    final n = notification;

    return switch (n.event) {
      'created' => l.notifCreated,
      'final_priced' => l.notifFinalPriced(n.finalTotal == null ? '' : context.money(n.finalTotal!)),
      'final_price_confirmed' => l.notifConfirmed,
      'final_price_declined' => l.notifDeclined,
      _ => l.notifStatus(context.statusLabel(n.status)),
    };
  }

  @override
  Widget build(BuildContext context) {
    final n = notification;
    final attention = n.event == 'final_priced';

    return ListTile(
      onTap: onTap,
      tileColor: unread ? context.colors.primaryContainer.withValues(alpha: 0.25) : null,
      leading: CircleAvatar(
        backgroundColor: attention
            ? AppColors.attention.withValues(alpha: 0.15)
            : context.colors.surfaceContainerHighest,
        child: Icon(
          attention ? Icons.price_check_rounded : StatusBadge.iconOf(n.status),
          color: attention ? AppColors.attention : context.colors.primary,
        ),
      ),
      title: Text(_text(context), style: TextStyle(fontWeight: unread ? FontWeight.w700 : FontWeight.w500)),
      subtitle: Text(
        [
          '${n.orderNumber} · ${n.factoryName}',
          if (n.reason != null && (n.status == OrderStatus.cancelled || n.status == OrderStatus.rejected))
            context.l10n.cancellationReason(n.reason!),
          context.dateTime(n.at),
        ].join('\n'),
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
