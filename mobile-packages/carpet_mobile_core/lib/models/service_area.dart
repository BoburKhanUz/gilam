import 'json.dart';

/// A region with its districts (`GET regions`, docs/api/v1/public.md).
class Region {
  const Region({required this.id, required this.nameUz, required this.nameRu, required this.districts});

  final int id;
  final String nameUz;
  final String nameRu;

  /// In display order; the regional centre is among the first.
  final List<District> districts;

  /// Some district takes orders.
  bool get isOpen => districts.any((d) => d.isOpen);

  String name(String languageCode) => languageCode == 'ru' ? nameRu : nameUz;

  factory Region.fromJson(Map<String, dynamic> json) {
    final name = Json.map(json['name']);

    return Region(
      id: Json.integer(json['id']),
      nameUz: name['uz'] as String,
      nameRu: name['ru'] as String,
      districts: Json.list(json['districts'], District.fromJson),
    );
  }
}

/// A district or a city of a region.
class District {
  const District({required this.id, required this.nameUz, required this.nameRu, required this.isOpen});

  final int id;
  final String nameUz;
  final String nameRu;

  /// Customers can order here: the district and its region are switched on.
  final bool isOpen;

  String name(String languageCode) => languageCode == 'ru' ? nameRu : nameUz;

  factory District.fromJson(Map<String, dynamic> json) {
    final name = Json.map(json['name']);

    return District(
      id: Json.integer(json['id']),
      nameUz: name['uz'] as String,
      nameRu: name['ru'] as String,
      isOpen: Json.boolean(json['is_open']),
    );
  }
}
