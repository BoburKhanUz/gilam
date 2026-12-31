import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../application/order_timeline.dart';
import '../data/order_models.dart';

class OrderCard extends StatelessWidget {
  const OrderCard({super.key, required this.order, required this.onTap, this.compact = false});

  final OrderSummary order;
  final VoidCallback onTap;

  /// One of many in a list, without the payment and the names of the steps.
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final awaiting = order.awaitingFinalConfirmation;
    final progress = orderProgress(order.status);
    final text = context.theme.textTheme;
    final muted = text.bodySmall?.copyWith(color: context.colors.onSurfaceVariant);
    const digits = [FontFeature.tabularFigures()];
    final priceLabel = Text(
      order.isFinal ? l.finalPrice : l.estimatedPrice,
      style: compact ? muted : muted?.copyWith(fontSize: 12),
    );
    final amount = Text(
      context.money(order.displayTotal),
      style: text.titleLarge?.copyWith(fontSize: compact ? 19 : 21, height: 1.35, fontFeatures: digits),
    );

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(Gaps.l),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // The badge moves below the number when both do not fit.
              Wrap(
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.center,
                spacing: Gaps.s,
                runSpacing: Gaps.s,
                children: [
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(order.orderNumber, style: text.titleSmall?.copyWith(fontFeatures: digits)),
                      const SizedBox(height: 2),
                      Text(
                        [
                          ?order.factory?.displayName,
                          if (order.createdAt != null) context.date(order.createdAt!),
                        ].join(' · '),
                        style: muted,
                      ),
                    ],
                  ),
                  StatusBadge(
                    order.status,
                    key: awaiting ? const Key('order-card-awaiting') : null,
                    awaitingConfirmation: awaiting,
                    brief: true,
                    showIcon: !compact && !awaiting,
                  ),
                ],
              ),
              if (progress != null) ...[
                const SizedBox(height: Gaps.m),
                OrderProgressBar(done: progress),
                if (!compact) ...[const SizedBox(height: 6), _StepNames(done: progress)],
              ],
              const SizedBox(height: Gaps.m),
              if (compact)
                Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: Gaps.s,
                  children: [priceLabel, amount],
                )
              else ...[
                Divider(color: AppTheme.hairline(context.colors)),
                const SizedBox(height: Gaps.m),
                Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: Gaps.s,
                  runSpacing: Gaps.s,
                  children: [
                    Column(crossAxisAlignment: CrossAxisAlignment.start, children: [priceLabel, amount]),
                    PaymentBadge(order.paymentState),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// The main steps under the bar; the present one stands out.
class _StepNames extends StatelessWidget {
  const _StepNames({required this.done});

  final int done;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final current = (done - 2).clamp(0, 3);

    return ExcludeSemantics(
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          for (final (i, name) in [l.progressAccepted, l.progressWashed, l.statusReady, l.statusCompleted].indexed)
            Flexible(
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Text.rich(
                  TextSpan(text: name),
                  style: context.theme.textTheme.bodySmall?.copyWith(
                    fontSize: 12,
                    height: 1.35,
                    fontWeight: i == current ? FontWeight.w600 : FontWeight.w400,
                    color: i == current ? context.colors.onSurface : context.colors.onSurfaceVariant,
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// Five segments; the words are in the status badge next to it.
class OrderProgressBar extends StatelessWidget {
  const OrderProgressBar({super.key, required this.done});

  final int done;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Row(
      children: [
        for (var i = 0; i < 5; i++) ...[
          if (i > 0) const SizedBox(width: Gaps.xs),
          Expanded(
            child: Container(
              height: 6,
              decoration: BoxDecoration(
                color: i < done ? context.colors.primary : context.colors.surfaceContainerHighest,
                borderRadius: BorderRadius.circular(3),
              ),
            ),
          ),
        ],
      ],
    ),
  );
}
