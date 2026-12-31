import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../factories/data/factory_models.dart';
import '../data/breakdown_models.dart';

/// `3.5000` → `3.5`, `7.9200` → `7.92`, `2` → `2` (display only).
String trimDecimal(String value) => value.contains('.') ? value.replaceFirst(RegExp(r'\.?0+$'), '') : value;

/// The server's estimate. Every number is the API's; the client only
/// formats (CUSTOMER_MOBILE_APP.md §14).
class BreakdownView extends StatelessWidget {
  const BreakdownView({super.key, required this.breakdown, this.byLine = true, this.showTotal = true});

  final CalculationBreakdown breakdown;

  /// Every line with its size and price; otherwise the sums of each kind.
  final bool byLine;

  /// Off where the total already stands elsewhere on the screen.
  final bool showTotal;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final b = breakdown;
    final strong = context.colors.onSurface;
    final rows = [
      if (byLine)
        for (final line in b.lines) _LineRow(line: line)
      else ...[
        if (b.subtotal > 0) _row(context, l.subtotalCleaning, b.subtotal),
        if (b.additionalTotal > 0) _row(context, l.additionalServices, b.additionalTotal),
        if (b.deliveryTotal > 0) _row(context, l.deliveryCharge, b.deliveryTotal),
      ],
      if (b.discount > 0) _row(context, l.discount, -b.discount),
      if (b.minimumOrderAdjustment > 0)
        AmountRow(
          padding: EdgeInsets.zero,
          label: l.minimumTopUp,
          caption: '${l.minimumOrderLabel}: ${context.money(b.minimumOrderAmount)}',
          amount: context.money(b.minimumOrderAdjustment),
          color: byLine ? strong : AppTheme.quiet(context.colors),
        ),
      if (showTotal) ...[
        Divider(color: context.colors.primary.withValues(alpha: 0.18)),
        AmountRow(padding: EdgeInsets.zero, label: l.estimatedPrice, amount: context.money(b.total), emphasize: true),
      ],
      Text(
        showTotal ? l.estimateNote : l.estimateNoteMeasured,
        style: context.theme.textTheme.bodySmall?.copyWith(color: AppTheme.quiet(context.colors)),
      ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (i, row) in rows.indexed) ...[if (i > 0) SizedBox(height: showTotal ? 10 : 8), row],
      ],
    );
  }

  Widget _row(BuildContext context, String label, int amount) =>
      AmountRow(padding: EdgeInsets.zero, label: label, amount: context.money(amount));
}

/// `Gilam yuvish · 7.92 m² × 12 000` and what it comes to.
class _LineRow extends StatelessWidget {
  const _LineRow({required this.line});

  final CalculationLine line;

  @override
  Widget build(BuildContext context) {
    final style = context.theme.textTheme.bodyMedium?.copyWith(
      fontSize: 14,
      fontFeatures: const [FontFeature.tabularFigures()],
    );

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(child: Text([line.serviceName, ?lineFormula(context, line)].join(' · '), style: style)),
        const SizedBox(width: Gaps.m),
        FittedAmount(context.money(line.amount), style: style?.copyWith(fontWeight: FontWeight.w600)),
      ],
    );
  }
}

/// `7.92 m² × 12 000`; null for a fixed price, which has nothing to multiply.
String? lineFormula(BuildContext context, CalculationLine line) => line.unit == PricingUnit.fixed
    ? null
    : context.l10n.lineFormula(trimDecimal(line.quantity), context.unitLabel(line.unit), Money.group(line.unitPrice));
