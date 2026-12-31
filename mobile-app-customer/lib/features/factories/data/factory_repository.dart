import '../../../core/network/api_client.dart';
import '../../../core/network/api_page.dart';
import '../../../core/storage/local_store.dart';
import '../../../core/storage/read_through.dart';
import 'factory_models.dart';

/// Public directory (docs/api/v1/public.md) — no login needed.
class FactoryRepository {
  FactoryRepository(this._api, this._store);

  final ApiClient _api;
  final LocalStore _store;

  /// `GET factories` (G1): the companies that serve a district. The unfiltered
  /// first page is cached for offline browsing.
  Future<Loaded<ApiPage<PublicFactory>>> browse({int? districtId, String? search, int page = 1}) {
    Future<ApiPage<PublicFactory>> fetch() => _api.getPage(
      'factories',
      PublicFactory.fromJson,
      query: {'district_id': districtId, 'search': search, 'page': page, 'per_page': 20},
      anonymous: true,
    );
    final cacheable = (search == null || search.isEmpty) && page == 1;
    if (!cacheable) return fetch().then(Loaded.new);

    return readThrough(
      store: _store,
      key: 'factories.$districtId',
      fetch: fetch,
      encode: (p) => {'items': p.items.map(_encode).toList(), 'total': p.total, 'last_page': p.lastPage},
      decode: (json) {
        final m = json! as Map<String, dynamic>;

        return ApiPage(
          items: (m['items'] as List<dynamic>).map((e) => PublicFactory.fromJson(e as Map<String, dynamic>)).toList(),
          currentPage: 1,
          lastPage: m['last_page'] as int,
          total: m['total'] as int,
        );
      },
    );
  }

  /// The district's companies with the lowest prices, for a customer who shares no location.
  Future<List<PublicFactory>> cheapest({required int districtId}) async => (await _api.getPage(
    'factories',
    PublicFactory.fromJson,
    query: {'district_id': districtId, 'sort': 'price', 'per_page': 50},
    anonymous: true,
  )).items;

  /// The widest circle the API searches: whether a company comes at all is
  /// decided by the districts it serves, the distance only orders the list.
  static const maxDistanceKm = 50.0;

  Future<List<PublicFactory>> nearby({required double latitude, required double longitude, int? districtId}) async {
    final data = await _api.get(
      'factories/nearby',
      query: {
        'latitude': latitude.toStringAsFixed(6),
        'longitude': longitude.toStringAsFixed(6),
        'radius_km': maxDistanceKm,
        'district_id': districtId,
      },
      anonymous: true,
    );

    return (data['factories'] as List<dynamic>).map((e) => PublicFactory.fromJson(e as Map<String, dynamic>)).toList();
  }

  Future<PublicFactory> show(int id) async =>
      PublicFactory.fromJson((await _api.get('factories/$id', anonymous: true))['factory'] as Map<String, dynamic>);

  static Map<String, dynamic> _encode(PublicFactory f) => {
    'id': f.id,
    'display_name': f.displayName,
    'phone': f.phone,
    'secondary_phone': f.secondaryPhone,
    'address_line': f.addressLine,
    'city': f.city,
    'district': f.district,
    'latitude': f.latitude,
    'longitude': f.longitude,
    'accepts_orders': f.acceptsOrders,
    'accepts_pickup': f.acceptsPickup,
    'accepts_delivery': f.acceptsDelivery,
    'minimum_order_amount': f.minimumOrderAmount,
    'open_now': null, // time-dependent: never shown from cache
    'working_hours': const [],
  };
}
