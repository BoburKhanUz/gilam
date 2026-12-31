import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/analytics/analytics.dart';
import '../../../core/network/api_page.dart';
import '../../../core/providers.dart';
import '../../../shared/models/paged.dart';
import '../../areas/application/area_providers.dart';
import '../data/factory_models.dart';
import '../data/factory_repository.dart';
import 'location_service.dart';

final factoryRepositoryProvider = Provider(
  (ref) => FactoryRepository(ref.watch(apiClientProvider), ref.watch(localStoreProvider)),
);

final locationServiceProvider = Provider<LocationService>((ref) => GeolocatorLocationService());

/// Search / browse (G1), one list per search text.
class FactoryBrowseController extends AsyncNotifier<Paged<PublicFactory>> with PagedLoading<PublicFactory> {
  FactoryBrowseController(this.search);

  final String search;

  String? get _text => search.isEmpty ? null : search;

  @override
  Future<Paged<PublicFactory>> build() async => Paged.first(
    await ref.watch(factoryRepositoryProvider).browse(districtId: ref.watch(chosenDistrictProvider), search: _text),
  );

  @override
  Future<ApiPage<PublicFactory>> fetchPage(int page) async =>
      (await ref
              .read(factoryRepositoryProvider)
              .browse(districtId: ref.read(chosenDistrictProvider), search: _text, page: page))
          .value;
}

final factoryBrowseProvider = AsyncNotifierProvider.autoDispose
    .family<FactoryBrowseController, Paged<PublicFactory>, String>(FactoryBrowseController.new);

/// Nearby factories once the customer allowed location ([ask] only on tap).
class NearbyResult {
  const NearbyResult(this.location, [this.factories = const []]);

  final LocationResult location;
  final List<PublicFactory> factories;
}

class NearbyController extends AsyncNotifier<NearbyResult> {
  @override
  Future<NearbyResult> build() {
    ref.watch(chosenDistrictProvider);

    return _load(ask: false);
  }

  Future<void> locate() async {
    state = const AsyncLoading();
    state = await AsyncValue.guard(() => _load(ask: true));
  }

  Future<NearbyResult> _load({required bool ask}) async {
    final location = await ref.read(locationServiceProvider).current(ask: ask);
    if (!location.hasPosition) return NearbyResult(location);
    final factories = await ref
        .read(factoryRepositoryProvider)
        .nearby(
          latitude: location.latitude!,
          longitude: location.longitude!,
          districtId: ref.read(chosenDistrictProvider),
        );

    return NearbyResult(location, factories);
  }
}

final nearbyProvider = AsyncNotifierProvider.autoDispose<NearbyController, NearbyResult>(NearbyController.new);

final factoryDetailProvider = FutureProvider.autoDispose.family<PublicFactory, int>((ref, id) async {
  final factory = await ref.watch(factoryRepositoryProvider).show(id);
  ref.read(analyticsProvider).track(AnalyticsEvent.factoryViewed, {'factory_id': id});

  return factory;
});
