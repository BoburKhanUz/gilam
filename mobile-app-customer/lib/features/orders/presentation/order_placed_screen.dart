import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../application/order_providers.dart';

class OrderPlacedScreen extends ConsumerWidget {
  const OrderPlacedScreen({super.key, required this.orderId});

  final int orderId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final order = ref.watch(orderDetailProvider(orderId)).value;

    final success = StatusColors.of(context);

    return Scaffold(
      body: SafeArea(
        // Scrolls instead of overflowing on short screens or with large text.
        child: LayoutBuilder(
          builder: (context, constraints) => SingleChildScrollView(
            padding: const EdgeInsets.all(Gaps.xl),
            child: ConstrainedBox(
              constraints: BoxConstraints(minHeight: constraints.maxHeight - Gaps.xl * 2),
              child: IntrinsicHeight(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const Spacer(),
                    Center(
                      child: Container(
                        width: 104,
                        height: 104,
                        decoration: BoxDecoration(color: success.successContainer, shape: BoxShape.circle),
                        child: Icon(
                          Icons.check_circle_rounded,
                          size: 64,
                          color: success.success,
                          semanticLabel: l.orderPlaced,
                        ),
                      ),
                    ),
                    const SizedBox(height: Gaps.xl),
                    Text(
                      l.orderPlaced,
                      textAlign: TextAlign.center,
                      style: context.theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
                    ),
                    const SizedBox(height: Gaps.m),
                    if (order != null) ...[
                      Text(
                        order.orderNumber,
                        textAlign: TextAlign.center,
                        style: context.theme.textTheme.titleMedium?.copyWith(
                          fontFeatures: const [FontFeature.tabularFigures()],
                        ),
                      ),
                      const SizedBox(height: Gaps.s),
                      Center(child: StatusBadge(order.status)),
                      const SizedBox(height: Gaps.s),
                      Text(
                        '${l.estimatedPrice}: ${context.money(order.estimated.total)}',
                        textAlign: TextAlign.center,
                        style: context.theme.textTheme.bodyLarge,
                      ),
                    ],
                    const SizedBox(height: Gaps.m),
                    Text(
                      l.orderPlacedExplain,
                      textAlign: TextAlign.center,
                      style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
                    ),
                    const Spacer(),
                    const SizedBox(height: Gaps.xl),
                    FilledButton(onPressed: () => context.go(Routes.order(orderId)), child: Text(l.viewOrder)),
                    const SizedBox(height: Gaps.m),
                    OutlinedButton(onPressed: () => context.go(Routes.home), child: Text(l.navHome)),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
