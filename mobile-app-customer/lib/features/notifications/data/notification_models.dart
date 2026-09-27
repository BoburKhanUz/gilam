import '../../../shared/models/json.dart';
import '../../orders/data/order_models.dart';

/// `CustomerNotification` — one event of my orders (G4).
class AppNotification {
  const AppNotification({
    required this.id,
    required this.event,
    required this.status,
    this.reason,
    this.finalTotal,
    required this.orderId,
    required this.orderNumber,
    required this.factoryName,
    required this.at,
  });

  final int id;
  final String event;
  final OrderStatus status;
  final String? reason;
  final int? finalTotal;
  final int orderId;
  final String orderNumber;
  final String factoryName;
  final DateTime at;

  factory AppNotification.fromJson(Map<String, dynamic> json) {
    final order = Json.map(json['order']);

    return AppNotification(
      id: Json.integer(json['id']),
      event: json['event'] as String,
      status: OrderStatus.of(json['status']),
      reason: Json.stringOrNull(json['reason']),
      finalTotal: Json.integerOrNull(json['final_total']),
      orderId: Json.integer(order['id']),
      orderNumber: order['order_number'] as String,
      factoryName: Json.map(order['factory'])['display_name'] as String,
      at: DateTime.parse(json['created_at'] as String),
    );
  }
}
