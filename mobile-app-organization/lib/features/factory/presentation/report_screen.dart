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
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../../orders/application/order_providers.dart';
import '../../orders/data/order_repository.dart';
import '../application/factory_providers.dart';
import '../../subscription/application/subscription_providers.dart';
import '../../subscription/data/subscription_models.dart';
import '../../subscription/data/subscription_repository.dart';
import '../../subscription/presentation/export_button.dart';

/// Hisobot (`reports.view`): the server's dashboard for a server-resolved
/// period. Every figure has one backend definition (FACTORY_MANAGEMENT.md
/// §6, FINANCE_ANALYTICS.md §9); the app only formats them.
class ReportScreen extends ConsumerStatefulWidget {
  const ReportScreen({super.key});

  @override
  ConsumerState<ReportScreen> createState() => _ReportScreenState();
}

class _ReportScreenState extends ConsumerState<ReportScreen> {
  var _query = const PeriodQuery.today();
  ReportPeriod? _shown;

  void _openOrders(PaymentState state) {
    ref.read(orderFilterProvider.notifier).set(OrderFilter(paymentState: state));
    context.go(Routes.orders);
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final org = ref.watch(orgContextProvider);
    final dashboard = ref.watch(dashboardProvider(_query));
    if (dashboard.hasValue) _shown = dashboard.value!.period;
    // A refused period (e.g. not in the plan) has no server period to show or step from.
    if (dashboard.hasError && !dashboard.isLoading) _shown = null;
    final canOrders = org.can(Perm.ordersView);

    return Scaffold(
      appBar: AppBar(
        title: Text(l.report),
        actions: [ExportButton(kind: ExportKind.report, query: () => _query.toQuery())],
      ),
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(dashboardProvider(_query));
          await ref.read(dashboardProvider(_query).future);
        },
        child: ListView(
          padding: const EdgeInsets.only(bottom: Gaps.xxl),
          children: [
            PeriodSelector(
              query: _query,
              resolved: _shown,
              onChanged: (q) => setState(() => _query = q),
              locked: ref.watch(subscriptionSummaryProvider).allows(PlanFeature.advancedReports)
                  ? const {}
                  : const {PeriodType.quarter, PeriodType.year},
            ),
            AsyncBody(
              value: dashboard,
              onRetry: () => ref.invalidate(dashboardProvider(_query)),
              data: (d) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  SectionTitle(l.moneySection),
                  ReportCard(
                    rows: [
                      AmountRow(label: l.cashCollected, amount: context.money(d.cashCollected)),
                      AmountRow(label: l.refunds, amount: context.money(-d.refunds)),
                      AmountRow(label: l.netCash, amount: context.money(d.netCash), emphasize: true),
                      AmountRow(label: l.expenses, amount: context.money(-d.expenses)),
                      AmountRow(
                        label: l.operatingResult,
                        caption: l.operatingResultHint,
                        amount: context.money(d.operatingResult),
                        emphasize: true,
                        color: d.operatingResult < 0 ? context.colors.error : null,
                      ),
                    ],
                  ),
                  SectionTitle(l.byPaymentMethod),
                  ReportCard(
                    rows: [
                      for (final m in d.byMethod)
                        AmountRow(
                          key: Key('method-${m.method.wire}'),
                          label: context.methodLabel(m.method),
                          caption: m.refunds > 0
                              ? l.collectedAndRefunded(context.money(m.collected), context.money(m.refunds))
                              : null,
                          amount: context.money(m.net),
                        ),
                    ],
                  ),
                  SectionTitle(
                    l.expensesByCategory,
                    trailing: org.can(Perm.expensesView)
                        ? TextButton(onPressed: () => context.push(Routes.expenses), child: Text(l.expenses))
                        : null,
                  ),
                  ReportCard(
                    rows: [
                      if (d.expensesByCategory.isEmpty)
                        Text(l.noExpensesInPeriod, style: TextStyle(color: context.colors.onSurfaceVariant)),
                      for (final c in d.expensesByCategory)
                        AmountRow(
                          label: context.categoryLabel(c.category),
                          caption: l.entriesCount(c.count),
                          amount: context.money(c.amount),
                        ),
                    ],
                  ),
                  SectionTitle(l.navOrders),
                  ReportCard(
                    rows: [
                      AmountRow(label: l.ordersCreated, amount: '${d.ordersCreated}'),
                      AmountRow(label: l.ordersCompleted, amount: '${d.ordersCompleted}'),
                      AmountRow(label: l.ordersCancelled, amount: '${d.ordersCancelled}'),
                      AmountRow(label: l.billedValue, amount: context.money(d.billedOrderValue)),
                      AmountRow(
                        label: l.averageOrder,
                        amount: d.averageOrderValue == null ? '—' : context.money(d.averageOrderValue!),
                      ),
                    ],
                  ),
                  SectionTitle(l.receivables),
                  ReportCard(
                    rows: [
                      AmountRow(
                        label: l.receivables,
                        caption: '${l.ordersWithBalance(d.ordersWithBalance)} · ${l.pointInTime}',
                        amount: context.money(d.outstanding),
                        color: d.outstanding > 0 ? AppColors.attention : null,
                      ),
                      if (canOrders && d.outstanding > 0)
                        Wrap(
                          spacing: Gaps.s,
                          children: [
                            TextButton(
                              key: const Key('drill-unpaid'),
                              onPressed: () => _openOrders(PaymentState.unpaid),
                              child: Text(l.paymentUnpaid),
                            ),
                            TextButton(
                              key: const Key('drill-partial'),
                              onPressed: () => _openOrders(PaymentState.partiallyPaid),
                              child: Text(l.paymentPartial),
                            ),
                          ],
                        ),
                    ],
                  ),
                  SectionTitle(l.creditsToRefund),
                  ReportCard(
                    rows: [
                      AmountRow(
                        label: l.creditsToRefund,
                        caption: '${l.ordersWithBalance(d.ordersWithCredit)} · ${l.pointInTime}',
                        amount: context.money(d.creditsOutstanding),
                        color: d.creditsOutstanding > 0 ? AppColors.attention : null,
                      ),
                      if (canOrders && d.creditsOutstanding > 0)
                        Align(
                          alignment: Alignment.centerLeft,
                          child: TextButton(
                            key: const Key('drill-overpaid'),
                            onPressed: () => _openOrders(PaymentState.overpaid),
                            child: Text(l.showOrders),
                          ),
                        ),
                    ],
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// A padded card of report rows.
class ReportCard extends StatelessWidget {
  const ReportCard({super.key, required this.rows});

  final List<Widget> rows;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
    child: Card(
      child: Padding(
        padding: const EdgeInsets.all(Gaps.l),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows),
      ),
    ),
  );
}
