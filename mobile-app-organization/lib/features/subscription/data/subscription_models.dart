import 'package:carpet_mobile_core/models/json.dart';

/// Plan features the server gates (SUBSCRIPTION_SAAS.md §6) — the app asks
/// for features, never for plan codes.
abstract final class PlanFeature {
  static const analytics = 'analytics';
  static const exports = 'exports';
  static const advancedReports = 'advanced_reports';
}

/// `context.subscription`: what the factory may do right now. Computed by
/// the server from the subscription dates; the app only adapts its UI —
/// every endpoint enforces it itself.
class SubscriptionSummary {
  const SubscriptionSummary({
    required this.state,
    required this.readOnly,
    this.planName,
    this.features = const {},
    this.maxEmployees,
    this.trialEndsAt,
    this.periodEndsAt,
    this.graceEndsAt,
    this.cancelAtPeriodEnd = false,
    this.known = true,
  });

  /// A server without subscriptions (older contract): nothing is hidden,
  /// the API still decides.
  static const unknown = SubscriptionSummary(state: 'unknown', readOnly: false, known: false);

  /// `trialing` | `active` | `past_due` | `expired` | `cancelled` | `none`.
  final String state;
  final bool readOnly;
  final String? planName;
  final Map<String, bool> features;

  /// null = unlimited.
  final int? maxEmployees;
  final DateTime? trialEndsAt;
  final DateTime? periodEndsAt;
  final DateTime? graceEndsAt;
  final bool cancelAtPeriodEnd;
  final bool known;

  bool get pastDue => state == 'past_due';
  bool get trialing => state == 'trialing';

  bool allows(String feature) => !known || (features[feature] ?? false);

  factory SubscriptionSummary.fromJson(Map<String, dynamic> json) {
    final plan = Json.mapOrNull(json['plan']);
    final limits = Json.mapOrNull(json['limits']) ?? const {};

    return SubscriptionSummary(
      state: json['state'] as String,
      readOnly: Json.boolean(json['read_only']),
      planName: plan == null ? null : plan['name'] as String,
      features: {for (final e in (Json.mapOrNull(json['features']) ?? const {}).entries) e.key: e.value == true},
      maxEmployees: Json.integerOrNull(limits['max_employees']),
      trialEndsAt: Json.dateOrNull(json['trial_ends_at']),
      periodEndsAt: Json.dateOrNull(json['current_period_ends_at']),
      graceEndsAt: Json.dateOrNull(json['grace_ends_at']),
      cancelAtPeriodEnd: Json.boolean(json['cancel_at_period_end']),
    );
  }

  Map<String, dynamic>? toJson() => !known
      ? null
      : {
          'state': state,
          'read_only': readOnly,
          'plan': planName == null ? null : {'name': planName},
          'features': features,
          'limits': {'max_employees': maxEmployees},
          'trial_ends_at': trialEndsAt?.toIso8601String(),
          'current_period_ends_at': periodEndsAt?.toIso8601String(),
          'grace_ends_at': graceEndsAt?.toIso8601String(),
          'cancel_at_period_end': cancelAtPeriodEnd,
        };
}

/// A manual subscription payment of this factory.
class SubscriptionPaymentRow {
  const SubscriptionPaymentRow({
    required this.id,
    required this.amount,
    required this.method,
    required this.paidAt,
    required this.periodStartsAt,
    required this.periodEndsAt,
    this.reference,
  });

  final int id;
  final int amount;
  final String method;
  final DateTime paidAt;
  final DateTime periodStartsAt;
  final DateTime periodEndsAt;
  final String? reference;

  factory SubscriptionPaymentRow.fromJson(Map<String, dynamic> json) => SubscriptionPaymentRow(
    id: Json.integer(json['id']),
    amount: Json.integer(json['amount']),
    method: json['method'] as String,
    paidAt: DateTime.parse(json['paid_at'] as String),
    periodStartsAt: DateTime.parse(json['period_starts_at'] as String),
    periodEndsAt: DateTime.parse(json['period_ends_at'] as String),
    reference: Json.stringOrNull(json['reference']),
  );
}

/// `GET organization/subscription` (`subscription.view`).
class SubscriptionOverview {
  const SubscriptionOverview({
    required this.summary,
    this.price,
    this.billingInterval,
    this.periodStartsAt,
    required this.employeesUsed,
    this.employeesAllowed,
    required this.payments,
  });

  final SubscriptionSummary summary;
  final int? price;

  /// `month` | `year`.
  final String? billingInterval;
  final DateTime? periodStartsAt;
  final int employeesUsed;
  final int? employeesAllowed;
  final List<SubscriptionPaymentRow> payments;

  factory SubscriptionOverview.fromJson(Map<String, dynamic> data) {
    final subscription = Json.map(data['subscription']);
    final employees = Json.map(Json.map(data['usage'])['max_employees']);

    return SubscriptionOverview(
      summary: SubscriptionSummary.fromJson(subscription),
      price: Json.integerOrNull(subscription['price']),
      billingInterval: Json.stringOrNull(subscription['billing_interval']),
      periodStartsAt: Json.dateOrNull(subscription['current_period_starts_at']),
      employeesUsed: Json.integer(employees['used']),
      employeesAllowed: Json.integerOrNull(employees['allowed']),
      payments: Json.list(data['payments'], SubscriptionPaymentRow.fromJson),
    );
  }
}
