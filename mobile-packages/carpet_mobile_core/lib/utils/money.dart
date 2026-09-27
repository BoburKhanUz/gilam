/// Display formatting of whole-UZS amounts that come from the API
/// (the apps never compute money — CUSTOMER_MOBILE_APP.md §14).
///
/// Uzbek style: groups of three separated by a non-breaking space, no
/// decimals: `189 980 soʻm`. The unit is localized by the caller
/// (`soʻm` / `сум`).
abstract final class Money {
  static const nbsp = ' ';
  static const minus = '−';

  /// `189980` → `189 980`.
  static String group(int amount) {
    final digits = amount.abs().toString();
    final buffer = StringBuffer();
    for (var i = 0; i < digits.length; i++) {
      if (i > 0 && (digits.length - i) % 3 == 0) buffer.write(nbsp);
      buffer.write(digits[i]);
    }

    return amount < 0 ? '$minus$buffer' : buffer.toString();
  }

  /// `189980, 'soʻm'` → `189 980 soʻm`.
  static String format(int amount, String unit) => '${group(amount)}$nbsp$unit';

  /// Signed difference: `+6 840 soʻm`, `−6 840 soʻm`, `0 soʻm`.
  static String signed(int amount, String unit) => amount > 0 ? '+${format(amount, unit)}' : format(amount, unit);
}
