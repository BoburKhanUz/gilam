import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// Phase 16c, docs/mobile/RELEASE_CHECKLIST.md "Versions": the Play version
/// code is X·1000000 + Y·10000 + Z·100 + B for version X.Y.Z, build B of
/// that version (0–99). It always grows with the version, and a build can
/// be traced back to it.
void main() {
  test('pubspec version and build number follow the version-code policy', () {
    final pubspec = File('pubspec.yaml').readAsStringSync();
    final match = RegExp(r'^version: (\d+)\.(\d+)\.(\d+)\+(\d+)$', multiLine: true).firstMatch(pubspec);
    expect(match, isNotNull, reason: 'version: X.Y.Z+N');
    final [major, minor, patch, code] = [for (var i = 1; i <= 4; i++) int.parse(match!.group(i)!)];

    expect(minor, lessThan(100));
    expect(patch, lessThan(100));
    final base = major * 1000000 + minor * 10000 + patch * 100;
    expect(code, inInclusiveRange(base, base + 99), reason: '$major.$minor.$patch builds are $base…${base + 99}');
    expect(code, lessThanOrEqualTo(2100000000), reason: "Google Play's largest version code");
  });
}
