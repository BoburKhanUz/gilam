import 'package:carpet_mobile_core/utils/tashkent_time.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/models/enums.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/select_button.dart';
import '../../../shared/widgets/state_views.dart';
import '../application/expense_providers.dart';
import '../data/expense_models.dart';
import 'expense_format.dart';
import 'receipt_picker.dart';

/// Add (`expenses.create`, optional receipt in the same request) or edit
/// (`expenses.update`) an expense. Only "filled in" is checked here; the
/// server's rules (amount range, date not in the future) come back as its
/// validation messages.
class ExpenseFormScreen extends ConsumerWidget {
  const ExpenseFormScreen({super.key, this.expenseId});

  final int? expenseId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final id = expenseId;
    if (id == null) return const _Form();
    final expense = ref.watch(expenseDetailProvider(id));

    return expense.hasValue
        ? _Form(existing: expense.value)
        : Scaffold(
            appBar: AppBar(title: Text(l.editExpense)),
            body: AsyncBody(
              value: expense,
              onRetry: () => ref.invalidate(expenseDetailProvider(id)),
              data: (_) => const SizedBox(),
            ),
          );
  }
}

class _Form extends ConsumerStatefulWidget {
  const _Form({this.existing});

  final ExpenseRecord? existing;

  @override
  ConsumerState<_Form> createState() => _FormState();
}

class _FormState extends ConsumerState<_Form> {
  static final _ymd = DateFormat('yyyy-MM-dd');

  final _form = GlobalKey<FormState>();
  late final _amount = TextEditingController(
    text: widget.existing == null ? '' : MoneyField.format(widget.existing!.amount),
  );
  late final _description = TextEditingController(text: widget.existing?.description ?? '');
  late ExpenseCategory? _category = widget.existing?.category;
  late String _spentOn = widget.existing?.spentOn ?? _ymd.format(TashkentTime.of(DateTime.now()));
  ReceiptFile? _receipt;
  var _busy = false;
  var _categoryMissing = false;

  bool get _editing => widget.existing != null;

  @override
  void dispose() {
    _amount.dispose();
    _description.dispose();
    super.dispose();
  }

  Future<void> _pickDate() async {
    final today = TashkentTime.of(DateTime.now());
    final picked = await showDatePicker(
      context: context,
      initialDate: DateTime.tryParse(_spentOn) ?? today,
      firstDate: DateTime(2020),
      lastDate: DateTime(today.year, today.month, today.day),
    );
    if (picked != null) setState(() => _spentOn = _ymd.format(picked));
  }

  Future<void> _submit() async {
    setState(() => _categoryMissing = _category == null);
    if (!_form.currentState!.validate() || _category == null) return;
    final input = ExpenseInput(
      category: _category!,
      amount: MoneyField.parse(_amount.text)!,
      spentOn: _spentOn,
      description: _description.text,
    );
    setState(() => _busy = true);
    try {
      final repository = ref.read(expenseRepositoryProvider);
      final saved = _editing
          ? await repository.update(widget.existing!.id, input)
          : await repository.create(input, receipt: _receipt);
      refreshExpenses(ref, id: saved.id);
      if (!mounted) return;
      context.showMessage(_editing ? context.l10n.saved : context.l10n.expenseRecorded);
      _editing ? context.pop() : context.pushReplacement(Routes.expense(saved.id));
    } on Object catch (e) {
      if (mounted) context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Scaffold(
      appBar: AppBar(title: Text(_editing ? l.editExpense : l.addExpense)),
      body: Form(
        key: _form,
        child: ListView(
          padding: const EdgeInsets.all(Gaps.l),
          children: [
            Text(l.category, style: context.theme.textTheme.titleSmall),
            const SizedBox(height: Gaps.s),
            Wrap(
              spacing: Gaps.s,
              runSpacing: Gaps.s,
              children: [
                for (final c in ExpenseCategory.selectable)
                  SelectButton(
                    key: Key('form-category-${c.wire}'),
                    label: context.categoryLabel(c),
                    icon: context.categoryIcon(c),
                    selected: _category == c,
                    onPressed: () => setState(() {
                      _category = c;
                      _categoryMissing = false;
                    }),
                  ),
              ],
            ),
            if (_categoryMissing)
              Padding(
                padding: const EdgeInsets.only(top: Gaps.xs),
                child: Text(l.chooseCategory, style: TextStyle(color: context.colors.error)),
              ),
            const SizedBox(height: Gaps.l),
            MoneyField(
              key: const Key('expense-amount'),
              controller: _amount,
              label: l.amount,
              validator: (v) => (MoneyField.parse(v ?? '') ?? 0) > 0 ? null : l.amountInvalid,
            ),
            const SizedBox(height: Gaps.m),
            ListTile(
              key: const Key('expense-date'),
              contentPadding: EdgeInsets.zero,
              leading: const Icon(Icons.event_outlined),
              title: Text(l.expenseDate),
              subtitle: Text(context.businessDate(_spentOn)),
              trailing: const Icon(Icons.edit_calendar_outlined),
              onTap: _pickDate,
            ),
            const SizedBox(height: Gaps.s),
            TextFormField(
              key: const Key('expense-description'),
              controller: _description,
              maxLength: 500,
              maxLines: 3,
              minLines: 1,
              decoration: InputDecoration(labelText: l.description, helperText: l.optional),
            ),
            if (!_editing) ...[
              const SizedBox(height: Gaps.s),
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: Icon(_receipt == null ? Icons.attach_file_rounded : Icons.check_circle_outline_rounded),
                title: Text(
                  _receipt == null ? l.addReceipt : _receipt!.filename,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
                subtitle: Text(l.receiptHint),
                trailing: _receipt == null
                    ? null
                    : IconButton(
                        tooltip: l.removeReceipt,
                        icon: const Icon(Icons.close_rounded),
                        onPressed: () => setState(() => _receipt = null),
                      ),
                onTap: () async {
                  final file = await pickReceipt(context);
                  if (file != null && mounted) setState(() => _receipt = file);
                },
              ),
            ],
            const SizedBox(height: Gaps.l),
            BusyButton(
              key: const Key('expense-submit'),
              label: _editing ? l.save : l.addExpense,
              busy: _busy,
              onPressed: _submit,
            ),
          ],
        ),
      ),
    );
  }
}
