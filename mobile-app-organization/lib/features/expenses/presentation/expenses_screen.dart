import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/models/enums.dart';
import '../../../shared/models/report_period.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/period_selector.dart';
import '../../../shared/widgets/select_button.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/expense_providers.dart';
import '../data/expense_models.dart';
import 'expense_format.dart';
import '../../subscription/data/subscription_repository.dart';
import '../../subscription/presentation/export_button.dart';

/// Xarajatlar (`expenses.view`): the factory's expenses for a
/// server-resolved period, with the server's totals of the whole filter.
class ExpensesScreen extends ConsumerStatefulWidget {
  const ExpensesScreen({super.key});

  @override
  ConsumerState<ExpensesScreen> createState() => _ExpensesScreenState();
}

class _ExpensesScreenState extends ConsumerState<ExpensesScreen> {
  var _filter = const ExpenseFilter();
  ReportPeriod? _shown;

  void _set({PeriodQuery? period, bool allTime = false, ExpenseCategory? category, bool anyCategory = false}) =>
      setState(
        () => _filter = ExpenseFilter(
          period: allTime ? null : (period ?? _filter.period),
          category: anyCategory ? null : (category ?? _filter.category),
        ),
      );

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final org = ref.watch(orgContextProvider);
    final expenses = ref.watch(expensesProvider(_filter));
    final notifier = ref.read(expensesProvider(_filter).notifier);
    if (expenses.hasValue) _shown = notifier.period;
    final totals = notifier.totals;

    return Scaffold(
      appBar: AppBar(
        title: Text(l.expenses),
        actions: [
          ExportButton(
            kind: ExportKind.expenses,
            query: () => {...?_filter.period?.toQuery(), 'category': _filter.category?.wire},
          ),
        ],
      ),
      floatingActionButton: org.can(Perm.expensesCreate)
          ? FloatingActionButton.extended(
              key: const Key('expense-add'),
              onPressed: () => context.push(Routes.newExpense),
              icon: const Icon(Icons.add_rounded),
              label: Text(l.addExpense),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(expensesProvider(_filter));
          await ref.read(expensesProvider(_filter).future);
        },
        child: ListView(
          padding: const EdgeInsets.only(bottom: 96),
          children: [
            PeriodSelector(
              query: _filter.period,
              resolved: _filter.period == null ? null : _shown,
              allTime: true,
              onAllTime: () => _set(allTime: true),
              onChanged: (q) => _set(period: q),
            ),
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
              child: Row(
                children: [
                  SelectButton(
                    label: l.allCategories,
                    selected: _filter.category == null,
                    onPressed: () => _set(anyCategory: true),
                  ),
                  for (final c in ExpenseCategory.selectable) ...[
                    const SizedBox(width: Gaps.s),
                    SelectButton(
                      key: Key('category-${c.wire}'),
                      label: context.categoryLabel(c),
                      selected: _filter.category == c,
                      onPressed: () => _set(category: c),
                    ),
                  ],
                ],
              ),
            ),
            AsyncBody(
              value: expenses,
              onRetry: () => ref.invalidate(expensesProvider(_filter)),
              data: (page) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, 0),
                    child: Card(
                      child: Padding(
                        padding: const EdgeInsets.all(Gaps.l),
                        child: Column(
                          children: [
                            AmountRow(
                              key: const Key('expenses-total'),
                              label: l.expensesTotal,
                              caption: l.entriesCount(totals.count),
                              amount: context.money(totals.amount),
                              emphasize: true,
                            ),
                            if (_filter.category == null)
                              for (final c in totals.byCategory)
                                AmountRow(
                                  label: context.categoryLabel(c.category),
                                  caption: l.entriesCount(c.count),
                                  amount: context.money(c.amount),
                                ),
                          ],
                        ),
                      ),
                    ),
                  ),
                  if (page.items.isEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: Gaps.xl),
                      child: MessageView(icon: Icons.receipt_long_outlined, title: l.expensesEmpty),
                    ),
                  for (final e in page.items)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
                      child: ExpenseTile(expense: e, onTap: () => context.push(Routes.expense(e.id))),
                    ),
                  if (page.hasMore)
                    LoadMoreFooter(
                      loading: page.loadingMore,
                      error: page.loadMoreError,
                      onLoadMore: () => ref.read(expensesProvider(_filter).notifier).loadMore(),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class ExpenseTile extends StatelessWidget {
  const ExpenseTile({super.key, required this.expense, required this.onTap});

  final ExpenseRecord expense;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final e = expense;

    return Card(
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(Gaps.m),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              CircleAvatar(child: Icon(context.categoryIcon(e.category), size: 20)),
              const SizedBox(width: Gaps.m),
              Expanded(
                flex: 3,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(context.categoryLabel(e.category), style: context.theme.textTheme.titleSmall),
                    Text(
                      [
                        context.businessDate(e.spentOn),
                        if (e.description != null && e.description!.isNotEmpty) e.description!,
                      ].join(' · '),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(color: context.colors.onSurfaceVariant),
                    ),
                    if (e.hasReceipt)
                      Padding(
                        padding: const EdgeInsets.only(top: Gaps.xs),
                        child: InfoPill(
                          icon: Icons.attach_file_rounded,
                          label: context.l10n.receipt,
                          color: context.colors.primary,
                        ),
                      ),
                  ],
                ),
              ),
              const SizedBox(width: Gaps.s),
              Flexible(
                flex: 2,
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: Alignment.topRight,
                  child: Text(
                    context.money(e.amount),
                    maxLines: 1,
                    style: context.theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
