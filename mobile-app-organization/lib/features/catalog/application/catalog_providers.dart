import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../data/catalog_models.dart';
import '../data/catalog_repository.dart';

final catalogRepositoryProvider = Provider((ref) => CatalogRepository(ref.watch(apiClientProvider)));

final servicesProvider = FutureProvider.autoDispose<List<Service>>(
  (ref) async => (await ref.watch(catalogRepositoryProvider).list()).items,
);

/// Active services for new orders and added items.
final activeServicesProvider = FutureProvider.autoDispose<List<Service>>(
  (ref) async => (await ref.watch(catalogRepositoryProvider).list(status: 'active')).items,
);

final serviceProvider = FutureProvider.autoDispose.family<Service, int>(
  (ref, id) => ref.watch(catalogRepositoryProvider).show(id),
);

final servicePricesProvider = FutureProvider.autoDispose.family<List<ServicePrice>, int>(
  (ref, id) => ref.watch(catalogRepositoryProvider).prices(id),
);
