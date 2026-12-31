import '../../../shared/models/json.dart';

/// `CustomerAddress` (the customer's private address book).
class CustomerAddress {
  const CustomerAddress({
    required this.id,
    this.districtId,
    required this.title,
    required this.addressLine,
    this.apartment,
    this.entrance,
    this.floor,
    required this.latitude,
    required this.longitude,
    this.deliveryNotes,
    required this.isDefault,
  });

  final int id;

  /// Null for an address saved before the service was split by districts.
  final int? districtId;
  final String title;
  final String addressLine;
  final String? apartment;
  final String? entrance;
  final String? floor;
  final double latitude;
  final double longitude;
  final String? deliveryNotes;
  final bool isDefault;

  factory CustomerAddress.fromJson(Map<String, dynamic> json) => CustomerAddress(
    id: Json.integer(json['id']),
    districtId: Json.integerOrNull(json['district_id']),
    title: json['title'] as String,
    addressLine: json['address_line'] as String,
    apartment: Json.stringOrNull(json['apartment']),
    entrance: Json.stringOrNull(json['entrance']),
    floor: Json.stringOrNull(json['floor']),
    latitude: double.parse('${json['latitude']}'),
    longitude: double.parse('${json['longitude']}'),
    deliveryNotes: Json.stringOrNull(json['delivery_notes']),
    isDefault: Json.boolean(json['is_default']),
  );

  Map<String, dynamic> toJson() => {
    'id': id,
    'district_id': districtId,
    'title': title,
    'address_line': addressLine,
    'apartment': apartment,
    'entrance': entrance,
    'floor': floor,
    'latitude': latitude,
    'longitude': longitude,
    'delivery_notes': deliveryNotes,
    'is_default': isDefault,
  };
}

/// What the address form sends (POST / PATCH).
class AddressInput {
  const AddressInput({
    this.districtId,
    required this.title,
    required this.addressLine,
    this.apartment,
    this.entrance,
    this.floor,
    required this.latitude,
    required this.longitude,
    this.deliveryNotes,
  });

  final int? districtId;
  final String title;
  final String addressLine;
  final String? apartment;
  final String? entrance;
  final String? floor;
  final double latitude;
  final double longitude;
  final String? deliveryNotes;

  /// Coordinates rounded to the API's 6 decimals.
  Map<String, dynamic> toJson() => {
    'district_id': districtId,
    'title': title,
    'address_line': addressLine,
    'apartment': _blankToNull(apartment),
    'entrance': _blankToNull(entrance),
    'floor': _blankToNull(floor),
    'latitude': double.parse(latitude.toStringAsFixed(6)),
    'longitude': double.parse(longitude.toStringAsFixed(6)),
    'delivery_notes': _blankToNull(deliveryNotes),
  };

  static String? _blankToNull(String? value) => value == null || value.trim().isEmpty ? null : value.trim();
}
