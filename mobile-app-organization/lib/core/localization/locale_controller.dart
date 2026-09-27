import 'dart:ui';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../providers.dart';

/// Uzbek (Latin) first, Russian second; English can be added with an ARB
/// file (docs/mobile/organization/LOCALIZATION.md).
const supportedLanguageCodes = ['uz', 'ru'];

/// Saved choice → device language → Uzbek.
Locale resolveLocale({String? saved, List<Locale> device = const []}) {
  if (saved != null && supportedLanguageCodes.contains(saved)) return Locale(saved);
  for (final locale in device) {
    if (supportedLanguageCodes.contains(locale.languageCode)) return Locale(locale.languageCode);
  }

  return const Locale('uz');
}

class LocaleController extends Notifier<Locale> {
  @override
  Locale build() =>
      resolveLocale(saved: ref.watch(localStoreProvider).languageCode, device: PlatformDispatcher.instance.locales);

  Future<void> select(String code) async {
    if (!supportedLanguageCodes.contains(code)) return;
    await ref.read(localStoreProvider).setLanguageCode(code);
    state = Locale(code);
  }
}

final localeProvider = NotifierProvider<LocaleController, Locale>(LocaleController.new);
