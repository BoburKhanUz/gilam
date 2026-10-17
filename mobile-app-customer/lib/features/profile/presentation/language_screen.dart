import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/analytics/analytics.dart';
import '../../../core/errors/api_exception.dart';
import '../../../core/localization/locale_controller.dart';
import '../../../core/providers.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../auth/application/session_controller.dart';
import '../application/profile_providers.dart';

/// Switch language; when signed in, the choice is also saved to the profile
/// (`preferred_locale`) so notifications and other devices can follow it.
Future<void> changeLanguage(WidgetRef ref, String code) async {
  await ref.read(localeProvider.notifier).select(code);
  ref.read(analyticsProvider).track(AnalyticsEvent.languageChanged, {'language': code});
  if (ref.read(sessionProvider).value?.isSignedIn != true) return;
  try {
    await ref.read(profileRepositoryProvider).update({'preferred_locale': code});
  } on ApiException {
    // Offline: the device keeps the choice; the profile follows next time it is saved.
  }
}

class LanguageScreen extends ConsumerWidget {
  const LanguageScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final current = ref.watch(localeProvider).languageCode;

    return Scaffold(
      appBar: AppBar(title: Text(l.language)),
      body: RadioGroup<String>(
        groupValue: current,
        onChanged: (code) => code == null ? null : changeLanguage(ref, code),
        child: ListView(
          padding: const EdgeInsets.all(Gaps.l),
          children: [
            // One grouped card, like the Profile rows that lead here.
            Card(
              clipBehavior: Clip.antiAlias,
              child: Column(
                children: [
                  RadioListTile<String>(value: 'uz', title: Text(l.languageUz)),
                  const Divider(height: 1, indent: Gaps.l, endIndent: Gaps.l),
                  RadioListTile<String>(value: 'ru', title: Text(l.languageRu)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Compact switch for signed-out screens.
class LanguageToggle extends ConsumerWidget {
  const LanguageToggle({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final current = ref.watch(localeProvider).languageCode;

    return SegmentedButton<String>(
      showSelectedIcon: false,
      segments: const [
        ButtonSegment(value: 'uz', label: Text('UZ')),
        ButtonSegment(value: 'ru', label: Text('RU')),
      ],
      selected: {current},
      onSelectionChanged: (s) => changeLanguage(ref, s.first),
    );
  }
}
