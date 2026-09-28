import 'package:carpet_mobile_core/models/json.dart';

import '../../../shared/models/enums.dart';

/// `OrderListItem` — a row of the factory's order list.
class OrderRow {
  const OrderRow({
    required this.id,
    required this.orderNumber,
    required this.status,
    required this.source,
    required this.customerId,
    required this.customerName,
    required this.customerPhone,
    required this.deliveryRequired,
    required this.estimatedTotal,
    this.finalTotal,
    required this.paidAmount,
    required this.remainingAmount,
    required this.creditAmount,
    required this.paymentState,
    required this.finallyPriced,
    required this.awaitingFinalConfirmation,
    required this.itemsCount,
    this.createdAt,
  });

  final int id;
  final String orderNumber;
  final OrderStatus status;
  final String source;
  final int customerId;
  final String customerName;
  final String customerPhone;
  final bool deliveryRequired;
  final int estimatedTotal;
  final int? finalTotal;
  final int paidAmount;
  final int remainingAmount;
  final int creditAmount;
  final PaymentState paymentState;
  final bool finallyPriced;
  final bool awaitingFinalConfirmation;
  final int itemsCount;
  final DateTime? createdAt;

  /// Final once priced, otherwise the estimate (both from the server).
  int get displayTotal => finalTotal ?? estimatedTotal;

  factory OrderRow.fromJson(Map<String, dynamic> json) {
    final customer = Json.map(json['customer']);

    return OrderRow(
      id: Json.integer(json['id']),
      orderNumber: json['order_number'] as String,
      status: OrderStatus.of(json['status']),
      source: json['source'] as String,
      customerId: Json.integer(customer['id']),
      customerName: customer['name'] as String,
      customerPhone: customer['phone'] as String,
      deliveryRequired: Json.boolean(json['delivery_required']),
      estimatedTotal: Json.integer(json['estimated_total']),
      finalTotal: Json.integerOrNull(json['final_total']),
      paidAmount: Json.integer(json['paid_amount']),
      remainingAmount: Json.integer(json['remaining_amount']),
      creditAmount: Json.integerOrNull(json['credit_amount']) ?? 0,
      paymentState: PaymentState.of(json['payment_state']),
      finallyPriced: Json.boolean(json['finally_priced']),
      awaitingFinalConfirmation: Json.boolean(json['awaiting_final_confirmation']),
      itemsCount: Json.integerOrNull(json['items_count']) ?? 0,
      createdAt: Json.dateOrNull(json['created_at']),
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'order_number': orderNumber,
    'status': status.name,
    'source': source,
    'customer': {'id': customerId, 'name': customerName, 'phone': customerPhone},
    'delivery_required': deliveryRequired,
    'estimated_total': estimatedTotal,
    'final_total': finalTotal,
    'paid_amount': paidAmount,
    'remaining_amount': remainingAmount,
    'credit_amount': creditAmount,
    'payment_state': paymentState.wire,
    'finally_priced': finallyPriced,
    'awaiting_final_confirmation': awaitingFinalConfirmation,
    'items_count': itemsCount,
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

  /// Decimal string (m² with 4 decimals, pieces, or 1).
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
    required this.serviceId,
    required this.serviceName,
    required this.kind,
    required this.unit,
    this.parentItemId,
    required this.unitPrice,
    required this.estimate,
    this.finalMeasurement,
    this.measuredAt,
  });

  final int id;
  final int serviceId;
  final String serviceName;
  final ServiceKind kind;
  final PricingUnit unit;
  final int? parentItemId;
  final int unitPrice;
  final ItemMeasurement estimate;
  final ItemMeasurement? finalMeasurement;
  final DateTime? measuredAt;

  bool get isMeasured => finalMeasurement != null;

  /// Fixed-price items are measured by the server when the order is finalized.
  bool get needsMeasurement => unit == PricingUnit.sqm || unit == PricingUnit.piece;

  factory OrderItem.fromJson(Map<String, dynamic> json) => OrderItem(
    id: Json.integer(json['id']),
    serviceId: Json.integer(json['service_id']),
    serviceName: json['service_name'] as String,
    kind: serviceKindOf(json['kind']),
    unit: pricingUnitOf(json['pricing_unit']),
    parentItemId: Json.integerOrNull(json['parent_item_id']),
    unitPrice: Json.integer(json['unit_price']),
    estimate: ItemMeasurement.fromJson(json['estimate'])!,
    finalMeasurement: ItemMeasurement.fromJson(json['final']),
    measuredAt: Json.dateOrNull(json['measured_at']),
  );
}

/// A row of the order's history (staff view: actor role and every note).
class HistoryEntry {
  const HistoryEntry({this.from, required this.to, required this.event, this.note, this.actorRole, required this.at});

  final OrderStatus? from;
  final OrderStatus to;

  /// `created`, `status_changed`, `final_priced`, `final_price_confirmed`, `final_price_declined`.
  final String event;
  final String? note;
  final String? actorRole;
  final DateTime at;

  bool get isStatusChange => event == 'created' || event == 'status_changed' || event == 'final_price_declined';

  factory HistoryEntry.fromJson(Map<String, dynamic> json) => HistoryEntry(
    from: json['from_status'] == null ? null : OrderStatus.of(json['from_status']),
    to: OrderStatus.of(json['to_status']),
    event: (json['event'] as String?) ?? 'status_changed',
    note: Json.stringOrNull(json['note']),
    actorRole: Json.stringOrNull(json['actor_role']),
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

/// What the signed-in member may do with the order now — computed by the
/// server from the workflow conditions and their permissions (Phase 9, G4).
/// The app shows exactly these actions and never evaluates workflow rules.
class StaffActions {
  const StaffActions({
    this.accept = false,
    this.reject = false,
    this.cancel = false,
    this.advanceTo = const [],
    this.confirmFinal = false,
    this.measure = false,
    this.finalize = false,
    this.editItems = false,
    this.editEstimates = false,
    this.updateDetails = false,
    this.discount = false,
    this.recordPayment = false,
    this.refundMax,
  });

  static const none = StaffActions();

  final bool accept;
  final bool reject;
  final bool cancel;
  final List<OrderStatus> advanceTo;
  final bool confirmFinal;
  final bool measure;
  final bool finalize;
  final bool editItems;
  final bool editEstimates;
  final bool updateDetails;
  final bool discount;
  final bool recordPayment;

  /// The most that may be refunded now (the order's credit), when the
  /// member may refund at all — the server's figure (Phase 10).
  final int? refundMax;

  bool get refund => refundMax != null;

  bool get any =>
      accept ||
      reject ||
      cancel ||
      advanceTo.isNotEmpty ||
      confirmFinal ||
      measure ||
      finalize ||
      recordPayment ||
      refund;

  factory StaffActions.fromJson(Object? json) {
    if (json == null) return none;
    final m = Json.map(json);

    return StaffActions(
      accept: Json.boolean(m['accept']),
      reject: Json.boolean(m['reject']),
      cancel: Json.boolean(m['cancel']),
      advanceTo: (m['advance_to'] as List<dynamic>? ?? const [])
          .map(OrderStatus.of)
          .where((s) => s != OrderStatus.unknown)
          .toList(),
      confirmFinal: Json.boolean(m['confirm_final']),
      measure: Json.boolean(m['measure']),
      finalize: Json.boolean(m['finalize']),
      editItems: Json.boolean(m['edit_items']),
      editEstimates: Json.boolean(m['edit_estimates']),
      updateDetails: Json.boolean(m['update_details']),
      discount: Json.boolean(m['discount']),
      recordPayment: Json.boolean(m['record_payment']),
      refundMax: Json.integerOrNull(Json.mapOrNull(m['refund'])?['max_amount']),
    );
  }
}

class AddressSnapshot {
  const AddressSnapshot({required this.addressLine, this.apartment, this.entrance, this.floor, this.contactPhone});

  final String addressLine;
  final String? apartment;
  final String? entrance;
  final String? floor;
  final String? contactPhone;

  static AddressSnapshot? fromJson(Object? json) {
    if (json == null) return null;
    final m = Json.map(json);

    return AddressSnapshot(
      addressLine: m['address_line'] as String,
      apartment: Json.stringOrNull(m['apartment']),
      entrance: Json.stringOrNull(m['entrance']),
      floor: Json.stringOrNull(m['floor']),
      contactPhone: Json.stringOrNull(m['contact_phone']),
    );
  }
}

class OrderCustomer {
  const OrderCustomer({
    required this.id,
    required this.name,
    required this.phone,
    required this.type,
    required this.status,
  });

  final int id;
  final String name;
  final String phone;

  /// `registered` | `walk_in`.
  final String type;

  /// `active` | `blocked`.
  final String status;

  factory OrderCustomer.fromJson(Map<String, dynamic> json) => OrderCustomer(
    id: Json.integer(json['id']),
    name: json['name'] as String,
    phone: json['phone'] as String,
    type: json['type'] as String,
    status: json['status'] as String,
  );
}

/// `OrderDetail` (staff view).
class OrderDetail {
  const OrderDetail({
    required this.id,
    required this.orderNumber,
    required this.status,
    required this.source,
    required this.customer,
    required this.pickupRequired,
    required this.deliveryRequired,
    this.pickupAddress,
    this.deliveryAddress,
    this.customerNote,
    this.internalNote,
    this.discountType,
    this.discountValue,
    required this.minimumOrderAmount,
    required this.estimated,
    this.finalTotals,
    this.difference,
    this.finalPricedAt,
    this.finalConfirmedAt,
    required this.awaitingFinalConfirmation,
    required this.actions,
    required this.payment,
    required this.items,
    required this.history,
    required this.createdAt,
    this.completedAt,
    this.cancellationReason,
  });

  final int id;
  final String orderNumber;
  final OrderStatus status;
  final String source;
  final OrderCustomer customer;
  final bool pickupRequired;
  final bool deliveryRequired;
  final AddressSnapshot? pickupAddress;
  final AddressSnapshot? deliveryAddress;
  final String? customerNote;
  final String? internalNote;

  /// `fixed` | `percent`.
  final String? discountType;
  final int? discountValue;
  final int minimumOrderAmount;
  final OrderTotals estimated;
  final OrderTotals? finalTotals;

  /// final − estimated, signed (from the API).
  final int? difference;
  final DateTime? finalPricedAt;
  final DateTime? finalConfirmedAt;
  final bool awaitingFinalConfirmation;
  final StaffActions actions;
  final PaymentInfo payment;
  final List<OrderItem> items;
  final List<HistoryEntry> history;
  final DateTime createdAt;
  final DateTime? completedAt;
  final String? cancellationReason;

  bool get isFinallyPriced => finalTotals != null;

  factory OrderDetail.fromJson(Map<String, dynamic> json) {
    final discount = Json.mapOrNull(json['discount']);

    return OrderDetail(
      id: Json.integer(json['id']),
      orderNumber: json['order_number'] as String,
      status: OrderStatus.of(json['status']),
      source: json['source'] as String,
      customer: OrderCustomer.fromJson(Json.map(json['customer'])),
      pickupRequired: Json.boolean(json['pickup_required']),
      deliveryRequired: Json.boolean(json['delivery_required']),
      pickupAddress: AddressSnapshot.fromJson(json['pickup_address']),
      deliveryAddress: AddressSnapshot.fromJson(json['delivery_address']),
      customerNote: Json.stringOrNull(json['customer_note']),
      internalNote: Json.stringOrNull(json['internal_note']),
      discountType: Json.stringOrNull(discount?['type']),
      discountValue: Json.integerOrNull(discount?['value']),
      minimumOrderAmount: Json.integerOrNull(json['minimum_order_amount']) ?? 0,
      estimated: OrderTotals.fromJson(json['estimated'])!,
      finalTotals: OrderTotals.fromJson(json['final']),
      difference: Json.integerOrNull(json['difference']),
      finalPricedAt: Json.dateOrNull(json['final_priced_at']),
      finalConfirmedAt: Json.dateOrNull(json['final_confirmed_at']),
      awaitingFinalConfirmation: Json.boolean(json['awaiting_final_confirmation']),
      actions: StaffActions.fromJson(json['staff_actions']),
      payment: PaymentInfo.fromJson(Json.map(json['payment'])),
      items: Json.list(json['items'], OrderItem.fromJson),
      history: Json.list(json['history'], HistoryEntry.fromJson),
      createdAt: DateTime.parse(json['created_at'] as String),
      completedAt: Json.dateOrNull(json['completed_at']),
      cancellationReason: Json.stringOrNull(json['cancellation_reason']),
    );
  }
}

/// `GET organization/orders/summary` (Phase 9, G2).
class OrderSummaryCounts {
  const OrderSummaryCounts({required this.byStatus, required this.attention});

  final Map<OrderStatus, int> byStatus;
  final Map<Attention, int> attention;

  int count(Attention a) => attention[a] ?? 0;

  factory OrderSummaryCounts.fromJson(Map<String, dynamic> json) {
    final byStatus = <OrderStatus, int>{};
    Json.map(json['by_status']).forEach((key, value) {
      final status = OrderStatus.of(key);
      if (status != OrderStatus.unknown) byStatus[status] = Json.integer(value);
    });
    final attention = <Attention, int>{};
    Json.map(json['attention']).forEach((key, value) {
      final category = Attention.of(key);
      if (category != null) attention[category] = Json.integer(value);
    });

    return OrderSummaryCounts(byStatus: byStatus, attention: attention);
  }

  Map<String, dynamic> toJson() => {
    'by_status': {for (final e in byStatus.entries) e.key.name: e.value},
    'attention': {for (final e in attention.entries) e.key.wire: e.value},
  };
}

/// `Payment` / payments-journal row. Amount: whole UZS, always positive.
class PaymentRecord {
  const PaymentRecord({
    required this.id,
    required this.orderId,
    this.orderNumber,
    required this.type,
    required this.method,
    required this.status,
    required this.amount,
    this.reference,
    this.paidAt,
    this.customerName,
  });

  final int id;
  final int orderId;
  final String? orderNumber;

  /// `payment` | `refund`.
  final String type;
  final PaymentMethod method;
  final String status;
  final int amount;
  final String? reference;
  final DateTime? paidAt;
  final String? customerName;

  bool get isRefund => type == 'refund';

  factory PaymentRecord.fromJson(Map<String, dynamic> json) => PaymentRecord(
    id: Json.integer(json['id']),
    orderId: Json.integer(json['order_id']),
    orderNumber: Json.stringOrNull(json['order_number']),
    type: json['type'] as String,
    method: PaymentMethod.of(json['method']),
    status: json['status'] as String,
    amount: Json.integer(json['amount']),
    reference: Json.stringOrNull(json['reference']),
    paidAt: Json.dateOrNull(json['paid_at']),
    customerName: Json.stringOrNull(Json.mapOrNull(json['customer'])?['name']),
  );
}

/// `CalculationBreakdown` (server quote for a new order).
class Quote {
  const Quote({required this.total, required this.minimumOrderAdjustment, required this.lines});

  final int total;
  final int minimumOrderAdjustment;
  final List<(String name, String quantity, int amount)> lines;

  factory Quote.fromJson(Map<String, dynamic> json) => Quote(
    total: Json.integer(json['total']),
    minimumOrderAdjustment: Json.integer(json['minimum_order_adjustment']),
    lines: [
      for (final line in json['lines'] as List<dynamic>)
        ((line as Map)['service_name'] as String, '${line['quantity']}', Json.integer(line['amount'])),
    ],
  );
}

/// One line of a manual order (`POST organization/orders`).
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
