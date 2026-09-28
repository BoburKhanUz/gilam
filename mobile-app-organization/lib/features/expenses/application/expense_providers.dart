import 'package:carpet_mobile_core/models/paged.dart';
import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:carpet_mobile_core/storage/read_through.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../../../shared/models/enums.dart';
import '../../../shared/models/report_period.dart';
import '../../factory/application/factory_providers.dart';
import '../../factory/data/factory_models.dart';
import '../data/expense_models.dart';
import '../data/expense_repository.dart';

final expenseRepositoryProvider = Provider((ref) => ExpenseRepository(ref.watch(apiClientProvider)));

/// The list filter: a server-resolved period (null = all time) and a category.
class ExpenseFilter {
  const ExpenseFilter({this.period = const PeriodQuery(PeriodType.month), this.category});

  final PeriodQuery? period;
  final ExpenseCategory? category;

  @override
  bool operator ==(Object other) => other is ExpenseFilter && other.period == period && other.category == category;

  @override
  int get hashCode => Object.hash(period, category);
}

/// The server's totals of the whole filter (not only the loaded page).
typedef ExpenseTotals = ({int amount, int count, List<CategoryTotal> byCategory});

class ExpenseListController extends AsyncNotifier<Paged<ExpenseRecord>> with PagedLoading<ExpenseRecord> {
  ExpenseListController(this.filter);

  final ExpenseFilter filter;
  ExpenseTotals totals = (amount: 0, count: 0, byCategory: const []);
  ReportPeriod? period;

  @override
  Future<Paged<ExpenseRecord>> build() async {
    final page = await fetchPage(1);
    final t = page.extra['totals'] as Map<String, dynamic>? ?? const {};
    totals = (
      amount: (t['amount'] as num?)?.toInt() ?? 0,
      count: (t['count'] as num?)?.toInt() ?? 0,
      byCategory: parseCategoryTotals(t['by_category']),
    );
    final p = page.extra['period'];
    period = p is Map<String, dynamic> ? ReportPeriod.fromJson(p) : null;

    return Paged.first(Loaded(page));
  }

  @override
  Future<ApiPage<ExpenseRecord>> fetchPage(int page) =>
      ref.read(expenseRepositoryProvider).list(period: filter.period, category: filter.category, page: page);
}

final expensesProvider = AsyncNotifierProvider.autoDispose
    .family<ExpenseListController, Paged<ExpenseRecord>, ExpenseFilter>(ExpenseListController.new);

final expenseDetailProvider = FutureProvider.autoDispose.family<ExpenseRecord, int>(
  (ref, id) => ref.watch(expenseRepositoryProvider).show(id),
);

/// After a change: every list, detail and report that may show it.
void refreshExpenses(WidgetRef ref, {int? id}) {
  ref.invalidate(expensesProvider);
  ref.invalidate(dashboardProvider);
  if (id != null) ref.invalidate(expenseDetailProvider(id));
}
