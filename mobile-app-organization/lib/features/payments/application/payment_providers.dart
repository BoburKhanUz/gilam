import 'package:carpet_mobile_core/models/paged.dart';
import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:carpet_mobile_core/storage/read_through.dart';
import 'package:carpet_mobile_core/utils/tashkent_time.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../../shared/models/enums.dart';
import '../../orders/application/order_providers.dart';
import '../../orders/data/order_models.dart';

/// Journal periods in business-timezone days (the server filters on `paid_at`).
enum JournalPeriod { today, week, month, all }

class JournalFilter {
  const JournalFilter({this.period = JournalPeriod.today, this.method});

  final JournalPeriod period;
  final PaymentMethod? method;

  /// `from` / `to` as Tashkent dates, both or neither.
  ({String? from, String? to}) range(DateTime now) {
    if (period == JournalPeriod.all) return (from: null, to: null);
    final today = TashkentTime.of(now);
    final days = switch (period) {
      JournalPeriod.week => 6,
      JournalPeriod.month => 29,
      _ => 0,
    };
    final format = DateFormat('yyyy-MM-dd');

    return (from: format.format(today.subtract(Duration(days: days))), to: format.format(today));
  }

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

    return Paged.first(Loaded(page));
  }

  @override
  Future<ApiPage<PaymentRecord>> fetchPage(int page) {
    final range = filter.range(DateTime.now());

    return ref.read(orderRepositoryProvider).journal(from: range.from, to: range.to, method: filter.method, page: page);
  }
}

final journalProvider = AsyncNotifierProvider.autoDispose
    .family<JournalController, Paged<PaymentRecord>, JournalFilter>(JournalController.new);
