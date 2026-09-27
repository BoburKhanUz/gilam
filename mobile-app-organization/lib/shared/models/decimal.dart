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
}
