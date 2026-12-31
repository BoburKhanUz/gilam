import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'app.dart';
import 'core/analytics/analytics.dart';
import 'core/config/app_config.dart';
import 'core/errors/error_reporting.dart';
import 'core/providers.dart';
import 'core/storage/local_store.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // The bundled fonts' licence (OFL) travels with the app.
  LicenseRegistry.addLicense(() async* {
    for (final font in ['Manrope', 'Onest', 'Poppins']) {
      yield LicenseEntryWithLineBreaks([font], await rootBundle.loadString('assets/fonts/OFL-$font.txt'));
    }
  });

  final AppConfig config;
  try {
    config = AppConfig.fromEnvironment();
  } on ConfigException catch (e) {
    runApp(ConfigErrorApp(e.message));

    return;
  }

  // Phase 16c: crashes and errors to GlitchTip when the build has an ERROR_DSN.
  await ErrorReporting.run(config, () async {
    final prefs = await SharedPreferences.getInstance();
    final analytics = config.isDevelopment ? const DebugAnalytics() : const NoopAnalytics();
    analytics.track(AnalyticsEvent.appOpened);

    runApp(
      ProviderScope(
        // Errors surface immediately with a retry button instead of silent automatic retries.
        retry: (_, _) => null,
        overrides: [
          appConfigProvider.overrideWithValue(config),
          localStoreProvider.overrideWithValue(LocalStore(prefs)),
          analyticsProvider.overrideWithValue(analytics),
        ],
        child: const CustomerApp(),
      ),
    );
  });
}
