import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/models/paged.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../../factories/application/factory_providers.dart';
import '../../factories/application/location_service.dart';
import '../../factories/data/factory_models.dart';
import '../../factories/presentation/factory_card.dart';
import '../../orders/application/order_providers.dart';
import '../../orders/data/order_models.dart';
import '../../orders/data/order_repository.dart';
import '../../orders/presentation/order_card.dart';

class HomeScreen extends ConsumerWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final user = ref.watch(sessionProvider).value?.user;
    final firstName = user?.name.split(' ').first ?? '';
    final open = ref.watch(ordersProvider(OrderListState.open));

    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: () async {
            refreshOrders(ref.invalidate);
            ref.invalidate(nearbyProvider);
            ref.invalidate(factoryBrowseProvider);
          },
          child: ListView(
            padding: const EdgeInsets.only(bottom: Gaps.xl),
            children: [
              if (open.value?.staleSince != null) const StaleBanner(),
              Padding(
                padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.xl, Gaps.l, 0),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      firstName.isEmpty ? l.appName : l.homeGreeting(firstName),
                      style: context.theme.textTheme.titleLarge,
                    ),
                    const SizedBox(height: Gaps.xs),
                    Text(
                      l.homeHeadline,
                      style: context.theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
                    ),
                    const SizedBox(height: Gaps.l),
                    FilledButton.icon(
                      onPressed: () => context.go(Routes.factories),
                      icon: const Icon(Icons.add_rounded),
                      label: Text(l.placeOrder),
                    ),
                  ],
                ),
              ),
              ..._awaitingBanners(context, open.value?.items ?? const []),
              _ActiveOrder(orders: open),
              const _NearbySection(),
              _RecentOrders(),
            ],
          ),
        ),
      ),
    );
  }

  /// "Final price ready" — the one moment the customer must act.
  List<Widget> _awaitingBanners(BuildContext context, List<OrderSummary> orders) => [
    for (final order in orders.where((o) => o.awaitingFinalConfirmation))
      Padding(
        padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, 0),
        child: Card(
          color: AppColors.attention.withValues(alpha: 0.12),
          child: ListTile(
            leading: const Icon(Icons.price_check_rounded, color: AppColors.attention),
            title: Text(
              context.l10n.finalPriceBanner(order.orderNumber),
              style: const TextStyle(fontWeight: FontWeight.w600),
            ),
            trailing: const Icon(Icons.chevron_right_rounded),
            onTap: () => context.go(Routes.order(order.id)),
          ),
        ),
      ),
  ];
}

class _ActiveOrder extends StatelessWidget {
  const _ActiveOrder({required this.orders});

  final AsyncValue<Paged<OrderSummary>> orders;

  @override
  Widget build(BuildContext context) {
    final items = orders.value?.items ?? const <OrderSummary>[];
    final active = items.where((o) => !o.awaitingFinalConfirmation).firstOrNull ?? items.firstOrNull;
    if (orders.isLoading && !orders.hasValue) {
      return const Padding(padding: EdgeInsets.fromLTRB(Gaps.l, Gaps.xl, Gaps.l, 0), child: SkeletonBox(height: 140));
    }
    if (active == null) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle(
          context.l10n.activeOrder,
          trailing: items.length > 1
              ? TextButton(onPressed: () => context.go(Routes.orders), child: Text(context.l10n.seeAll))
              : null,
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
          child: OrderCard(order: active, onTap: () => context.go(Routes.order(active.id))),
        ),
      ],
    );
  }
}

class _NearbySection extends ConsumerWidget {
  const _NearbySection();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final nearby = ref.watch(nearbyProvider);
    final located = nearby.value?.location.hasPosition ?? false;
    final browse = ref.watch(factoryBrowseProvider(''));

    Widget cards(List<PublicFactory> factories) => Column(
      children: [
        for (final f in factories.take(3))
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.m),
            child: FactoryCard(factory: f, onTap: () => context.go(Routes.factory(f.id))),
          ),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle(
          located ? l.nearbyServices : l.popularServices,
          trailing: TextButton(onPressed: () => context.go(Routes.factories), child: Text(l.seeAll)),
        ),
        if (!located && !nearby.isLoading)
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.m),
            child: OutlinedButton.icon(
              onPressed: () => ref.read(nearbyProvider.notifier).locate(),
              icon: const Icon(Icons.my_location_rounded),
              label: Text(l.useMyLocation),
            ),
          ),
        if (nearby.value?.location.status == LocationStatus.denied)
          Padding(padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.m), child: Text(l.locationDenied)),
        if (located)
          nearby.value!.factories.isEmpty
              ? Padding(
                  padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
                  child: Text(l.noNearbyFactories),
                )
              : cards(nearby.value!.factories)
        else
          browse.when(
            data: (page) => cards(page.items),
            loading: () => const Padding(
              padding: EdgeInsets.symmetric(horizontal: Gaps.l),
              child: SkeletonBox(height: 110),
            ),
            error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(factoryBrowseProvider)),
          ),
      ],
    );
  }
}

class _RecentOrders extends ConsumerWidget {
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final closed = ref.watch(ordersProvider(OrderListState.closed));
    final open = ref.watch(ordersProvider(OrderListState.open));
    final items = closed.value?.items.take(3).toList() ?? const <OrderSummary>[];
    if (closed.isLoading || open.isLoading) return const SizedBox.shrink();
    if (items.isEmpty && (open.value?.items.isEmpty ?? false)) {
      return Padding(
        padding: const EdgeInsets.all(Gaps.l),
        child: MessageView(
          icon: Icons.receipt_long_outlined,
          title: context.l10n.noOrdersYet,
          message: context.l10n.noOrdersHint,
        ),
      );
    }
    if (items.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle(context.l10n.recentOrders),
        for (final order in items)
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.m),
            child: OrderCard(order: order, onTap: () => context.go(Routes.order(order.id))),
          ),
      ],
    );
  }
}
