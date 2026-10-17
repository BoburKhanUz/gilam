import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/analytics/analytics.dart';
import '../../../core/providers.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../estimates/presentation/breakdown_view.dart';
import '../../factories/data/factory_models.dart';
import '../data/order_models.dart';

/// "Yakuniy narx tayyor" (CUSTOMER_MOBILE_APP.md §11). Shown while the
/// server says the order awaits confirmation; every figure is the API's.
class FinalPriceCard extends ConsumerStatefulWidget {
  const FinalPriceCard({
    super.key,
    required this.order,
    required this.busy,
    required this.onConfirm,
    required this.onDecline,
  });

  final OrderDetail order;
  final bool busy;
  final VoidCallback onConfirm;
  final VoidCallback? onDecline;

  @override
  ConsumerState<FinalPriceCard> createState() => _FinalPriceCardState();
}

class _FinalPriceCardState extends ConsumerState<FinalPriceCard> {
  @override
  void initState() {
    super.initState();
    ref.read(analyticsProvider).track(AnalyticsEvent.finalPriceViewed, {'order_id': widget.order.id});
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final order = widget.order;
    final measured = order.items.where((i) => i.finalMeasurement != null && i.unit != PricingUnit.fixed).toList();
    final status = StatusColors.of(context);

    return Card(
      color: status.attentionContainer,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(Radii.container),
        side: BorderSide(color: status.attention.withValues(alpha: 0.35)),
      ),
      child: Padding(
        padding: const EdgeInsets.all(Gaps.l + Gaps.xs),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Icon(Icons.price_check_rounded, color: status.attention),
                const SizedBox(width: Gaps.s),
                Expanded(
                  child: Text(
                    l.finalPriceReady,
                    style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
                  ),
                ),
              ],
            ),
            const SizedBox(height: Gaps.s),
            Text(l.finalPriceExplain, style: context.theme.textTheme.bodyMedium),
            const SizedBox(height: Gaps.m),
            AmountRow(label: l.estimatedPrice, amount: context.money(order.estimated.total)),
            if (order.finalTotals != null)
              AmountRow(label: l.finalPrice, amount: context.money(order.finalTotals!.total), emphasize: true),
            if (order.difference != null)
              AmountRow(
                label: l.difference,
                amount: context.signedMoney(order.difference!),
                color: order.difference! > 0 ? status.onAttentionContainer : status.success,
              ),
            if (measured.isNotEmpty) ...[
              const Padding(
                padding: EdgeInsets.symmetric(vertical: Gaps.s),
                child: Divider(),
              ),
              Text(l.finalSize, style: context.theme.textTheme.labelLarge),
              for (final item in measured)
                Padding(
                  padding: const EdgeInsets.only(top: 2),
                  child: Text('${item.serviceName}: ${sizeText(context, item.finalMeasurement!, item.unit)}'),
                ),
            ],
            const SizedBox(height: Gaps.l),
            FilledButton.icon(
              key: const Key('confirm-final'),
              onPressed: widget.busy ? null : widget.onConfirm,
              icon: const Icon(Icons.check_rounded),
              label: Text(l.confirmPrice),
            ),
            if (widget.onDecline != null) ...[
              const SizedBox(height: Gaps.s),
              OutlinedButton(
                key: const Key('decline-final'),
                onPressed: widget.busy ? null : widget.onDecline,
                child: Text(l.declinePrice),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// `3.60 × 2.20 m (7.92 m²)`, `2 dona` — as measured by the factory.
String sizeText(BuildContext context, ItemMeasurement m, PricingUnit unit) => switch (unit) {
  PricingUnit.sqm when m.length != null && m.width != null =>
    '${trimDecimal(m.length!)} × ${trimDecimal(m.width!)} ${context.l10n.unitMetre} (${trimDecimal(m.quantity)} ${context.l10n.unitSqm})',
  PricingUnit.sqm => '${trimDecimal(m.quantity)} ${context.l10n.unitSqm}',
  PricingUnit.piece => '${trimDecimal(m.quantity)} ${context.l10n.unitPiece}',
  _ => '',
};
