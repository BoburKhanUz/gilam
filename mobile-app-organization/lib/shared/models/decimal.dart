/// Display of the server's decimal strings (sizes, areas, quantities):
/// trailing zeros trimmed and a decimal comma, as written in Uzbekistan —
/// `7.9200` → `7,92`, `2.0000` → `2`, `3.60` → `3,6`. Formatting only; the
/// value is the server's.
abstract final class Decimal {
  static String display(String value) {
    if (!RegExp(r'^-?\d+(\.\d+)?$').hasMatch(value)) return value;
    var text = value;
    if (text.contains('.')) {
      text = text.replaceFirst(RegExp(r'0+$'), '');
      if (text.endsWith('.')) text = text.substring(0, text.length - 1);
    }

    return text.replaceFirst('.', ',');
  }

  /// The server's basis points as a percentage string: `6889` → `68,89`,
  /// `50` → `0,5`, `10000` → `100`. String formatting only (no arithmetic).
  static String basisPoints(int bp) {
    final digits = bp.abs().toString().padLeft(3, '0');
    final text = '${bp < 0 ? '-' : ''}${digits.substring(0, digits.length - 2)}.${digits.substring(digits.length - 2)}';

    return display(text);
  }
}
