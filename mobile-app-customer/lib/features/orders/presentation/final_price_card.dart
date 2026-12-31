import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/analytics/analytics.dart';
import '../../../core/providers.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/brand.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/surfaces.dart';
import '../../estimates/presentation/breakdown_view.dart';
import '../../factories/data/factory_models.dart';
import '../data/order_models.dart';

/// The final price to answer (CUSTOMER_MOBILE_APP.md §11). Shown while the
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
    final text = context.theme.textTheme;
    final muted = text.bodySmall?.copyWith(color: context.colors.onSurfaceVariant);
    final confirm = FilledButton(
      key: const Key('confirm-final'),
      style: FilledButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: Gaps.m)),
      onPressed: widget.busy ? null : widget.onConfirm,
      child: FittedBox(
        fit: BoxFit.scaleDown,
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            const LineIcon(Icons.check_rounded, size: 20, stroke: 2.4),
            const SizedBox(width: Gaps.s),
            Text(l.confirmPrice),
          ],
        ),
      ),
    );

    final decline = widget.onDecline == null
        ? null
        : OutlinedButton(
            key: const Key('decline-final'),
            style: OutlinedButton.styleFrom(
              padding: const EdgeInsets.symmetric(horizontal: Gaps.s),
              foregroundColor: context.colors.onSurface,
              side: BorderSide(color: AppTheme.fieldEdge(context.colors)),
              textStyle: text.titleSmall,
            ),
            onPressed: widget.busy ? null : widget.onDecline,
            child: FittedBox(fit: BoxFit.scaleDown, child: Text(l.declinePrice)),
          );

    return PanelCard(
      radius: 24,
      padding: const EdgeInsets.all(18),
      gap: 14,
      children: [
        Align(
          alignment: Alignment.centerLeft,
          child: Pill(
            label: l.awaitingConfirmation,
            color: status.onAttentionContainer,
            background: status.attentionContainer,
          ),
        ),
        if (order.finalTotals != null)
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(l.finalPrice, style: muted),
              FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  context.money(order.finalTotals!.total),
                  style: text.headlineMedium?.copyWith(
                    fontSize: 36,
                    height: 1.15,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
              ),
            ],
          ),
        Row(
          children: [
            Expanded(
              child: _Figure(label: l.estimatedPrice, amount: context.money(order.estimated.total)),
            ),
            if (order.difference != null) ...[
              const SizedBox(width: 10),
              Expanded(
                child: _Figure(
                  label: l.difference,
                  amount: context.signedMoney(order.difference!),
                  color: order.difference! > 0 ? context.colors.onErrorContainer : status.onSuccessContainer,
                  background: order.difference! > 0 ? context.colors.errorContainer : status.successContainer,
                ),
              ),
            ],
          ],
        ),
        for (final item in measured)
          Row(
            children: [
              if (item.finalMeasurement!.length != null && item.finalMeasurement!.width != null) ...[
                CarpetShape(
                  length: item.finalMeasurement!.length!,
                  width: item.finalMeasurement!.width!,
                  size: 44,
                  radius: Radii.segment,
                ),
                const SizedBox(width: Gaps.m),
              ],
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(l.finalSize, style: muted?.copyWith(fontSize: 12)),
                    Text(
                      '${item.serviceName}: ${sizeText(context, item.finalMeasurement!, item.unit)}',
                      style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
                    ),
                  ],
                ),
              ),
            ],
          ),
        Text(l.finalPriceExplain, style: muted?.copyWith(fontSize: 14)),
        if (decline == null)
          confirm
        else
          // Below each other where the words would have to shrink.
          LayoutBuilder(
            builder: (context, constraints) => constraints.maxWidth < 270
                ? Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      confirm,
                      const SizedBox(height: Gaps.s),
                      decline,
                    ],
                  )
                : Row(
                    children: [
                      Expanded(child: decline),
                      const SizedBox(width: 10),
                      Expanded(flex: 2, child: confirm),
                    ],
                  ),
          ),
      ],
    );
  }
}

/// One amount with its name on a small block.
class _Figure extends StatelessWidget {
  const _Figure({required this.label, required this.amount, this.color, this.background});

  final String label;
  final String amount;
  final Color? color;
  final Color? background;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: Gaps.m, vertical: 10),
    decoration: BoxDecoration(
      color: background ?? context.theme.scaffoldBackgroundColor,
      borderRadius: BorderRadius.circular(Radii.field),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: context.theme.textTheme.bodySmall?.copyWith(
            fontSize: 12,
            color: color ?? context.colors.onSurfaceVariant,
          ),
        ),
        FittedBox(
          fit: BoxFit.scaleDown,
          child: Text(
            amount,
            style: context.theme.textTheme.bodyMedium?.copyWith(
              color: color,
              fontWeight: FontWeight.w600,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ),
      ],
    ),
  );
}

/// `3.60 × 2.20 m (7.92 m²)`, `2 dona` — as measured by the factory.
String sizeText(BuildContext context, ItemMeasurement m, PricingUnit unit) => switch (unit) {
  PricingUnit.sqm when m.length != null && m.width != null =>
    '${trimDecimal(m.length!)} × ${trimDecimal(m.width!)} ${context.l10n.unitMetre} (${trimDecimal(m.quantity)} ${context.l10n.unitSqm})',
  PricingUnit.sqm => '${trimDecimal(m.quantity)} ${context.l10n.unitSqm}',
  PricingUnit.piece => '${trimDecimal(m.quantity)} ${context.l10n.unitPiece}',
  _ => '',
};
