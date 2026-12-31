import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/page_bar.dart';
import '../../../shared/widgets/state_views.dart';
import '../../../shared/widgets/surfaces.dart';
import '../application/order_providers.dart';
import '../data/order_repository.dart';
import 'order_card.dart';
import 'start_order.dart';

class OrdersScreen extends StatelessWidget {
  const OrdersScreen({super.key});

  @override
  Widget build(BuildContext context) => DefaultTabController(
    length: 2,
    child: Scaffold(
      appBar: PageBar(title: context.l10n.navOrders),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.page, 2, Gaps.page, 0),
            child: SegmentTrack(
              child: TabBar(
                tabs: [
                  Tab(height: 41, text: context.l10n.ordersActive),
                  Tab(height: 41, text: context.l10n.ordersHistory),
                ],
              ),
            ),
          ),
          const Expanded(
            child: TabBarView(children: [_OrderList(OrderListState.open), _OrderList(OrderListState.closed)]),
          ),
        ],
      ),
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
                        ? MessageAction(label: context.l10n.placeOrder, onPressed: () => startOrder(context))
                        : null,
                  ),
                ],
              )
            : Column(
                children: [
                  if (page.staleSince != null)
                    const Padding(
                      padding: EdgeInsets.only(top: Gaps.m),
                      child: StaleBanner(),
                    ),
                  Expanded(
                    child: ListView.separated(
                      padding: const EdgeInsets.fromLTRB(Gaps.page, 14, Gaps.page, Gaps.page),
                      itemCount: page.items.length + (page.hasMore ? 1 : 0),
                      separatorBuilder: (_, _) => const SizedBox(height: 14),
                      itemBuilder: (context, i) => i == page.items.length
                          ? LoadMoreFooter(
                              loading: page.loadingMore,
                              error: page.loadMoreError,
                              onLoadMore: () => ref.read(provider.notifier).loadMore(),
                            )
                          : OrderCard(
                              compact: true,
                              order: page.items[i],
                              onTap: () => context.go(Routes.order(page.items[i].id)),
                            ),
                    ),
                  ),
                ],
              ),
      ),
    );
  }
}
