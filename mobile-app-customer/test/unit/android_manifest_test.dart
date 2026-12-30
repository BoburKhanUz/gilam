import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// Phase 14 security settings of the Android release manifest.
void main() {
  final manifest = File('android/app/src/main/AndroidManifest.xml').readAsStringSync();

  test('app data is never backed up or transferred off the device (D10)', () {
    expect(manifest, contains('android:allowBackup="false"'));
    expect(manifest, contains('android:fullBackupContent="false"'));
    expect(manifest, contains('android:dataExtractionRules="@xml/data_extraction_rules"'));
    final rules = File('android/app/src/main/res/xml/data_extraction_rules.xml').readAsStringSync();
    for (final section in ['cloud-backup', 'device-transfer']) {
      final body = RegExp('<$section>(.*?)</$section>', dotAll: true).firstMatch(rules)?.group(1) ?? '';
      for (final domain in ['root', 'file', 'database', 'sharedpref', 'external']) {
        expect(body, contains('domain="$domain"'), reason: '$section excludes $domain');
      }
    }
  });

  test('the app may ask for a dialer and for a link handler (the Telegram sign-in bot)', () {
    final queries = RegExp('<queries>(.*?)</queries>', dotAll: true).firstMatch(manifest)?.group(1) ?? '';
    expect(queries, contains('android:scheme="tel"'));
    expect(queries, contains('android:scheme="https"'));
  });

  test('release builds are HTTPS-only and ask for notifications only through the declared permission', () {
    expect(manifest, contains('android:usesCleartextTraffic="false"'));
    expect(manifest, contains('android.permission.POST_NOTIFICATIONS'));
    expect(manifest, isNot(contains('android:debuggable="true"')));
  });

  test('a release build without release signing fails; it is never signed with the debug key (Phase 15, QF9)', () {
    final gradle = File('android/app/build.gradle.kts').readAsStringSync();
    final release = RegExp(r'buildTypes \{\s*release \{(.*?)\}', dotAll: true).firstMatch(gradle)?.group(1) ?? '';
    expect(release, contains('signingConfigs.findByName("release")'));
    expect(gradle, isNot(contains('getByName("debug")')), reason: 'no debug-key fallback anywhere');
    expect(gradle, contains('throw GradleException('));
    expect(gradle, contains('"assembleRelease", "bundleRelease"'));
    for (final key in ['storeFile', 'storePassword', 'keyAlias', 'keyPassword']) {
      expect(gradle, contains('"$key"'), reason: '$key is required');
    }
    final ignored = File('android/.gitignore').readAsStringSync();
    expect(ignored, contains('key.properties'));
    expect(ignored, contains('*.jks'));
  });
}
