import 'package:carpet_customer/features/factories/data/factory_models.dart';
import 'package:carpet_customer/features/orders/application/order_draft.dart';
import 'package:carpet_customer/features/orders/application/order_timeline.dart';
import 'package:carpet_customer/features/orders/data/order_models.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';

OrderDetail order(String name, [void Function(Map<String, dynamic>)? change]) {
  final json = deepCopy(fixtureData(name)['order'] as Map<String, dynamic>);
  change?.call(json);

  return OrderDetail.fromJson(json);
}

void main() {
  final factory = PublicFactory.fromJson(fixtureData('factory_1')['factory'] as Map<String, dynamic>);
  final carpet = factory.servicesOf(ServiceKind.main).firstWhere((s) => s.unit == PricingUnit.sqm);
  final blanket = factory.servicesOf(ServiceKind.main).firstWhere((s) => s.unit == PricingUnit.piece);
  final extra = factory.servicesOf(ServiceKind.additional).first;
  final deliveryCharge = factory.servicesOf(ServiceKind.delivery).first;

  group('order draft (what the wizard sends)', () {
    test('only complete lines are sent, sizes normalized, never an amount', () {
      final draft = OrderDraft(
        lines: [
          DraftLine(key: 1, service: carpet, length: '3,6', width: '2.20'),
          DraftLine(key: 2, service: carpet, length: '3', width: ''),
          DraftLine(key: 3, service: blanket, quantity: '2'),
          DraftLine(key: 4, service: extra),
        ],
      );
      final inputs = draft.inputs(factory).map((i) => i.toJson()).toList();
      expect(inputs, [
        {'service_id': carpet.id, 'length': '3.6', 'width': '2.20'},
        {'service_id': blanket.id, 'quantity': '2'},
        {'service_id': extra.id},
      ]);
      expect(inputs.expand((i) => i.keys), isNot(anyOf(contains('price'), contains('amount'), contains('unit_price'))));
      expect(draft.linesComplete, isFalse);
      expect(draft.servicesReady, isFalse);
    });

    test("the factory's pickup/delivery charge is included once when a leg is chosen", () {
      final base = OrderDraft(
        lines: [DraftLine(key: 1, service: carpet, length: '3', width: '2')],
      );
      expect(base.inputs(factory).map((i) => i.serviceId), isNot(contains(deliveryCharge.id)));
      final both = base.copyWith(pickup: true, delivery: true);
      expect(both.inputs(factory).where((i) => i.serviceId == deliveryCharge.id), hasLength(1));
    });

    test('a cleaning item is needed; addresses are needed for chosen legs', () {
      expect(OrderDraft(lines: [DraftLine(key: 1, service: extra)]).servicesReady, isFalse);
      expect(
        OrderDraft(
          lines: [DraftLine(key: 1, service: blanket, quantity: '1')],
        ).servicesReady,
        isTrue,
      );
      expect(const OrderDraft(pickup: true).addressesReady, isFalse);
      expect(const OrderDraft(pickup: true, pickupAddressId: 3).addressesReady, isTrue);
      expect(const OrderDraft().addressesReady, isTrue);
    });
  });

  group('timeline (display of the server history)', () {
    test('awaiting confirmation: done up to measuring, then upcoming; no pickup step without pickup', () {
      final steps = buildTimeline(order('order_awaiting'));
      expect(steps.map((s) => s.status), [
        OrderStatus.pending,
        OrderStatus.accepted,
        OrderStatus.received,
        OrderStatus.measuring,
        OrderStatus.washing,
        OrderStatus.drying,
        OrderStatus.ready,
        OrderStatus.delivering,
        OrderStatus.completed,
      ]);
      expect(steps.map((s) => s.state).toList(), [
        TimelineState.done,
        TimelineState.done,
        TimelineState.done,
        TimelineState.current,
        TimelineState.upcoming,
        TimelineState.upcoming,
        TimelineState.upcoming,
        TimelineState.upcoming,
        TimelineState.upcoming,
      ]);
      expect(steps.first.at, isNotNull, reason: 'times come from the history');
      expect(steps.last.at, isNull);
    });

    test('pickup appears when requested; delivery disappears when not', () {
      final steps = buildTimeline(
        order(
          'order_pending',
          (j) => j
            ..['pickup_required'] = true
            ..['delivery_required'] = false,
        ),
      );
      expect(steps.map((s) => s.status), contains(OrderStatus.pickup));
      expect(steps.map((s) => s.status), isNot(contains(OrderStatus.delivering)));
      expect(steps.first.state, TimelineState.current);
    });

    test('completed: everything done', () {
      expect(buildTimeline(order('order_completed')).every((s) => s.state == TimelineState.done), isTrue);
    });

    test('cancelled: only what happened, ending with the reason', () {
      final o = order('order_cancelled');
      final steps = buildTimeline(o);
      expect(steps.last.status, OrderStatus.cancelled);
      expect(steps.last.state, TimelineState.current);
      expect(steps.last.note, o.cancellationReason);
      expect(steps.map((s) => s.status), isNot(contains(OrderStatus.washing)));
    });
  });
}
