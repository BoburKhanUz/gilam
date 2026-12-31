import '../data/order_models.dart';

enum TimelineState { done, current, upcoming }

class TimelineStep {
  const TimelineStep(this.status, this.state, {this.at, this.note});

  final OrderStatus status;
  final TimelineState state;
  final DateTime? at;

  /// The reason of a cancellation / rejection.
  final String? note;
}

/// Display-only view of the order's journey: the real history (times from
/// the server) plus the statuses still ahead on this order's path
/// (pickup / delivery only when requested; ORDER_MANAGEMENT.md §4). The
/// server alone moves an order.
List<TimelineStep> buildTimeline(OrderDetail order) {
  final reached = <OrderStatus, DateTime>{};
  for (final entry in order.history.where((h) => h.isStatusChange)) {
    reached[entry.to] = entry.at;
  }

  if (order.status == OrderStatus.cancelled || order.status == OrderStatus.rejected) {
    final seen = <OrderStatus>{};
    final steps = <TimelineStep>[];
    for (final entry in order.history.where((h) => h.isStatusChange)) {
      if (!seen.add(entry.to)) continue;
      final terminal = entry.to == order.status;
      steps.add(
        TimelineStep(
          entry.to,
          terminal ? TimelineState.current : TimelineState.done,
          at: entry.at,
          note: terminal ? (order.cancellationReason ?? entry.note) : null,
        ),
      );
    }

    return steps;
  }

  final path = [
    OrderStatus.pending,
    OrderStatus.accepted,
    if (order.pickupRequired) OrderStatus.pickup,
    OrderStatus.received,
    OrderStatus.measuring,
    OrderStatus.washing,
    OrderStatus.drying,
    OrderStatus.ready,
    if (order.deliveryRequired) OrderStatus.delivering,
    OrderStatus.completed,
  ];
  final current = path.indexOf(order.status);
  if (current < 0) {
    // A status this app version does not know yet: show what happened.
    return [for (final e in reached.entries) TimelineStep(e.key, TimelineState.done, at: e.value)];
  }

  return [
    for (var i = 0; i < path.length; i++)
      TimelineStep(
        path[i],
        i < current || order.status == OrderStatus.completed
            ? TimelineState.done
            : i == current
            ? TimelineState.current
            : TimelineState.upcoming,
        at: reached[path[i]],
      ),
  ];
}

/// How far an order has come, in five steps (taken, at the company, washing,
/// ready, finished); null when it ended early or is not known.
int? orderProgress(OrderStatus status) => switch (status) {
  OrderStatus.pending => 1,
  OrderStatus.accepted || OrderStatus.pickup || OrderStatus.received || OrderStatus.measuring => 2,
  OrderStatus.washing || OrderStatus.drying => 3,
  OrderStatus.ready || OrderStatus.delivering => 4,
  OrderStatus.completed => 5,
  OrderStatus.rejected || OrderStatus.cancelled || OrderStatus.unknown => null,
};
