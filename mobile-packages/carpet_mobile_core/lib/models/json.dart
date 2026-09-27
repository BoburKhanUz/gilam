/// Small, strict readers for API JSON (fields per docs/api/openapi.yaml).
abstract final class Json {
  static int integer(Object? value) => (value as num).toInt();
  static int? integerOrNull(Object? value) => value == null ? null : (value as num).toInt();
  static double? doubleOrNull(Object? value) => value == null ? null : (value as num).toDouble();
  static String? stringOrNull(Object? value) => value?.toString();
  static bool boolean(Object? value) => value == true;
  static DateTime? dateOrNull(Object? value) => value == null ? null : DateTime.parse(value as String);
  static Map<String, dynamic> map(Object? value) => Map<String, dynamic>.from(value as Map);
  static Map<String, dynamic>? mapOrNull(Object? value) =>
      value == null ? null : Map<String, dynamic>.from(value as Map);
  static List<T> list<T>(Object? value, T Function(Map<String, dynamic>) item) =>
      value == null ? <T>[] : (value as List<dynamic>).map((e) => item(Map<String, dynamic>.from(e as Map))).toList();
}
