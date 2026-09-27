import '../errors/api_exception.dart';
import 'local_store.dart';

/// A value and, when it came from the offline cache, when it was stored.
class Loaded<T> {
  const Loaded(this.value, {this.staleSince});

  final T value;
  final DateTime? staleSince;

  bool get isStale => staleSince != null;
}

/// Network first; on a network failure fall back to the last cached copy
/// (read-only — mutations never use it; CUSTOMER_MOBILE_APP.md §18, ORGANIZATION_MOBILE_APP.md §9).
Future<Loaded<T>> readThrough<T>({
  required LocalStore store,
  required String key,
  required Future<T> Function() fetch,
  required Object? Function(T value) encode,
  required T Function(Object? json) decode,
}) async {
  try {
    final value = await fetch();
    await store.writeCache(key, encode(value));

    return Loaded(value);
  } on ApiException catch (e) {
    if (!e.isOffline) rethrow;
    final cached = store.readCache(key);
    if (cached == null) rethrow;
    try {
      return Loaded(decode(cached.value), staleSince: cached.storedAt);
    } on Object {
      throw e; // unreadable cache: report the network error
    }
  }
}
