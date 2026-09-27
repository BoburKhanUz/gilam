import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../../../core/storage/read_through.dart';
import '../data/address_models.dart';
import '../data/address_repository.dart';

final addressRepositoryProvider = Provider(
  (ref) => AddressRepository(ref.watch(apiClientProvider), ref.watch(localStoreProvider)),
);

final addressesProvider = FutureProvider.autoDispose<Loaded<List<CustomerAddress>>>(
  (ref) => ref.watch(addressRepositoryProvider).list(),
);
