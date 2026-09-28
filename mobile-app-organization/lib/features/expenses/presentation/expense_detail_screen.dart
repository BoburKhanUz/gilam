import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/expense_providers.dart';
import '../data/expense_models.dart';
import 'expense_format.dart';
import 'receipt_picker.dart';

/// One expense: figures, who recorded / edited it, and its private receipt
/// (a short-lived signed URL). Edit / receipt need `expenses.update`,
/// delete `expenses.delete`.
class ExpenseDetailScreen extends ConsumerStatefulWidget {
  const ExpenseDetailScreen({super.key, required this.expenseId});

  final int expenseId;

  @override
  ConsumerState<ExpenseDetailScreen> createState() => _ExpenseDetailScreenState();
}

class _ExpenseDetailScreenState extends ConsumerState<ExpenseDetailScreen> {
  var _busy = false;

  Future<void> _act(Future<void> Function() action, String done) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await action();
      refreshExpenses(ref, id: widget.expenseId);
      if (mounted) context.showMessage(done);
    } on Object catch (e) {
      if (mounted) context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _delete() async {
    final l = context.l10n;
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(l.deleteExpenseTitle),
        content: Text(l.deleteExpenseMessage),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: Text(l.back)),
          FilledButton(
            key: const Key('expense-delete-confirm'),
            style: FilledButton.styleFrom(backgroundColor: context.colors.error),
            onPressed: () => Navigator.of(context).pop(true),
            child: Text(l.delete),
          ),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    setState(() => _busy = true);
    try {
      await ref.read(expenseRepositoryProvider).delete(widget.expenseId);
      refreshExpenses(ref);
      if (!mounted) return;
      context.showMessage(l.expenseDeleted);
      context.pop();
    } on Object catch (e) {
      if (mounted) context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _replaceReceipt() async {
    final file = await pickReceipt(context);
    if (file == null || !mounted) return;
    await _act(
      () => ref.read(expenseRepositoryProvider).uploadReceipt(widget.expenseId, file),
      context.l10n.receiptSaved,
    );
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final org = ref.watch(orgContextProvider);
    final expense = ref.watch(expenseDetailProvider(widget.expenseId));
    final canEdit = org.can(Perm.expensesUpdate);

    return Scaffold(
      appBar: AppBar(
        title: Text(l.expense),
        actions: [
          if (canEdit && expense.hasValue)
            IconButton(
              key: const Key('expense-edit'),
              tooltip: l.edit,
              icon: const Icon(Icons.edit_outlined),
              onPressed: _busy ? null : () => context.push(Routes.editExpense(widget.expenseId)),
            ),
          if (org.can(Perm.expensesDelete) && expense.hasValue)
            IconButton(
              key: const Key('expense-delete'),
              tooltip: l.delete,
              icon: Icon(Icons.delete_outline_rounded, color: context.colors.error),
              onPressed: _busy ? null : _delete,
            ),
        ],
      ),
      body: AsyncBody(
        value: expense,
        onRetry: () => ref.invalidate(expenseDetailProvider(widget.expenseId)),
        data: (e) => ListView(
          padding: const EdgeInsets.all(Gaps.l),
          children: [
            Card(
              child: Padding(
                padding: const EdgeInsets.all(Gaps.l),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Row(
                      children: [
                        CircleAvatar(child: Icon(context.categoryIcon(e.category))),
                        const SizedBox(width: Gaps.m),
                        Expanded(
                          child: Text(context.categoryLabel(e.category), style: context.theme.textTheme.titleMedium),
                        ),
                      ],
                    ),
                    const SizedBox(height: Gaps.m),
                    AmountRow(label: l.amount, amount: context.money(e.amount), emphasize: true),
                    AmountRow(label: l.expenseDate, amount: context.businessDate(e.spentOn)),
                    if (e.description != null && e.description!.isNotEmpty) ...[
                      const SizedBox(height: Gaps.s),
                      Text(l.description, style: context.theme.textTheme.labelLarge),
                      Text(e.description!),
                    ],
                  ],
                ),
              ),
            ),
            SectionTitle(l.receipt),
            _Receipt(
              receipt: e.receipt,
              canEdit: canEdit,
              busy: _busy,
              onReplace: _replaceReceipt,
              onRemove: () =>
                  _act(() => ref.read(expenseRepositoryProvider).removeReceipt(widget.expenseId), l.receiptRemoved),
            ),
            SectionTitle(l.details),
            Card(
              child: Column(
                children: [
                  ListTile(
                    leading: const Icon(Icons.person_outline_rounded),
                    title: Text(e.createdBy ?? '—'),
                    subtitle: Text([l.recordedBy, if (e.createdAt != null) context.dateTime(e.createdAt!)].join(' · ')),
                  ),
                  if (e.updatedBy != null)
                    ListTile(
                      leading: const Icon(Icons.edit_note_rounded),
                      title: Text(e.updatedBy!),
                      subtitle: Text([l.editedBy, if (e.updatedAt != null) context.dateTime(e.updatedAt!)].join(' · ')),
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

class _Receipt extends StatelessWidget {
  const _Receipt({
    required this.receipt,
    required this.canEdit,
    required this.busy,
    required this.onReplace,
    required this.onRemove,
  });

  final ExpenseReceipt? receipt;
  final bool canEdit;
  final bool busy;
  final VoidCallback onReplace;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final r = receipt;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(Gaps.m),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (r == null)
              Text(l.noReceipt, style: TextStyle(color: context.colors.onSurfaceVariant))
            else if (r.isImage)
              ClipRRect(
                borderRadius: BorderRadius.circular(8),
                child: Image.network(
                  r.url,
                  key: const Key('receipt-image'),
                  height: 240,
                  fit: BoxFit.contain,
                  errorBuilder: (_, _, _) => Text(l.receiptUnavailable),
                ),
              )
            else
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.picture_as_pdf_outlined),
                title: Text(r.originalName, maxLines: 2, overflow: TextOverflow.ellipsis),
                trailing: const Icon(Icons.open_in_new_rounded),
                onTap: () => launchUrl(Uri.parse(r.url), mode: LaunchMode.externalApplication),
              ),
            if (canEdit)
              Wrap(
                spacing: Gaps.s,
                children: [
                  TextButton.icon(
                    key: const Key('receipt-replace'),
                    onPressed: busy ? null : onReplace,
                    icon: const Icon(Icons.photo_camera_outlined),
                    label: Text(r == null ? l.addReceipt : l.replaceReceipt),
                  ),
                  if (r != null)
                    TextButton.icon(
                      key: const Key('receipt-remove'),
                      onPressed: busy ? null : onRemove,
                      icon: Icon(Icons.delete_outline_rounded, color: context.colors.error),
                      label: Text(l.removeReceipt, style: TextStyle(color: context.colors.error)),
                    ),
                ],
              ),
          ],
        ),
      ),
    );
  }
}
