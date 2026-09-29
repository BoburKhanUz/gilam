import 'package:carpet_mobile_core/utils/tashkent_time.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../core/theme/app_theme.dart';
import '../models/report_period.dart';
import 'context_ext.dart';
import 'select_button.dart';

/// Period chips (Bugun · Hafta · Oy · Chorak · Yil · Boshqa) and ‹ label ›
/// navigation. The label and both arrows come from the server's resolved
/// period; `Boshqa` opens a date-range picker. [extra] adds chips before the
/// presets (e.g. "all time" on lists).
class PeriodSelector extends StatelessWidget {
  const PeriodSelector({
    super.key,
    required this.query,
    required this.resolved,
    required this.onChanged,
    this.allTime = false,
    this.onAllTime,
    this.locked = const {},
  });

  /// What is selected now; null = all time (lists only).
  final PeriodQuery? query;

  /// The server's period for [query] (null while loading or for all time).
  final ReportPeriod? resolved;
  final ValueChanged<PeriodQuery> onChanged;
  final bool allTime;
  final VoidCallback? onAllTime;

  /// Presets the plan does not include (marked with a lock; the server
  /// answers them with a "not in your plan" refusal).
  final Set<PeriodType> locked;

  static final _ymd = DateFormat('yyyy-MM-dd');

  String _typeLabel(BuildContext context, PeriodType type) {
    final l = context.l10n;

    return switch (type) {
      PeriodType.today => l.today,
      PeriodType.week => l.periodWeek,
      PeriodType.month => l.periodMonth,
      PeriodType.quarter => l.periodQuarter,
      PeriodType.year => l.periodYear,
      PeriodType.custom => l.periodCustom,
    };
  }

  Future<void> _pickCustom(BuildContext context) async {
    final today = TashkentTime.of(DateTime.now());
    final picked = await showDateRangePicker(
      context: context,
      firstDate: DateTime(2020),
      lastDate: DateTime(today.year, today.month, today.day),
      helpText: context.l10n.periodCustom,
    );
    if (picked != null) onChanged(PeriodQuery.custom(_ymd.format(picked.start), _ymd.format(picked.end)));
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final period = resolved;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.l, 0),
          child: Row(
            children: [
              if (allTime) ...[
                SelectButton(label: l.allTime, selected: query == null, onPressed: () => onAllTime?.call()),
                const SizedBox(width: Gaps.s),
              ],
              for (final type in PeriodType.presets) ...[
                SelectButton(
                  key: Key('period-${type.wire}'),
                  label: _typeLabel(context, type),
                  icon: locked.contains(type) ? Icons.lock_outline_rounded : null,
                  alwaysShowIcon: locked.contains(type),
                  selected: query?.type == type,
                  onPressed: () => onChanged(PeriodQuery(type)),
                ),
                const SizedBox(width: Gaps.s),
              ],
              SelectButton(
                key: const Key('period-custom'),
                label: l.periodCustom,
                icon: Icons.date_range_rounded,
                selected: query?.type == PeriodType.custom,
                onPressed: () => _pickCustom(context),
              ),
            ],
          ),
        ),
        if (period != null)
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.s, Gaps.xs, Gaps.s, 0),
            child: Row(
              children: [
                IconButton(
                  key: const Key('period-previous'),
                  tooltip: l.previousPeriod,
                  icon: const Icon(Icons.chevron_left_rounded),
                  onPressed: () => onChanged(period.previousQuery),
                ),
                Expanded(
                  child: Text(
                    periodLabel(context, period),
                    key: const Key('period-label'),
                    textAlign: TextAlign.center,
                    style: context.theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w600),
                  ),
                ),
                IconButton(
                  key: const Key('period-next'),
                  tooltip: l.nextPeriod,
                  icon: const Icon(Icons.chevron_right_rounded),
                  onPressed: period.nextQuery == null ? null : () => onChanged(period.nextQuery!),
                ),
              ],
            ),
          ),
      ],
    );
  }

  /// `27.09.2026`, `Sentabr 2026`, `2026`, `01.09.2026 — 30.09.2026` —
  /// formatting of the server's dates only.
  static String periodLabel(BuildContext context, ReportPeriod period) {
    final locale = context.languageCode;
    final from = DateTime.parse(period.from);
    String day(String ymd) => DateFormat('dd.MM.yyyy', locale).format(DateTime.parse(ymd));

    return switch (period.type) {
      PeriodType.today => day(period.from),
      PeriodType.month => toBeginningOfSentenceCase(DateFormat('LLLL yyyy', locale).format(from)),
      PeriodType.year => '${from.year}',
      PeriodType.quarter => context.l10n.quarterLabel(DateFormat('Q', locale).format(from), '${from.year}'),
      _ => '${day(period.from)} — ${day(period.to)}',
    };
  }
}
