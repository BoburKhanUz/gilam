import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/network/api_page.dart';

import 'catalog_models.dart';

/// `organization/services*` (docs/api/v1/organization.md "Services and prices").
class CatalogRepository {
  CatalogRepository(this._api);

  final ApiClient _api;

  static Service _service(Map<String, dynamic> data) => Service.fromJson(data['service'] as Map<String, dynamic>);

  /// A factory has a handful of services; one page of 100 covers the catalogue.
  Future<ApiPage<Service>> list({String? status}) =>
      _api.getPage('organization/services', Service.fromJson, query: {'status': status, 'per_page': 100});

  Future<Service> show(int id) async => _service(await _api.get('organization/services/$id'));

  Future<List<ServicePrice>> prices(int id) async => [
    for (final p in (await _api.get('organization/services/$id/prices'))['prices'] as List<dynamic>)
      ServicePrice.fromJson(p as Map<String, dynamic>),
  ];

  /// Starts a new price now; existing orders keep their snapshot.
  Future<Service> setPrice(int id, int amount) async =>
      _service(await _api.post('organization/services/$id/prices', body: {'amount': amount}));

  Future<Service> create({
    required String name,
    String? description,
    required String kind,
    required String unit,
    int? price,
  }) async => _service(
    await _api.post(
      'organization/services',
      body: {
        'name': name.trim(),
        if (description != null && description.trim().isNotEmpty) 'description': description.trim(),
        'kind': kind,
        'pricing_unit': unit,
        'price': ?price,
      },
    ),
  );

  Future<Service> update(int id, {required String name, String? description}) async => _service(
    await _api.patch(
      'organization/services/$id',
      body: {'name': name.trim(), 'description': (description?.trim().isEmpty ?? true) ? null : description!.trim()},
    ),
  );

  Future<Service> setActive(int id, {required bool active}) async =>
      _service(await _api.post('organization/services/$id/${active ? 'activate' : 'deactivate'}'));
}
