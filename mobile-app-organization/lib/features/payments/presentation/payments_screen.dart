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
import '../../../shared/widgets/period_selector.dart';
import '../../../shared/widgets/select_button.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../../orders/application/order_providers.dart';
import '../../orders/data/order_repository.dart';
import '../../orders/presentation/order_card.dart';
import '../application/payment_providers.dart';
import '../../subscription/data/subscription_repository.dart';
import '../../subscription/presentation/export_button.dart';

/// To‘lovlar: the journal of received money (`payments.view`) and, with
/// `orders.view`, the orders with money due now. Payments are recorded on
/// the order (its remaining amount is the server's).
class PaymentsScreen extends ConsumerWidget {
  const PaymentsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final canOrders = ref.watch(orgContextProvider).can(Perm.ordersView);

    return DefaultTabController(
      length: canOrders ? 2 : 1,
      child: Scaffold(
        appBar: AppBar(
          title: Text(l.navPayments),
          bottom: TabBar(
            tabs: [
              Tab(text: l.journal),
              if (canOrders) Tab(text: l.dueNow),
            ],
          ),
        ),
        body: TabBarView(children: [const _Journal(), if (canOrders) const _Outstanding()]),
      ),
    );
  }
}

class _Journal extends ConsumerStatefulWidget {
  const _Journal();

  @override
  ConsumerState<_Journal> createState() => _JournalState();
}

class _JournalState extends ConsumerState<_Journal> {
  var _filter = const JournalFilter();
  ReportPeriod? _shown;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final journal = ref.watch(journalProvider(_filter));
    final notifier = ref.read(journalProvider(_filter).notifier);
    final totals = notifier.totals;
    if (journal.hasValue) _shown = notifier.period;

    return RefreshIndicator(
      onRefresh: () async {
        ref.invalidate(journalProvider(_filter));
        await ref.read(journalProvider(_filter).future);
      },
      child: ListView(
        padding: const EdgeInsets.only(bottom: Gaps.xxl),
        children: [
          PeriodSelector(
            query: _filter.period,
            resolved: _filter.period == null ? null : _shown,
            allTime: true,
            onAllTime: () => setState(() => _filter = _filter.withPeriod(null)),
            onChanged: (q) => setState(() => _filter = _filter.withPeriod(q)),
          ),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
            child: Row(
              children: [
                SelectButton(
                  label: l.allMethods,
                  selected: _filter.method == null,
                  onPressed: () => setState(() => _filter = JournalFilter(period: _filter.period)),
                ),
                for (final m in PaymentMethod.recordable) ...[
                  const SizedBox(width: Gaps.s),
                  SelectButton(
                    label: context.methodLabel(m),
                    selected: _filter.method == m,
                    onPressed: () => setState(() => _filter = JournalFilter(period: _filter.period, method: m)),
                  ),
                ],
              ],
            ),
          ),
          Align(
            alignment: AlignmentDirectional.centerEnd,
            child: Padding(
              padding: const EdgeInsetsDirectional.only(end: Gaps.s),
              child: ExportButton(
                kind: ExportKind.payments,
                query: () => {...?_filter.period?.toQuery(), 'method': _filter.method?.wire},
              ),
            ),
          ),
          AsyncBody(
            value: journal,
            onRetry: () => ref.invalidate(journalProvider(_filter)),
            data: (page) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, 0),
                  child: Card(
                    child: Padding(
                      padding: const EdgeInsets.all(Gaps.l),
                      child: Column(
                        children: [
                          AmountRow(
                            label: l.received,
                            caption: l.paymentsCount(totals.count),
                            amount: context.money(totals.payments),
                          ),
                          if (totals.refunds > 0) AmountRow(label: l.refunds, amount: context.money(-totals.refunds)),
                          AmountRow(
                            label: l.netReceived,
                            amount: context.money(totals.net),
                            emphasize: true,
                            color: AppColors.success,
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
                if (page.items.isEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: Gaps.xl),
                    child: MessageView(icon: Icons.payments_outlined, title: l.paymentsEmpty),
                  ),
                for (final p in page.items)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
                    child: Card(
                      child: ListTile(
                        leading: Icon(p.isRefund ? Icons.undo_rounded : Icons.payments_outlined),
                        title: Text('${p.isRefund ? '−' : ''}${context.money(p.amount)}'),
                        subtitle: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              [?p.customerName, ?p.orderNumber].join(' · '),
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                            ),
                            Text(
                              [
                                context.methodLabel(p.method),
                                if (p.paidAt != null) context.dateTime(p.paidAt!),
                              ].join(' · '),
                            ),
                            if (p.status != 'completed')
                              Padding(
                                padding: const EdgeInsets.only(top: Gaps.xs),
                                child: InfoPill(
                                  icon: Icons.error_outline_rounded,
                                  label: l.paymentNotCompleted,
                                  color: context.colors.error,
                                ),
                              ),
                          ],
                        ),
                        onTap: ref.read(orgContextProvider).can(Perm.ordersView)
                            ? () => context.push(Routes.order(p.orderId))
                            : null,
                      ),
                    ),
                  ),
                if (page.hasMore)
                  LoadMoreFooter(
                    loading: page.loadingMore,
                    error: page.loadMoreError,
                    onLoadMore: () => ref.read(journalProvider(_filter).notifier).loadMore(),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _Outstanding extends ConsumerWidget {
  const _Outstanding();

  static const _filter = OrderFilter(attention: Attention.outstandingBalance);

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final orders = ref.watch(ordersProvider(_filter));

    return RefreshIndicator(
      onRefresh: () async {
        ref.invalidate(ordersProvider(_filter));
        await ref.read(ordersProvider(_filter).future);
      },
      child: AsyncBody(
        value: orders,
        onRetry: () => ref.invalidate(ordersProvider(_filter)),
        data: (page) => page.items.isEmpty
            ? ListView(
                children: [
                  const SizedBox(height: Gaps.xxl),
                  MessageView(icon: Icons.check_circle_outline_rounded, title: l.nothingDue),
                ],
              )
            : ListView.separated(
                padding: const EdgeInsets.all(Gaps.l),
                itemCount: page.items.length + (page.hasMore ? 1 : 0),
                separatorBuilder: (_, _) => const SizedBox(height: Gaps.m),
                itemBuilder: (context, i) => i == page.items.length
                    ? LoadMoreFooter(
                        loading: page.loadingMore,
                        error: page.loadMoreError,
                        onLoadMore: () => ref.read(ordersProvider(_filter).notifier).loadMore(),
                      )
                    : OrderCard(order: page.items[i], onTap: () => context.push(Routes.order(page.items[i].id))),
              ),
      ),
    );
  }
}
