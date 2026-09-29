import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/models/enums.dart';
import '../../../shared/models/report_period.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../../factory/application/factory_providers.dart';
import '../../notifications/presentation/notification_bell.dart';
import '../../orders/application/order_providers.dart';
import '../../orders/data/order_models.dart';
import '../../orders/data/order_repository.dart';

/// Today's work: the server's work queue and status counts (`orders.view`),
/// today's money only with `reports.view`, and quick actions. Every number
/// comes from the backend — nothing is counted or summed on the device.
class HomeScreen extends ConsumerWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final session = ref.watch(sessionProvider).value;
    final org = ref.watch(orgContextProvider);
    final canOrders = org.can(Perm.ordersView);
    final canCreateOrder = org.canAll([Perm.ordersCreate, Perm.customersView]);
    final canCreateCustomer = org.can(Perm.customersCreate);
    final hasAnything = org.permissions.isNotEmpty;

    Future<void> refresh() async {
      await ref.read(sessionProvider.notifier).refreshContext();
      ref.invalidate(orderSummaryProvider);
      ref.invalidate(dashboardProvider);
    }

    return Scaffold(
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(org.factoryName, maxLines: 1, overflow: TextOverflow.ellipsis),
            if (session?.user != null)
              Text(
                '${session!.user!.name} · ${org.isOwner ? l.roleOwner : l.roleEmployee}',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
              ),
          ],
        ),
        actions: const [NotificationBell()],
      ),
      body: RefreshIndicator(
        onRefresh: refresh,
        child: ListView(
          padding: const EdgeInsets.only(bottom: Gaps.xxl),
          children: [
            if (org.factoryStatus == 'suspended')
              _Notice(icon: Icons.block_rounded, text: l.factorySuspended, color: context.colors.errorContainer),
            if (!hasAnything)
              Padding(
                padding: const EdgeInsets.only(top: Gaps.xxl),
                child: MessageView(
                  icon: Icons.lock_outline_rounded,
                  title: l.noPermissionsTitle,
                  message: l.noPermissionsHint,
                ),
              ),
            if (canCreateOrder || canCreateCustomer)
              Padding(
                padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, 0),
                child: LayoutBuilder(
                  builder: (context, constraints) {
                    final buttons = [
                      if (canCreateOrder)
                        FilledButton.icon(
                          onPressed: () => context.push(Routes.newOrder),
                          icon: const Icon(Icons.add_rounded),
                          label: Text(l.newOrder),
                        ),
                      if (canCreateCustomer)
                        OutlinedButton.icon(
                          onPressed: () => context.push(Routes.newCustomer),
                          icon: const Icon(Icons.person_add_alt_rounded),
                          label: Text(l.newCustomer),
                        ),
                    ];
                    // Side by side only when both labels fit; stacked otherwise.
                    if (buttons.length == 1 || constraints.maxWidth < 440) {
                      return Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          for (final b in buttons)
                            Padding(
                              padding: const EdgeInsets.only(bottom: Gaps.s),
                              child: b,
                            ),
                        ],
                      );
                    }

                    return Row(
                      children: [
                        Expanded(child: buttons[0]),
                        const SizedBox(width: Gaps.m),
                        Expanded(child: buttons[1]),
                      ],
                    );
                  },
                ),
              ),
            if (canOrders) const _WorkQueue(),
            if (org.can(Perm.reportsView)) const _TodayMoney(),
          ],
        ),
      ),
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice({required this.icon, required this.text, required this.color});

  final IconData icon;
  final String text;
  final Color color;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, 0),
    child: Card(
      color: color,
      child: Padding(
        padding: const EdgeInsets.all(Gaps.m),
        child: Row(
          children: [
            Icon(icon),
            const SizedBox(width: Gaps.m),
            Expanded(child: Text(text)),
          ],
        ),
      ),
    ),
  );
}

class _WorkQueue extends ConsumerWidget {
  const _WorkQueue();

  static const _openStatuses = [
    OrderStatus.pending,
    OrderStatus.accepted,
    OrderStatus.pickup,
    OrderStatus.received,
    OrderStatus.measuring,
    OrderStatus.washing,
    OrderStatus.drying,
    OrderStatus.ready,
    OrderStatus.delivering,
  ];

  void _open(BuildContext context, WidgetRef ref, OrderFilter filter) {
    ref.read(orderFilterProvider.notifier).set(filter);
    context.go(Routes.orders);
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final summary = ref.watch(orderSummaryProvider);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle(l.workQueue),
        if (summary.value?.isStale ?? false) const StaleBanner(),
        AsyncBody(
          value: summary,
          onRetry: () => ref.invalidate(orderSummaryProvider),
          loading: const Padding(padding: EdgeInsets.all(Gaps.l), child: SkeletonBox(height: 180)),
          data: (loaded) {
            final OrderSummaryCounts counts = loaded.value;
            final tiles = Attention.values.where((a) => counts.count(a) > 0).toList();

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (tiles.isEmpty)
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
                    child: Card(
                      child: ListTile(
                        leading: const Icon(Icons.check_circle_outline_rounded, color: AppColors.success),
                        title: Text(l.workQueueEmpty),
                      ),
                    ),
                  ),
                for (final a in tiles)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.s),
                    child: Card(
                      child: ListTile(
                        key: Key('attention-${a.wire}'),
                        leading: Icon(_iconOf(a), color: a == Attention.needsAcceptance ? AppColors.attention : null),
                        title: Text(context.attentionLabel(a)),
                        trailing: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              '${counts.count(a)}',
                              style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
                            ),
                            const Icon(Icons.chevron_right_rounded),
                          ],
                        ),
                        onTap: () => _open(context, ref, OrderFilter(attention: a)),
                      ),
                    ),
                  ),
                SectionTitle(l.byStatus),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
                  child: Wrap(
                    spacing: Gaps.s,
                    runSpacing: Gaps.s,
                    children: [
                      for (final s in _openStatuses)
                        ActionChip(
                          avatar: Icon(StatusBadge.iconOf(s), size: 18),
                          label: Text('${context.statusLabel(s)}: ${counts.byStatus[s] ?? 0}'),
                          onPressed: () => _open(context, ref, OrderFilter(status: s)),
                        ),
                    ],
                  ),
                ),
              ],
            );
          },
        ),
      ],
    );
  }

  static IconData _iconOf(Attention a) => switch (a) {
    Attention.needsAcceptance => Icons.fiber_new_outlined,
    Attention.needsMeasurement => Icons.straighten_rounded,
    Attention.awaitingCustomerConfirmation => Icons.hourglass_top_rounded,
    Attention.readyToWash => Icons.local_laundry_service_outlined,
    Attention.readyForDelivery => Icons.delivery_dining_outlined,
    Attention.readyForCollection => Icons.inventory_2_outlined,
    Attention.outstandingBalance => Icons.account_balance_wallet_outlined,
  };
}

class _TodayMoney extends ConsumerWidget {
  const _TodayMoney();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final dashboard = ref.watch(dashboardProvider(const PeriodQuery.today()));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle(
          l.today,
          trailing: TextButton(onPressed: () => context.push(Routes.report), child: Text(l.report)),
        ),
        AsyncBody(
          value: dashboard,
          onRetry: () => ref.invalidate(dashboardProvider),
          loading: const Padding(padding: EdgeInsets.all(Gaps.l), child: SkeletonBox(height: 120)),
          data: (d) => Padding(
            padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
            child: Card(
              child: Padding(
                padding: const EdgeInsets.all(Gaps.l),
                child: Column(
                  children: [
                    AmountRow(label: l.cashCollected, amount: context.money(d.cashCollected)),
                    AmountRow(label: l.netCash, amount: context.money(d.netCash), emphasize: true),
                    AmountRow(
                      label: l.receivables,
                      caption: l.ordersWithBalance(d.ordersWithBalance),
                      amount: context.money(d.outstanding),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }
}
