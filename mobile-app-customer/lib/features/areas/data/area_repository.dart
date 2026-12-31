import 'package:carpet_mobile_core/models/service_area.dart';

import '../../../core/network/api_client.dart';
import '../../../core/storage/local_store.dart';
import '../../../core/storage/read_through.dart';

/// Where the service works (`GET regions`, public) and the districts the
/// customer waits for (`customer/district-waitlist`).
class AreaRepository {
  AreaRepository(this._api, this._store);

  final ApiClient _api;
  final LocalStore _store;

  /// Cached for offline browsing.
  Future<List<Region>> regions() async => (await readThrough(
    store: _store,
    key: 'regions',
    fetch: () async => (await _api.get('regions', anonymous: true))['regions'] as List<dynamic>,
    encode: (json) => json,
    decode: (json) => json! as List<dynamic>,
  )).value.map((e) => Region.fromJson(e as Map<String, dynamic>)).toList();

  Future<Set<int>> waiting() async => _ids(await _api.get('customer/district-waitlist'));

  Future<Set<int>> tellWhenOpen(int districtId) async =>
      _ids(await _api.post('customer/district-waitlist/$districtId'));

  Future<Set<int>> stopWaiting(int districtId) async =>
      _ids(await _api.delete('customer/district-waitlist/$districtId'));

  static Set<int> _ids(Map<String, dynamic> data) => {
    for (final id in data['district_ids'] as List<dynamic>) (id as num).toInt(),
  };
}
