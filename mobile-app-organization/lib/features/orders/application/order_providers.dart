import 'package:carpet_mobile_core/models/paged.dart';
import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:carpet_mobile_core/storage/read_through.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart';

import '../../../core/providers.dart';
import '../data/order_models.dart';
import '../data/order_repository.dart';

final orderRepositoryProvider = Provider(
  (ref) => OrderRepository(ref.watch(apiClientProvider), ref.watch(localStoreProvider)),
);

/// The orders tab's filters (search is debounced by the screen).
class OrderFilterController extends Notifier<OrderFilter> {
  @override
  OrderFilter build() => const OrderFilter();

  void set(OrderFilter filter) => state = filter;
}

final orderFilterProvider = NotifierProvider<OrderFilterController, OrderFilter>(OrderFilterController.new);

/// Server-side filtered, paginated list (never "load everything").
class OrdersController extends AsyncNotifier<Paged<OrderRow>> with PagedLoading<OrderRow> {
  OrdersController(this.filter);

  final OrderFilter filter;

  @override
  Future<Paged<OrderRow>> build() async => Paged.first(await ref.watch(orderRepositoryProvider).list(filter));

  @override
  Future<ApiPage<OrderRow>> fetchPage(int page) async =>
      (await ref.read(orderRepositoryProvider).list(filter, page: page)).value;
}

final ordersProvider = AsyncNotifierProvider.autoDispose.family<OrdersController, Paged<OrderRow>, OrderFilter>(
  OrdersController.new,
);

final orderSummaryProvider = FutureProvider.autoDispose<Loaded<OrderSummaryCounts>>(
  (ref) => ref.watch(orderRepositoryProvider).summary(),
);

/// Always live (no cache): action buttons come from this state's `staff_actions`.
class OrderDetailController extends AsyncNotifier<OrderDetail> {
  OrderDetailController(this.id);

  final int id;

  @override
  Future<OrderDetail> build() => ref.watch(orderRepositoryProvider).show(id);

  /// Runs one mutation; on success shows the server's updated order and
  /// refreshes lists and counts. Errors (403 / 422 …) are rethrown to the
  /// caller for a message — the shown order stays as it was.
  Future<void> run(Future<OrderDetail> Function(OrderRepository repository) action) async {
    final updated = await action(ref.read(orderRepositoryProvider));
    if (!ref.mounted) return;
    state = AsyncData(updated);
    refreshOrderLists(ref.invalidate);
  }
}

final orderDetailProvider = AsyncNotifierProvider.autoDispose.family<OrderDetailController, OrderDetail, int>(
  OrderDetailController.new,
);

final orderPaymentsProvider = FutureProvider.autoDispose.family<List<PaymentRecord>, int>(
  (ref, id) => ref.watch(orderRepositoryProvider).orderPayments(id),
);

/// After a change: the lists, counts and journals that may show it.
void refreshOrderLists(void Function(ProviderOrFamily) invalidate) {
  invalidate(ordersProvider);
  invalidate(orderSummaryProvider);
  invalidate(orderPaymentsProvider);
}
