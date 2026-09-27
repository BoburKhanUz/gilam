import 'package:geolocator/geolocator.dart';

enum LocationStatus { granted, denied, disabled, unavailable }

class LocationResult {
  const LocationResult(this.status, [this.latitude, this.longitude]);

  final LocationStatus status;
  final double? latitude;
  final double? longitude;

  bool get hasPosition => latitude != null && longitude != null;
}

/// Device location, asked for only when the customer taps "use my location"
/// ([ask]); afterwards used silently while permission stays granted.
abstract class LocationService {
  Future<LocationResult> current({required bool ask});
}

class GeolocatorLocationService implements LocationService {
  @override
  Future<LocationResult> current({required bool ask}) async {
    try {
      if (!await Geolocator.isLocationServiceEnabled()) return const LocationResult(LocationStatus.disabled);
      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied && ask) permission = await Geolocator.requestPermission();
      if (permission == LocationPermission.denied || permission == LocationPermission.deniedForever) {
        return const LocationResult(LocationStatus.denied);
      }
      final position = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.medium, timeLimit: Duration(seconds: 15)),
      );

      return LocationResult(LocationStatus.granted, position.latitude, position.longitude);
    } on Object {
      return const LocationResult(LocationStatus.unavailable);
    }
  }
}
