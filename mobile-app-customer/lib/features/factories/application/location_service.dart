import 'package:geolocator/geolocator.dart';

enum LocationStatus {
  granted,
  denied,

  /// Refused for good: the system asks no more, only its settings help.
  blocked,

  /// Location is off on the whole phone.
  disabled,
  unavailable;

  bool get isRefused => this == denied || this == blocked;

  bool get needsSettings => this == blocked || this == disabled;
}

class LocationResult {
  const LocationResult(this.status, [this.latitude, this.longitude]);

  final LocationStatus status;
  final double? latitude;
  final double? longitude;

  bool get hasPosition => latitude != null && longitude != null;
}

/// Device location, asked for only when the customer taps "use my location"
/// or starts an order ([ask]); afterwards used silently while permission
/// stays granted.
abstract class LocationService {
  Future<LocationResult> current({required bool ask});

  /// Opens the system page where [status] can be changed.
  Future<void> openSettings(LocationStatus status);
}

class GeolocatorLocationService implements LocationService {
  @override
  Future<LocationResult> current({required bool ask}) async {
    try {
      if (!await Geolocator.isLocationServiceEnabled()) return const LocationResult(LocationStatus.disabled);
      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied && ask) permission = await Geolocator.requestPermission();
      if (permission == LocationPermission.deniedForever) return const LocationResult(LocationStatus.blocked);
      if (permission == LocationPermission.denied) return const LocationResult(LocationStatus.denied);
      final position = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.medium, timeLimit: Duration(seconds: 15)),
      );

      return LocationResult(LocationStatus.granted, position.latitude, position.longitude);
    } on Object {
      return const LocationResult(LocationStatus.unavailable);
    }
  }

  @override
  Future<void> openSettings(LocationStatus status) async {
    try {
      status == LocationStatus.disabled ? await Geolocator.openLocationSettings() : await Geolocator.openAppSettings();
    } on Object {
      // This phone has no such page; the list works without a location.
    }
  }
}
