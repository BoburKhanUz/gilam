import '../../../shared/models/json.dart';
import '../../factories/data/factory_models.dart';

/// Order statuses as the API sends them (ORDER_MANAGEMENT.md §4). Unknown
/// future values map to [unknown] and render generically.
enum OrderStatus {
  pending,
  accepted,
  rejected,
  pickup,
  received,
  measuring,
  washing,
  drying,
  ready,
  delivering,
  completed,
  cancelled,
  unknown;

  static OrderStatus of(Object? value) => values.firstWhere((s) => s.name == value, orElse: () => unknown);

  bool get isClosed => this == completed || this == cancelled || this == rejected;
}

enum PaymentState {
  unpaid,
  partiallyPaid,
  paid,
  overpaid,
  unknown;

  static PaymentState of(Object? value) => switch (value) {
    'unpaid' => unpaid,
    'partially_paid' => partiallyPaid,
    'paid' => paid,
    'overpaid' => overpaid,
    _ => unknown,
  };
}

class FactoryRef {
  const FactoryRef({required this.id, required this.displayName, this.phone});

  final int id;
  final String displayName;
  final String? phone;

  factory FactoryRef.fromJson(Map<String, dynamic> json) => FactoryRef(
    id: Json.integer(json['id']),
    displayName: json['display_name'] as String,
    phone: Json.stringOrNull(json['phone']),
  );
}

/// `CustomerOrder` — a row of my order list.
class OrderSummary {
  const OrderSummary({
    required this.id,
    required this.orderNumber,
    this.factory,
    required this.status,
    required this.estimatedTotal,
    this.finalTotal,
    required this.paidAmount,
    required this.remainingAmount,
    required this.creditAmount,
    required this.paymentState,
    required this.awaitingFinalConfirmation,
    this.createdAt,
  });

  final int id;
  final String orderNumber;
  final FactoryRef? factory;
  final OrderStatus status;
  final int estimatedTotal;
  final int? finalTotal;
  final int paidAmount;
  final int remainingAmount;
  final int creditAmount;
  final PaymentState paymentState;
  final bool awaitingFinalConfirmation;
  final DateTime? createdAt;

  /// The amount to show: final once priced, otherwise the estimate.
  int get displayTotal => finalTotal ?? estimatedTotal;
  bool get isFinal => finalTotal != null;

  factory OrderSummary.fromJson(Map<String, dynamic> json) => OrderSummary(
    id: Json.integer(json['id']),
    orderNumber: json['order_number'] as String,
    factory: json['factory'] == null ? null : FactoryRef.fromJson(Json.map(json['factory'])),
    status: OrderStatus.of(json['status']),
    estimatedTotal: Json.integer(json['estimated_total']),
    finalTotal: Json.integerOrNull(json['final_total']),
    paidAmount: Json.integer(json['paid_amount']),
    remainingAmount: Json.integer(json['remaining_amount']),
    creditAmount: Json.integerOrNull(json['credit_amount']) ?? 0,
    paymentState: PaymentState.of(json['payment_state']),
    awaitingFinalConfirmation: Json.boolean(json['awaiting_final_confirmation']),
    createdAt: Json.dateOrNull(json['created_at']),
  );

  Map<String, dynamic> toJson() => {
    'id': id,
    'order_number': orderNumber,
    'factory': factory == null ? null : {'id': factory!.id, 'display_name': factory!.displayName},
    'status': status.name,
    'estimated_total': estimatedTotal,
    'final_total': finalTotal,
    'paid_amount': paidAmount,
    'remaining_amount': remainingAmount,
    'credit_amount': creditAmount,
    'payment_state': switch (paymentState) {
      PaymentState.partiallyPaid => 'partially_paid',
      PaymentState.unknown => null,
      _ => paymentState.name,
    },
    'awaiting_final_confirmation': awaitingFinalConfirmation,
    'created_at': createdAt?.toIso8601String(),
  };
}

/// Totals of one stage (estimated / final), whole UZS.
class OrderTotals {
  const OrderTotals({
    required this.subtotal,
    required this.additionalTotal,
    required this.deliveryTotal,
    required this.discount,
    required this.minimumOrderAdjustment,
    required this.total,
  });

  final int subtotal;
  final int additionalTotal;
  final int deliveryTotal;
  final int discount;
  final int minimumOrderAdjustment;
  final int total;

  static OrderTotals? fromJson(Object? json) {
    if (json == null) return null;
    final m = Json.map(json);

    return OrderTotals(
      subtotal: Json.integer(m['subtotal']),
      additionalTotal: Json.integer(m['additional_total']),
      deliveryTotal: Json.integer(m['delivery_total']),
      discount: Json.integer(m['discount']),
      minimumOrderAdjustment: Json.integer(m['minimum_order_adjustment']),
      total: Json.integer(m['total']),
    );
  }
}

class ItemMeasurement {
  const ItemMeasurement({this.length, this.width, required this.quantity, required this.amount});

  final String? length;
  final String? width;
  final String quantity;
  final int amount;

  static ItemMeasurement? fromJson(Object? json) {
    if (json == null) return null;
    final m = Json.map(json);

    return ItemMeasurement(
      length: Json.stringOrNull(m['length']),
      width: Json.stringOrNull(m['width']),
      quantity: '${m['quantity']}',
      amount: Json.integer(m['amount']),
    );
  }
}

class OrderItem {
  const OrderItem({
    required this.id,
    required this.serviceName,
    required this.kind,
    required this.unit,
    this.parentItemId,
    required this.unitPrice,
    required this.estimate,
    this.finalMeasurement,
  });

  final int id;
  final String serviceName;
  final ServiceKind kind;
  final PricingUnit unit;
  final int? parentItemId;
  final int unitPrice;
  final ItemMeasurement estimate;
  final ItemMeasurement? finalMeasurement;

  factory OrderItem.fromJson(Map<String, dynamic> json) => OrderItem(
    id: Json.integer(json['id']),
    serviceName: json['service_name'] as String,
    kind: serviceKindOf(json['kind']),
    unit: pricingUnitOf(json['pricing_unit']),
    parentItemId: Json.integerOrNull(json['parent_item_id']),
    unitPrice: Json.integer(json['unit_price']),
    estimate: ItemMeasurement.fromJson(json['estimate'])!,
    finalMeasurement: ItemMeasurement.fromJson(json['final']),
  );
}

/// A row of the order's history (customer view: no actors).
class HistoryEntry {
  const HistoryEntry({this.from, required this.to, required this.event, this.note, required this.at});

  final OrderStatus? from;
  final OrderStatus to;

  /// `created`, `status_changed`, `final_priced`, `final_price_confirmed`, `final_price_declined`.
  final String event;

  /// Only the reason of a cancellation / rejection is visible to customers.
  final String? note;
  final DateTime at;

  bool get isStatusChange => event == 'created' || event == 'status_changed' || event == 'final_price_declined';

  factory HistoryEntry.fromJson(Map<String, dynamic> json) => HistoryEntry(
    from: json['from_status'] == null ? null : OrderStatus.of(json['from_status']),
    to: OrderStatus.of(json['to_status']),
    event: (json['event'] as String?) ?? 'status_changed',
    note: Json.stringOrNull(json['note']),
    at: DateTime.parse(json['created_at'] as String),
  );
}

class PaymentInfo {
  const PaymentInfo({
    required this.payableTotal,
    required this.paidAmount,
    required this.remainingAmount,
    required this.creditAmount,
    required this.state,
  });

  final int payableTotal;
  final int paidAmount;
  final int remainingAmount;
  final int creditAmount;
  final PaymentState state;

  factory PaymentInfo.fromJson(Map<String, dynamic> json) => PaymentInfo(
    payableTotal: Json.integer(json['payable_total']),
    paidAmount: Json.integer(json['paid_amount']),
    remainingAmount: Json.integer(json['remaining_amount']),
    creditAmount: Json.integer(json['credit_amount']),
    state: PaymentState.of(json['state']),
  );
}

/// What the signed-in customer may do now — decided by the server (G3).
class CustomerActions {
  const CustomerActions({
    required this.canCancel,
    required this.cancelDeclinesFinalPrice,
    required this.canConfirmFinal,
    this.canReview = false,
  });

  static const none = CustomerActions(canCancel: false, cancelDeclinesFinalPrice: false, canConfirmFinal: false);

  final bool canCancel;
  final bool cancelDeclinesFinalPrice;
  final bool canConfirmFinal;

  /// Completed and not reviewed yet.
  final bool canReview;

  factory CustomerActions.fromJson(Object? json) {
    if (json == null) return none;
    final m = Json.map(json);

    return CustomerActions(
      canCancel: Json.boolean(m['can_cancel']),
      cancelDeclinesFinalPrice: Json.boolean(m['cancel_declines_final_price']),
      canConfirmFinal: Json.boolean(m['can_confirm_final']),
      canReview: Json.boolean(m['can_review']),
    );
  }
}

class AddressSnapshot {
  const AddressSnapshot({this.title, required this.addressLine, this.apartment, this.entrance, this.floor});

  final String? title;
  final String addressLine;
  final String? apartment;
  final String? entrance;
  final String? floor;

  static AddressSnapshot? fromJson(Object? json) {
    if (json == null) return null;
    final m = Json.map(json);

    return AddressSnapshot(
      title: Json.stringOrNull(m['title']),
      addressLine: m['address_line'] as String,
      apartment: Json.stringOrNull(m['apartment']),
      entrance: Json.stringOrNull(m['entrance']),
      floor: Json.stringOrNull(m['floor']),
    );
  }
}

/// `OrderDetail` (customer view).
class OrderDetail {
  const OrderDetail({
    required this.id,
    required this.orderNumber,
    required this.status,
    required this.factory,
    required this.pickupRequired,
    required this.deliveryRequired,
    this.pickupAddress,
    this.deliveryAddress,
    this.customerNote,
    required this.minimumOrderAmount,
    required this.estimated,
    this.finalTotals,
    this.difference,
    this.finalPricedAt,
    this.finalConfirmedAt,
    required this.awaitingFinalConfirmation,
    required this.actions,
    this.review,
    required this.payment,
    required this.items,
    required this.history,
    required this.createdAt,
    this.completedAt,
    this.cancelledAt,
    this.cancellationReason,
  });

  final int id;
  final String orderNumber;
  final OrderStatus status;
  final FactoryRef factory;
  final bool pickupRequired;
  final bool deliveryRequired;
  final AddressSnapshot? pickupAddress;
  final AddressSnapshot? deliveryAddress;
  final String? customerNote;
  final int minimumOrderAmount;
  final OrderTotals estimated;
  final OrderTotals? finalTotals;

  /// final − estimated, signed (from the API).
  final int? difference;
  final DateTime? finalPricedAt;
  final DateTime? finalConfirmedAt;
  final bool awaitingFinalConfirmation;
  final CustomerActions actions;

  /// The customer's own stars (1–5); null until given.
  final int? review;
  final PaymentInfo payment;
  final List<OrderItem> items;
  final List<HistoryEntry> history;
  final DateTime createdAt;
  final DateTime? completedAt;
  final DateTime? cancelledAt;
  final String? cancellationReason;

  factory OrderDetail.fromJson(Map<String, dynamic> json) => OrderDetail(
    id: Json.integer(json['id']),
    orderNumber: json['order_number'] as String,
    status: OrderStatus.of(json['status']),
    factory: FactoryRef.fromJson(Json.map(json['factory'])),
    pickupRequired: Json.boolean(json['pickup_required']),
    deliveryRequired: Json.boolean(json['delivery_required']),
    pickupAddress: AddressSnapshot.fromJson(json['pickup_address']),
    deliveryAddress: AddressSnapshot.fromJson(json['delivery_address']),
    customerNote: Json.stringOrNull(json['customer_note']),
    minimumOrderAmount: Json.integerOrNull(json['minimum_order_amount']) ?? 0,
    estimated: OrderTotals.fromJson(json['estimated'])!,
    finalTotals: OrderTotals.fromJson(json['final']),
    difference: Json.integerOrNull(json['difference']),
    finalPricedAt: Json.dateOrNull(json['final_priced_at']),
    finalConfirmedAt: Json.dateOrNull(json['final_confirmed_at']),
    awaitingFinalConfirmation: Json.boolean(json['awaiting_final_confirmation']),
    actions: CustomerActions.fromJson(json['customer_actions']),
    review: json['review'] == null ? null : Json.integer(Json.map(json['review'])['rating']),
    payment: PaymentInfo.fromJson(Json.map(json['payment'])),
    items: Json.list(json['items'], OrderItem.fromJson),
    history: Json.list(json['history'], HistoryEntry.fromJson),
    createdAt: DateTime.parse(json['created_at'] as String),
    completedAt: Json.dateOrNull(json['completed_at']),
    cancelledAt: Json.dateOrNull(json['cancelled_at']),
    cancellationReason: Json.stringOrNull(json['cancellation_reason']),
  );
}

/// What the order wizard sends (`POST customer/factories/{id}/orders`).
class OrderLineInput {
  const OrderLineInput({required this.serviceId, this.length, this.width, this.quantity});

  final int serviceId;
  final String? length;
  final String? width;
  final String? quantity;

  Map<String, dynamic> toJson() => {
    'service_id': serviceId,
    if (length != null) 'length': length,
    if (width != null) 'width': width,
    if (quantity != null) 'quantity': quantity,
  };
}
