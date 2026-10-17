import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../factories/data/factory_models.dart';
import '../data/breakdown_models.dart';

/// `3.5000` → `3.5`, `7.9200` → `7.92`, `2` → `2` (display only).
String trimDecimal(String value) => value.contains('.') ? value.replaceFirst(RegExp(r'\.?0+$'), '') : value;

/// The server's estimate, line by line. Every number is the API's; the
/// client only formats (CUSTOMER_MOBILE_APP.md §14).
class BreakdownView extends StatelessWidget {
  const BreakdownView({super.key, required this.breakdown, this.isEstimate = true});

  final CalculationBreakdown breakdown;
  final bool isEstimate;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final b = breakdown;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final line in b.lines)
          AmountRow(
            label: line.serviceName,
            amount: context.money(line.amount),
            caption: line.unit == PricingUnit.fixed
                ? null
                : l.lineFormula(
                    trimDecimal(line.quantity),
                    context.unitLabel(line.unit),
                    context.money(line.unitPrice),
                  ),
          ),
        const Padding(
          padding: EdgeInsets.symmetric(vertical: Gaps.m),
          child: Divider(),
        ),
        if (b.discount > 0) AmountRow(label: l.discount, amount: context.money(-b.discount)),
        if (b.minimumOrderAdjustment > 0)
          AmountRow(
            label: l.minimumTopUp,
            caption: '${l.minimumOrderLabel}: ${context.money(b.minimumOrderAmount)}',
            amount: context.money(b.minimumOrderAdjustment),
            color: StatusColors.of(context).onAttentionContainer,
          ),
        AmountRow(label: isEstimate ? l.estimatedPrice : l.total, amount: context.money(b.total), emphasize: true),
        if (isEstimate)
          Padding(
            padding: const EdgeInsets.only(top: Gaps.m),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: const EdgeInsets.only(top: 2),
                  child: Icon(Icons.info_outline_rounded, size: 18, color: context.colors.onSurfaceVariant),
                ),
                const SizedBox(width: Gaps.s),
                Expanded(
                  child: Text(
                    l.estimateNote,
                    style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
