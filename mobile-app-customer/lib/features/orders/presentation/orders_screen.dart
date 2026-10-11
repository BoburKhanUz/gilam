import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../application/order_providers.dart';
import '../data/order_repository.dart';
import 'order_card.dart';

class OrdersScreen extends StatelessWidget {
  const OrdersScreen({super.key});

  @override
  Widget build(BuildContext context) => DefaultTabController(
    length: 2,
    child: Scaffold(
      appBar: AppBar(
        title: Text(context.l10n.navOrders),
        bottom: TabBar(
          tabs: [
            Tab(text: context.l10n.ordersActive),
            Tab(text: context.l10n.ordersHistory),
          ],
        ),
      ),
      body: const TabBarView(children: [_OrderList(OrderListState.open), _OrderList(OrderListState.closed)]),
    ),
  );
}

class _OrderList extends ConsumerWidget {
  const _OrderList(this.listState);

  final OrderListState listState;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final provider = ordersProvider(listState);

    return AsyncBody(
      value: ref.watch(provider),
      onRetry: () => ref.invalidate(provider),
      data: (page) => RefreshIndicator(
        onRefresh: () async => ref.invalidate(provider),
        child: page.items.isEmpty
            ? ListView(
                children: [
                  const SizedBox(height: 80),
                  MessageView(
                    icon: Icons.receipt_long_outlined,
                    title: listState == OrderListState.open ? context.l10n.noActiveOrders : context.l10n.noClosedOrders,
                    action: listState == OrderListState.open
                        ? FilledButton(
                            onPressed: () => context.go(Routes.factories),
                            child: Text(context.l10n.placeOrder),
                          )
                        : null,
                  ),
                ],
              )
            : Column(
                children: [
                  if (page.staleSince != null) const StaleBanner(),
                  Expanded(
                    child: ListView.separated(
                      padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, Gaps.xl),
                      itemCount: page.items.length + (page.hasMore ? 1 : 0),
                      separatorBuilder: (_, _) => const SizedBox(height: Gaps.m),
                      itemBuilder: (context, i) => i == page.items.length
                          ? LoadMoreFooter(
                              loading: page.loadingMore,
                              error: page.loadMoreError,
                              onLoadMore: () => ref.read(provider.notifier).loadMore(),
                            )
                          : OrderCard(order: page.items[i], onTap: () => context.go(Routes.order(page.items[i].id))),
                    ),
                  ),
                ],
              ),
      ),
    );
  }
}
