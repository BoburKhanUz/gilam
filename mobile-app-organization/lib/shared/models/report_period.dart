import 'package:carpet_mobile_core/models/json.dart';

/// Report period presets (FINANCE_ANALYTICS.md §6.3). The server resolves
/// every date — including the previous / next period — in Asia/Tashkent;
/// the app never does date arithmetic for reports.
enum PeriodType {
  today('today'),
  week('week'),
  month('month'),
  quarter('quarter'),
  year('year'),
  custom('custom');

  const PeriodType(this.wire);

  final String wire;

  static const presets = [today, week, month, quarter, year];

  static PeriodType of(Object? value) => values.firstWhere((t) => t.wire == value, orElse: () => today);
}

/// What the app asks for: a preset (optionally anchored on a server date)
/// or a custom from … to. Dates are `YYYY-MM-DD` strings as the server sent
/// or the date picker produced them.
class PeriodQuery {
  const PeriodQuery(this.type, {this.date, this.from, this.to});

  const PeriodQuery.today() : this(PeriodType.today);

  const PeriodQuery.custom(String from, String to) : this(PeriodType.custom, from: from, to: to);

  final PeriodType type;
  final String? date;
  final String? from;
  final String? to;

  /// The server's previous / next range, asked for again the same way.
  factory PeriodQuery.at(PeriodType type, DateRange range) =>
      type == PeriodType.custom ? PeriodQuery.custom(range.from, range.to) : PeriodQuery(type, date: range.from);

  Map<String, dynamic> toQuery() => {
    'period': type.wire,
    if (type != PeriodType.custom) 'date': date,
    if (type == PeriodType.custom) 'from': from,
    if (type == PeriodType.custom) 'to': to,
  };

  @override
  bool operator ==(Object other) =>
      other is PeriodQuery && other.type == type && other.date == date && other.from == from && other.to == to;

  @override
  int get hashCode => Object.hash(type, date, from, to);
}

typedef DateRange = ({String from, String to});

/// The period as the server resolved it (`period` of every report response).
class ReportPeriod {
  const ReportPeriod({required this.type, required this.from, required this.to, required this.previous, this.next});

  final PeriodType type;
  final String from;
  final String to;
  final DateRange previous;

  /// Null when the next period would start after today.
  final DateRange? next;

  PeriodQuery get previousQuery => PeriodQuery.at(type, previous);

  PeriodQuery? get nextQuery => next == null ? null : PeriodQuery.at(type, next!);

  static DateRange _range(Object? json) {
    final m = Json.map(json);

    return (from: m['from'] as String, to: m['to'] as String);
  }

  factory ReportPeriod.fromJson(Map<String, dynamic> json) => ReportPeriod(
    type: PeriodType.of(json['type']),
    from: json['from'] as String,
    to: json['to'] as String,
    previous: _range(json['previous']),
    next: json['next'] == null ? null : _range(json['next']),
  );
}
