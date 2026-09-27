import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/localization/locale_controller.dart';
import '../../../shared/widgets/context_ext.dart';

class LanguageScreen extends ConsumerWidget {
  const LanguageScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final current = ref.watch(localeProvider).languageCode;
    const names = {'uz': 'Oʻzbekcha', 'ru': 'Русский'};

    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.language)),
      body: RadioGroup<String>(
        groupValue: current,
        onChanged: (code) {
          if (code != null) ref.read(localeProvider.notifier).select(code);
        },
        child: ListView(
          children: [
            for (final code in supportedLanguageCodes)
              RadioListTile<String>(value: code, title: Text(names[code] ?? code)),
          ],
        ),
      ),
    );
  }
}
