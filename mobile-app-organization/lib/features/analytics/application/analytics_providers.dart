import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../../../shared/models/report_period.dart';
import '../data/analytics_models.dart';
import '../data/analytics_repository.dart';

final analyticsRepositoryProvider = Provider((ref) => AnalyticsRepository(ref.watch(apiClientProvider)));

final trendProvider = FutureProvider.autoDispose.family<Trend, PeriodQuery>(
  (ref, period) => ref.watch(analyticsRepositoryProvider).trend(period),
);

final serviceAnalyticsProvider = FutureProvider.autoDispose.family<ServicesReport, PeriodQuery>(
  (ref, period) => ref.watch(analyticsRepositoryProvider).services(period),
);

final customerAnalyticsProvider = FutureProvider.autoDispose.family<CustomersReport, PeriodQuery>(
  (ref, period) => ref.watch(analyticsRepositoryProvider).customers(period),
);
