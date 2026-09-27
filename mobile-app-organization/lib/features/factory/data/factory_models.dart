import 'package:carpet_mobile_core/models/json.dart';

/// `Factory` (organization/profile).
class FactoryProfile {
  const FactoryProfile({
    required this.id,
    required this.displayName,
    this.legalName,
    this.phone,
    this.secondaryPhone,
    this.email,
    this.description,
    this.addressLine,
    this.city,
    this.district,
    required this.status,
  });

  final int id;
  final String displayName;
  final String? legalName;
  final String? phone;
  final String? secondaryPhone;
  final String? email;
  final String? description;
  final String? addressLine;
  final String? city;
  final String? district;
  final String status;

  factory FactoryProfile.fromJson(Map<String, dynamic> json) => FactoryProfile(
    id: Json.integer(json['id']),
    displayName: json['display_name'] as String,
    legalName: Json.stringOrNull(json['legal_name']),
    phone: Json.stringOrNull(json['phone']),
    secondaryPhone: Json.stringOrNull(json['secondary_phone']),
    email: Json.stringOrNull(json['email']),
    description: Json.stringOrNull(json['description']),
    addressLine: Json.stringOrNull(json['address_line']),
    city: Json.stringOrNull(json['city']),
    district: Json.stringOrNull(json['district']),
    status: json['status'] as String,
  );
}

/// `FactorySettings`.
class FactorySettings {
  const FactorySettings({
    required this.acceptsOrders,
    required this.acceptsPickup,
    required this.acceptsDelivery,
    required this.minimumOrderAmount,
  });

  final bool acceptsOrders;
  final bool acceptsPickup;
  final bool acceptsDelivery;
  final int minimumOrderAmount;

  factory FactorySettings.fromJson(Map<String, dynamic> json) => FactorySettings(
    acceptsOrders: Json.boolean(json['accepts_orders']),
    acceptsPickup: Json.boolean(json['accepts_pickup']),
    acceptsDelivery: Json.boolean(json['accepts_delivery']),
    minimumOrderAmount: Json.integerOrNull(json['minimum_order_amount']) ?? 0,
  );
}

/// One day of the week (ISO, 1 = Monday); `HH:MM` in Tashkent.
class WorkingDay {
  const WorkingDay({required this.day, required this.isClosed, this.opensAt, this.closesAt});

  final int day;
  final bool isClosed;
  final String? opensAt;
  final String? closesAt;

  WorkingDay copyWith({bool? isClosed, String? opensAt, String? closesAt}) => WorkingDay(
    day: day,
    isClosed: isClosed ?? this.isClosed,
    opensAt: opensAt ?? this.opensAt,
    closesAt: closesAt ?? this.closesAt,
  );

  factory WorkingDay.fromJson(Map<String, dynamic> json) => WorkingDay(
    day: Json.integer(json['day_of_week']),
    isClosed: Json.boolean(json['is_closed']),
    opensAt: Json.stringOrNull(json['opens_at']),
    closesAt: Json.stringOrNull(json['closes_at']),
  );

  Map<String, dynamic> toJson() => {
    'day_of_week': day,
    'is_closed': isClosed,
    if (!isClosed) 'opens_at': opensAt,
    if (!isClosed) 'closes_at': closesAt,
  };
}

/// `Dashboard` (reports.view): every figure is the server's (FACTORY_MANAGEMENT.md §6).
class Dashboard {
  const Dashboard({
    required this.from,
    required this.to,
    required this.ordersCreated,
    required this.ordersCompleted,
    required this.ordersCancelled,
    required this.billedOrderValue,
    required this.averageOrderValue,
    required this.cashCollected,
    required this.refunds,
    required this.netCash,
    required this.expenses,
    required this.operatingResult,
    required this.outstanding,
    required this.ordersWithBalance,
  });

  final String from;
  final String to;
  final int ordersCreated;
  final int ordersCompleted;
  final int ordersCancelled;
  final int billedOrderValue;
  final int averageOrderValue;
  final int cashCollected;
  final int refunds;
  final int netCash;
  final int expenses;
  final int operatingResult;
  final int outstanding;
  final int ordersWithBalance;

  factory Dashboard.fromJson(Map<String, dynamic> json) {
    final period = Json.map(json['period']);
    final orders = Json.map(json['orders']);
    final receivables = Json.map(json['receivables']);

    return Dashboard(
      from: period['from'] as String,
      to: period['to'] as String,
      ordersCreated: Json.integer(orders['created']),
      ordersCompleted: Json.integer(orders['completed']),
      ordersCancelled: Json.integer(orders['cancelled']),
      billedOrderValue: Json.integer(json['billed_order_value']),
      averageOrderValue: Json.integerOrNull(json['average_order_value']) ?? 0,
      cashCollected: Json.integer(json['cash_collected']),
      refunds: Json.integer(json['refunds']),
      netCash: Json.integer(json['net_cash']),
      expenses: Json.integer(json['expenses']),
      operatingResult: Json.integer(json['operating_result']),
      outstanding: Json.integer(receivables['outstanding']),
      ordersWithBalance: Json.integer(receivables['orders_with_balance']),
    );
  }
}
