import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/localization/locale_controller.dart';
import '../../../core/providers.dart';
import '../../../core/storage/read_through.dart';
import '../data/profile_models.dart';
import '../data/profile_repository.dart';

final profileRepositoryProvider = Provider(
  (ref) => ProfileRepository(ref.watch(apiClientProvider), ref.watch(localStoreProvider)),
);

final profileProvider = FutureProvider.autoDispose<Loaded<CustomerProfile>>((ref) async {
  final loaded = await ref.watch(profileRepositoryProvider).fetch();
  if (!loaded.isStale) await ref.read(localeProvider.notifier).adoptProfileLocale(loaded.value.preferredLocale);

  return loaded;
});
