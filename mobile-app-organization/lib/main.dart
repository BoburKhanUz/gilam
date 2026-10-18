import 'package:carpet_mobile_core/config/app_config.dart';
import 'package:carpet_mobile_core/errors/error_reporting.dart';
import 'package:carpet_mobile_core/storage/local_store.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'app.dart';
import 'core/providers.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  final AppConfig config;
  try {
    // No maps in this app: no tile provider needed.
    config = AppConfig.fromEnvironment(usesMap: false);
  } on ConfigException catch (e) {
    runApp(ConfigErrorApp(e.message));

    return;
  }

  // Phase 16c: crashes and errors to GlitchTip when the build has an ERROR_DSN.
  await ErrorReporting.run(config, () async {
    final prefs = await SharedPreferences.getInstance();

    runApp(
      ProviderScope(
        // Errors surface immediately with a retry button instead of silent automatic retries.
        retry: (_, _) => null,
        overrides: [
          appConfigProvider.overrideWithValue(config),
          localStoreProvider.overrideWithValue(LocalStore(prefs)),
        ],
        child: const OrganizationApp(),
      ),
    );
  });
}
