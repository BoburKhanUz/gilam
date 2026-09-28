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

/// The dashboard for a server-resolved period (default: today).
final dashboardProvider = FutureProvider.autoDispose.family<Dashboard, PeriodQuery>(
  (ref, period) => ref.watch(factoryRepositoryProvider).dashboard(period),
);
