import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../../orders/application/order_providers.dart';
import '../../orders/data/order_repository.dart';
import '../../orders/presentation/order_sheets.dart';
import '../application/customer_providers.dart';
import '../data/customer_models.dart';

/// One customer: contact, the server's statistics, recent orders and
/// payments; block / unblock with a reason; a new order for them.
class CustomerDetailScreen extends ConsumerStatefulWidget {
  const CustomerDetailScreen({super.key, required this.customerId});

  final int customerId;

  @override
  ConsumerState<CustomerDetailScreen> createState() => _CustomerDetailScreenState();
}

class _CustomerDetailScreenState extends ConsumerState<CustomerDetailScreen> {
  var _busy = false;

  Future<void> _toggleBlock(Customer c) async {
    final l = context.l10n;
    String? reason;
    if (!c.isBlocked) {
      reason = await showReasonSheet(context, title: l.blockCustomer, confirmLabel: l.block);
      if (reason == null) return;
    }
    setState(() => _busy = true);
    try {
      final repository = ref.read(customerRepositoryProvider);
      c.isBlocked ? await repository.unblock(c.id) : await repository.block(c.id, reason!);
      ref.invalidate(customerProvider(c.id));
      ref.invalidate(customersProvider);
      if (mounted) context.showMessage(c.isBlocked ? l.customerUnblocked : l.customerBlockedDone);
    } on Object catch (e) {
      if (mounted) context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final org = ref.watch(orgContextProvider);
    final customer = ref.watch(customerProvider(widget.customerId));
    final c = customer.value;

    return Scaffold(
      appBar: AppBar(
        title: Text(c?.name ?? l.customer, maxLines: 1, overflow: TextOverflow.ellipsis),
        actions: [
          if (c != null && org.can(Perm.customersUpdate))
            IconButton(
              tooltip: l.edit,
              icon: const Icon(Icons.edit_outlined),
              onPressed: () => context.push(Routes.editCustomer(c.id)),
            ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(customerProvider(widget.customerId));
          ref.invalidate(customerStatisticsProvider(widget.customerId));
          ref.invalidate(customerOrdersProvider(widget.customerId));
          ref.invalidate(customerPaymentsProvider(widget.customerId));
          await ref.read(customerProvider(widget.customerId).future);
        },
        child: AsyncBody(
          value: customer,
          onRetry: () => ref.invalidate(customerProvider(widget.customerId)),
          data: (c) => ListView(
            padding: const EdgeInsets.only(bottom: Gaps.xxl),
            children: [
              if (_busy) const LinearProgressIndicator(),
              Padding(
                padding: const EdgeInsets.all(Gaps.l),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(c.name, style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
                    const SizedBox(height: Gaps.s),
                    Wrap(
                      spacing: Gaps.s,
                      runSpacing: Gaps.xs,
                      children: [
                        InfoPill(
                          icon: c.isRegistered ? Icons.smartphone_rounded : Icons.storefront_outlined,
                          label: c.isRegistered ? l.customerRegistered : l.customerWalkIn,
                          color: context.colors.secondary,
                        ),
                        if (c.isBlocked)
                          InfoPill(icon: Icons.block_rounded, label: l.customerBlocked, color: context.colors.error),
                      ],
                    ),
                    if (c.isBlocked && c.blockedReason != null) ...[
                      const SizedBox(height: Gaps.s),
                      Text(l.blockedReason(c.blockedReason!), style: TextStyle(color: context.colors.error)),
                    ],
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
                child: Card(
                  child: Column(
                    children: [
                      ListTile(
                        leading: const Icon(Icons.call_outlined),
                        title: Text(UzPhone.format(c.phone)),
                        onTap: () => launchUrl(Uri(scheme: 'tel', path: c.phone)),
                      ),
                      if (c.email != null)
                        ListTile(leading: const Icon(Icons.alternate_email_rounded), title: Text(c.email!)),
                      if (c.addressLine != null)
                        ListTile(leading: const Icon(Icons.place_outlined), title: Text(c.addressLine!)),
                      if (c.notes != null)
                        ListTile(
                          leading: const Icon(Icons.sticky_note_2_outlined),
                          title: Text(l.internalNote),
                          subtitle: Text(c.notes!),
                        ),
                    ],
                  ),
                ),
              ),
              if (org.canAll([Perm.ordersCreate, Perm.customersView]) && !c.isBlocked)
                Padding(
                  padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, 0),
                  child: FilledButton.icon(
                    onPressed: () => context.push(Routes.newOrderFor(c.id)),
                    icon: const Icon(Icons.add_rounded),
                    label: Text(l.newOrder),
                  ),
                ),
              if (org.can(Perm.customersUpdate))
                Padding(
                  padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
                  child: OutlinedButton.icon(
                    style: c.isBlocked ? null : OutlinedButton.styleFrom(foregroundColor: context.colors.error),
                    onPressed: _busy ? null : () => _toggleBlock(c),
                    icon: Icon(c.isBlocked ? Icons.lock_open_rounded : Icons.block_rounded),
                    label: Text(c.isBlocked ? l.unblock : l.blockCustomer),
                  ),
                ),
              SectionTitle(l.statistics),
              _Statistics(customerId: c.id),
              if (org.can(Perm.ordersView)) ...[
                SectionTitle(
                  l.orderHistory,
                  trailing: TextButton(
                    onPressed: () {
                      ref.read(orderFilterProvider.notifier).set(OrderFilter(customerId: c.id));
                      context.go(Routes.orders);
                    },
                    child: Text(l.seeAll),
                  ),
                ),
                _Orders(customerId: c.id),
              ],
              if (org.can(Perm.paymentsView)) ...[SectionTitle(l.payments), _Payments(customerId: c.id)],
            ],
          ),
        ),
      ),
    );
  }
}

class _Statistics extends ConsumerWidget {
  const _Statistics({required this.customerId});

  final int customerId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;

    return AsyncBody(
      value: ref.watch(customerStatisticsProvider(customerId)),
      onRetry: () => ref.invalidate(customerStatisticsProvider(customerId)),
      loading: const Padding(padding: EdgeInsets.all(Gaps.l), child: SkeletonBox(height: 140)),
      data: (s) => Padding(
        padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
        child: Card(
          child: Padding(
            padding: const EdgeInsets.all(Gaps.l),
            child: Column(
              children: [
                AmountRow(
                  label: l.ordersTotal,
                  caption: l.ordersBreakdown(s.open, s.completed, s.cancelled + s.rejected),
                  amount: '${s.total}',
                ),
                AmountRow(label: l.totalBilled, amount: context.money(s.totalBilled)),
                AmountRow(label: l.totalPaid, amount: context.money(s.totalPaid), color: AppColors.success),
                AmountRow(
                  label: l.debtLabel,
                  amount: context.money(s.outstanding),
                  emphasize: s.outstanding > 0,
                  color: s.outstanding > 0 ? AppColors.attention : null,
                ),
                if (s.averageCompletedOrderValue != null)
                  AmountRow(label: l.averageOrder, amount: context.money(s.averageCompletedOrderValue!)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _Orders extends ConsumerWidget {
  const _Orders({required this.customerId});

  final int customerId;

  @override
  Widget build(BuildContext context, WidgetRef ref) => AsyncBody(
    value: ref.watch(customerOrdersProvider(customerId)),
    onRetry: () => ref.invalidate(customerOrdersProvider(customerId)),
    loading: const Padding(padding: EdgeInsets.all(Gaps.l), child: SkeletonBox(height: 120)),
    data: (page) => Padding(
      padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
      child: page.items.isEmpty
          ? Text(context.l10n.ordersEmpty)
          : Card(
              child: Column(
                children: [
                  for (final o in page.items)
                    ListTile(
                      title: Text(o.orderNumber, maxLines: 1, overflow: TextOverflow.ellipsis),
                      subtitle: Text(
                        [
                          context.statusLabel(o.status),
                          if (o.createdAt != null) context.date(o.createdAt!),
                        ].join(' · '),
                      ),
                      trailing: Text(context.money(o.finalTotal ?? o.estimatedTotal)),
                      onTap: () => context.push(Routes.order(o.id)),
                    ),
                ],
              ),
            ),
    ),
  );
}

class _Payments extends ConsumerWidget {
  const _Payments({required this.customerId});

  final int customerId;

  @override
  Widget build(BuildContext context, WidgetRef ref) => AsyncBody(
    value: ref.watch(customerPaymentsProvider(customerId)),
    onRetry: () => ref.invalidate(customerPaymentsProvider(customerId)),
    loading: const Padding(padding: EdgeInsets.all(Gaps.l), child: SkeletonBox(height: 100)),
    data: (page) => Padding(
      padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
      child: page.items.isEmpty
          ? Text(context.l10n.paymentsEmpty)
          : Card(
              child: Column(
                children: [
                  for (final p in page.items)
                    ListTile(
                      leading: Icon(p.isRefund ? Icons.undo_rounded : Icons.payments_outlined),
                      title: Text('${p.isRefund ? '−' : ''}${context.money(p.amount)}'),
                      subtitle: Text(
                        [
                          ?p.orderNumber,
                          context.methodLabel(p.method),
                          if (p.paidAt != null) context.date(p.paidAt!),
                        ].join(' · '),
                      ),
                    ),
                ],
              ),
            ),
    ),
  );
}
