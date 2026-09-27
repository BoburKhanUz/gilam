import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';

class PrivacyScreen extends StatelessWidget {
  const PrivacyScreen({super.key});

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(context.l10n.privacy)),
    body: ListView(
      padding: const EdgeInsets.all(Gaps.l),
      children: [
        Text(context.l10n.privacyText, style: context.theme.textTheme.bodyLarge),
        const SizedBox(height: Gaps.l),
        Text(context.l10n.pushComingLater, style: TextStyle(color: context.colors.onSurfaceVariant)),
      ],
    ),
  );
}
