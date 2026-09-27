import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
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

/// Report period: `null` = today (the server's default).
typedef Period = ({String from, String to});

final dashboardProvider = FutureProvider.autoDispose.family<Dashboard, Period?>(
  (ref, period) => ref.watch(factoryRepositoryProvider).dashboard(from: period?.from, to: period?.to),
);
