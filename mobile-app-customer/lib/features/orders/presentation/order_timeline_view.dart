import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../application/order_timeline.dart';
import '../data/order_models.dart';

/// ✓ done (with time) · ● current · ○ upcoming — text + icons, not colour alone.
class OrderTimelineView extends StatelessWidget {
  const OrderTimelineView({super.key, required this.order});

  final OrderDetail order;

  @override
  Widget build(BuildContext context) {
    final steps = buildTimeline(order);

    return Column(
      children: [
        for (var i = 0; i < steps.length; i++) _StepRow(step: steps[i], order: order, isLast: i == steps.length - 1),
      ],
    );
  }
}

class _StepRow extends StatelessWidget {
  const _StepRow({required this.step, required this.order, required this.isLast});

  final TimelineStep step;
  final OrderDetail order;
  final bool isLast;

  String? _subtitle(BuildContext context) {
    final l = context.l10n;
    if (step.note != null) return l.cancellationReason(step.note!);
    if (step.status == OrderStatus.measuring && step.state != TimelineState.upcoming) {
      if (order.awaitingFinalConfirmation) return l.awaitingConfirmation;
      if (order.finalConfirmedAt != null) return l.priceConfirmed;
      if (order.finalPricedAt != null) return l.finalPriced;
    }

    return step.at == null ? null : context.dateTime(step.at!);
  }

  @override
  Widget build(BuildContext context) {
    final negative = step.status == OrderStatus.cancelled || step.status == OrderStatus.rejected;
    final status = StatusColors.of(context);
    final color = switch (step.state) {
      TimelineState.done => status.success,
      TimelineState.current =>
        negative ? context.colors.error : (order.awaitingFinalConfirmation ? status.attention : context.colors.primary),
      TimelineState.upcoming => context.colors.outline,
    };
    final icon = switch (step.state) {
      TimelineState.done => Icons.check_circle_rounded,
      TimelineState.current => negative ? Icons.cancel_rounded : Icons.radio_button_checked_rounded,
      TimelineState.upcoming => Icons.radio_button_unchecked_rounded,
    };
    final subtitle = _subtitle(context);

    return Semantics(
      label: '${context.statusLabel(step.status)}${subtitle == null ? '' : ', $subtitle'}',
      excludeSemantics: true,
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            SizedBox(
              width: 32,
              child: Column(
                children: [
                  Icon(icon, color: color, size: 24),
                  if (!isLast)
                    Expanded(
                      child: Container(
                        width: 2,
                        color: step.state == TimelineState.done ? status.success : context.colors.outlineVariant,
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(width: Gaps.m),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.only(bottom: Gaps.l),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Icon(
                          StatusBadge.iconOf(step.status),
                          size: 18,
                          color: step.state == TimelineState.upcoming
                              ? context.colors.outline
                              : context.colors.onSurface,
                        ),
                        const SizedBox(width: Gaps.s),
                        Flexible(
                          child: Text(
                            context.statusLabel(step.status),
                            style: TextStyle(
                              fontWeight: step.state == TimelineState.current ? FontWeight.w700 : FontWeight.w500,
                              color: step.state == TimelineState.upcoming ? context.colors.onSurfaceVariant : null,
                            ),
                          ),
                        ),
                      ],
                    ),
                    if (subtitle != null)
                      Text(
                        subtitle,
                        style: context.theme.textTheme.bodySmall?.copyWith(
                          color: step.state == TimelineState.current ? color : context.colors.onSurfaceVariant,
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
