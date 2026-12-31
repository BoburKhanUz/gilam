import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/analytics/analytics.dart';
import '../../../core/errors/api_exception.dart';
import '../../../core/localization/locale_controller.dart';
import '../../../core/providers.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/page_bar.dart';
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
      appBar: PageBar(title: l.language),
      body: RadioGroup<String>(
        groupValue: current,
        onChanged: (code) => code == null ? null : changeLanguage(ref, code),
        child: ListView(
          padding: const EdgeInsets.fromLTRB(Gaps.page, 6, Gaps.page, Gaps.page),
          children: [
            _Choice(code: 'uz', name: l.languageUz, chosen: current == 'uz'),
            const SizedBox(height: Gaps.m),
            _Choice(code: 'ru', name: l.languageRu, chosen: current == 'ru'),
          ],
        ),
      ),
    );
  }
}

class _Choice extends StatelessWidget {
  const _Choice({required this.code, required this.name, required this.chosen});

  final String code;
  final String name;
  final bool chosen;

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    shape: RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(Radii.panel),
      side: BorderSide(color: chosen ? context.colors.primary : context.colors.outlineVariant, width: 2),
    ),
    child: ListTileTheme.merge(
      minTileHeight: 64,
      // The edge and the check say which one is chosen; the ring itself is
      // for screen readers only.
      child: Stack(
        alignment: Alignment.centerRight,
        children: [
          RadioListTile<String>(
            value: code,
            controlAffinity: ListTileControlAffinity.trailing,
            contentPadding: const EdgeInsets.symmetric(horizontal: 18),
            fillColor: const WidgetStatePropertyAll(Colors.transparent),
            title: Text(
              name,
              style: context.theme.textTheme.titleSmall?.copyWith(
                fontSize: 17,
                fontWeight: chosen ? FontWeight.w600 : FontWeight.w500,
              ),
            ),
          ),
          if (chosen)
            IgnorePointer(
              child: Padding(
                padding: const EdgeInsets.only(right: 18),
                child: LineIcon(Icons.check_rounded, size: 22, stroke: 2.4, color: context.colors.primary),
              ),
            ),
        ],
      ),
    ),
  );
}

/// Compact switch on the navy welcome screen.
class LanguageToggle extends ConsumerWidget {
  const LanguageToggle({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final current = ref.watch(localeProvider).languageCode;

    return Container(
      padding: const EdgeInsets.all(3),
      decoration: BoxDecoration(color: BrandColors.navyDeep, borderRadius: BorderRadius.circular(Radii.segment)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          _Segment(code: 'uz', chosen: current == 'uz', label: const Text('UZ')),
          _Segment(code: 'ru', chosen: current == 'ru', label: const Text('RU')),
        ],
      ),
    );
  }
}

class _Segment extends ConsumerWidget {
  const _Segment({required this.code, required this.chosen, required this.label});

  final String code;
  final bool chosen;
  final Widget label;

  @override
  Widget build(BuildContext context, WidgetRef ref) => Semantics(
    button: true,
    selected: chosen,
    inMutuallyExclusiveGroup: true,
    child: Material(
      color: chosen ? Colors.white : Colors.transparent,
      borderRadius: BorderRadius.circular(9),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => changeLanguage(ref, code),
        child: Container(
          constraints: const BoxConstraints(minWidth: 48, minHeight: 38),
          alignment: Alignment.center,
          child: DefaultTextStyle.merge(
            style: TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w600,
              color: chosen ? BrandColors.navy : Colors.white,
            ),
            child: label,
          ),
        ),
      ),
    ),
  );
}
