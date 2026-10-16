import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';

/// While the stored session is restored (the router leaves automatically).
class SplashScreen extends StatelessWidget {
  const SplashScreen({super.key});

  @override
  Widget build(BuildContext context) => Scaffold(
    // The same canvas as the screen that follows: no colour flash on the way out.
    body: Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const BrandMark(size: 72),
          const SizedBox(height: Gaps.l),
          Text(
            context.l10n.appName,
            style: context.theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: Gaps.xl),
          SizedBox(
            width: 120,
            child: LinearProgressIndicator(minHeight: 3, borderRadius: BorderRadius.circular(Radii.tag)),
          ),
        ],
      ),
    ),
  );
}

/// The app's mark until a brand asset exists: the laundry symbol on a soft
/// primary tile.
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.size = 56});

  final double size;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: context.colors.primaryContainer,
        borderRadius: BorderRadius.circular(Radii.container),
      ),
      child: Icon(Icons.local_laundry_service_rounded, size: size * 0.55, color: context.colors.primary),
    ),
  );
}
