/// Text entry of sizes. The server validates and prices; this only accepts
/// a decimal comma, trims, and checks the shape the API expects
/// (docs/api/v1/pricing.md "Measurements").
abstract final class MeasurementInput {
  static final _side = RegExp(r'^\d{1,3}(\.\d{1,2})?$');
  static final _whole = RegExp(r'^\d{1,5}$');

  /// `' 3,6 '` → `'3.6'`.
  static String normalize(String input) => input.trim().replaceAll(',', '.');

  static bool isSide(String input) {
    final value = normalize(input);

    return _side.hasMatch(value) && double.parse(value) > 0;
  }

  static bool isWholeQuantity(String input) {
    final value = normalize(input);

    return _whole.hasMatch(value) && int.parse(value) > 0;
  }
}
