import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';
import '../../features/orders/data/order_models.dart';
import 'context_ext.dart';

/// Status as icon + words (never colour alone).
class StatusBadge extends StatelessWidget {
  const StatusBadge(this.status, {super.key, this.awaitingConfirmation = false});

  final OrderStatus status;
  final bool awaitingConfirmation;

  static IconData iconOf(OrderStatus status) => switch (status) {
    OrderStatus.pending => Icons.hourglass_top_rounded,
    OrderStatus.accepted => Icons.thumb_up_alt_outlined,
    OrderStatus.rejected => Icons.block_rounded,
    OrderStatus.pickup => Icons.local_shipping_outlined,
    OrderStatus.received => Icons.warehouse_outlined,
    OrderStatus.measuring => Icons.straighten_rounded,
    OrderStatus.washing => Icons.local_laundry_service_outlined,
    OrderStatus.drying => Icons.air_rounded,
    OrderStatus.ready => Icons.inventory_2_outlined,
    OrderStatus.delivering => Icons.delivery_dining_outlined,
    OrderStatus.completed => Icons.check_circle_outline_rounded,
    OrderStatus.cancelled => Icons.cancel_outlined,
    OrderStatus.unknown => Icons.info_outline_rounded,
  };

  @override
  Widget build(BuildContext context) {
    final attention = awaitingConfirmation;
    final negative = status == OrderStatus.cancelled || status == OrderStatus.rejected;
    final semantic = StatusColors.of(context);
    final color = attention
        ? semantic.attention
        : negative
        ? context.colors.error
        : status == OrderStatus.completed
        ? semantic.success
        : context.colors.primary;
    final label = attention ? context.l10n.awaitingConfirmation : context.statusLabel(status);

    return _Pill(icon: attention ? Icons.priority_high_rounded : iconOf(status), label: label, color: color);
  }
}

class PaymentBadge extends StatelessWidget {
  const PaymentBadge(this.state, {super.key});

  final PaymentState state;

  @override
  Widget build(BuildContext context) {
    if (state == PaymentState.unknown) return const SizedBox.shrink();
    final semantic = StatusColors.of(context);
    final (icon, color) = switch (state) {
      PaymentState.paid => (Icons.check_rounded, semantic.success),
      PaymentState.overpaid => (Icons.undo_rounded, semantic.attention),
      PaymentState.partiallyPaid => (Icons.timelapse_rounded, context.colors.primary),
      _ => (Icons.payments_outlined, context.colors.onSurfaceVariant),
    };

    return _Pill(icon: icon, label: context.paymentLabel(state), color: color);
  }
}

class _Pill extends StatelessWidget {
  const _Pill({required this.icon, required this.label, required this.color});

  final IconData icon;
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
    decoration: BoxDecoration(color: color.withValues(alpha: 0.09), borderRadius: BorderRadius.circular(Radii.tag)),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 15, color: color),
        const SizedBox(width: 6),
        Flexible(
          child: Text(
            label,
            style: TextStyle(color: color, fontWeight: FontWeight.w600, fontSize: 13, height: 18 / 13),
            overflow: TextOverflow.ellipsis,
          ),
        ),
      ],
    ),
  );
}

class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key, this.trailing});

  final String text;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.xl + Gaps.xs, Gaps.l, Gaps.s),
    child: Row(
      children: [
        Expanded(
          child: Semantics(
            header: true,
            child: Text(
              text,
              style: context.theme.textTheme.titleMedium?.copyWith(
                fontSize: 18,
                height: 24 / 18,
                fontWeight: FontWeight.w700,
                letterSpacing: -0.2,
              ),
            ),
          ),
        ),
        ?trailing,
      ],
    ),
  );
}

/// A label / amount row of a money breakdown.
class AmountRow extends StatelessWidget {
  const AmountRow({
    super.key,
    required this.label,
    required this.amount,
    this.caption,
    this.emphasize = false,
    this.color,
  });

  final String label;
  final String amount;
  final String? caption;
  final bool emphasize;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final style = emphasize
        ? context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700, color: color)
        : context.theme.textTheme.bodyLarge?.copyWith(color: color);
    // Amounts line up in columns.
    final amountStyle = style?.copyWith(
      fontWeight: emphasize ? FontWeight.w700 : FontWeight.w500,
      fontFeatures: const [FontFeature.tabularFigures()],
    );

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: style),
                if (caption != null)
                  Text(
                    caption!,
                    style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
                  ),
              ],
            ),
          ),
          const SizedBox(width: Gaps.m),
          Text(amount, style: amountStyle, textAlign: TextAlign.end),
        ],
      ),
    );
  }
}
