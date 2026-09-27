import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:latlong2/latlong.dart';

import '../../core/providers.dart';

/// OpenStreetMap-compatible raster tiles from build configuration (D6,
/// CUSTOMER_MOBILE_APP.md C4). Tashkent is the default centre.
class AppMap extends ConsumerWidget {
  const AppMap({
    super.key,
    this.center,
    this.zoom = 12,
    this.markers = const [],
    this.controller,
    this.onPositionChanged,
    this.interactive = true,
  });

  static const tashkent = LatLng(41.311081, 69.279737);

  final LatLng? center;
  final double zoom;
  final List<Marker> markers;
  final MapController? controller;
  final void Function(LatLng center)? onPositionChanged;
  final bool interactive;

  @override
  Widget build(BuildContext context, WidgetRef ref) => FlutterMap(
    mapController: controller,
    options: MapOptions(
      initialCenter: center ?? tashkent,
      initialZoom: zoom,
      interactionOptions: InteractionOptions(
        flags: interactive ? InteractiveFlag.all & ~InteractiveFlag.rotate : InteractiveFlag.none,
      ),
      onPositionChanged: onPositionChanged == null ? null : (camera, _) => onPositionChanged!(camera.center),
    ),
    children: [
      // An empty template (tests) renders the markers without loading tiles.
      if (ref.watch(appConfigProvider).mapTileUrl.isNotEmpty)
        TileLayer(
          urlTemplate: ref.watch(appConfigProvider).mapTileUrl,
          userAgentPackageName: 'uz.carpetplatform.customer',
        ),
      if (markers.isNotEmpty) MarkerLayer(markers: markers),
      // Required by the OpenStreetMap licence; not translated.
      Align(
        alignment: Alignment.bottomLeft,
        child: Container(
          margin: const EdgeInsets.all(4),
          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
          color: Colors.white.withValues(alpha: 0.8),
          child: const Text(
            '© OpenStreetMap contributors',
            style: TextStyle(fontSize: 10, color: Colors.black87),
            overflow: TextOverflow.ellipsis,
          ),
        ),
      ),
    ],
  );
}
