import 'dart:convert';
import 'dart:io';

import 'package:carpet_mobile_core/utils/money.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/test_app.dart';

void main() {
  final uz = jsonDecode(File('lib/l10n/app_uz.arb').readAsStringSync()) as Map<String, dynamic>;
  final ru = jsonDecode(File('lib/l10n/app_ru.arb').readAsStringSync()) as Map<String, dynamic>;
  final keys = uz.keys.where((k) => !k.startsWith('@')).toSet();

  test('Uzbek and Russian have the same keys and placeholders', () {
    expect(ru.keys.where((k) => !k.startsWith('@')).toSet(), keys);
    final placeholder = RegExp(r'\{(\w+)\}');
    for (final k in keys) {
      expect(
        placeholder.allMatches(ru[k] as String).map((m) => m[1]).toSet(),
        placeholder.allMatches(uz[k] as String).map((m) => m[1]).toSet(),
        reason: k,
      );
    }
  });

  test('Uzbek Latin uses ʻ / ʼ, never ASCII or typographic quotes as letters', () {
    for (final k in keys) {
      final text = uz[k] as String;
      expect(text.contains("'") || text.contains('‘') || text.contains('’') || text.contains('`'), isFalse, reason: k);
    }
    expect(uz['navPayments'], 'Toʻlovlar');
    expect(uz['navMore'], 'Koʻproq');
    expect(uz['awaitingCustomer'], 'Mijoz tasdigʻi kutilmoqda');
  });

  test(r'money reads 189 980 soʻm / сум, never $, USD or UZS', () {
    expect(l10n('uz').money(Money.group(189980)), '189${Money.nbsp}980 soʻm');
    expect(l10n('ru').money(Money.group(189980)), '189${Money.nbsp}980 сум');
    for (final arb in [uz, ru]) {
      for (final k in keys) {
        expect(RegExp(r'\$|USD|UZS').hasMatch(arb[k] as String), isFalse, reason: k);
      }
    }
  });
}
