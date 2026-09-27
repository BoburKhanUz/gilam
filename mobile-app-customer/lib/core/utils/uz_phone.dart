import 'package:flutter/services.dart';

/// Uzbekistan phone numbers: +998 and a 9-digit national number
/// (`+998 90 123 45 67`). The backend normalizes and validates; this only
/// formats input and display.
abstract final class UzPhone {
  static const countryCode = '+998';

  /// Mobile operator codes (Beeline, Ucell, Mobiuz, Uzmobile, Humans, Perfectum…).
  static const mobilePrefixes = {'20', '33', '50', '55', '77', '88', '90', '91', '93', '94', '95', '97', '98', '99'};

  /// The 9 national digits from any common input (`90 123 45 67`,
  /// `+998901234567`, `998 90 123-45-67`), or null.
  static String? nationalDigits(String input) {
    var digits = input.replaceAll(RegExp(r'\D'), '');
    if (digits.length == 12 && digits.startsWith('998')) digits = digits.substring(3);

    return digits.length == 9 ? digits : null;
  }

  static String? toE164(String input) {
    final national = nationalDigits(input);

    return national == null ? null : '$countryCode$national';
  }

  static bool isMobile(String input) {
    final national = nationalDigits(input);

    return national != null && mobilePrefixes.contains(national.substring(0, 2));
  }

  /// `+998901234567` → `+998 90 123 45 67`; anything else is returned as is.
  static String format(String? phone) {
    if (phone == null) return '';
    final national = nationalDigits(phone);
    if (national == null || !(phone.startsWith('+998') || phone.startsWith('998'))) return phone;

    return '$countryCode ${formatNational(national)}';
  }

  /// `901234567` → `90 123 45 67` (partial input is formatted as far as it goes).
  static String formatNational(String digits) {
    final buffer = StringBuffer();
    for (var i = 0; i < digits.length && i < 9; i++) {
      if (i == 2 || i == 5 || i == 7) buffer.write(' ');
      buffer.write(digits[i]);
    }

    return buffer.toString();
  }
}

/// Keeps the national part of the phone field as `XX XXX XX XX`.
class UzPhoneInputFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    var digits = newValue.text.replaceAll(RegExp(r'\D'), '');
    if (digits.length > 9 && digits.startsWith('998')) digits = digits.substring(3);
    if (digits.length > 9) digits = digits.substring(0, 9);
    final text = UzPhone.formatNational(digits);

    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: text.length),
    );
  }
}
