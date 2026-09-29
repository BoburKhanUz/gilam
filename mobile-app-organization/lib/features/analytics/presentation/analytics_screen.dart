import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/models/decimal.dart';
import '../../../shared/models/enums.dart';
import '../../../shared/models/report_period.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/period_selector.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../../factory/presentation/report_screen.dart';
import '../application/analytics_providers.dart';
import '../data/analytics_models.dart';
import '../../subscription/application/subscription_providers.dart';
import '../../subscription/data/subscription_models.dart';

/// Tahlil (`analytics.view`): trend, services and customers for a
/// server-resolved period. Every number is the server's; bar lengths are a
/// visual scale of those numbers only.
class AnalyticsScreen extends ConsumerStatefulWidget {
  const AnalyticsScreen({super.key});

  @override
  ConsumerState<AnalyticsScreen> createState() => _AnalyticsScreenState();
}

class _AnalyticsScreenState extends ConsumerState<AnalyticsScreen> {
  var _query = const PeriodQuery(PeriodType.month);
  ReportPeriod? _shown;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    // Phase 11: the plan decides (the server refuses with 403 feature_not_in_plan too).
    if (!ref.watch(subscriptionSummaryProvider).allows(PlanFeature.analytics)) {
      return Scaffold(
        appBar: AppBar(title: Text(l.analytics)),
        body: MessageView(
          key: const Key('feature-unavailable'),
          icon: Icons.lock_outline_rounded,
          title: l.featureUnavailable,
          message: l.featureUnavailableAnalytics,
        ),
      );
    }
    final trend = ref.watch(trendProvider(_query));
    final services = ref.watch(serviceAnalyticsProvider(_query));
    final customers = ref.watch(customerAnalyticsProvider(_query));
    if (trend.hasValue) _shown = trend.value!.period;

    return Scaffold(
      appBar: AppBar(title: Text(l.analytics)),
      body: RefreshIndicator(
        onRefresh: () async {
          ref
            ..invalidate(trendProvider(_query))
            ..invalidate(serviceAnalyticsProvider(_query))
            ..invalidate(customerAnalyticsProvider(_query));
          await ref.read(trendProvider(_query).future);
        },
        child: ListView(
          padding: const EdgeInsets.only(bottom: Gaps.xxl),
          children: [
            PeriodSelector(query: _query, resolved: _shown, onChanged: (q) => setState(() => _query = q)),
            SectionTitle(l.trend),
            AsyncBody(
              value: trend,
              onRetry: () => ref.invalidate(trendProvider(_query)),
              data: (t) => _TrendSection(trend: t),
            ),
            SectionTitle(l.servicesAnalytics),
            AsyncBody(
              value: services,
              onRetry: () => ref.invalidate(serviceAnalyticsProvider(_query)),
              data: (s) => _ServicesSection(report: s),
            ),
            SectionTitle(l.customersAnalytics),
            AsyncBody(
              value: customers,
              onRetry: () => ref.invalidate(customerAnalyticsProvider(_query)),
              data: (c) => _CustomersSection(report: c),
            ),
          ],
        ),
      ),
    );
  }
}

class _TrendSection extends StatelessWidget {
  const _TrendSection({required this.trend});

  final Trend trend;

  String _bucketLabel(BuildContext context, TrendPoint p) {
    final start = DateTime.parse(p.start);
    final locale = context.languageCode;

    return switch (trend.bucket) {
      'month' => toBeginningOfSentenceCase(DateFormat('LLL yyyy', locale).format(start)),
      'week' =>
        '${DateFormat('dd.MM', locale).format(start)}–${DateFormat('dd.MM', locale).format(DateTime.parse(p.end))}',
      _ => DateFormat('dd.MM', locale).format(start),
    };
  }

  void _details(BuildContext context, TrendPoint p) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(Gaps.xl, 0, Gaps.xl, Gaps.xl),
          child: _ValuesTable(title: _bucketLabel(context, p), values: p.values),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    // Visual scale only: the longest bar is the largest absolute amount shown.
    var scale = 0;
    for (final p in trend.series) {
      for (final v in [p.values.netRevenue.abs(), p.values.expenses.abs()]) {
        if (v > scale) scale = v;
      }
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ReportCard(rows: [_ValuesTable(values: trend.totals)]),
        const SizedBox(height: Gaps.s),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
          child: Wrap(
            spacing: Gaps.l,
            children: [
              _Legend(color: AppColors.success, label: l.netCash),
              _Legend(color: context.colors.error, label: l.expenses),
            ],
          ),
        ),
        ReportCard(
          rows: [
            if (scale == 0) Text(l.noMoneyInPeriod, style: TextStyle(color: context.colors.onSurfaceVariant)),
            for (final p in trend.series)
              InkWell(
                key: Key('trend-${p.start}'),
                onTap: () => _details(context, p),
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: Gaps.xs),
                  child: Row(
                    children: [
                      SizedBox(
                        width: 84,
                        child: Text(_bucketLabel(context, p), style: context.theme.textTheme.bodySmall, maxLines: 2),
                      ),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            _Bar(value: p.values.netRevenue, scale: scale, color: AppColors.success),
                            const SizedBox(height: 2),
                            _Bar(value: p.values.expenses, scale: scale, color: context.colors.error, height: 5),
                          ],
                        ),
                      ),
                      const SizedBox(width: Gaps.s),
                      SizedBox(
                        width: 104,
                        child: FittedBox(
                          fit: BoxFit.scaleDown,
                          alignment: Alignment.centerRight,
                          child: Text(context.money(p.values.netRevenue), maxLines: 1),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
          ],
        ),
      ],
    );
  }
}

class _Legend extends StatelessWidget {
  const _Legend({required this.color, required this.label});

  final Color color;
  final String label;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    children: [
      Container(
        width: 12,
        height: 12,
        decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(3)),
      ),
      const SizedBox(width: Gaps.xs),
      Text(label, style: context.theme.textTheme.bodySmall),
    ],
  );
}

class _Bar extends StatelessWidget {
  const _Bar({required this.value, required this.scale, required this.color, this.height = 9});

  final int value;
  final int scale;
  final Color color;
  final double height;

  @override
  Widget build(BuildContext context) => Align(
    alignment: Alignment.centerLeft,
    child: FractionallySizedBox(
      widthFactor: scale == 0 ? 0 : (value.abs() / scale).clamp(0.0, 1.0),
      child: Container(
        height: height,
        decoration: BoxDecoration(
          color: value < 0 ? color.withValues(alpha: 0.45) : color,
          borderRadius: BorderRadius.circular(3),
        ),
      ),
    ),
  );
}

class _ValuesTable extends StatelessWidget {
  const _ValuesTable({required this.values, this.title});

  final TrendValues values;
  final String? title;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (title != null) ...[
          Text(title!, style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: Gaps.s),
        ],
        AmountRow(label: l.cashCollected, amount: context.money(values.grossRevenue)),
        AmountRow(label: l.refunds, amount: context.money(-values.refunds)),
        AmountRow(label: l.netCash, amount: context.money(values.netRevenue), emphasize: true),
        AmountRow(label: l.expenses, amount: context.money(-values.expenses)),
        AmountRow(
          label: l.operatingResult,
          caption: l.operatingResultHint,
          amount: context.money(values.operatingResult),
          emphasize: true,
          color: values.operatingResult < 0 ? context.colors.error : null,
        ),
        AmountRow(label: l.ordersCompleted, amount: '${values.ordersCompleted}'),
        AmountRow(label: l.billedValue, amount: context.money(values.billedOrderValue)),
      ],
    );
  }
}

class _ServicesSection extends StatelessWidget {
  const _ServicesSection({required this.report});

  final ServicesReport report;

  String _quantity(BuildContext context, ServiceFigures s) {
    final l = context.l10n;

    return switch (s.pricingUnit) {
      PricingUnit.sqm => '${Decimal.display(s.quantity)} m²',
      PricingUnit.piece => l.piecesCount(Decimal.display(s.quantity)),
      _ => l.timesCount(Decimal.display(s.quantity)),
    };
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (report.items.isEmpty)
          ReportCard(
            rows: [Text(l.noCompletedOrders, style: TextStyle(color: context.colors.onSurfaceVariant))],
          ),
        for (final s in report.items)
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.s),
            child: Card(
              key: Key('service-${s.serviceId}-${s.pricingUnit.name}'),
              child: Padding(
                padding: const EdgeInsets.all(Gaps.m),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          flex: 3,
                          child: Text(
                            s.serviceName,
                            style: context.theme.textTheme.titleSmall,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                        const SizedBox(width: Gaps.s),
                        Flexible(
                          flex: 2,
                          child: FittedBox(
                            fit: BoxFit.scaleDown,
                            alignment: Alignment.topRight,
                            child: Text(
                              context.money(s.amount),
                              maxLines: 1,
                              style: context.theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: Gaps.xs),
                    Text(
                      [l.ordersCount(s.orders), l.itemsCount(s.items), _quantity(context, s)].join(' · '),
                      style: TextStyle(color: context.colors.onSurfaceVariant),
                    ),
                    const SizedBox(height: Gaps.xs),
                    Row(
                      children: [
                        Expanded(
                          child: ClipRRect(
                            borderRadius: BorderRadius.circular(3),
                            child: LinearProgressIndicator(value: s.shareBp.clamp(0, 10000) / 10000, minHeight: 6),
                          ),
                        ),
                        const SizedBox(width: Gaps.s),
                        Text(l.percent(Decimal.basisPoints(s.shareBp)), style: context.theme.textTheme.labelMedium),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ),
        ReportCard(
          rows: [
            AmountRow(label: l.servicesTotal, amount: context.money(report.itemsAmount)),
            AmountRow(
              label: l.orderAdjustments,
              caption: l.orderAdjustmentsHint,
              amount: context.money(report.orderAdjustments),
            ),
            AmountRow(label: l.billedValue, amount: context.money(report.billedOrderValue), emphasize: true),
          ],
        ),
      ],
    );
  }
}

class _CustomersSection extends ConsumerWidget {
  const _CustomersSection({required this.report});

  final CustomersReport report;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final top = report.top;
    final canOpen = ref.watch(orgContextProvider).can(Perm.customersView);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ReportCard(
          rows: [
            AmountRow(label: l.activeCustomers, caption: l.activeCustomersHint, amount: '${report.active}'),
            AmountRow(label: l.newCustomers, amount: '${report.newCustomers}'),
            AmountRow(label: l.returningCustomers, amount: '${report.returning}'),
            AmountRow(label: l.customersWithBalance, caption: l.pointInTime, amount: '${report.withBalance}'),
          ],
        ),
        if (top != null) ...[
          SectionTitle(l.topCustomers),
          if (top.isEmpty) ReportCard(rows: [Text(l.noCompletedOrders)]),
          for (final (i, c) in top.indexed)
            Padding(
              padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.s),
              child: Card(
                child: ListTile(
                  key: Key('top-customer-${c.id}'),
                  leading: CircleAvatar(child: Text('${i + 1}')),
                  title: Text(c.name, maxLines: 2, overflow: TextOverflow.ellipsis),
                  subtitle: Text('${c.phone} · ${l.ordersCount(c.orders)}'),
                  trailing: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 110),
                    child: FittedBox(fit: BoxFit.scaleDown, child: Text(context.money(c.billed))),
                  ),
                  onTap: canOpen ? () => context.push(Routes.customer(c.id)) : null,
                ),
              ),
            ),
        ],
      ],
    );
  }
}
