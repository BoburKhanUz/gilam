import 'package:carpet_mobile_core/models/paged.dart';
import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:carpet_mobile_core/storage/read_through.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../shared/models/enums.dart';
import '../../../shared/models/report_period.dart';
import '../../orders/application/order_providers.dart';
import '../../orders/data/order_models.dart';

/// The journal's filter: a server-resolved period (null = all time) and a
/// method. The server filters on `paid_at` in Asia/Tashkent.
class JournalFilter {
  const JournalFilter({this.period = const PeriodQuery.today(), this.method});

  final PeriodQuery? period;
  final PaymentMethod? method;

  JournalFilter withPeriod(PeriodQuery? period) => JournalFilter(period: period, method: method);

  @override
  bool operator ==(Object other) => other is JournalFilter && other.period == period && other.method == method;

  @override
  int get hashCode => Object.hash(period, method);
}

/// Totals of the whole filter (completed rows; the server's sums).
typedef JournalTotals = ({int payments, int refunds, int net, int count});

class JournalController extends AsyncNotifier<Paged<PaymentRecord>> with PagedLoading<PaymentRecord> {
  JournalController(this.filter);

  final JournalFilter filter;
  JournalTotals totals = (payments: 0, refunds: 0, net: 0, count: 0);

  /// The server's resolved period (null = all time).
  ReportPeriod? period;

  @override
  Future<Paged<PaymentRecord>> build() async {
    final page = await fetchPage(1);
    final t = page.extra['totals'] as Map<String, dynamic>? ?? const {};
    totals = (
      payments: (t['payments'] as num?)?.toInt() ?? 0,
      refunds: (t['refunds'] as num?)?.toInt() ?? 0,
      net: (t['net'] as num?)?.toInt() ?? 0,
      count: (t['count'] as num?)?.toInt() ?? 0,
    );
    final p = page.extra['period'];
    period = p is Map<String, dynamic> ? ReportPeriod.fromJson(p) : null;

    return Paged.first(Loaded(page));
  }

  @override
  Future<ApiPage<PaymentRecord>> fetchPage(int page) =>
      ref.read(orderRepositoryProvider).journal(period: filter.period, method: filter.method, page: page);
}

final journalProvider = AsyncNotifierProvider.autoDispose
    .family<JournalController, Paged<PaymentRecord>, JournalFilter>(JournalController.new);
