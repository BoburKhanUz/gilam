import 'package:carpet_mobile_core/utils/tashkent_time.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/select_button.dart';
import '../../../shared/widgets/state_views.dart';
import '../application/factory_providers.dart';

/// Hisobot (`reports.view`): the server's dashboard for a period. Every
/// figure has one backend definition (FACTORY_MANAGEMENT.md §6).
class ReportScreen extends ConsumerStatefulWidget {
  const ReportScreen({super.key});

  @override
  ConsumerState<ReportScreen> createState() => _ReportScreenState();
}

class _ReportScreenState extends ConsumerState<ReportScreen> {
  var _days = 0;

  Period? get _period {
    if (_days == 0) return null;
    final today = TashkentTime.of(DateTime.now());
    final f = DateFormat('yyyy-MM-dd');

    return (from: f.format(today.subtract(Duration(days: _days - 1))), to: f.format(today));
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final dashboard = ref.watch(dashboardProvider(_period));

    return Scaffold(
      appBar: AppBar(title: Text(l.report)),
      body: ListView(
        padding: const EdgeInsets.only(bottom: Gaps.xxl),
        children: [
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.l, 0),
            child: Row(
              children: [
                for (final (days, label) in [(0, l.today), (7, l.last7Days), (30, l.last30Days)]) ...[
                  SelectButton(label: label, selected: _days == days, onPressed: () => setState(() => _days = days)),
                  const SizedBox(width: Gaps.s),
                ],
              ],
            ),
          ),
          AsyncBody(
            value: dashboard,
            onRetry: () => ref.invalidate(dashboardProvider(_period)),
            data: (d) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
                  child: Text(
                    d.from == d.to ? d.from : '${d.from} — ${d.to}',
                    style: TextStyle(color: context.colors.onSurfaceVariant),
                  ),
                ),
                SectionTitle(l.navOrders),
                _Card(
                  rows: [
                    AmountRow(label: l.ordersCreated, amount: '${d.ordersCreated}'),
                    AmountRow(label: l.ordersCompleted, amount: '${d.ordersCompleted}'),
                    AmountRow(label: l.ordersCancelled, amount: '${d.ordersCancelled}'),
                    AmountRow(label: l.billedValue, amount: context.money(d.billedOrderValue)),
                    AmountRow(label: l.averageOrder, amount: context.money(d.averageOrderValue)),
                  ],
                ),
                SectionTitle(l.moneySection),
                _Card(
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
                    ),
                  ],
                ),
                SectionTitle(l.receivables),
                _Card(
                  rows: [
                    AmountRow(
                      label: l.receivables,
                      caption: l.ordersWithBalance(d.ordersWithBalance),
                      amount: context.money(d.outstanding),
                      color: d.outstanding > 0 ? AppColors.attention : null,
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _Card extends StatelessWidget {
  const _Card({required this.rows});

  final List<Widget> rows;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
    child: Card(
      child: Padding(
        padding: const EdgeInsets.all(Gaps.l),
        child: Column(children: rows),
      ),
    ),
  );
}
