import '../../../shared/models/json.dart';
import '../../factories/data/factory_models.dart';

/// `CalculationLine`: one priced line exactly as the server computed it.
class CalculationLine {
  const CalculationLine({
    required this.serviceId,
    required this.serviceName,
    required this.kind,
    required this.unit,
    this.length,
    this.width,
    required this.quantity,
    required this.unitPrice,
    required this.amount,
  });

  final int serviceId;
  final String serviceName;
  final ServiceKind kind;
  final PricingUnit unit;
  final String? length;
  final String? width;

  /// Decimal string from the API (m² with 4 decimals, pieces, or 1).
  final String quantity;
  final int unitPrice;
  final int amount;

  factory CalculationLine.fromJson(Map<String, dynamic> json) => CalculationLine(
    serviceId: Json.integer(json['service_id']),
    serviceName: json['service_name'] as String,
    kind: serviceKindOf(json['kind']),
    unit: pricingUnitOf(json['pricing_unit']),
    length: Json.stringOrNull(json['length']),
    width: Json.stringOrNull(json['width']),
    quantity: '${json['quantity']}',
    unitPrice: Json.integer(json['unit_price']),
    amount: Json.integer(json['amount']),
  );
}

/// `CalculationBreakdown` — THE breakdown format (PRICING_ENGINE.md §11).
class CalculationBreakdown {
  const CalculationBreakdown({
    required this.lines,
    required this.subtotal,
    required this.additionalTotal,
    required this.deliveryTotal,
    required this.discount,
    required this.minimumOrderAmount,
    required this.minimumOrderAdjustment,
    required this.total,
  });

  final List<CalculationLine> lines;
  final int subtotal;
  final int additionalTotal;
  final int deliveryTotal;
  final int discount;
  final int minimumOrderAmount;
  final int minimumOrderAdjustment;
  final int total;

  factory CalculationBreakdown.fromJson(Map<String, dynamic> json) => CalculationBreakdown(
    lines: Json.list(json['lines'], CalculationLine.fromJson),
    subtotal: Json.integer(json['subtotal']),
    additionalTotal: Json.integer(json['additional_total']),
    deliveryTotal: Json.integer(json['delivery_total']),
    discount: Json.integer(json['discount']),
    minimumOrderAmount: Json.integer(json['minimum_order_amount']),
    minimumOrderAdjustment: Json.integer(json['minimum_order_adjustment']),
    total: Json.integer(json['total']),
  );
}
