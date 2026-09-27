import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/models/enums.dart';
import '../../../shared/widgets/context_ext.dart';
import '../data/order_models.dart';

/// pending → accepted → (pickup) → received → measuring → washing → drying
/// → ready → (delivering) → completed. Done steps are marked, the current
/// one is prominent, future ones muted; pickup / delivery only when the
/// order has them. Built from the order's real status (never guessed).
class WorkflowIndicator extends StatelessWidget {
  const WorkflowIndicator({super.key, required this.order});

  final OrderDetail order;

  static List<OrderStatus> stepsOf(OrderDetail order) => [
    OrderStatus.pending,
    OrderStatus.accepted,
    if (order.pickupRequired) OrderStatus.pickup,
    OrderStatus.received,
    OrderStatus.measuring,
    OrderStatus.washing,
    OrderStatus.drying,
    OrderStatus.ready,
    if (order.deliveryRequired) OrderStatus.delivering,
    OrderStatus.completed,
  ];

  @override
  Widget build(BuildContext context) {
    final steps = stepsOf(order);
    final current = steps.indexOf(order.status);
    if (current < 0) return const SizedBox.shrink(); // cancelled / rejected: shown as a banner

    return Semantics(
      label: context.l10n.workflowProgress(current + 1, steps.length, context.statusLabel(order.status)),
      excludeSemantics: true,
      child: SizedBox(
        height: 64,
        child: ListView.separated(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
          itemCount: steps.length,
          separatorBuilder: (_, i) => Center(
            child: Container(
              width: 16,
              height: 2,
              color: i < current ? AppColors.success : context.colors.outlineVariant,
            ),
          ),
          itemBuilder: (context, i) {
            final done = i < current;
            final isCurrent = i == current;
            final color = done
                ? AppColors.success
                : isCurrent
                ? context.colors.primary
                : context.colors.outline;

            return Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                CircleAvatar(
                  radius: isCurrent ? 14 : 11,
                  backgroundColor: isCurrent ? color : color.withValues(alpha: 0.12),
                  child: Icon(
                    done ? Icons.check_rounded : Icons.circle,
                    size: done ? 14 : 8,
                    color: isCurrent ? context.colors.onPrimary : color,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  context.statusLabel(steps[i]),
                  style: TextStyle(
                    fontSize: 11,
                    fontWeight: isCurrent ? FontWeight.w700 : FontWeight.w400,
                    color: isCurrent ? context.colors.onSurface : context.colors.onSurfaceVariant,
                  ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}
