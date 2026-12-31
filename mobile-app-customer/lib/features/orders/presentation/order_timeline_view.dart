import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/line_icon.dart';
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
        for (final (i, step) in steps.indexed)
          _StepRow(step: step, order: order, isFirst: i == 0, isLast: i == steps.length - 1),
      ],
    );
  }
}

class _StepRow extends StatelessWidget {
  const _StepRow({required this.step, required this.order, required this.isFirst, required this.isLast});

  final TimelineStep step;
  final OrderDetail order;
  final bool isFirst;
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
    final text = context.theme.textTheme;
    final negative = step.status == OrderStatus.cancelled || step.status == OrderStatus.rejected;
    final current = step.state == TimelineState.current;
    // The one step the customer has to act on says what to do.
    final awaiting = current && order.awaitingFinalConfirmation && step.status == OrderStatus.measuring;
    final subtitle = _subtitle(context);
    final time = step.at != null && subtitle == context.dateTime(step.at!);
    final note = text.bodySmall?.copyWith(
      fontSize: time ? 12 : 13,
      color: current && !time
          ? (negative ? context.colors.error : context.colors.primary)
          : context.colors.onSurfaceVariant,
    );
    final dot = switch (step.state) {
      TimelineState.done => LineIcon(Icons.check_circle_rounded, size: 21.6, color: context.colors.primary),
      TimelineState.upcoming => LineIcon(
        Icons.radio_button_unchecked_rounded,
        size: 21.6,
        color: AppTheme.fieldEdge(context.colors),
      ),
      TimelineState.current when negative => LineIcon(Icons.cancel_rounded, size: 21.6, color: context.colors.error),
      TimelineState.current => Container(
        width: 18,
        height: 18,
        decoration: BoxDecoration(
          color: context.colors.surface,
          shape: BoxShape.circle,
          border: Border.all(width: 5, color: awaiting ? BrandColors.red : context.colors.primary),
        ),
      ),
    };

    return Semantics(
      label: '${context.statusLabel(step.status)}${subtitle == null ? '' : ', $subtitle'}',
      excludeSemantics: true,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          // The line down to the next step; its dot covers the end.
          if (!isLast)
            Positioned(
              left: 8,
              top: 25,
              bottom: 0,
              width: 2,
              child: ColoredBox(
                color: step.state == TimelineState.done ? context.colors.primary : context.colors.outlineVariant,
              ),
            ),
          if (!isFirst)
            Positioned(
              left: 8,
              top: 0,
              height: 7,
              width: 2,
              child: ColoredBox(
                color: step.state == TimelineState.upcoming ? context.colors.outlineVariant : context.colors.primary,
              ),
            ),
          Positioned(left: -3, top: 4, width: 24, height: 24, child: Center(child: dot)),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const SizedBox(width: 18 + Gaps.m, height: 32),
              Expanded(
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 32),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 6),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        // The time drops to its own line when both do not fit.
                        SizedBox(
                          width: double.infinity,
                          child: Wrap(
                            alignment: WrapAlignment.spaceBetween,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            spacing: Gaps.s,
                            children: [
                              Text(
                                awaiting ? context.l10n.timelineAwaiting : context.statusLabel(step.status),
                                style: text.bodyMedium?.copyWith(
                                  fontSize: 14,
                                  fontWeight: current ? FontWeight.w600 : FontWeight.w400,
                                  color: step.state == TimelineState.upcoming ? context.colors.onSurfaceVariant : null,
                                ),
                              ),
                              if (time) Text(subtitle!, style: note),
                            ],
                          ),
                        ),
                        if (subtitle != null && !time && !awaiting) Text(subtitle, style: note),
                      ],
                    ),
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
