import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/models/enums.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/select_button.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/order_providers.dart';
import '../data/order_repository.dart';
import 'order_card.dart';

/// The factory's orders: server-side search (debounced), filters and pages.
class OrdersScreen extends ConsumerStatefulWidget {
  const OrdersScreen({super.key});

  @override
  ConsumerState<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends ConsumerState<OrdersScreen> {
  static const debounce = Duration(milliseconds: 400);
  late final _search = TextEditingController(text: ref.read(orderFilterProvider).search);
  Timer? _timer;

  @override
  void dispose() {
    _timer?.cancel();
    _search.dispose();
    super.dispose();
  }

  void _onSearch(String text) {
    _timer?.cancel();
    _timer = Timer(debounce, () {
      final filter = ref.read(orderFilterProvider);
      if (filter.search != text.trim()) {
        ref.read(orderFilterProvider.notifier).set(filter.copyWith(search: text.trim()));
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final filter = ref.watch(orderFilterProvider);
    final orders = ref.watch(ordersProvider(filter));
    final canCreate = ref.watch(orgContextProvider).canAll([Perm.ordersCreate, Perm.customersView]);
    final notifier = ref.read(orderFilterProvider.notifier);

    final active = <Widget>[
      if (filter.attention != null)
        InputChip(
          label: Text(context.attentionLabel(filter.attention!)),
          onDeleted: () => notifier.set(filter.copyWith(attention: () => null)),
        ),
      if (filter.status != null)
        InputChip(
          label: Text(context.statusLabel(filter.status!)),
          onDeleted: () => notifier.set(filter.copyWith(status: () => null)),
        ),
      if (filter.paymentState != null)
        InputChip(
          label: Text(context.paymentLabel(filter.paymentState!)),
          onDeleted: () => notifier.set(filter.copyWith(paymentState: () => null)),
        ),
    ];

    return Scaffold(
      appBar: AppBar(title: Text(l.navOrders)),
      floatingActionButton: canCreate
          ? FloatingActionButton.extended(
              onPressed: () => context.push(Routes.newOrder),
              icon: const Icon(Icons.add_rounded),
              label: Text(l.newOrder),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, Gaps.s),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _search,
                    onChanged: _onSearch,
                    textInputAction: TextInputAction.search,
                    decoration: InputDecoration(
                      hintText: l.searchOrdersHint,
                      prefixIcon: const Icon(Icons.search_rounded),
                      suffixIcon: _search.text.isEmpty
                          ? null
                          : IconButton(
                              tooltip: l.clear,
                              icon: const Icon(Icons.close_rounded),
                              onPressed: () {
                                _search.clear();
                                _onSearch('');
                              },
                            ),
                    ),
                  ),
                ),
                const SizedBox(width: Gaps.s),
                IconButton.filledTonal(
                  tooltip: l.filters,
                  icon: const Icon(Icons.tune_rounded),
                  onPressed: () => showModalBottomSheet<void>(
                    context: context,
                    showDragHandle: true,
                    isScrollControlled: true,
                    builder: (_) => const _FilterSheet(),
                  ),
                ),
              ],
            ),
          ),
          if (active.isNotEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
              child: Align(
                alignment: Alignment.centerLeft,
                child: Wrap(spacing: Gaps.s, runSpacing: Gaps.xs, children: active),
              ),
            ),
          if (orders.value?.staleSince != null) const StaleBanner(),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () async {
                ref.invalidate(ordersProvider(filter));
                await ref.read(ordersProvider(filter).future);
              },
              child: AsyncBody(
                value: orders,
                onRetry: () => ref.invalidate(ordersProvider(filter)),
                data: (page) {
                  if (page.items.isEmpty) {
                    return ListView(
                      children: [
                        const SizedBox(height: Gaps.xxl),
                        MessageView(
                          icon: Icons.receipt_long_outlined,
                          title: filter.isDefault ? l.ordersEmpty : l.ordersNoMatch,
                          message: filter.isDefault ? null : l.ordersNoMatchHint,
                        ),
                      ],
                    );
                  }

                  return ListView.separated(
                    padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 96),
                    itemCount: page.items.length + (page.hasMore ? 1 : 0),
                    separatorBuilder: (_, _) => const SizedBox(height: Gaps.m),
                    itemBuilder: (context, index) {
                      if (index == page.items.length) {
                        return LoadMoreFooter(
                          loading: page.loadingMore,
                          error: page.loadMoreError,
                          onLoadMore: () => ref.read(ordersProvider(filter).notifier).loadMore(),
                        );
                      }
                      final order = page.items[index];

                      return OrderCard(order: order, onTap: () => context.push(Routes.order(order.id)));
                    },
                  );
                },
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Server-side filters as real buttons (radio groups), not fake checkboxes.
class _FilterSheet extends ConsumerWidget {
  const _FilterSheet();

  static const _statuses = [
    OrderStatus.pending,
    OrderStatus.accepted,
    OrderStatus.pickup,
    OrderStatus.received,
    OrderStatus.measuring,
    OrderStatus.washing,
    OrderStatus.drying,
    OrderStatus.ready,
    OrderStatus.delivering,
    OrderStatus.completed,
    OrderStatus.cancelled,
    OrderStatus.rejected,
  ];

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final filter = ref.watch(orderFilterProvider);
    final notifier = ref.read(orderFilterProvider.notifier);

    Widget group<T>(String title, List<T> values, T? selected, String Function(T) label, void Function(T?) onSelect) =>
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(Gaps.xl, Gaps.m, Gaps.xl, Gaps.xs),
              child: Text(title, style: context.theme.textTheme.titleSmall),
            ),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: Gaps.xl),
              child: Wrap(
                spacing: Gaps.s,
                runSpacing: Gaps.xs,
                children: [
                  for (final v in values)
                    SelectButton(
                      label: label(v),
                      selected: v == selected,
                      onPressed: () => onSelect(v == selected ? null : v),
                    ),
                ],
              ),
            ),
          ],
        );

    return SafeArea(
      child: SingleChildScrollView(
        padding: const EdgeInsets.only(bottom: Gaps.xl),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            group(
              l.filterWorkQueue,
              Attention.values,
              filter.attention,
              context.attentionLabel,
              (v) => notifier.set(filter.copyWith(attention: () => v)),
            ),
            group(
              l.filterStatus,
              _statuses,
              filter.status,
              context.statusLabel,
              (v) => notifier.set(filter.copyWith(status: () => v)),
            ),
            group(
              l.filterPayment,
              const [PaymentState.unpaid, PaymentState.partiallyPaid, PaymentState.paid, PaymentState.overpaid],
              filter.paymentState,
              context.paymentLabel,
              (v) => notifier.set(filter.copyWith(paymentState: () => v)),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(Gaps.xl, Gaps.l, Gaps.xl, 0),
              child: Row(
                children: [
                  Expanded(
                    child: OutlinedButton(
                      onPressed: () => notifier.set(OrderFilter(search: filter.search)),
                      child: Text(l.resetFilters),
                    ),
                  ),
                  const SizedBox(width: Gaps.m),
                  Expanded(
                    child: FilledButton(onPressed: () => Navigator.of(context).pop(), child: Text(l.showResults)),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
