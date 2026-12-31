import 'package:carpet_mobile_core/models/service_area.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../../../shared/models/report_period.dart';
import '../data/factory_models.dart';
import '../data/factory_repository.dart';

final factoryRepositoryProvider = Provider((ref) => FactoryRepository(ref.watch(apiClientProvider)));

final factoryProfileProvider = FutureProvider.autoDispose<FactoryProfile>(
  (ref) => ref.watch(factoryRepositoryProvider).profile(),
);

final factorySettingsProvider = FutureProvider.autoDispose<FactorySettings>(
  (ref) => ref.watch(factoryRepositoryProvider).settings(),
);

final workingHoursProvider = FutureProvider.autoDispose<List<WorkingDay>>(
  (ref) => ref.watch(factoryRepositoryProvider).workingHours(),
);

final factoryDistrictsProvider = FutureProvider.autoDispose<Set<int>>(
  (ref) => ref.watch(factoryRepositoryProvider).districts(),
);

/// Every region to choose from, with the districts chosen now.
final districtChoiceProvider = FutureProvider.autoDispose<({List<Region> regions, Set<int> chosen})>((ref) async {
  final regions = ref.watch(factoryRepositoryProvider).regions();
  final chosen = ref.watch(factoryDistrictsProvider.future);

  return (regions: await regions, chosen: await chosen);
});

/// The dashboard for a server-resolved period (default: today).
final dashboardProvider = FutureProvider.autoDispose.family<Dashboard, PeriodQuery>(
  (ref, period) => ref.watch(factoryRepositoryProvider).dashboard(period),
);
