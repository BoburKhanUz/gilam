import '../../../core/network/api_client.dart';
import '../../../core/storage/local_store.dart';
import '../../../core/storage/read_through.dart';
import 'address_models.dart';

/// `customer/addresses` — the rules (≤ 20, one default, promotion on
/// delete) live in the backend; this only calls it.
class AddressRepository {
  AddressRepository(this._api, this._store);

  final ApiClient _api;
  final LocalStore _store;

  Future<Loaded<List<CustomerAddress>>> list() => readThrough(
    store: _store,
    key: 'addresses',
    fetch: () async => ((await _api.get('customer/addresses'))['addresses'] as List<dynamic>)
        .map((e) => CustomerAddress.fromJson(e as Map<String, dynamic>))
        .toList(),
    encode: (list) => list.map((a) => a.toJson()).toList(),
    decode: (json) => (json! as List<dynamic>).map((e) => CustomerAddress.fromJson(e as Map<String, dynamic>)).toList(),
  );

  Future<CustomerAddress> create(AddressInput input) async => CustomerAddress.fromJson(
    (await _api.post('customer/addresses', body: input.toJson()))['address'] as Map<String, dynamic>,
  );

  Future<CustomerAddress> update(int id, AddressInput input) async => CustomerAddress.fromJson(
    (await _api.patch('customer/addresses/$id', body: input.toJson()))['address'] as Map<String, dynamic>,
  );

  /// Returns the id of the address the server promoted to default, if any.
  Future<int?> delete(int id) async => (await _api.delete('customer/addresses/$id'))['default_address_id'] as int?;

  Future<CustomerAddress> makeDefault(int id) async =>
      CustomerAddress.fromJson((await _api.post('customer/addresses/$id/default'))['address'] as Map<String, dynamic>);
}
