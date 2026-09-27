import 'dart:typed_data';

import '../../../core/network/api_client.dart';
import '../../../core/storage/local_store.dart';
import '../../../core/storage/read_through.dart';
import 'profile_models.dart';

/// `customer/profile` (docs/api/v1/customer.md).
class ProfileRepository {
  ProfileRepository(this._api, this._store);

  final ApiClient _api;
  final LocalStore _store;

  static CustomerProfile _parse(Map<String, dynamic> data) =>
      CustomerProfile.fromJson(data['profile'] as Map<String, dynamic>);

  Future<Loaded<CustomerProfile>> fetch() => readThrough(
    store: _store,
    key: 'profile',
    fetch: () async => _parse(await _api.get('customer/profile')),
    encode: (p) => p.toCacheJson(),
    decode: (json) => CustomerProfile.fromJson(json! as Map<String, dynamic>),
  );

  /// Only the changed fields; e-mail changes need [currentPassword].
  Future<CustomerProfile> update(Map<String, Object?> changes) async =>
      _parse(await _api.patch('customer/profile', body: changes));

  Future<CustomerProfile> uploadAvatar(Uint8List bytes, String filename, {void Function(double)? onProgress}) async =>
      _parse(
        await _api.upload(
          'customer/profile/avatar',
          field: 'avatar',
          bytes: bytes,
          filename: filename,
          onProgress: onProgress,
        ),
      );

  Future<CustomerProfile> removeAvatar() async => _parse(await _api.delete('customer/profile/avatar'));
}
