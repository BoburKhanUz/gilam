import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/factory_models.dart';
import 'factory_providers.dart';
import 'location_service.dart';

/// How far an order may go: the widest circle the API searches.
const _radiusKm = 50.0;

/// A price twice the lowest one weighs as much as this distance.
const _kmPerDoublePrice = 10.0;

/// One star less weighs as much as this distance.
const _kmPerStar = 5.0;

/// Where the customer is and the companies that take orders, the best first.
class OrderCompanies {
  const OrderCompanies(this.location, this.companies, {required this.byDistance});

  final LocationResult location;
  final List<PublicFactory> companies;

  /// Near, cheap and good; otherwise cheap and good.
  final bool byDistance;
}

/// Asks for the location each time an order starts: near companies cannot be
/// found without it. A customer who refuses, or has none around, gets the
/// cheap and good ones.
final orderCompaniesProvider = FutureProvider.autoDispose<OrderCompanies>((ref) async {
  final known = ref.read(nearbyProvider).value?.location;
  final location = (known?.hasPosition ?? false) ? known! : await ref.read(locationServiceProvider).current(ask: true);
  final repository = ref.read(factoryRepositoryProvider);

  if (location.hasPosition) {
    // Home and the directory learn the new permission as well.
    if (!(known?.hasPosition ?? false)) ref.invalidate(nearbyProvider);
    final around = await repository.nearby(
      latitude: location.latitude!,
      longitude: location.longitude!,
      radiusKm: _radiusKm,
    );
    final open = nearAndCheapFirst(around.where((f) => f.acceptsOrders));
    if (open.isNotEmpty) return OrderCompanies(location, open, byDistance: true);
  }

  final cheapest = await repository.cheapest();

  return OrderCompanies(location, nearAndCheapFirst(cheapest.where((f) => f.acceptsOrders)), byDistance: false);
});

/// Distance, price and quality in one number, in kilometres: each 10 % above
/// the lowest price counts as one more, each star below five as five more.
/// Companies without a price per square metre are last.
List<PublicFactory> nearAndCheapFirst(Iterable<PublicFactory> companies) {
  final prices = companies.map((f) => f.pricePerSqmFrom).whereType<int>().where((p) => p > 0);
  final lowest = prices.isEmpty ? null : prices.reduce((a, b) => a < b ? a : b);

  double priceKm(PublicFactory f) {
    if (lowest == null) return 0;
    final price = f.pricePerSqmFrom;

    return price == null ? double.infinity : _kmPerDoublePrice * (price / lowest - 1);
  }

  double score(PublicFactory f) =>
      (f.distanceKm ?? _radiusKm) + priceKm(f) + _kmPerStar * (5 - expectedStars(f.rating));

  return companies.toList()..sort((a, b) {
    final byScore = score(a).compareTo(score(b));

    return byScore != 0 ? byScore : (a.distanceKm ?? 0).compareTo(b.distanceKm ?? 0);
  });
}

/// The average as if five more customers had given four stars: one review
/// says little, and a new company is neither punished nor preferred.
double expectedStars(FactoryRating? rating) {
  const assumedReviews = 5;
  const assumedStars = 4.0;
  if (rating == null) return assumedStars;

  return (rating.average * rating.count + assumedStars * assumedReviews) / (rating.count + assumedReviews);
}
