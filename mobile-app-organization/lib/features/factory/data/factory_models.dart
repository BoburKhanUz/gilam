import 'package:carpet_mobile_core/models/json.dart';

import '../../../shared/models/enums.dart';
import '../../../shared/models/report_period.dart';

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

/// A method's completed money in the period (the server's sums).
typedef MethodTotals = ({PaymentMethod method, int collected, int refunds, int net});

/// A category's non-deleted expenses in the period.
typedef CategoryTotal = ({ExpenseCategory category, int amount, int count});

/// `Dashboard` (reports.view): every figure is the server's
/// (FACTORY_MANAGEMENT.md §6, FINANCE_ANALYTICS.md §9).
class Dashboard {
  const Dashboard({
    required this.period,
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
    this.creditsOutstanding = 0,
    this.ordersWithCredit = 0,
    this.byMethod = const [],
    this.expensesByCategory = const [],
  });

  final ReportPeriod period;
  final int ordersCreated;
  final int ordersCompleted;
  final int ordersCancelled;
  final int billedOrderValue;

  /// Null when nothing was completed in the period.
  final int? averageOrderValue;
  final int cashCollected;
  final int refunds;
  final int netCash;
  final int expenses;
  final int operatingResult;
  final int outstanding;
  final int ordersWithBalance;
  final int creditsOutstanding;
  final int ordersWithCredit;
  final List<MethodTotals> byMethod;
  final List<CategoryTotal> expensesByCategory;

  String get from => period.from;
  String get to => period.to;

  factory Dashboard.fromJson(Map<String, dynamic> json) {
    final orders = Json.map(json['orders']);
    final receivables = Json.map(json['receivables']);
    final credits = Json.mapOrNull(json['credits']) ?? const {};

    return Dashboard(
      period: ReportPeriod.fromJson(Json.map(json['period'])),
      ordersCreated: Json.integer(orders['created']),
      ordersCompleted: Json.integer(orders['completed']),
      ordersCancelled: Json.integer(orders['cancelled']),
      billedOrderValue: Json.integer(json['billed_order_value']),
      averageOrderValue: Json.integerOrNull(json['average_order_value']),
      cashCollected: Json.integer(json['cash_collected']),
      refunds: Json.integer(json['refunds']),
      netCash: Json.integer(json['net_cash']),
      expenses: Json.integer(json['expenses']),
      operatingResult: Json.integer(json['operating_result']),
      outstanding: Json.integer(receivables['outstanding']),
      ordersWithBalance: Json.integer(receivables['orders_with_balance']),
      creditsOutstanding: Json.integerOrNull(credits['outstanding']) ?? 0,
      ordersWithCredit: Json.integerOrNull(credits['orders_with_credit']) ?? 0,
      byMethod: [
        for (final m in json['by_method'] as List<dynamic>? ?? const [])
          (
            method: PaymentMethod.of((m as Map)['method']),
            collected: Json.integer(m['collected']),
            refunds: Json.integer(m['refunds']),
            net: Json.integer(m['net']),
          ),
      ],
      expensesByCategory: parseCategoryTotals(json['expenses_by_category']),
    );
  }
}

List<CategoryTotal> parseCategoryTotals(Object? json) => [
  for (final c in json as List<dynamic>? ?? const [])
    (
      category: ExpenseCategory.of((c as Map)['category']),
      amount: Json.integer(c['amount']),
      count: Json.integer(c['count']),
    ),
];
