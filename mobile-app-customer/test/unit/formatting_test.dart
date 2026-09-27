import 'package:carpet_customer/core/utils/measurement_input.dart';
import 'package:carpet_customer/core/utils/money.dart';
import 'package:carpet_customer/core/utils/tashkent_time.dart';
import 'package:carpet_customer/core/utils/uz_phone.dart';
import 'package:carpet_customer/features/estimates/presentation/breakdown_view.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import '../support/test_app.dart';

const nbsp = ' ';

void main() {
  group('Money (UZS, Uzbek grouping)', () {
    test('groups thousands with a non-breaking space', () {
      expect(Money.group(189980), '189${nbsp}980');
      expect(Money.group(1250000), '1${nbsp}250${nbsp}000');
      expect(Money.group(120000), '120${nbsp}000');
      expect(Money.group(999), '999');
      expect(Money.group(0), '0');
      expect(Money.group(-6840), '−6${nbsp}840');
    });

    test('adds the localized unit, never \$ or a decimal part', () {
      expect(l10n('uz').money(Money.group(189980)), '189${nbsp}980 soʻm');
      expect(l10n('ru').money(Money.group(189980)), '189${nbsp}980 сум');
      expect(Money.format(130040, 'soʻm'), '130${nbsp}040${nbsp}soʻm');
      expect(Money.signed(6840, 'soʻm'), '+6${nbsp}840${nbsp}soʻm');
      expect(Money.signed(-6840, 'soʻm'), '−6${nbsp}840${nbsp}soʻm');
      expect(Money.format(189980, 'soʻm'), isNot(contains('\$')));
    });

    test('Uzbek uses the official ʻ letter in soʻm', () {
      expect(l10n('uz').money('1'), contains('ʻ'));
    });
  });

  group('UzPhone', () {
    test('accepts the common ways people type a number', () {
      for (final input in ['90 123 45 67', '901234567', '+998901234567', '998 90 123-45-67', '+998 (90) 123 45 67']) {
        expect(UzPhone.toE164(input), '+998901234567', reason: input);
      }
    });

    test('rejects incomplete or foreign numbers', () {
      for (final input in ['90 123 45', '', '+7 999 123 45 67', '1234567890123']) {
        expect(UzPhone.toE164(input), isNull, reason: input);
      }
    });

    test('formats +998 XX XXX XX XX', () {
      expect(UzPhone.format('+998901234567'), '+998 90 123 45 67');
      expect(UzPhone.format('+99871200001'), '+99871200001', reason: 'not 9 national digits: shown as is');
      expect(UzPhone.format(null), '');
    });

    test('knows mobile operator codes', () {
      expect(UzPhone.isMobile('+998901234567'), isTrue);
      expect(UzPhone.isMobile('+998331234567'), isTrue);
      expect(UzPhone.isMobile('+998711234567'), isFalse, reason: '71 is Tashkent landline');
    });

    test('input formatter keeps XX XXX XX XX and drops a pasted country code', () {
      final formatter = UzPhoneInputFormatter();
      TextEditingValue type(String text) =>
          formatter.formatEditUpdate(TextEditingValue.empty, TextEditingValue(text: text));
      expect(type('901234567').text, '90 123 45 67');
      expect(type('9012').text, '90 12');
      expect(type('+998901234567').text, '90 123 45 67');
      expect(type('90123456789').text, '90 123 45 67');
    });
  });

  group('MeasurementInput', () {
    test('accepts a decimal comma and the API shape', () {
      expect(MeasurementInput.normalize(' 3,6 '), '3.6');
      expect(MeasurementInput.isSide('3,60'), isTrue);
      expect(MeasurementInput.isSide('3.605'), isFalse);
      expect(MeasurementInput.isSide('0'), isFalse);
      expect(MeasurementInput.isSide('abc'), isFalse);
      expect(MeasurementInput.isSide('1000'), isFalse);
      expect(MeasurementInput.isWholeQuantity('2'), isTrue);
      expect(MeasurementInput.isWholeQuantity('2.5'), isFalse);
      expect(MeasurementInput.isWholeQuantity('0'), isFalse);
    });

    test('display trims API decimals without changing them', () {
      expect(trimDecimal('7.9200'), '7.92');
      expect(trimDecimal('3.5000'), '3.5');
      expect(trimDecimal('12.0000'), '12');
      expect(trimDecimal('2'), '2');
      expect(trimDecimal('1'), '1');
    });
  });

  group('TashkentTime', () {
    setUpAll(() async {
      await initializeDateFormatting('uz');
      await initializeDateFormatting('ru');
    });

    test('shows UTC instants in UTC+5', () {
      final instant = DateTime.parse('2026-09-27T21:30:00+00:00');
      expect(TashkentTime.date(instant, 'uz'), '28.09.2026');
      expect(TashkentTime.dateTime(instant, 'uz'), contains('02:30'));
      expect(TashkentTime.weekday(instant), DateTime.monday);
    });
  });
}
