import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';
import '../../features/orders/data/order_models.dart';
import 'context_ext.dart';
import 'line_icon.dart';

/// Status as icon + words (never colour alone).
class StatusBadge extends StatelessWidget {
  const StatusBadge(
    this.status, {
    super.key,
    this.awaitingConfirmation = false,
    this.showIcon = true,
    this.brief = false,
  });

  final OrderStatus status;
  final bool awaitingConfirmation;
  final bool showIcon;

  /// Says what to do ("confirm the price") instead of what is awaited.
  final bool brief;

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
    final (background, color) = attention
        ? (semantic.attentionContainer, semantic.onAttentionContainer)
        : negative
        ? (context.colors.errorContainer, context.colors.onErrorContainer)
        : status == OrderStatus.ready || status == OrderStatus.completed
        ? (semantic.successContainer, semantic.onSuccessContainer)
        : (context.colors.primaryContainer, context.colors.onPrimaryContainer);
    final label = !attention
        ? context.statusLabel(status)
        : brief
        ? context.l10n.confirmPriceBadge
        : context.l10n.awaitingConfirmation;

    return Pill(
      icon: !showIcon
          ? null
          : attention
          ? Icons.priority_high_rounded
          : iconOf(status),
      label: label,
      color: color,
      background: background,
    );
  }
}

class PaymentBadge extends StatelessWidget {
  const PaymentBadge(this.state, {super.key});

  final PaymentState state;

  @override
  Widget build(BuildContext context) {
    if (state == PaymentState.unknown) return const SizedBox.shrink();
    final semantic = StatusColors.of(context);
    final colors = context.colors;
    final (background, color) = switch (state) {
      PaymentState.paid => (semantic.successContainer, semantic.onSuccessContainer),
      PaymentState.overpaid => (semantic.attentionContainer, semantic.onAttentionContainer),
      PaymentState.partiallyPaid => (colors.primaryContainer, colors.onPrimaryContainer),
      _ => (colors.surfaceContainerHigh, colors.onSurfaceVariant),
    };

    return Pill(label: context.paymentLabel(state), color: color, background: background);
  }
}

/// A short label on a soft background: a status, a badge, an offered service.
class Pill extends StatelessWidget {
  const Pill({
    super.key,
    this.icon,
    required this.label,
    required this.color,
    required this.background,
    this.padding = const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
  });

  final IconData? icon;
  final String label;
  final Color color;
  final Color background;
  final EdgeInsetsGeometry padding;

  @override
  Widget build(BuildContext context) => Container(
    padding: padding,
    decoration: ShapeDecoration(color: background, shape: const StadiumBorder()),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (icon != null) ...[LineIcon(icon, size: 14, color: color, stroke: 2.4), const SizedBox(width: 5)],
        Flexible(
          child: Text(
            label,
            style: TextStyle(color: color, fontWeight: FontWeight.w600, fontSize: 13, height: 1.35),
            overflow: TextOverflow.ellipsis,
          ),
        ),
      ],
    ),
  );
}

/// How many things wait, on the corner of an icon; 0 shows nothing.
class CountBadge extends StatelessWidget {
  const CountBadge({
    super.key,
    required this.count,
    required this.child,
    this.size = 20,
    this.top = -5,
    this.right = -5,
    this.edge,
  });

  final int count;
  final Widget child;
  final double size;
  final double top;
  final double right;

  /// A thin ring that lifts the badge off the icon.
  final Color? edge;

  @override
  Widget build(BuildContext context) => Stack(
    clipBehavior: Clip.none,
    children: [
      child,
      if (count > 0)
        Positioned(
          top: top,
          right: right,
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: BrandColors.red,
              borderRadius: BorderRadius.circular(size / 2),
              border: edge == null ? null : Border.all(color: edge!, width: 2),
            ),
            child: ConstrainedBox(
              constraints: BoxConstraints(minWidth: size, minHeight: size, maxHeight: size),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 4),
                child: Center(
                  widthFactor: 1,
                  // A badge has no room to grow with the text size.
                  child: MediaQuery.withNoTextScaling(
                    child: Text(
                      '$count',
                      maxLines: 1,
                      style: TextStyle(
                        fontSize: edge == null ? 11 : 10,
                        height: 1,
                        fontWeight: FontWeight.w600,
                        color: Colors.white,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
    ],
  );
}

/// The heading of a part of a screen, with an optional way to the rest.
class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key, this.linkLabel, this.onLink, this.inset = Gaps.page});

  final String text;
  final String? linkLabel;
  final VoidCallback? onLink;

  /// Room at the sides; 0 inside a padded list.
  final double inset;

  @override
  Widget build(BuildContext context) {
    final heading = Semantics(header: true, child: Text(text, style: context.theme.textTheme.titleMedium));
    if (linkLabel == null) {
      return Padding(padding: EdgeInsets.fromLTRB(inset, 14, inset, 10), child: heading);
    }

    // The link is taller than the heading, to be easy to hit: it takes the
    // room above and below it.
    return Padding(
      padding: EdgeInsets.fromLTRB(inset, 2, inset, 0),
      child: Row(
        children: [
          Expanded(child: heading),
          const SizedBox(width: Gaps.s),
          TextButton(
            style: TextButton.styleFrom(
              minimumSize: const Size(48, 46),
              padding: EdgeInsets.zero,
              alignment: Alignment.centerRight,
              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
              textStyle: context.theme.textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w500),
            ),
            onPressed: onLink,
            child: Text(linkLabel!),
          ),
        ],
      ),
    );
  }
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
    this.labelKey,
    this.padding = const EdgeInsets.symmetric(vertical: 6),
  });

  final String label;
  final Key? labelKey;
  final EdgeInsetsGeometry padding;
  final String amount;
  final String? caption;
  final bool emphasize;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final text = context.theme.textTheme;
    final style = emphasize
        ? text.titleSmall?.copyWith(color: color)
        : text.bodyMedium?.copyWith(color: color ?? context.colors.onSurfaceVariant);
    // Amounts line up in columns.
    final amountStyle = (emphasize ? text.titleLarge?.copyWith(fontSize: 19) : text.titleSmall)?.copyWith(
      color: color,
      fontFeatures: const [FontFeature.tabularFigures()],
    );

    return Padding(
      padding: padding,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: emphasize ? CrossAxisAlignment.center : CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Text(label, key: labelKey, style: style),
              ),
              const SizedBox(width: Gaps.m),
              FittedAmount(amount, style: amountStyle),
            ],
          ),
          if (caption != null) ...[
            const SizedBox(height: 2),
            Text(caption!, style: text.bodySmall?.copyWith(color: context.colors.onSurfaceVariant)),
          ],
        ],
      ),
    );
  }
}

/// The end of a row that must stay on one line (an amount, opening hours):
/// takes at most two thirds of a card and gets smaller, instead of
/// overflowing, when the text is enlarged on a narrow phone.
class FittedAmount extends StatelessWidget {
  const FittedAmount(this.text, {super.key, this.style});

  final String text;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => ConstrainedBox(
    constraints: BoxConstraints(maxWidth: (MediaQuery.sizeOf(context).width - 2 * Gaps.xxl) * 0.62),
    child: FittedBox(
      fit: BoxFit.scaleDown,
      alignment: AlignmentDirectional.centerEnd,
      child: Text(text, style: style, maxLines: 1),
    ),
  );
}
