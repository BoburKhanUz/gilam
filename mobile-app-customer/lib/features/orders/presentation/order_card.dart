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

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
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
                      style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                    ),
                  ),
                  const SizedBox(width: Gaps.s),
                  Flexible(child: StatusBadge(order.status, awaitingConfirmation: order.awaitingFinalConfirmation)),
                ],
              ),
              if (order.factory != null) ...[
                const SizedBox(height: 2),
                Text(order.factory!.displayName, style: TextStyle(color: context.colors.onSurfaceVariant)),
              ],
              const SizedBox(height: Gaps.m),
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(order.isFinal ? l.finalPrice : l.estimatedPrice, style: context.theme.textTheme.bodySmall),
                        Text(
                          context.money(order.displayTotal),
                          style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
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
    );
  }
}
