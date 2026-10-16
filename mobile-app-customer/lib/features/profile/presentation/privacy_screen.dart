import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';

class PrivacyScreen extends StatelessWidget {
  const PrivacyScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final text = context.theme.textTheme;

    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.privacy)),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, Gaps.xl),
        children: [
          // A comfortable reading measure on tablets and landscape.
          Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 600),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(context.l10n.privacyText, style: text.bodyLarge?.copyWith(height: 26 / 16)),
                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: Gaps.l),
                    child: Divider(height: 1),
                  ),
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Icon(Icons.notifications_none_rounded, size: 20, color: context.colors.onSurfaceVariant),
                      const SizedBox(width: Gaps.m),
                      Expanded(
                        child: Text(
                          context.l10n.pushInfo,
                          style: text.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
