import 'package:carpet_mobile_core/models/json.dart';

import '../../../shared/models/enums.dart';

/// `ServicePrice`: one period of a service's price history (whole UZS).
class ServicePrice {
  const ServicePrice({
    required this.id,
    required this.amount,
    this.effectiveFrom,
    this.effectiveTo,
    required this.isCurrent,
  });

  final int id;
  final int amount;
  final DateTime? effectiveFrom;
  final DateTime? effectiveTo;
  final bool isCurrent;

  factory ServicePrice.fromJson(Map<String, dynamic> json) => ServicePrice(
    id: Json.integer(json['id']),
    amount: Json.integer(json['amount']),
    effectiveFrom: Json.dateOrNull(json['effective_from']),
    effectiveTo: Json.dateOrNull(json['effective_to']),
    isCurrent: Json.boolean(json['is_current']),
  );
}

/// `Service` of the factory's catalogue.
class Service {
  const Service({
    required this.id,
    required this.name,
    this.description,
    required this.kind,
    required this.unit,
    required this.isActive,
    this.currentPrice,
  });

  final int id;
  final String name;
  final String? description;
  final ServiceKind kind;
  final PricingUnit unit;
  final bool isActive;
  final ServicePrice? currentPrice;

  factory Service.fromJson(Map<String, dynamic> json) => Service(
    id: Json.integer(json['id']),
    name: json['name'] as String,
    description: Json.stringOrNull(json['description']),
    kind: serviceKindOf(json['kind']),
    unit: pricingUnitOf(json['pricing_unit']),
    isActive: Json.boolean(json['is_active']),
    currentPrice: json['current_price'] == null ? null : ServicePrice.fromJson(Json.map(json['current_price'])),
  );
}
