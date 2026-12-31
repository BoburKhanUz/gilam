import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/page_bar.dart';
import '../../../shared/widgets/surfaces.dart';

class PrivacyScreen extends StatelessWidget {
  const PrivacyScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Scaffold(
      appBar: PageBar(title: l.privacy),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(Gaps.page, 6, Gaps.page, Gaps.page),
        children: [
          // A comfortable reading measure on tablets and landscape.
          Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 600),
              child: Column(
                children: [
                  PanelCard(
                    padding: const EdgeInsets.symmetric(horizontal: Gaps.l, vertical: Gaps.page),
                    gap: 22,
                    children: [
                      _Point(Icons.person_outline_rounded, l.privacyData),
                      _Point(Icons.location_on_outlined, l.privacyAddresses),
                      _Point(Icons.lock_outline_rounded, l.privacyKey),
                      _Point(Icons.info_outline_rounded, l.privacyNoAds),
                    ],
                  ),
                  const SizedBox(height: 14),
                  PanelCard(
                    padding: const EdgeInsets.symmetric(horizontal: Gaps.l, vertical: Gaps.page),
                    children: [_Point(Icons.notifications_outlined, l.pushInfo)],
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

class _Point extends StatelessWidget {
  const _Point(this.icon, this.text);

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      IconTile(icon),
      const SizedBox(width: 14),
      Expanded(
        child: Padding(
          padding: const EdgeInsets.only(top: 2),
          child: Text(text, style: context.theme.textTheme.bodyMedium),
        ),
      ),
    ],
  );
}
