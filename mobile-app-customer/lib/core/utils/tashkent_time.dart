import 'package:intl/intl.dart';

/// Times are shown in Asia/Tashkent (UTC+5 all year; no daylight saving
/// since 1992), whatever the device's zone.
abstract final class TashkentTime {
  static const offset = Duration(hours: 5);

  static DateTime of(DateTime instant) => instant.toUtc().add(offset);

  /// `27 sentabr, 14:05`.
  static String dateTime(DateTime instant, String locale) => DateFormat('d MMMM, HH:mm', locale).format(of(instant));

  /// `27.09.2026`.
  static String date(DateTime instant, String locale) => DateFormat('dd.MM.yyyy', locale).format(of(instant));

  /// ISO weekday (1 = Monday) in Tashkent.
  static int weekday(DateTime now) => of(now).weekday;
}
