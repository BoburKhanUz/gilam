import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../data/order_models.dart';

/// One order in a list: number, customer, status, money — long names and
/// large amounts wrap or ellipsize instead of overflowing.
class OrderCard extends StatelessWidget {
  const OrderCard({super.key, required this.order, required this.onTap});

  final OrderRow order;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final muted = context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant);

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
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: Text(
                      order.orderNumber,
                      style: context.theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  const SizedBox(width: Gaps.s),
                  if (order.createdAt != null) Text(context.date(order.createdAt!), style: muted),
                ],
              ),
              const SizedBox(height: Gaps.xs),
              Text(order.customerName, maxLines: 2, overflow: TextOverflow.ellipsis),
              Text(UzPhone.format(order.customerPhone), style: muted),
              const SizedBox(height: Gaps.s),
              Wrap(
                spacing: Gaps.s,
                runSpacing: Gaps.xs,
                children: [
                  StatusBadge(order.status, awaitingConfirmation: order.awaitingFinalConfirmation),
                  PaymentBadge(order.paymentState),
                  if (order.source == 'app')
                    InfoPill(icon: Icons.smartphone_rounded, label: l.sourceApp, color: context.colors.secondary),
                ],
              ),
              const SizedBox(height: Gaps.s),
              Wrap(
                spacing: Gaps.l,
                runSpacing: Gaps.xs,
                children: [
                  Text(
                    '${order.finalTotal == null ? l.estimateShort : l.finalShort}: ${context.money(order.displayTotal)}',
                    style: context.theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
                  ),
                  if (order.remainingAmount > 0)
                    Text(
                      l.remainingAmount(context.money(order.remainingAmount)),
                      style: const TextStyle(color: AppColors.attention),
                    ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
