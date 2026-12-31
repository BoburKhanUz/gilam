import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/brand.dart';
import '../../../shared/widgets/context_ext.dart';
import '../application/order_providers.dart';
import '../data/order_models.dart';

class OrderPlacedScreen extends ConsumerWidget {
  const OrderPlacedScreen({super.key, required this.orderId});

  final int orderId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final order = ref.watch(orderDetailProvider(orderId)).value;
    final text = context.theme.textTheme;

    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        backgroundColor: BrandColors.navy,
        body: SafeArea(
          child: Column(
            children: [
              Expanded(
                // Scrolls instead of overflowing on short screens or with large text.
                child: Center(
                  child: SingleChildScrollView(
                    padding: const EdgeInsets.symmetric(horizontal: 28, vertical: Gaps.page),
                    child: Column(
                      children: [
                        DiamondCheck(semanticLabel: l.orderPlaced),
                        const SizedBox(height: 22),
                        Text(
                          l.orderPlaced,
                          textAlign: TextAlign.center,
                          style: text.headlineMedium?.copyWith(color: Colors.white),
                        ),
                        const SizedBox(height: Gaps.s),
                        Text(
                          l.orderPlacedExplain,
                          textAlign: TextAlign.center,
                          style: text.bodyLarge?.copyWith(color: BrandColors.onNavyMuted),
                        ),
                        if (order != null) ...[const SizedBox(height: 22), _Summary(order: order)],
                      ],
                    ),
                  ),
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(Gaps.page, 0, Gaps.page, Gaps.xl),
                child: Column(
                  children: [
                    FilledButton(
                      style: FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: BrandColors.navy),
                      onPressed: () => context.go(Routes.order(orderId)),
                      child: Text(l.viewOrder),
                    ),
                    const SizedBox(height: 10),
                    TextButton(
                      style: TextButton.styleFrom(
                        foregroundColor: Colors.white,
                        minimumSize: const Size.fromHeight(48),
                        textStyle: text.titleSmall?.copyWith(fontSize: 16),
                      ),
                      onPressed: () => context.go(Routes.home),
                      child: Text(l.navHome),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Summary extends StatelessWidget {
  const _Summary({required this.order});

  final OrderDetail order;

  @override
  Widget build(BuildContext context) {
    final text = context.theme.textTheme;
    const digits = [FontFeature.tabularFigures()];
    final quiet = text.bodyMedium?.copyWith(fontSize: 14, color: BrandColors.onNavyMuted, fontFeatures: digits);

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(Gaps.l),
      decoration: BoxDecoration(color: BrandColors.navyDeep, borderRadius: BorderRadius.circular(Radii.container)),
      child: Column(
        children: [
          Text(order.orderNumber, textAlign: TextAlign.center, style: quiet),
          const SizedBox(height: Gaps.s),
          Text(context.l10n.estimatedPrice, textAlign: TextAlign.center, style: quiet),
          const SizedBox(height: Gaps.xs),
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              context.money(order.estimated.total),
              style: text.headlineMedium?.copyWith(fontSize: 28, color: Colors.white, fontFeatures: digits),
            ),
          ),
        ],
      ),
    );
  }
}
