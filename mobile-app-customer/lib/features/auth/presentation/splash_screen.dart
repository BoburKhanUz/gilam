import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/brand.dart';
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
          const BrandMark(size: 84),
          const SizedBox(height: Gaps.l),
          Text(
            context.l10n.appName,
            style: context.theme.textTheme.headlineMedium?.copyWith(color: context.colors.primary),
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
