/// API enums (docs/api/openapi.yaml). Unknown future values map to
/// `unknown` and render generically instead of crashing.
library;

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

  /// Progress statuses a staff member can move an order to (`POST …/status`).
  static const progress = [pickup, received, measuring, washing, drying, ready, delivering, completed];
}

enum PaymentState {
  unpaid('unpaid'),
  partiallyPaid('partially_paid'),
  paid('paid'),
  overpaid('overpaid'),
  unknown('');

  const PaymentState(this.wire);

  final String wire;

  static PaymentState of(Object? value) => values.firstWhere((s) => s.wire == value, orElse: () => unknown);
}

enum ServiceKind { main, additional, delivery, unknown }

enum PricingUnit { sqm, piece, fixed, unknown }

ServiceKind serviceKindOf(Object? value) =>
    ServiceKind.values.firstWhere((k) => k.name == value, orElse: () => ServiceKind.unknown);

PricingUnit pricingUnitOf(Object? value) =>
    PricingUnit.values.firstWhere((u) => u.name == value, orElse: () => PricingUnit.unknown);

/// Recorded manually by staff (no gateway, D3).
enum PaymentMethod {
  cash('cash'),
  card('card'),
  bankTransfer('bank_transfer'),
  online('online'),
  unknown('');

  const PaymentMethod(this.wire);

  final String wire;

  static const recordable = [cash, card, bankTransfer, online];

  static PaymentMethod of(Object? value) => values.firstWhere((m) => m.wire == value, orElse: () => unknown);
}

/// Fixed expense categories (BUSINESS_RULES §14).
enum ExpenseCategory {
  electricity('electricity'),
  water('water'),
  gas('gas'),
  rent('rent'),
  salary('salary'),
  detergent('detergent'),
  transport('transport'),
  equipmentRepair('equipment_repair'),
  advertising('advertising'),
  other('other'),
  unknown('');

  const ExpenseCategory(this.wire);

  final String wire;

  static const selectable = [
    electricity,
    water,
    gas,
    rent,
    salary,
    detergent,
    transport,
    equipmentRepair,
    advertising,
    other,
  ];

  static ExpenseCategory of(Object? value) => values.firstWhere((c) => c.wire == value, orElse: () => unknown);
}

/// Work-queue categories of `GET organization/orders/summary` (Phase 9, G2).
enum Attention {
  needsAcceptance('needs_acceptance'),
  needsMeasurement('needs_measurement'),
  awaitingCustomerConfirmation('awaiting_customer_confirmation'),
  readyToWash('ready_to_wash'),
  readyForDelivery('ready_for_delivery'),
  readyForCollection('ready_for_collection'),
  outstandingBalance('outstanding_balance');

  const Attention(this.wire);

  final String wire;

  static Attention? of(Object? value) => values.where((a) => a.wire == value).firstOrNull;
}
