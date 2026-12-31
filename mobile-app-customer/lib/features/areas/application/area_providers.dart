import 'package:carpet_mobile_core/models/service_area.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/providers.dart';
import '../../auth/application/session_controller.dart';
import '../data/area_repository.dart';

final areaRepositoryProvider = Provider(
  (ref) => AreaRepository(ref.watch(apiClientProvider), ref.watch(localStoreProvider)),
);

final regionsProvider = FutureProvider<List<Region>>((ref) => ref.watch(areaRepositoryProvider).regions());

/// The district the customer's carpets are collected from, as chosen on this
/// phone; forgotten on sign-out with everything personal.
class ChosenDistrict extends Notifier<int?> {
  static const _key = 'district';

  @override
  int? build() {
    ref.watch(sessionProvider.select((s) => s.value?.isSignedIn));
    final stored = ref.read(localStoreProvider).readCache(_key)?.value;

    return stored is int ? stored : null;
  }

  Future<void> choose(int districtId) async {
    state = districtId;
    await ref.read(localStoreProvider).writeCache(_key, districtId);
  }
}

final chosenDistrictProvider = NotifierProvider<ChosenDistrict, int?>(ChosenDistrict.new);

/// A district with the region it is in.
typedef Area = ({Region region, District district});

Area? findArea(List<Region> regions, int? districtId) {
  for (final region in regions) {
    for (final district in region.districts) {
      if (district.id == districtId) return (region: region, district: district);
    }
  }

  return null;
}

/// The customer's district; null until one is chosen.
final areaProvider = Provider<AsyncValue<Area?>>((ref) {
  final chosen = ref.watch(chosenDistrictProvider);

  return ref.watch(regionsProvider).whenData((regions) => findArea(regions, chosen));
});

/// The closed districts the customer asked about.
class DistrictWaitlist extends AsyncNotifier<Set<int>> {
  @override
  Future<Set<int>> build() => ref.watch(areaRepositoryProvider).waiting();

  Future<void> tellWhenOpen(int districtId) async {
    try {
      state = AsyncData(await ref.read(areaRepositoryProvider).tellWhenOpen(districtId));
    } on ApiException catch (e) {
      // It opened meanwhile: the companies are shown instead.
      if (e.code != ApiException.districtAlreadyOpen) rethrow;
      ref.invalidate(regionsProvider);
    }
  }

  Future<void> stopWaiting(int districtId) async =>
      state = AsyncData(await ref.read(areaRepositoryProvider).stopWaiting(districtId));
}

final districtWaitlistProvider = AsyncNotifierProvider.autoDispose<DistrictWaitlist, Set<int>>(DistrictWaitlist.new);
