import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/factory_models.dart';
import 'factory_providers.dart';
import 'location_service.dart';

/// How far an order may go: the widest circle the API searches.
const _radiusKm = 50.0;

/// A price twice the lowest one weighs as much as this distance.
const _kmPerDoublePrice = 10.0;

/// Where the customer is and the companies that take orders, the best first.
class OrderCompanies {
  const OrderCompanies(this.location, this.companies, {required this.byDistance});

  final LocationResult location;
  final List<PublicFactory> companies;

  /// Near and cheap; otherwise by price alone.
  final bool byDistance;
}

/// Asks for the location each time an order starts: near companies cannot be
/// found without it. A customer who refuses, or has none around, gets the
/// cheapest companies.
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

  return OrderCompanies(location, cheapest.where((f) => f.acceptsOrders).toList(), byDistance: false);
});

/// Distance and price in one number: each 10 % above the lowest price counts
/// as one more kilometre. Companies without a price per square metre are last.
List<PublicFactory> nearAndCheapFirst(Iterable<PublicFactory> companies) {
  final prices = companies.map((f) => f.pricePerSqmFrom).whereType<int>().where((p) => p > 0);
  final lowest = prices.isEmpty ? null : prices.reduce((a, b) => a < b ? a : b);

  double score(PublicFactory f) {
    final distance = f.distanceKm ?? _radiusKm;
    final price = f.pricePerSqmFrom;
    if (lowest == null) return distance;
    if (price == null) return double.infinity;

    return distance + _kmPerDoublePrice * (price / lowest - 1);
  }

  return companies.toList()..sort((a, b) {
    final byScore = score(a).compareTo(score(b));

    return byScore != 0 ? byScore : (a.distanceKm ?? 0).compareTo(b.distanceKm ?? 0);
  });
}
