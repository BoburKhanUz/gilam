import '../models/json.dart';

/// One stored notification of the signed-in user (`GET notifications`,
/// Phase 13): a type and its parameters — the apps render the text (D7).
class StoredNotification {
  const StoredNotification({
    required this.id,
    required this.type,
    required this.data,
    required this.readAt,
    required this.createdAt,
  });

  final String id;

  /// `order.new`, `order.ready`, `subscription.expiring` … (docs/api/v1/notifications.md).
  final String type;
  final Map<String, dynamic> data;
  final DateTime? readAt;
  final DateTime createdAt;

  bool get isRead => readAt != null;

  int? get orderId => Json.integerOrNull(data['order_id']);
  String? get orderNumber => Json.stringOrNull(data['order_number']);
  String? get factoryName => Json.stringOrNull(data['factory_name']);

  /// `final_total` of a priced order, otherwise `amount` (payments).
  int? get amount => Json.integerOrNull(data['final_total'] ?? data['amount']);
  String? get reason => Json.stringOrNull(data['reason']);

  /// Days left of a subscription term (7 or 1).
  int? get days => Json.integerOrNull(data['days']);

  /// The subscription term end of `subscription.*` notices.
  DateTime? get endsAt => Json.dateOrNull(data['ends_at'] ?? data['period_ends_at'] ?? data['ended_at']);

  bool get isSubscription => type.startsWith('subscription.');

  StoredNotification markedRead(DateTime at) =>
      StoredNotification(id: id, type: type, data: data, readAt: readAt ?? at, createdAt: createdAt);

  factory StoredNotification.fromJson(Map<String, dynamic> json) => StoredNotification(
    id: json['id'] as String,
    type: json['type'] as String,
    data: Json.mapOrNull(json['data']) ?? const {},
    readAt: Json.dateOrNull(json['read_at']),
    createdAt: DateTime.parse(json['created_at'] as String),
  );
}
