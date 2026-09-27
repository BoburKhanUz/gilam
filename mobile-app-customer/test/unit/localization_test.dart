import 'dart:convert';
import 'dart:io';

import 'package:carpet_customer/core/localization/locale_controller.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  Map<String, dynamic> arb(String code) =>
      jsonDecode(File('lib/l10n/app_$code.arb').readAsStringSync()) as Map<String, dynamic>;

  test('Uzbek and Russian have exactly the same keys, none empty', () {
    final uz = arb('uz')..removeWhere((k, _) => k.startsWith('@'));
    final ru = arb('ru')..removeWhere((k, _) => k.startsWith('@'));
    expect(ru.keys.toSet(), uz.keys.toSet());
    for (final entry in [...uz.entries, ...ru.entries]) {
      expect((entry.value as String).trim(), isNotEmpty, reason: entry.key);
    }
  });

  test('placeholders match between languages', () {
    final uz = arb('uz');
    final ru = arb('ru');
    final placeholder = RegExp(r'\{(\w+)\}');
    for (final key in uz.keys.where((k) => !k.startsWith('@'))) {
      expect(
        placeholder.allMatches(ru[key] as String).map((m) => m[1]).toSet(),
        placeholder.allMatches(uz[key] as String).map((m) => m[1]).toSet(),
        reason: key,
      );
    }
  });

  test('Uzbek Latin uses the official ʻ letter, not a backtick or ASCII quote in oʻ/gʻ', () {
    final values = (arb('uz')..removeWhere((k, _) => k.startsWith('@'))).values.cast<String>();
    for (final value in values) {
      expect(RegExp(r"[OoGg][`']").hasMatch(value), isFalse, reason: value);
    }
  });

  test('language: saved choice, then device, then Uzbek', () {
    expect(resolveLocale(saved: 'ru'), const Locale('ru'));
    expect(resolveLocale(saved: 'de', device: const [Locale('ru', 'RU')]), const Locale('ru'));
    expect(resolveLocale(device: const [Locale('en', 'US')]), const Locale('uz'));
    expect(resolveLocale(), const Locale('uz'));
  });

  test('no user-facing text is hard-coded in widgets', () {
    // Text('…') / label: '…' with letters outside the l10n files. Symbols such as × are allowed.
    final literal = RegExp(
      r"""(Text|labelText|hintText|title|tooltip|semanticLabel|message|label)\s*[:(]\s*'[^'$]*[A-Za-zА-Яа-яЁёʻ]{2,}""",
    );
    const allowed = ["Text('UZ')", "Text('RU')", "Text('© OpenStreetMap contributors'"];
    final offenders = <String>[];
    for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
      if (!file.path.endsWith('.dart') || file.path.contains('l10n/')) continue;
      final lines = file.readAsLinesSync();
      for (var i = 0; i < lines.length; i++) {
        final line = lines[i];
        if (line.trimLeft().startsWith('//') || allowed.any(line.contains)) continue;
        if (literal.hasMatch(line)) offenders.add('${file.path}:${i + 1}: ${line.trim()}');
      }
    }
    expect(offenders, isEmpty, reason: offenders.join('\n'));
  });
}
