import 'package:carpet_mobile_core/models/json.dart';

import '../../../shared/models/enums.dart';
import '../../../shared/models/report_period.dart';

/// One trend bucket's figures — all the server's (FINANCE_ANALYTICS.md §9).
class TrendValues {
  const TrendValues({
    this.grossRevenue = 0,
    this.refunds = 0,
    this.netRevenue = 0,
    this.expenses = 0,
    this.operatingResult = 0,
    this.ordersCompleted = 0,
    this.billedOrderValue = 0,
  });

  final int grossRevenue;
  final int refunds;
  final int netRevenue;
  final int expenses;
  final int operatingResult;
  final int ordersCompleted;
  final int billedOrderValue;

  factory TrendValues.fromJson(Map<String, dynamic> json) => TrendValues(
    grossRevenue: Json.integer(json['gross_revenue']),
    refunds: Json.integer(json['refunds']),
    netRevenue: Json.integer(json['net_revenue']),
    expenses: Json.integer(json['expenses']),
    operatingResult: Json.integer(json['operating_result']),
    ordersCompleted: Json.integer(json['orders_completed']),
    billedOrderValue: Json.integer(json['billed_order_value']),
  );
}

class TrendPoint {
  const TrendPoint({required this.start, required this.end, required this.values});

  final String start;
  final String end;
  final TrendValues values;

  factory TrendPoint.fromJson(Map<String, dynamic> json) => TrendPoint(
    start: json['bucket_start'] as String,
    end: json['bucket_end'] as String,
    values: TrendValues.fromJson(json),
  );
}

class Trend {
  const Trend({required this.period, required this.bucket, required this.series, required this.totals});

  final ReportPeriod period;

  /// `day` | `week` | `month` (chosen by the server).
  final String bucket;
  final List<TrendPoint> series;
  final TrendValues totals;

  factory Trend.fromJson(Map<String, dynamic> json) => Trend(
    period: ReportPeriod.fromJson(Json.map(json['period'])),
    bucket: json['bucket'] as String,
    series: Json.list(json['series'], TrendPoint.fromJson),
    totals: TrendValues.fromJson(Json.map(json['totals'])),
  );
}

class ServiceFigures {
  const ServiceFigures({
    required this.serviceId,
    required this.serviceName,
    required this.pricingUnit,
    required this.orders,
    required this.items,
    required this.quantity,
    required this.amount,
    required this.shareBp,
  });

  final int serviceId;
  final String serviceName;
  final PricingUnit pricingUnit;
  final int orders;
  final int items;

  /// Decimal string (4 places).
  final String quantity;
  final int amount;

  /// Basis points of the items amount (10000 = 100 %), the server's.
  final int shareBp;

  factory ServiceFigures.fromJson(Map<String, dynamic> json) => ServiceFigures(
    serviceId: Json.integer(json['service_id']),
    serviceName: json['service_name'] as String,
    pricingUnit: pricingUnitOf(json['pricing_unit']),
    orders: Json.integer(json['orders']),
    items: Json.integer(json['items']),
    quantity: json['quantity'] as String,
    amount: Json.integer(json['amount']),
    shareBp: Json.integer(json['share_bp']),
  );
}

class ServicesReport {
  const ServicesReport({
    required this.period,
    required this.items,
    required this.itemsAmount,
    required this.billedOrderValue,
    required this.orderAdjustments,
  });

  final ReportPeriod period;
  final List<ServiceFigures> items;
  final int itemsAmount;
  final int billedOrderValue;
  final int orderAdjustments;

  factory ServicesReport.fromJson(Map<String, dynamic> json) {
    final totals = Json.map(json['totals']);

    return ServicesReport(
      period: ReportPeriod.fromJson(Json.map(json['period'])),
      items: Json.list(json['items'], ServiceFigures.fromJson),
      itemsAmount: Json.integer(totals['items_amount']),
      billedOrderValue: Json.integer(totals['billed_order_value']),
      orderAdjustments: Json.integer(totals['order_adjustments']),
    );
  }
}

class TopCustomer {
  const TopCustomer({
    required this.id,
    required this.name,
    required this.phone,
    required this.orders,
    required this.billed,
  });

  final int id;
  final String name;
  final String phone;
  final int orders;
  final int billed;

  factory TopCustomer.fromJson(Map<String, dynamic> json) => TopCustomer(
    id: Json.integer(json['factory_customer_id']),
    name: json['name'] as String,
    phone: json['phone'] as String,
    orders: Json.integer(json['orders']),
    billed: Json.integer(json['billed']),
  );
}

class CustomersReport {
  const CustomersReport({
    required this.period,
    required this.active,
    required this.newCustomers,
    required this.returning,
    required this.withBalance,
    this.top,
  });

  final ReportPeriod period;
  final int active;
  final int newCustomers;
  final int returning;
  final int withBalance;

  /// Null when the server withholds names (no `customers.view`).
  final List<TopCustomer>? top;

  factory CustomersReport.fromJson(Map<String, dynamic> json) => CustomersReport(
    period: ReportPeriod.fromJson(Json.map(json['period'])),
    active: Json.integer(json['active']),
    newCustomers: Json.integer(json['new']),
    returning: Json.integer(json['returning']),
    withBalance: Json.integer(json['with_balance']),
    top: json['top_by_billed'] == null ? null : Json.list(json['top_by_billed'], TopCustomer.fromJson),
  );
}
