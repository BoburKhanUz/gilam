import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart';

import '../../../core/network/api_page.dart';
import '../../../core/providers.dart';
import '../../../shared/models/paged.dart';
import '../data/order_models.dart';
import '../data/order_repository.dart';

final orderRepositoryProvider = Provider(
  (ref) => OrderRepository(ref.watch(apiClientProvider), ref.watch(localStoreProvider)),
);

class OrdersController extends AsyncNotifier<Paged<OrderSummary>> with PagedLoading<OrderSummary> {
  OrdersController(this.listState);

  final OrderListState listState;

  @override
  Future<Paged<OrderSummary>> build() async =>
      Paged.first(await ref.watch(orderRepositoryProvider).list(state: listState));

  @override
  Future<ApiPage<OrderSummary>> fetchPage(int page) async =>
      (await ref.read(orderRepositoryProvider).list(state: listState, page: page)).value;
}

final ordersProvider = AsyncNotifierProvider.autoDispose.family<OrdersController, Paged<OrderSummary>, OrderListState>(
  OrdersController.new,
);

/// Always fetched live (no cache): actions depend on the server state.
final orderDetailProvider = FutureProvider.autoDispose.family<OrderDetail, int>(
  (ref, id) => ref.watch(orderRepositoryProvider).show(id),
);

/// After any mutation of an order: refresh its detail and the lists.
void refreshOrders(void Function(ProviderOrFamily) invalidate, [int? orderId]) {
  if (orderId != null) invalidate(orderDetailProvider(orderId));
  invalidate(ordersProvider);
}
