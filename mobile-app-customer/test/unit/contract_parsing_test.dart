import 'package:carpet_customer/core/network/api_page.dart';
import 'package:carpet_customer/features/addresses/data/address_models.dart';
import 'package:carpet_customer/features/auth/data/auth_models.dart';
import 'package:carpet_customer/features/estimates/data/breakdown_models.dart';
import 'package:carpet_customer/features/factories/data/factory_models.dart';
import 'package:carpet_customer/features/orders/data/order_models.dart';
import 'package:carpet_customer/features/profile/data/profile_models.dart';
import 'package:carpet_mobile_core/notifications/stored_notification.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';

/// DTOs against real responses captured from the development API.
void main() {
  test('profile and user', () {
    final profile = CustomerProfile.fromJson(fixtureData('profile')['profile'] as Map<String, dynamic>);
    expect(profile.phone, startsWith('+998'));
    expect(profile.preferredLocale, isIn(['uz', 'ru', 'en']));
    expect(profile.phoneVerified, isFalse, reason: 'no OTP yet: honestly unverified');
    expect(profile.initials, isNotEmpty);
    expect(profile.toCacheJson()['avatar_url'], isNull, reason: 'signed URLs are never cached');

    final user = AppUser.fromJson(fixtureData('me')['user'] as Map<String, dynamic>);
    expect(user.isCustomer, isTrue);
    expect(AppUser.fromJson(user.toJson()).phone, user.phone);
  });

  test('addresses', () {
    final list = (fixtureData('addresses')['addresses'] as List<dynamic>)
        .map((e) => CustomerAddress.fromJson(e as Map<String, dynamic>))
        .toList();
    expect(list, isNotEmpty);
    expect(list.where((a) => a.isDefault), hasLength(1));
    expect(list.first.latitude, inInclusiveRange(-90, 90));
    const input = AddressInput(
      title: 'Uy',
      addressLine: 'Chilonzor 9',
      apartment: ' ',
      latitude: 41.2850001234,
      longitude: 69.2,
    );
    expect(input.toJson()['apartment'], isNull);
    expect(input.toJson()['latitude'], 41.285);
  });

  test('public factories: page, profile with priced services, nearby', () {
    final page = ApiPage.parse(fixture('factories_page'), PublicFactory.fromJson);
    expect(page.items, isNotEmpty);
    expect(page.items.first.services, isEmpty, reason: 'services only on the profile');

    final factory = PublicFactory.fromJson(fixtureData('factory_1')['factory'] as Map<String, dynamic>);
    expect(factory.servicesOf(ServiceKind.main), isNotEmpty);
    expect(factory.services.map((s) => s.unit), containsAll([PricingUnit.sqm, PricingUnit.fixed]));
    expect(factory.services.every((s) => s.price == null || s.price! > 0), isTrue);
    expect(factory.workingHours, hasLength(7));
    expect(factory.fullAddress, isNotEmpty);

    final nearby = (fixtureData('factories_nearby')['factories'] as List<dynamic>).map(
      (e) => PublicFactory.fromJson(e as Map<String, dynamic>),
    );
    expect(nearby.every((f) => f.distanceKm != null), isTrue);
  });

  test('estimate breakdown is the server total, not a local sum', () {
    final b = CalculationBreakdown.fromJson(fixtureData('estimate_factory_1')['estimate'] as Map<String, dynamic>);
    expect(b.lines.first.quantity, '7.9200');
    expect(b.lines.first.amount, 95040);
    expect(b.total, 130040);
    expect(b.deliveryTotal, 15000);

    final minimum = CalculationBreakdown.fromJson(fixtureData('estimate_minimum')['estimate'] as Map<String, dynamic>);
    expect(minimum.minimumOrderAdjustment, greaterThan(0));
    expect(minimum.total, minimum.minimumOrderAmount);
  });

  test('order summaries carry the server payment state', () {
    final open = ApiPage.parse(fixture('orders_open'), OrderSummary.fromJson);
    expect(open.items.any((o) => o.awaitingFinalConfirmation), isTrue);
    expect(open.items.every((o) => !o.status.isClosed), isTrue);
    expect(open.items.map((o) => o.paymentState), isNot(contains(PaymentState.unknown)));
    final roundTrip = OrderSummary.fromJson(open.items.first.toJson());
    expect(
      [roundTrip.id, roundTrip.paymentState, roundTrip.displayTotal],
      [open.items.first.id, open.items.first.paymentState, open.items.first.displayTotal],
    );

    final closed = ApiPage.parse(fixture('orders_closed'), OrderSummary.fromJson);
    expect(closed.items.every((o) => o.status.isClosed), isTrue);
  });

  test('order awaiting final confirmation: actions, totals, history', () {
    final order = OrderDetail.fromJson(fixtureData('order_awaiting')['order'] as Map<String, dynamic>);
    expect(order.status, OrderStatus.measuring);
    expect(order.awaitingFinalConfirmation, isTrue);
    expect(order.actions.canConfirmFinal, isTrue);
    expect(order.actions.cancelDeclinesFinalPrice, isTrue);
    expect([order.estimated.total, order.finalTotals!.total, order.difference], [123200, 130040, 6840]);
    expect(order.payment.state, PaymentState.partiallyPaid);
    expect(order.payment.remainingAmount, 80040);
    expect(order.items.first.finalMeasurement!.length, '3.60');
    expect(order.history.map((h) => h.event), contains('final_priced'));
    expect(order.factory.phone, isNotNull);
  });

  test('other order states', () {
    OrderDetail load(String name) => OrderDetail.fromJson(fixtureData(name)['order'] as Map<String, dynamic>);
    final overpaid = load('order_overpaid');
    expect([overpaid.payment.state, overpaid.payment.creditAmount], [PaymentState.overpaid, 8280]);
    expect(overpaid.actions.canCancel, isFalse);

    final cancelled = load('order_cancelled');
    expect(cancelled.status, OrderStatus.cancelled);
    expect(cancelled.cancellationReason, isNotEmpty);
    expect(cancelled.payment.payableTotal, 0);

    final pending = load('order_pending');
    expect(pending.actions.canCancel, isTrue);
    expect(pending.finalTotals, isNull);
    expect(load('order_completed').status, OrderStatus.completed);
  });

  test('stored notifications (Phase 13)', () {
    final page = ApiPage.parse(fixture('stored_notifications'), StoredNotification.fromJson);
    expect(page.items, isNotEmpty);
    expect(page.extra['unread_count'], isA<int>());
    final priced = page.items.firstWhere((n) => n.type == 'order.final_priced');
    expect(priced.orderId, isNotNull);
    expect(priced.amount, greaterThan(0));
    expect(priced.factoryName, isNotEmpty);
    final paid = page.items.firstWhere((n) => n.type == 'payment.received');
    expect(paid.amount, 50000);
    expect(page.items.every((n) => n.type.startsWith('order.') || n.type.startsWith('payment.')), isTrue);
    expect(
      page.items.first.createdAt.isAfter(page.items.last.createdAt) ||
          page.items.first.createdAt == page.items.last.createdAt,
      isTrue,
      reason: 'newest first',
    );
  });

  test('unknown future values degrade gracefully', () {
    expect(OrderStatus.of('teleporting'), OrderStatus.unknown);
    expect(PaymentState.of('bartered'), PaymentState.unknown);
    expect(serviceKindOf('premium'), ServiceKind.unknown);
    expect(pricingUnitOf('kg'), PricingUnit.unknown);
  });
}
