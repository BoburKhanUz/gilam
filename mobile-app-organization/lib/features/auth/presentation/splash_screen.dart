import 'package:flutter/material.dart';

import '../../../shared/widgets/context_ext.dart';

/// While the stored session is restored (the router leaves automatically).
class SplashScreen extends StatelessWidget {
  const SplashScreen({super.key});

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: context.colors.primary,
    body: Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.factory_outlined, size: 72, color: context.colors.onPrimary),
          const SizedBox(height: 16),
          Text(
            context.l10n.appName,
            style: context.theme.textTheme.headlineSmall?.copyWith(
              color: context.colors.onPrimary,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 24),
          Semantics(
            label: context.l10n.loading,
            child: SizedBox.square(
              dimension: 28,
              child: CircularProgressIndicator(color: context.colors.onPrimary, strokeWidth: 3),
            ),
          ),
        ],
      ),
    ),
  );
}
