import 'package:carpet_mobile_core/network/idempotency.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/api_page.dart';
import '../../../core/storage/local_store.dart';
import '../../../core/storage/read_through.dart';
import 'order_models.dart';

enum OrderListState { open, closed }

/// `customer/orders` (docs/api/v1/orders.md, customer.md).
class OrderRepository {
  OrderRepository(this._api, this._store);

  final ApiClient _api;
  final LocalStore _store;

  static OrderDetail _detail(Map<String, dynamic> data) => OrderDetail.fromJson(data['order'] as Map<String, dynamic>);

  /// The first page of each list is cached (read-only).
  Future<Loaded<ApiPage<OrderSummary>>> list({required OrderListState state, int page = 1}) {
    Future<ApiPage<OrderSummary>> fetch() => _api.getPage(
      'customer/orders',
      OrderSummary.fromJson,
      query: {'state': state.name, 'page': page, 'per_page': 20},
    );
    if (page != 1) return fetch().then(Loaded.new);

    return readThrough(
      store: _store,
      key: 'orders.${state.name}',
      fetch: fetch,
      encode: (p) => {'items': p.items.map((o) => o.toJson()).toList(), 'total': p.total, 'last_page': p.lastPage},
      decode: (json) {
        final m = json! as Map<String, dynamic>;

        return ApiPage(
          items: (m['items'] as List<dynamic>).map((e) => OrderSummary.fromJson(e as Map<String, dynamic>)).toList(),
          currentPage: 1,
          lastPage: m['last_page'] as int,
          total: m['total'] as int,
        );
      },
    );
  }

  /// Always live: an order's state decides what the customer may do.
  Future<OrderDetail> show(int id) async => _detail(await _api.get('customer/orders/$id'));

  /// Places the order. With [submission] the request carries an
  /// `Idempotency-Key` (Phase 15): a retry of the same order after a
  /// timeout returns the first result instead of a second order.
  Future<OrderDetail> place({
    required int factoryId,
    required List<OrderLineInput> lines,
    required bool pickup,
    required bool delivery,
    int? pickupAddressId,
    int? deliveryAddressId,
    String? note,
    IdempotentSubmission? submission,
  }) async {
    final body = {
      'items': lines.map((l) => l.toJson()).toList(),
      'pickup_required': pickup,
      'delivery_required': delivery,
      if (pickup) 'pickup_address_id': pickupAddressId,
      if (delivery) 'delivery_address_id': deliveryAddressId,
      if (note != null && note.trim().isNotEmpty) 'customer_note': note.trim(),
    };
    final order = _detail(
      await _api.post(
        'customer/factories/$factoryId/orders',
        body: body,
        idempotencyKey: submission?.keyFor({'factory': factoryId, ...body}),
      ),
    );
    submission?.completed();

    return order;
  }

  /// Cancel, or decline the final price (same endpoint, reason required).
  Future<OrderDetail> cancel(int id, String reason) async =>
      _detail(await _api.post('customer/orders/$id/cancel', body: {'reason': reason.trim()}));

  Future<OrderDetail> confirmFinal(int id) async => _detail(await _api.post('customer/orders/$id/confirm-final'));

  /// One to five stars for a completed order, once.
  Future<OrderDetail> review(int id, int rating) async =>
      _detail(await _api.post('customer/orders/$id/review', body: {'rating': rating}));
}
