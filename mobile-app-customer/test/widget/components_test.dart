import 'package:carpet_customer/features/estimates/data/breakdown_models.dart';
import 'package:carpet_customer/features/estimates/presentation/breakdown_view.dart';
import 'package:carpet_customer/features/factories/data/factory_models.dart';
import 'package:carpet_customer/features/factories/presentation/factory_card.dart';
import 'package:carpet_customer/features/orders/data/order_models.dart';
import 'package:carpet_customer/features/orders/presentation/final_price_card.dart';
import 'package:carpet_customer/features/orders/presentation/order_card.dart';
import 'package:carpet_customer/features/orders/presentation/order_timeline_view.dart';
import 'package:carpet_customer/shared/widgets/badges.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

const nbsp = ' ';

PublicFactory factoryFrom(String name, [void Function(Map<String, dynamic>)? change]) {
  final json = deepCopy(fixtureData(name)['factory'] as Map<String, dynamic>);
  change?.call(json);

  return PublicFactory.fromJson(json);
}

OrderDetail orderFrom(String name) => OrderDetail.fromJson(fixtureData(name)['order'] as Map<String, dynamic>);

void main() {
  testWidgets('factory card: public facts, UZS minimum, no invented rating', (tester) async {
    final factory = factoryFrom('factory_1');
    var tapped = false;
    await pumpLocalized(tester, FactoryCard(factory: factory, onTap: () => tapped = true));

    expect(find.text(factory.displayName), findsOneWidget);
    expect(find.text('Olib ketish'), findsOneWidget);
    expect(find.text('Yetkazib berish'), findsOneWidget);
    expect(find.text('Minimal buyurtma: 50${nbsp}000 soʻm'), findsOneWidget);
    expect(find.textContaining('★'), findsNothing);
    expect(find.textContaining('reyting', findRichText: true), findsNothing);
    await tester.tap(find.byType(FactoryCard));
    expect(tapped, isTrue);
  });

  testWidgets('factory card: paused factory says so', (tester) async {
    await pumpLocalized(
      tester,
      FactoryCard(factory: factoryFrom('factory_1', (j) => j['accepts_orders'] = false), onTap: () {}),
    );
    expect(find.text('Hozircha buyurtma qabul qilmayapti'), findsOneWidget);
  });

  testWidgets('order card: number, status words + icon, server total, payment state', (tester) async {
    final json = deepCopy((fixture('orders_open')['data'] as Map<String, dynamic>)['items'][0] as Map<String, dynamic>);
    final order = OrderSummary.fromJson(json);
    await pumpLocalized(tester, OrderCard(order: order, onTap: () {}));

    expect(find.text(order.orderNumber), findsOneWidget);
    expect(find.byType(StatusBadge), findsOneWidget);
    expect(
      find.text(
        '${order.displayTotal.toString().replaceAllMapped(RegExp(r'(\d)(?=(\d{3})+$)'), (m) => '${m[1]}$nbsp')} soʻm',
      ),
      findsOneWidget,
    );
    expect(find.byType(PaymentBadge), findsOneWidget);
  });

  testWidgets('estimate breakdown: server lines, minimum top-up shown, estimate disclaimer', (tester) async {
    final b = CalculationBreakdown.fromJson(fixtureData('estimate_minimum')['estimate'] as Map<String, dynamic>);
    await pumpLocalized(tester, BreakdownView(breakdown: b));

    expect(find.text('1.5 m² × 12${nbsp}000 soʻm'), findsOneWidget);
    expect(find.text('Minimal buyurtma uchun qoʻshimcha'), findsOneWidget);
    expect(find.text('Minimal buyurtma: 50${nbsp}000 soʻm'), findsOneWidget);
    expect(find.text('${Money(b.minimumOrderAdjustment)} soʻm'), findsOneWidget);
    expect(find.text('Taxminiy narx'), findsOneWidget);
    expect(find.text('50${nbsp}000 soʻm'), findsOneWidget);
    expect(find.text('Yakuniy narx oʻlchovdan keyin aniqlanadi.'), findsOneWidget);
  });

  testWidgets('estimate breakdown in Russian', (tester) async {
    final b = CalculationBreakdown.fromJson(fixtureData('estimate_factory_1')['estimate'] as Map<String, dynamic>);
    await pumpLocalized(tester, BreakdownView(breakdown: b), locale: const Locale('ru'));

    expect(find.text('7.92 м² × 12${nbsp}000 сум'), findsOneWidget);
    expect(find.text('130${nbsp}040 сум'), findsOneWidget);
    expect(find.text('Итоговая цена определяется после замера.'), findsOneWidget);
  });

  testWidgets('timeline: real history, current step, sub-state for the final price', (tester) async {
    await pumpLocalized(tester, OrderTimelineView(order: orderFrom('order_awaiting')));

    for (final label in [
      'Kutilmoqda',
      'Tasdiqlandi',
      'Korxonada',
      'Oʻlchanmoqda',
      'Yuvilmoqda',
      'Quritilmoqda',
      'Tayyor',
      'Yetkazilmoqda',
      'Yakunlandi',
    ]) {
      expect(find.text(label), findsOneWidget, reason: label);
    }
    expect(find.text('Olib ketilmoqda'), findsNothing, reason: 'no pickup on this order');
    expect(find.text('Narx tasdiqlanishi kutilmoqda'), findsOneWidget);
    expect(find.byIcon(Icons.check_circle_rounded), findsNWidgets(3));
    expect(find.byIcon(Icons.radio_button_unchecked_rounded), findsNWidgets(5));
    expect(find.bySemanticsLabel(RegExp('Oʻlchanmoqda, Narx tasdiqlanishi kutilmoqda')), findsOneWidget);
  });

  testWidgets('timeline of a cancelled order ends with its reason', (tester) async {
    final order = orderFrom('order_cancelled');
    await pumpLocalized(tester, OrderTimelineView(order: order));
    expect(find.text('Bekor qilindi'), findsOneWidget);
    expect(find.text('Sabab: ${order.cancellationReason}'), findsOneWidget);
    expect(find.text('Yuvilmoqda'), findsNothing);
  });

  testWidgets('final price card: estimate vs final vs difference, sizes, confirm and decline', (tester) async {
    final order = orderFrom('order_awaiting');
    var confirmed = 0;
    var declined = 0;
    await pumpLocalized(
      tester,
      FinalPriceCard(order: order, busy: false, onConfirm: () => confirmed++, onDecline: () => declined++),
      overrides: await testOverrides(backend: FakeBackend()),
    );

    expect(find.text('Yakuniy narx tayyor'), findsOneWidget);
    expect(find.text('123${nbsp}200 soʻm'), findsOneWidget);
    expect(find.text('130${nbsp}040 soʻm'), findsOneWidget);
    expect(find.text('+6${nbsp}840 soʻm'), findsOneWidget);
    expect(find.textContaining('3.6 × 2.2 m (7.92 m²)'), findsOneWidget);
    await tester.tap(find.byKey(const Key('confirm-final')));
    await tester.tap(find.byKey(const Key('decline-final')));
    expect([confirmed, declined], [1, 1]);
  });

  testWidgets('final price card without a decline option when the server does not allow it', (tester) async {
    await pumpLocalized(
      tester,
      FinalPriceCard(order: orderFrom('order_awaiting'), busy: true, onConfirm: () {}, onDecline: null),
      overrides: await testOverrides(backend: FakeBackend()),
    );
    expect(find.byKey(const Key('decline-final')), findsNothing);
    expect(
      tester.widget<ButtonStyleButton>(find.byKey(const Key('confirm-final'))).onPressed,
      isNull,
      reason: 'busy: no double submit',
    );
  });

  testWidgets('status and payment badges use words and icons, not colour alone', (tester) async {
    await pumpLocalized(
      tester,
      const Column(
        children: [
          StatusBadge(OrderStatus.washing),
          StatusBadge(OrderStatus.measuring, awaitingConfirmation: true),
          PaymentBadge(PaymentState.partiallyPaid),
          PaymentBadge(PaymentState.overpaid),
        ],
      ),
    );
    expect(find.text('Yuvilmoqda'), findsOneWidget);
    expect(find.text('Narx tasdiqlanishi kutilmoqda'), findsOneWidget);
    expect(find.text('Qisman toʻlangan'), findsOneWidget);
    expect(find.text('Ortiqcha toʻlangan'), findsOneWidget);
    expect(find.byIcon(Icons.local_laundry_service_outlined), findsOneWidget);
  });
}

/// Test-side grouping helper (independent of the app's implementation).
class Money {
  Money(this.amount);

  final int amount;

  @override
  String toString() => amount.toString().replaceAllMapped(RegExp(r'(\d)(?=(\d{3})+$)'), (m) => '${m[1]}$nbsp');
}
