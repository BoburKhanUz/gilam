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

  test('release builds are HTTPS-only and ask for notifications only through the declared permission', () {
    expect(manifest, contains('android:usesCleartextTraffic="false"'));
    expect(manifest, contains('android.permission.POST_NOTIFICATIONS'));
    expect(manifest, isNot(contains('android:debuggable="true"')));
  });
}
