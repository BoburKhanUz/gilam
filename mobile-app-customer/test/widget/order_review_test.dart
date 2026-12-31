import 'package:carpet_customer/core/analytics/analytics.dart';
import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/features/factories/application/order_companies.dart';
import 'package:carpet_customer/features/factories/data/factory_models.dart';
import 'package:carpet_customer/features/factories/presentation/factory_card.dart';
import 'package:carpet_customer/features/orders/data/order_models.dart';
import 'package:carpet_customer/shared/widgets/stars.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Stars for a completed order, and what they do to a company.
void main() {
  Map<String, dynamic> order({int? review, bool canReview = true, String from = 'order_completed'}) {
    final data = deepCopy(fixtureData(from));
    final order = data['order'] as Map<String, dynamic>;
    order['review'] = review == null ? null : {'rating': review, 'created_at': '2026-12-31T08:00:00+00:00'};
    (order['customer_actions'] as Map<String, dynamic>)['can_review'] = canReview;

    return data;
  }

  Map<String, dynamic> body(Map<String, dynamic> data) => {'success': true, 'message': 'OK', 'data': data};

  Future<void> open(WidgetTester tester, String path) async {
    ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider).go(path);
    await tester.pumpAndSettle();
  }

  final send = find.byKey(const Key('send-review'));
  Finder star(int i) => find.byKey(Key('star-$i'));

  PublicFactory company(int id, {double? km, int? price, double? stars, int reviews = 0}) => PublicFactory.fromJson({
    ...((fixtureData('factories_page')['items'] as List).first as Map<String, dynamic>),
    'id': id,
    'display_name': 'Korxona $id',
    'distance_km': ?km,
    'price_per_sqm_from': price,
    'rating': stars == null ? null : {'average': stars, 'count': reviews},
  });

  testWidgets('a completed order asks for stars once, then shows them', (tester) async {
    final backend = FakeBackend.withFixtures()..json('GET customer/orders/3', body(order()));
    backend.on('POST customer/orders/3/review', (_) {
      backend.json('GET customer/orders/3', body(order(review: 4, canReview: false)));

      return FakeResponse.ok(order(review: 4, canReview: false), status: 201);
    });
    final h = await pumpApp(tester, backend: backend);
    await open(tester, '/orders/3');

    expect(find.text('Xizmat sizga yoqdimi?'), findsOneWidget);
    expect(tester.widget<FilledButton>(send).onPressed, isNull, reason: 'no stars chosen yet');
    for (var i = 1; i <= 5; i++) {
      expect(tester.getSize(star(i)).shortestSide, greaterThanOrEqualTo(44));
    }

    await tester.tap(star(4));
    await tester.pumpAndSettle();
    await tester.tap(send);
    await tester.pumpAndSettle();

    expect(backend.sent('POST customer/orders/3/review').single.data, {'rating': 4});
    expect(find.text('Bahoyingiz uchun rahmat!'), findsOneWidget);
    expect(find.text('Sizning bahoyingiz'), findsOneWidget);
    expect(find.bySemanticsLabel(RegExp('5 yulduzdan 4 tasi')), findsOneWidget);
    expect(send, findsNothing);
    expect(h.analytics.events.map((e) => e.$1), contains(AnalyticsEvent.orderReviewed));
  });

  testWidgets('already reviewed on another phone: says so and shows the stars', (tester) async {
    final backend = FakeBackend.withFixtures()..json('GET customer/orders/3', body(order()));
    backend.on('POST customer/orders/3/review', (_) {
      backend.json('GET customer/orders/3', body(order(review: 2, canReview: false)));

      return const FakeResponse(422, {
        'success': false,
        'message': 'This order has already been reviewed.',
        'code': 'order_already_reviewed',
        'errors': <String, dynamic>{},
      });
    });
    await pumpApp(tester, backend: backend);
    await open(tester, '/orders/3');
    await tester.tap(star(5));
    await tester.pumpAndSettle();
    await tester.tap(send);
    await tester.pumpAndSettle();

    expect(find.textContaining('Bu buyurtmaga baho qoʻyilgan.'), findsOneWidget);
    expect(find.bySemanticsLabel(RegExp('5 yulduzdan 2 tasi')), findsOneWidget);
  });

  testWidgets('an unfinished order asks for nothing; an older server neither', (tester) async {
    final backend = FakeBackend.withFixtures()
      ..json('GET customer/orders/7', body(order(canReview: false, from: 'order_washing')));
    await pumpApp(tester, backend: backend);
    for (final path in ['/orders/7', '/orders/3']) {
      await open(tester, path);
      expect(find.text('Xizmat sizga yoqdimi?'), findsNothing);
      expect(find.text('Sizning bahoyingiz'), findsNothing);
    }
  });

  for (final language in ['uz', 'ru']) {
    testWidgets('the stars fit a narrow phone with large text ($language)', (tester) async {
      final backend = FakeBackend.withFixtures()..json('GET customer/orders/3', body(order()));
      tester.platformDispatcher.textScaleFactorTestValue = 1.6;
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
      await pumpApp(tester, backend: backend, language: language, size: const Size(880, 1800));
      await open(tester, '/orders/3');
      await tester.scrollUntilVisible(send, 200, scrollable: find.byType(Scrollable).hitTestable().first);
      expect(tester.takeException(), isNull);
      expect(tester.getSize(star(1)).width, greaterThanOrEqualTo(44));
    });
  }

  testWidgets('a company shows its average and the number of reviews, or nothing', (tester) async {
    Future<void> show(PublicFactory factory) => pumpLocalized(tester, FactoryCard(factory: factory, onTap: () {}));
    await show(company(1, stars: 4, reviews: 12));
    await tester.pumpAndSettle();
    expect(find.bySemanticsLabel(RegExp('Baho: 5 dan 4.0, baholaganlar: 12')), findsOneWidget);
    expect(find.byIcon(Icons.star_rounded), findsOneWidget);

    await show(company(1));
    await tester.pumpAndSettle();
    expect(find.byType(RatingText), findsNothing);
  });

  test('quality counts beside distance and price', () {
    List<int> ids(List<PublicFactory> companies) => nearAndCheapFirst(companies).map((f) => f.id).toList();

    expect(
      ids([
        company(1, km: 2, price: 10000, stars: 2, reviews: 40),
        company(2, km: 5, price: 10000, stars: 4.9, reviews: 40),
        company(3, km: 30, price: 10000, stars: 5, reviews: 40),
      ]),
      [2, 1, 3],
      reason: 'better but not much farther wins; far away does not',
    );
    expect(ids([company(1, km: 2, price: 10000, stars: 1, reviews: 1), company(2, km: 6, price: 10000)]), [
      1,
      2,
    ], reason: 'one bad review does not bury a company');
    expect(ids([company(1, price: 10000, stars: 2, reviews: 40), company(2, price: 11000, stars: 4.9, reviews: 40)]), [
      2,
      1,
    ], reason: 'also without a location');
    expect(expectedStars(null), 4);
    expect(expectedStars(const FactoryRating(average: 5, count: 5)), 4.5);
  });

  test('ratings and reviews are read from the API', () {
    expect(company(1, stars: 4.3, reviews: 3).rating!.average, 4.3);
    expect(company(1).rating, isNull);
    expect(OrderDetail.fromJson(order(review: 5, canReview: false)['order'] as Map<String, dynamic>).review, 5);
    expect(
      OrderDetail.fromJson(fixtureData('order_completed')['order'] as Map<String, dynamic>).actions.canReview,
      isFalse,
    );
  });
}
