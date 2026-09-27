import 'package:carpet_mobile_core/models/json.dart';

import '../../../shared/models/enums.dart';

/// `FactoryCustomer`: the factory's own customer record. Financial figures
/// are the server's aggregates (never computed here).
class Customer {
  const Customer({
    required this.id,
    required this.name,
    required this.phone,
    this.email,
    this.addressLine,
    this.notes,
    required this.type,
    required this.source,
    required this.status,
    this.blockedReason,
    required this.ordersCount,
    required this.totalBilled,
    required this.totalPaid,
    required this.outstanding,
    this.lastOrderAt,
  });

  final int id;
  final String name;
  final String phone;
  final String? email;
  final String? addressLine;
  final String? notes;

  /// `registered` | `walk_in`.
  final String type;

  /// `manual` | `app`.
  final String source;

  /// `active` | `blocked`.
  final String status;
  final String? blockedReason;
  final int ordersCount;
  final int totalBilled;
  final int totalPaid;
  final int outstanding;
  final DateTime? lastOrderAt;

  bool get isBlocked => status == 'blocked';
  bool get isRegistered => type == 'registered';

  factory Customer.fromJson(Map<String, dynamic> json) => Customer(
    id: Json.integer(json['id']),
    name: json['name'] as String,
    phone: json['phone'] as String,
    email: Json.stringOrNull(json['email']),
    addressLine: Json.stringOrNull(json['address_line']),
    notes: Json.stringOrNull(json['notes']),
    type: json['type'] as String,
    source: json['source'] as String,
    status: json['status'] as String,
    blockedReason: Json.stringOrNull(json['blocked_reason']),
    ordersCount: Json.integerOrNull(json['orders_count']) ?? 0,
    totalBilled: Json.integerOrNull(json['total_billed']) ?? 0,
    totalPaid: Json.integerOrNull(json['total_paid']) ?? 0,
    outstanding: Json.integerOrNull(json['outstanding']) ?? 0,
    lastOrderAt: Json.dateOrNull(json['last_order_at']),
  );

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'phone': phone,
    'email': email,
    'address_line': addressLine,
    'notes': notes,
    'type': type,
    'source': source,
    'status': status,
    'blocked_reason': blockedReason,
    'orders_count': ordersCount,
    'total_billed': totalBilled,
    'total_paid': totalPaid,
    'outstanding': outstanding,
    'last_order_at': lastOrderAt?.toIso8601String(),
  };
}

/// `GET organization/customers/{id}/statistics`.
class CustomerStatistics {
  const CustomerStatistics({
    required this.total,
    required this.open,
    required this.completed,
    required this.cancelled,
    required this.rejected,
    required this.totalBilled,
    required this.totalPaid,
    required this.outstanding,
    this.averageCompletedOrderValue,
    this.firstOrderAt,
  });

  final int total;
  final int open;
  final int completed;
  final int cancelled;
  final int rejected;
  final int totalBilled;
  final int totalPaid;
  final int outstanding;
  final int? averageCompletedOrderValue;
  final DateTime? firstOrderAt;

  factory CustomerStatistics.fromJson(Map<String, dynamic> json) {
    final orders = Json.map(json['orders']);

    return CustomerStatistics(
      total: Json.integer(orders['total']),
      open: Json.integer(orders['open']),
      completed: Json.integer(orders['completed']),
      cancelled: Json.integer(orders['cancelled']),
      rejected: Json.integer(orders['rejected']),
      totalBilled: Json.integer(json['total_billed']),
      totalPaid: Json.integer(json['total_paid']),
      outstanding: Json.integer(json['outstanding']),
      averageCompletedOrderValue: Json.integerOrNull(json['average_completed_order_value']),
      firstOrderAt: Json.dateOrNull(json['first_order_at']),
    );
  }
}

/// A row of the customer's order history (`OrderSummary`).
class CustomerOrder {
  const CustomerOrder({
    required this.id,
    required this.orderNumber,
    required this.status,
    required this.estimatedTotal,
    this.finalTotal,
    required this.remainingAmount,
    this.createdAt,
  });

  final int id;
  final String orderNumber;
  final OrderStatus status;
  final int estimatedTotal;
  final int? finalTotal;
  final int remainingAmount;
  final DateTime? createdAt;

  factory CustomerOrder.fromJson(Map<String, dynamic> json) => CustomerOrder(
    id: Json.integer(json['id']),
    orderNumber: json['order_number'] as String,
    status: OrderStatus.of(json['status']),
    estimatedTotal: Json.integer(json['estimated_total']),
    finalTotal: Json.integerOrNull(json['final_total']),
    remainingAmount: Json.integer(json['remaining_amount']),
    createdAt: Json.dateOrNull(json['created_at']),
  );
}
