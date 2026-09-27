import 'package:carpet_mobile_core/models/json.dart';
import 'package:carpet_mobile_core/models/paged.dart';
import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:carpet_mobile_core/storage/read_through.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../../../shared/models/enums.dart';

/// One event of the factory's orders (`GET organization/activity`, Phase 9 G5).
class ActivityEvent {
  const ActivityEvent({
    required this.id,
    required this.event,
    required this.status,
    this.note,
    this.finalTotal,
    this.actorRole,
    this.actorName,
    required this.orderId,
    required this.orderNumber,
    required this.customerName,
    required this.at,
  });

  final int id;
  final String event;
  final OrderStatus status;
  final String? note;
  final int? finalTotal;
  final String? actorRole;
  final String? actorName;
  final int orderId;
  final String orderNumber;
  final String customerName;
  final DateTime at;

  bool get byCustomer => actorRole == 'customer';

  factory ActivityEvent.fromJson(Map<String, dynamic> json) {
    final actor = Json.map(json['actor']);
    final order = Json.map(json['order']);

    return ActivityEvent(
      id: Json.integer(json['id']),
      event: json['event'] as String,
      status: OrderStatus.of(json['status']),
      note: Json.stringOrNull(json['note']),
      finalTotal: Json.integerOrNull(json['final_total']),
      actorRole: Json.stringOrNull(actor['role']),
      actorName: Json.stringOrNull(actor['name']),
      orderId: Json.integer(order['id']),
      orderNumber: order['order_number'] as String,
      customerName: order['customer_name'] as String,
      at: DateTime.parse(json['created_at'] as String),
    );
  }
}

/// `true` = only what customers did (new app orders, confirmations, cancellations).
class ActivityController extends AsyncNotifier<Paged<ActivityEvent>> with PagedLoading<ActivityEvent> {
  ActivityController(this.customersOnly);

  final bool customersOnly;

  @override
  Future<Paged<ActivityEvent>> build() async => Paged.first(Loaded(await fetchPage(1)));

  @override
  Future<ApiPage<ActivityEvent>> fetchPage(int page) => ref
      .read(apiClientProvider)
      .getPage(
        'organization/activity',
        ActivityEvent.fromJson,
        query: {if (customersOnly) 'actor': 'customer', 'page': page, 'per_page': 30},
      );
}

final activityProvider = AsyncNotifierProvider.autoDispose.family<ActivityController, Paged<ActivityEvent>, bool>(
  ActivityController.new,
);
