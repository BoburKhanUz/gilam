import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';
import '../models/enums.dart';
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
    final color = attention
        ? AppColors.attention
        : negative
        ? context.colors.error
        : status == OrderStatus.completed
        ? AppColors.success
        : context.colors.primary;
    final label = attention ? context.l10n.awaitingCustomer : context.statusLabel(status);

    return InfoPill(icon: attention ? Icons.priority_high_rounded : iconOf(status), label: label, color: color);
  }
}

class PaymentBadge extends StatelessWidget {
  const PaymentBadge(this.state, {super.key});

  final PaymentState state;

  @override
  Widget build(BuildContext context) {
    if (state == PaymentState.unknown) return const SizedBox.shrink();
    final (icon, color) = switch (state) {
      PaymentState.paid => (Icons.check_rounded, AppColors.success),
      PaymentState.overpaid => (Icons.undo_rounded, AppColors.attention),
      PaymentState.partiallyPaid => (Icons.timelapse_rounded, context.colors.primary),
      _ => (Icons.payments_outlined, context.colors.onSurfaceVariant),
    };

    return InfoPill(icon: icon, label: context.paymentLabel(state), color: color);
  }
}

/// A small icon + words label (never colour alone).
class InfoPill extends StatelessWidget {
  const InfoPill({super.key, required this.icon, required this.label, required this.color});

  final IconData icon;
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
    decoration: BoxDecoration(color: color.withValues(alpha: 0.10), borderRadius: BorderRadius.circular(20)),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 16, color: color),
        const SizedBox(width: 6),
        Flexible(
          child: Text(
            label,
            style: TextStyle(color: color, fontWeight: FontWeight.w600, fontSize: 13),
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
    padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.xl, Gaps.l, Gaps.s),
    child: Row(
      children: [
        Expanded(
          child: Semantics(
            header: true,
            child: Text(text, style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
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

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            flex: 3,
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
          // Money never wraps mid-number: very large amounts on narrow
          // screens scale down a little instead of overflowing.
          Flexible(
            flex: 2,
            child: FittedBox(
              fit: BoxFit.scaleDown,
              alignment: Alignment.centerRight,
              child: Text(amount, style: style, textAlign: TextAlign.end, maxLines: 1),
            ),
          ),
        ],
      ),
    );
  }
}
