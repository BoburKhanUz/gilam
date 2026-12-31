import '../../../shared/models/json.dart';

enum ServiceKind { main, additional, delivery, unknown }

enum PricingUnit { sqm, piece, fixed, unknown }

ServiceKind serviceKindOf(Object? value) =>
    ServiceKind.values.firstWhere((k) => k.name == value, orElse: () => ServiceKind.unknown);

PricingUnit pricingUnitOf(Object? value) =>
    PricingUnit.values.firstWhere((u) => u.name == value, orElse: () => PricingUnit.unknown);

/// `PublicService`: an active service with its current price.
class FactoryService {
  const FactoryService({
    required this.id,
    required this.name,
    this.description,
    required this.kind,
    required this.unit,
    this.price,
  });

  final int id;
  final String name;
  final String? description;
  final ServiceKind kind;
  final PricingUnit unit;

  /// Whole UZS; null = not priced yet (cannot be ordered).
  final int? price;

  bool get isOrderable => price != null;

  factory FactoryService.fromJson(Map<String, dynamic> json) => FactoryService(
    id: Json.integer(json['id']),
    name: json['name'] as String,
    description: Json.stringOrNull(json['description']),
    kind: serviceKindOf(json['kind']),
    unit: pricingUnitOf(json['pricing_unit']),
    price: Json.integerOrNull(json['price']),
  );
}

/// `WorkingHour` (ISO day of week, 1 = Monday).
class WorkingHour {
  const WorkingHour({required this.dayOfWeek, this.opensAt, this.closesAt, required this.isClosed});

  final int dayOfWeek;
  final String? opensAt;
  final String? closesAt;
  final bool isClosed;

  factory WorkingHour.fromJson(Map<String, dynamic> json) => WorkingHour(
    dayOfWeek: Json.integer(json['day_of_week']),
    opensAt: Json.stringOrNull(json['opens_at']),
    closesAt: Json.stringOrNull(json['closes_at']),
    isClosed: Json.boolean(json['is_closed']),
  );
}

/// The customers' stars for completed orders.
class FactoryRating {
  const FactoryRating({required this.average, required this.count});

  /// 1–5, one decimal.
  final double average;
  final int count;

  static FactoryRating? fromJson(Object? json) {
    if (json == null) return null;
    final m = Json.map(json);

    return FactoryRating(average: Json.doubleOrNull(m['average'])!, count: Json.integer(m['count']));
  }
}

/// `PublicFactory`: the public allow-list only.
class PublicFactory {
  const PublicFactory({
    required this.id,
    required this.displayName,
    this.description,
    this.logoUrl,
    required this.phone,
    this.secondaryPhone,
    this.addressLine,
    this.city,
    this.district,
    this.latitude,
    this.longitude,
    this.distanceKm,
    required this.acceptsOrders,
    required this.acceptsPickup,
    required this.acceptsDelivery,
    required this.minimumOrderAmount,
    this.pricePerSqmFrom,
    this.rating,
    this.openNow,
    this.workingHours = const [],
    this.services = const [],
  });

  final int id;
  final String displayName;
  final String? description;
  final String? logoUrl;
  final String phone;
  final String? secondaryPhone;
  final String? addressLine;
  final String? city;
  final String? district;
  final double? latitude;
  final double? longitude;

  /// Only in nearby results.
  final double? distanceKm;
  final bool acceptsOrders;
  final bool acceptsPickup;
  final bool acceptsDelivery;
  final int minimumOrderAmount;

  /// The lowest price of a washed square metre; null when the company has none.
  final int? pricePerSqmFrom;

  /// null before the first review.
  final FactoryRating? rating;

  /// null when the factory has not set working hours.
  final bool? openNow;
  final List<WorkingHour> workingHours;

  /// Only on the profile endpoint.
  final List<FactoryService> services;

  String get fullAddress => [addressLine, district, city].whereType<String>().where((s) => s.isNotEmpty).join(', ');

  List<FactoryService> servicesOf(ServiceKind kind) => services.where((s) => s.kind == kind && s.isOrderable).toList();

  factory PublicFactory.fromJson(Map<String, dynamic> json) => PublicFactory(
    id: Json.integer(json['id']),
    displayName: json['display_name'] as String,
    description: Json.stringOrNull(json['description']),
    logoUrl: Json.stringOrNull(json['logo_url']),
    phone: json['phone'] as String,
    secondaryPhone: Json.stringOrNull(json['secondary_phone']),
    addressLine: Json.stringOrNull(json['address_line']),
    city: Json.stringOrNull(json['city']),
    district: Json.stringOrNull(json['district']),
    latitude: Json.doubleOrNull(json['latitude']),
    longitude: Json.doubleOrNull(json['longitude']),
    distanceKm: Json.doubleOrNull(json['distance_km']),
    acceptsOrders: Json.boolean(json['accepts_orders']),
    acceptsPickup: Json.boolean(json['accepts_pickup']),
    acceptsDelivery: Json.boolean(json['accepts_delivery']),
    minimumOrderAmount: Json.integerOrNull(json['minimum_order_amount']) ?? 0,
    pricePerSqmFrom: Json.integerOrNull(json['price_per_sqm_from']),
    rating: FactoryRating.fromJson(json['rating']),
    openNow: json['open_now'] as bool?,
    workingHours: Json.list(json['working_hours'], WorkingHour.fromJson),
    services: Json.list(json['services'], FactoryService.fromJson),
  );
}
