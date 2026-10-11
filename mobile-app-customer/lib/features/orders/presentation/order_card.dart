import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../data/order_models.dart';

class OrderCard extends StatelessWidget {
  const OrderCard({super.key, required this.order, required this.onTap});

  final OrderSummary order;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final awaiting = order.awaitingFinalConfirmation;

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // The one moment the customer must act: an amber edge, not a louder card.
              if (awaiting)
                Container(key: const Key('order-card-awaiting'), width: 3, color: StatusColors.of(context).attention),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.all(Gaps.l),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              order.orderNumber,
                              style: context.theme.textTheme.titleMedium?.copyWith(
                                fontWeight: FontWeight.w700,
                                fontFeatures: const [FontFeature.tabularFigures()],
                              ),
                            ),
                          ),
                          const SizedBox(width: Gaps.s),
                          Flexible(child: StatusBadge(order.status, awaitingConfirmation: awaiting)),
                        ],
                      ),
                      if (order.factory != null) ...[
                        const SizedBox(height: Gaps.xs),
                        Text(
                          order.factory!.displayName,
                          style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
                        ),
                      ],
                      const SizedBox(height: Gaps.m),
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.end,
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  order.isFinal ? l.finalPrice : l.estimatedPrice,
                                  style: context.theme.textTheme.bodySmall?.copyWith(
                                    color: context.colors.onSurfaceVariant,
                                  ),
                                ),
                                Text(
                                  context.money(order.displayTotal),
                                  style: context.theme.textTheme.titleLarge?.copyWith(
                                    fontWeight: FontWeight.w700,
                                    fontFeatures: const [FontFeature.tabularFigures()],
                                  ),
                                ),
                              ],
                            ),
                          ),
                          // Shrinks (ellipsis) instead of overflowing narrow screens (Phase 15).
                          Flexible(child: PaymentBadge(order.paymentState)),
                        ],
                      ),
                      if (order.createdAt != null) ...[
                        const SizedBox(height: Gaps.s),
                        Text(
                          l.createdAtLabel(context.date(order.createdAt!)),
                          style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
                        ),
                      ],
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
