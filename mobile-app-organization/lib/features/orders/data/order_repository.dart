import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:carpet_mobile_core/network/idempotency.dart';
import 'package:carpet_mobile_core/storage/local_store.dart';
import 'package:carpet_mobile_core/storage/read_through.dart';

import '../../../shared/models/enums.dart';
import '../../../shared/models/report_period.dart';
import 'order_models.dart';

/// Server-side filters of `GET organization/orders` (docs/api/v1/orders.md).
class OrderFilter {
  const OrderFilter({this.search = '', this.status, this.attention, this.paymentState, this.customerId});

  final String search;
  final OrderStatus? status;
  final Attention? attention;
  final PaymentState? paymentState;
  final int? customerId;

  bool get isDefault =>
      search.isEmpty && status == null && attention == null && paymentState == null && customerId == null;

  OrderFilter copyWith({
    String? search,
    OrderStatus? Function()? status,
    Attention? Function()? attention,
    PaymentState? Function()? paymentState,
  }) => OrderFilter(
    search: search ?? this.search,
    status: status == null ? this.status : status(),
    attention: attention == null ? this.attention : attention(),
    paymentState: paymentState == null ? this.paymentState : paymentState(),
    customerId: customerId,
  );

  Map<String, dynamic> toQuery() => {
    'search': search.trim(),
    'status': status?.name,
    'attention': attention?.wire,
    'payment_state': paymentState?.wire,
    'factory_customer_id': customerId,
  };

  @override
  bool operator ==(Object other) =>
      other is OrderFilter &&
      other.search == search &&
      other.status == status &&
      other.attention == attention &&
      other.paymentState == paymentState &&
      other.customerId == customerId;

  @override
  int get hashCode => Object.hash(search, status, attention, paymentState, customerId);
}

/// `organization/orders*`, `organization/payments`, `organization/pricing/preview`.
class OrderRepository {
  OrderRepository(this._api, this._store);

  final ApiClient _api;
  final LocalStore _store;

  static const pageSize = 20;

  static OrderDetail _detail(Map<String, dynamic> data) => OrderDetail.fromJson(data['order'] as Map<String, dynamic>);

  /// Only the unfiltered first page is cached (read-only, offline banner).
  Future<Loaded<ApiPage<OrderRow>>> list(OrderFilter filter, {int page = 1}) {
    Future<ApiPage<OrderRow>> fetch() => _api.getPage(
      'organization/orders',
      OrderRow.fromJson,
      query: {...filter.toQuery(), 'page': page, 'per_page': pageSize},
    );
    if (page != 1 || !filter.isDefault) return fetch().then(Loaded.new);

    return readThrough(
      store: _store,
      key: 'orders.first',
      fetch: fetch,
      encode: (p) => {'items': p.items.map((o) => o.toJson()).toList(), 'total': p.total, 'last_page': p.lastPage},
      decode: (json) {
        final m = json! as Map<String, dynamic>;

        return ApiPage(
          items: (m['items'] as List<dynamic>).map((e) => OrderRow.fromJson(e as Map<String, dynamic>)).toList(),
          currentPage: 1,
          lastPage: m['last_page'] as int,
          total: m['total'] as int,
        );
      },
    );
  }

  Future<Loaded<OrderSummaryCounts>> summary() => readThrough(
    store: _store,
    key: 'orders.summary',
    fetch: () async =>
        OrderSummaryCounts.fromJson((await _api.get('organization/orders/summary'))['summary'] as Map<String, dynamic>),
    encode: (s) => s.toJson(),
    decode: (json) => OrderSummaryCounts.fromJson(Map<String, dynamic>.from(json! as Map)),
  );

  /// Always live: the server's state and `staff_actions` decide what can be done.
  Future<OrderDetail> show(int id) async => _detail(await _api.get('organization/orders/$id'));

  Future<OrderDetail> accept(int id) async => _detail(await _api.post('organization/orders/$id/accept'));

  Future<OrderDetail> reject(int id, String reason) async =>
      _detail(await _api.post('organization/orders/$id/reject', body: {'reason': reason.trim()}));

  Future<OrderDetail> cancel(int id, String reason) async =>
      _detail(await _api.post('organization/orders/$id/cancel', body: {'reason': reason.trim()}));

  Future<OrderDetail> advance(int id, OrderStatus to) async =>
      _detail(await _api.post('organization/orders/$id/status', body: {'status': to.name}));

  /// On the customer's behalf (e.g. confirmed by phone).
  Future<OrderDetail> confirmFinal(int id) async => _detail(await _api.post('organization/orders/$id/confirm-final'));

  Future<OrderDetail> measure(int id, int itemId, {String? length, String? width, String? quantity}) async => _detail(
    await _api.post(
      'organization/orders/$id/items/$itemId/measurement',
      body: {'length': ?length, 'width': ?width, 'quantity': ?quantity},
    ),
  );

  Future<OrderDetail> finalize(int id) async => _detail(await _api.post('organization/orders/$id/finalize'));

  Future<OrderDetail> addItem(int id, OrderLineInput line) async =>
      _detail(await _api.post('organization/orders/$id/items', body: line.toJson()));

  Future<OrderDetail> removeItem(int id, int itemId) async =>
      _detail(await _api.delete('organization/orders/$id/items/$itemId'));

  Future<OrderDetail> setInternalNote(int id, String? note) async => _detail(
    await _api.patch(
      'organization/orders/$id',
      body: {'internal_note': (note?.trim().isEmpty ?? true) ? null : note!.trim()},
    ),
  );

  /// `type` `fixed` | `percent` | null (remove).
  Future<OrderDetail> setDiscount(int id, {String? type, int? value}) async => _detail(
    await _api.put('organization/orders/$id/discount', body: {'discount_type': type, 'discount_value': value}),
  );

  /// Returns the updated order (the server recalculates paid / remaining / credit).
  /// With [submission] the request is idempotent (Phase 15): retrying the
  /// same payment after a timeout never records it twice.
  Future<OrderDetail> recordPayment(
    int id, {
    required int amount,
    required PaymentMethod method,
    String? reference,
    IdempotentSubmission? submission,
  }) async {
    final body = {
      'amount': amount,
      'method': method.wire,
      if (reference != null && reference.trim().isNotEmpty) 'reference': reference.trim(),
    };
    final order = _detail(
      await _api.post(
        'organization/orders/$id/payments',
        body: body,
        idempotencyKey: submission?.keyFor({'order': id, ...body}),
      ),
    );
    submission?.completed();

    return order;
  }

  Future<List<PaymentRecord>> orderPayments(int id) async => [
    for (final p in (await _api.get('organization/orders/$id/payments'))['payments'] as List<dynamic>)
      PaymentRecord.fromJson(p as Map<String, dynamic>),
  ];

  /// A manual order; with [submission] idempotent (Phase 15).
  Future<OrderDetail> create({
    required int customerId,
    required List<OrderLineInput> lines,
    required bool pickup,
    required bool delivery,
    String? pickupAddress,
    String? deliveryAddress,
    String? internalNote,
    IdempotentSubmission? submission,
  }) async {
    final body = {
      'factory_customer_id': customerId,
      'items': lines.map((l) => l.toJson()).toList(),
      'pickup_required': pickup,
      'delivery_required': delivery,
      if (pickup) 'pickup_address': {'address_line': pickupAddress?.trim()},
      if (delivery) 'delivery_address': {'address_line': deliveryAddress?.trim()},
      if (internalNote != null && internalNote.trim().isNotEmpty) 'internal_note': internalNote.trim(),
    };
    final order = _detail(await _api.post('organization/orders', body: body, idempotencyKey: submission?.keyFor(body)));
    submission?.completed();

    return order;
  }

  /// The server's quote at current prices (`pricing.view`); stores nothing.
  Future<Quote> preview(List<OrderLineInput> lines) async => Quote.fromJson(
    (await _api.post(
          'organization/pricing/preview',
          body: {'items': lines.map((l) => l.toJson()).toList()},
        ))['calculation']
        as Map<String, dynamic>,
  );

  /// The payments journal (`payments.view`, Phase 9 G6); [period] null = all
  /// time, otherwise resolved by the server (Phase 10).
  Future<ApiPage<PaymentRecord>> journal({PeriodQuery? period, PaymentMethod? method, int page = 1}) => _api.getPage(
    'organization/payments',
    PaymentRecord.fromJson,
    query: {...?period?.toQuery(), 'method': method?.wire, 'page': page, 'per_page': pageSize},
  );

  /// Pays back part or all of the order's credit (`payments.create`,
  /// Phase 10). The server caps it at the current credit and refuses with
  /// `no_credit` / `refund_exceeds_credit`.
  Future<OrderDetail> refund(
    int id, {
    required int amount,
    required PaymentMethod method,
    String? reference,
    String? notes,
  }) async => _detail(
    await _api.post(
      'organization/orders/$id/refunds',
      body: {
        'amount': amount,
        'method': method.wire,
        if (reference != null && reference.trim().isNotEmpty) 'reference': reference.trim(),
        if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
      },
    ),
  );
}
