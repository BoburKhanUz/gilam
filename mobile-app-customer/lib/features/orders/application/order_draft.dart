import 'dart:async';
import 'dart:convert';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/analytics/analytics.dart';
import '../../../core/providers.dart';
import '../../../core/utils/measurement_input.dart';
import '../../estimates/data/breakdown_models.dart';
import '../../estimates/data/estimate_repository.dart';
import '../../factories/data/factory_models.dart';
import '../data/order_models.dart';

/// One line the customer is composing. Sizes stay text until the server
/// prices them (the app never computes money).
class DraftLine {
  const DraftLine({required this.key, required this.service, this.length = '', this.width = '', this.quantity = ''});

  final int key;
  final FactoryService service;
  final String length;
  final String width;
  final String quantity;

  DraftLine copyWith({String? length, String? width, String? quantity}) => DraftLine(
    key: key,
    service: service,
    length: length ?? this.length,
    width: width ?? this.width,
    quantity: quantity ?? this.quantity,
  );

  bool get isComplete => switch (service.unit) {
    PricingUnit.sqm => MeasurementInput.isSide(length) && MeasurementInput.isSide(width),
    PricingUnit.piece => MeasurementInput.isWholeQuantity(quantity),
    _ => true,
  };

  OrderLineInput toInput() => switch (service.unit) {
    PricingUnit.sqm => OrderLineInput(
      serviceId: service.id,
      length: MeasurementInput.normalize(length),
      width: MeasurementInput.normalize(width),
    ),
    PricingUnit.piece => OrderLineInput(serviceId: service.id, quantity: MeasurementInput.normalize(quantity)),
    _ => OrderLineInput(serviceId: service.id),
  };
}

class OrderDraft {
  const OrderDraft({
    this.lines = const [],
    this.pickup = false,
    this.delivery = false,
    this.pickupAddressId,
    this.deliveryAddressId,
    this.note = '',
  });

  final List<DraftLine> lines;
  final bool pickup;
  final bool delivery;
  final int? pickupAddressId;
  final int? deliveryAddressId;
  final String note;

  bool get hasMainService => lines.any((l) => l.service.kind == ServiceKind.main);
  bool get linesComplete => lines.isNotEmpty && lines.every((l) => l.isComplete);
  bool get servicesReady => hasMainService && linesComplete;
  bool get addressesReady => (!pickup || pickupAddressId != null) && (!delivery || deliveryAddressId != null);

  /// What is sent for estimate and placement. The factory's pickup /
  /// delivery charge lines are included once when any leg is chosen
  /// (CUSTOMER_MOBILE_APP.md §9; the server prices them).
  List<OrderLineInput> inputs(PublicFactory factory) => [
    ...lines.where((l) => l.isComplete).map((l) => l.toInput()),
    if (pickup || delivery) ...factory.servicesOf(ServiceKind.delivery).map((s) => OrderLineInput(serviceId: s.id)),
  ];

  OrderDraft copyWith({
    List<DraftLine>? lines,
    bool? pickup,
    bool? delivery,
    int? Function()? pickupAddressId,
    int? Function()? deliveryAddressId,
    String? note,
  }) => OrderDraft(
    lines: lines ?? this.lines,
    pickup: pickup ?? this.pickup,
    delivery: delivery ?? this.delivery,
    pickupAddressId: pickupAddressId == null ? this.pickupAddressId : pickupAddressId(),
    deliveryAddressId: deliveryAddressId == null ? this.deliveryAddressId : deliveryAddressId(),
    note: note ?? this.note,
  );
}

class OrderDraftController extends Notifier<OrderDraft> {
  OrderDraftController(this.factoryId);

  final int factoryId;
  var _nextKey = 1;

  @override
  OrderDraft build() {
    ref.read(analyticsProvider).track(AnalyticsEvent.orderStarted, {'factory_id': factoryId});

    return const OrderDraft();
  }

  void addService(FactoryService service) => state = state.copyWith(
    lines: [
      ...state.lines,
      DraftLine(key: _nextKey++, service: service, quantity: service.unit == PricingUnit.piece ? '1' : ''),
    ],
  );

  void removeLine(int key) => state = state.copyWith(lines: state.lines.where((l) => l.key != key).toList());

  void updateLine(int key, {String? length, String? width, String? quantity}) => state = state.copyWith(
    lines: [
      for (final l in state.lines) l.key == key ? l.copyWith(length: length, width: width, quantity: quantity) : l,
    ],
  );

  void setPickup(bool value, {int? defaultAddressId}) => state = state.copyWith(
    pickup: value,
    pickupAddressId: () => value ? (state.pickupAddressId ?? defaultAddressId) : null,
  );

  void setDelivery(bool value, {int? defaultAddressId}) => state = state.copyWith(
    delivery: value,
    deliveryAddressId: () => value ? (state.deliveryAddressId ?? defaultAddressId) : null,
  );

  void setPickupAddress(int id) => state = state.copyWith(pickupAddressId: () => id);

  void setDeliveryAddress(int id) => state = state.copyWith(deliveryAddressId: () => id);

  void setNote(String note) => state = state.copyWith(note: note);
}

final orderDraftProvider = NotifierProvider.autoDispose.family<OrderDraftController, OrderDraft, int>(
  OrderDraftController.new,
);

final estimateRepositoryProvider = Provider((ref) => EstimateRepository(ref.watch(apiClientProvider)));

/// What is priced: the factory and the lines. Equal queries share one
/// estimate, so notes or address choices never trigger a new request.
class EstimateQuery {
  EstimateQuery(this.factory, OrderDraft draft)
    : inputs = draft.inputs(factory),
      _key = '${factory.id}|${jsonEncode(draft.inputs(factory).map((i) => i.toJson()).toList())}';

  final PublicFactory factory;
  final List<OrderLineInput> inputs;
  final String _key;

  @override
  bool operator ==(Object other) => other is EstimateQuery && other._key == _key;

  @override
  int get hashCode => _key.hashCode;
}

/// The server's live estimate of a draft, debounced; null when there is
/// nothing to price yet.
final draftEstimateProvider = FutureProvider.autoDispose.family<CalculationBreakdown?, EstimateQuery>((
  ref,
  query,
) async {
  final factory = query.factory;
  final inputs = query.inputs;
  if (!inputs.any((i) => factory.services.any((s) => s.id == i.serviceId && s.kind == ServiceKind.main))) return null;

  await Future<void>.delayed(const Duration(milliseconds: 450));
  if (!ref.mounted) return null;
  ref.read(analyticsProvider).track(AnalyticsEvent.estimateRequested, {
    'factory_id': factory.id,
    'items': inputs.length,
  });

  return ref.read(estimateRepositoryProvider).estimate(factory.id, inputs);
});
