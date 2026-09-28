import 'package:carpet_mobile_core/utils/measurement_input.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/models/enums.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/select_button.dart';
import '../../../shared/widgets/state_views.dart';
import '../../catalog/application/catalog_providers.dart';
import '../data/order_models.dart';

Future<T?> _sheet<T>(BuildContext context, Widget child) {
  // The last action's message must not cover the sheet's buttons.
  ScaffoldMessenger.maybeOf(context)?.hideCurrentSnackBar();

  return showModalBottomSheet<T>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (sheetContext) => Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(sheetContext).bottom),
      child: SafeArea(
        child: SingleChildScrollView(padding: const EdgeInsets.fromLTRB(Gaps.xl, 0, Gaps.xl, Gaps.xl), child: child),
      ),
    ),
  );
}

Widget _title(BuildContext context, String text, [String? subtitle]) => Column(
  crossAxisAlignment: CrossAxisAlignment.start,
  children: [
    Text(text, style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
    if (subtitle != null) ...[
      const SizedBox(height: Gaps.xs),
      Text(subtitle, style: TextStyle(color: context.colors.onSurfaceVariant)),
    ],
    const SizedBox(height: Gaps.l),
  ],
);

/// Reject / cancel reason. Only "not empty" is checked here; the backend's
/// own length rule comes back as its validation message.
Future<String?> showReasonSheet(BuildContext context, {required String title, required String confirmLabel}) =>
    _sheet(context, _ReasonSheet(title: title, confirmLabel: confirmLabel));

class _ReasonSheet extends StatefulWidget {
  const _ReasonSheet({required this.title, required this.confirmLabel});

  final String title;
  final String confirmLabel;

  @override
  State<_ReasonSheet> createState() => _ReasonSheetState();
}

class _ReasonSheetState extends State<_ReasonSheet> {
  final _form = GlobalKey<FormState>();
  final _reason = TextEditingController();

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Form(
    key: _form,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _title(context, widget.title, context.l10n.reasonVisibleToCustomer),
        TextFormField(
          controller: _reason,
          autofocus: true,
          maxLength: 500,
          maxLines: 3,
          minLines: 2,
          decoration: InputDecoration(labelText: context.l10n.reason),
          validator: (v) => (v ?? '').trim().isEmpty ? context.l10n.requiredField : null,
        ),
        const SizedBox(height: Gaps.m),
        FilledButton(
          style: FilledButton.styleFrom(backgroundColor: context.colors.error, foregroundColor: context.colors.onError),
          onPressed: () {
            if (_form.currentState!.validate()) Navigator.of(context).pop(_reason.text.trim());
          },
          child: Text(widget.confirmLabel),
        ),
      ],
    ),
  );
}

/// A measurement for one item: m² → length × width, piece → quantity. The
/// area and amount shown afterwards are the server's answer.
typedef MeasurementInputValue = ({String? length, String? width, String? quantity});

Future<MeasurementInputValue?> showMeasurementSheet(BuildContext context, OrderItem item) =>
    _sheet(context, _MeasurementSheet(item: item));

class _MeasurementSheet extends StatefulWidget {
  const _MeasurementSheet({required this.item});

  final OrderItem item;

  @override
  State<_MeasurementSheet> createState() => _MeasurementSheetState();
}

class _MeasurementSheetState extends State<_MeasurementSheet> {
  final _form = GlobalKey<FormState>();
  late final _length = TextEditingController(
    text: widget.item.finalMeasurement?.length ?? widget.item.estimate.length ?? '',
  );
  late final _width = TextEditingController(
    text: widget.item.finalMeasurement?.width ?? widget.item.estimate.width ?? '',
  );
  late final _quantity = TextEditingController(
    text: widget.item.unit == PricingUnit.piece
        ? (widget.item.finalMeasurement?.quantity ?? widget.item.estimate.quantity).split('.').first
        : '',
  );

  bool get _sqm => widget.item.unit == PricingUnit.sqm;

  @override
  void dispose() {
    _length.dispose();
    _width.dispose();
    _quantity.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    String? side(String? v) => MeasurementInput.isSide(v ?? '') ? null : l.sideInvalid;

    return Form(
      key: _form,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _title(context, l.measureItem, widget.item.serviceName),
          if (_sqm)
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: TextFormField(
                    key: const Key('measure-length'),
                    controller: _length,
                    autofocus: true,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    decoration: InputDecoration(labelText: l.length, suffixText: l.unitMetre),
                    validator: side,
                  ),
                ),
                const Padding(padding: EdgeInsets.fromLTRB(Gaps.s, Gaps.l, Gaps.s, 0), child: Text('×')),
                Expanded(
                  child: TextFormField(
                    key: const Key('measure-width'),
                    controller: _width,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    decoration: InputDecoration(labelText: l.width, suffixText: l.unitMetre),
                    validator: side,
                  ),
                ),
              ],
            )
          else
            TextFormField(
              key: const Key('measure-quantity'),
              controller: _quantity,
              autofocus: true,
              keyboardType: TextInputType.number,
              decoration: InputDecoration(labelText: l.quantity, suffixText: l.unitPiece),
              validator: (v) => MeasurementInput.isWholeQuantity(v ?? '') ? null : l.quantityInvalid,
            ),
          const SizedBox(height: Gaps.s),
          Text(l.measurementServerNote, style: context.theme.textTheme.bodySmall),
          const SizedBox(height: Gaps.l),
          FilledButton(
            onPressed: () {
              if (!_form.currentState!.validate()) return;
              Navigator.of(context).pop((
                length: _sqm ? MeasurementInput.normalize(_length.text) : null,
                width: _sqm ? MeasurementInput.normalize(_width.text) : null,
                quantity: _sqm ? null : MeasurementInput.normalize(_quantity.text),
              ));
            },
            child: Text(l.saveMeasurement),
          ),
        ],
      ),
    );
  }
}

/// Recording a payment: whole soʻm, a method the backend accepts. The
/// "not more than remaining" rule is the server's (its message is shown).
typedef PaymentInput = ({int amount, PaymentMethod method, String? reference});

Future<PaymentInput?> showPaymentSheet(BuildContext context, {required int remaining}) =>
    _sheet(context, _PaymentSheet(remaining: remaining));

class _PaymentSheet extends StatefulWidget {
  const _PaymentSheet({required this.remaining});

  final int remaining;

  @override
  State<_PaymentSheet> createState() => _PaymentSheetState();
}

class _PaymentSheetState extends State<_PaymentSheet> {
  final _form = GlobalKey<FormState>();
  late final _amount = TextEditingController();
  final _reference = TextEditingController();
  var _method = PaymentMethod.cash;

  @override
  void dispose() {
    _amount.dispose();
    _reference.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Form(
      key: _form,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _title(context, l.recordPayment, l.remainingAmount(context.money(widget.remaining))),
          MoneyField(
            key: const Key('payment-amount'),
            controller: _amount,
            label: l.amount,
            helperText: l.paymentAmountHint,
            validator: (v) => (MoneyField.parse(v ?? '') ?? 0) > 0 ? null : l.amountInvalid,
          ),
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton(
              onPressed: () => setState(() => _amount.text = MoneyField.format(widget.remaining)),
              child: Text(l.payFullRemaining),
            ),
          ),
          Text(l.paymentMethod, style: context.theme.textTheme.titleSmall),
          const SizedBox(height: Gaps.s),
          Wrap(
            spacing: Gaps.s,
            runSpacing: Gaps.s,
            children: [
              for (final m in PaymentMethod.recordable)
                SelectButton(
                  label: context.methodLabel(m),
                  selected: m == _method,
                  onPressed: () => setState(() => _method = m),
                ),
            ],
          ),
          const SizedBox(height: Gaps.l),
          TextFormField(
            controller: _reference,
            maxLength: 100,
            decoration: InputDecoration(labelText: l.paymentReference, helperText: l.optional),
          ),
          const SizedBox(height: Gaps.m),
          FilledButton(
            key: const Key('payment-submit'),
            onPressed: () {
              if (!_form.currentState!.validate()) return;
              Navigator.of(context).pop((
                amount: MoneyField.parse(_amount.text)!,
                method: _method,
                reference: _reference.text.trim().isEmpty ? null : _reference.text.trim(),
              ));
            },
            child: Text(l.recordPayment),
          ),
        ],
      ),
    );
  }
}

/// Refunding the order's credit (Phase 10). [max] is the server's figure
/// (`staff_actions.refund.max_amount`); the server enforces it again.
typedef RefundInput = ({int amount, PaymentMethod method, String? reference, String? notes});

Future<RefundInput?> showRefundSheet(BuildContext context, {required int max}) =>
    _sheet(context, _RefundSheet(max: max));

class _RefundSheet extends StatefulWidget {
  const _RefundSheet({required this.max});

  final int max;

  @override
  State<_RefundSheet> createState() => _RefundSheetState();
}

class _RefundSheetState extends State<_RefundSheet> {
  final _form = GlobalKey<FormState>();
  late final _amount = TextEditingController(text: MoneyField.format(widget.max));
  final _reference = TextEditingController();
  final _notes = TextEditingController();
  var _method = PaymentMethod.cash;

  @override
  void dispose() {
    _amount.dispose();
    _reference.dispose();
    _notes.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Form(
      key: _form,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _title(context, l.refund, l.refundableAmount(context.money(widget.max))),
          MoneyField(
            key: const Key('refund-amount'),
            controller: _amount,
            label: l.amount,
            helperText: l.refundAmountHint,
            validator: (v) => (MoneyField.parse(v ?? '') ?? 0) > 0 ? null : l.amountInvalid,
          ),
          const SizedBox(height: Gaps.s),
          Text(l.refundMethod, style: context.theme.textTheme.titleSmall),
          const SizedBox(height: Gaps.s),
          Wrap(
            spacing: Gaps.s,
            runSpacing: Gaps.s,
            children: [
              for (final m in PaymentMethod.recordable)
                SelectButton(
                  key: Key('refund-method-${m.wire}'),
                  label: context.methodLabel(m),
                  selected: m == _method,
                  onPressed: () => setState(() => _method = m),
                ),
            ],
          ),
          const SizedBox(height: Gaps.l),
          TextFormField(
            controller: _reference,
            maxLength: 100,
            decoration: InputDecoration(labelText: l.paymentReference, helperText: l.optional),
          ),
          TextFormField(
            controller: _notes,
            maxLength: 500,
            maxLines: 2,
            decoration: InputDecoration(labelText: l.notes, helperText: l.optional),
          ),
          const SizedBox(height: Gaps.m),
          FilledButton(
            key: const Key('refund-submit'),
            onPressed: () {
              if (!_form.currentState!.validate()) return;
              String? text(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();
              Navigator.of(context).pop((
                amount: MoneyField.parse(_amount.text)!,
                method: _method,
                reference: text(_reference),
                notes: text(_notes),
              ));
            },
            child: Text(l.refund),
          ),
        ],
      ),
    );
  }
}

/// A discount before final pricing (`orders.update` + `pricing.manage`).
typedef DiscountInput = ({String? type, int? value});

Future<DiscountInput?> showDiscountSheet(BuildContext context, {String? type, int? value}) =>
    _sheet(context, _DiscountSheet(type: type, value: value));

class _DiscountSheet extends StatefulWidget {
  const _DiscountSheet({this.type, this.value});

  final String? type;
  final int? value;

  @override
  State<_DiscountSheet> createState() => _DiscountSheetState();
}

class _DiscountSheetState extends State<_DiscountSheet> {
  final _form = GlobalKey<FormState>();
  late var _type = widget.type ?? 'fixed';
  late final _value = TextEditingController(text: widget.value == null ? '' : MoneyField.format(widget.value!));

  @override
  void dispose() {
    _value.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Form(
      key: _form,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _title(context, l.discount, l.discountHint),
          Wrap(
            spacing: Gaps.s,
            children: [
              SelectButton(
                label: l.discountFixed,
                selected: _type == 'fixed',
                onPressed: () => setState(() => _type = 'fixed'),
              ),
              SelectButton(
                label: l.discountPercent,
                selected: _type == 'percent',
                onPressed: () => setState(() => _type = 'percent'),
              ),
            ],
          ),
          const SizedBox(height: Gaps.l),
          if (_type == 'fixed')
            MoneyField(
              controller: _value,
              label: l.discountValue,
              validator: (v) => MoneyField.parse(v ?? '') == null ? l.amountInvalid : null,
            )
          else
            TextFormField(
              controller: _value,
              keyboardType: TextInputType.number,
              decoration: InputDecoration(labelText: l.discountValue, suffixText: '%'),
              validator: (v) {
                final n = int.tryParse((v ?? '').trim());

                return n == null || n < 0 ? l.amountInvalid : null;
              },
            ),
          const SizedBox(height: Gaps.l),
          FilledButton(
            onPressed: () {
              if (!_form.currentState!.validate()) return;
              final value = _type == 'fixed' ? MoneyField.parse(_value.text) : int.parse(_value.text.trim());
              Navigator.of(context).pop((type: _type, value: value));
            },
            child: Text(l.save),
          ),
          if (widget.type != null) ...[
            const SizedBox(height: Gaps.s),
            OutlinedButton(
              onPressed: () => Navigator.of(context).pop((type: null, value: null)),
              child: Text(l.removeDiscount),
            ),
          ],
        ],
      ),
    );
  }
}

/// Adding an item before final pricing: an active service and its estimate.
Future<OrderLineInput?> showAddItemSheet(BuildContext context) => _sheet(context, const _AddItemSheet());

class _AddItemSheet extends ConsumerStatefulWidget {
  const _AddItemSheet();

  @override
  ConsumerState<_AddItemSheet> createState() => _AddItemSheetState();
}

class _AddItemSheetState extends ConsumerState<_AddItemSheet> {
  final _form = GlobalKey<FormState>();
  final _length = TextEditingController();
  final _width = TextEditingController();
  final _quantity = TextEditingController(text: '1');
  int? _serviceId;

  @override
  void dispose() {
    _length.dispose();
    _width.dispose();
    _quantity.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final services = ref.watch(activeServicesProvider);

    return AsyncBody(
      value: services,
      onRetry: () => ref.invalidate(activeServicesProvider),
      loading: const SkeletonBox(height: 200),
      data: (list) {
        final selected = list.where((s) => s.id == _serviceId).firstOrNull;
        final choices = list.where((s) => s.currentPrice != null).toList();

        return Form(
          key: _form,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _title(context, l.addItem),
              for (final s in choices)
                Semantics(
                  selected: s.id == _serviceId,
                  inMutuallyExclusiveGroup: true,
                  child: ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: Icon(
                      s.id == _serviceId ? Icons.radio_button_checked_rounded : Icons.radio_button_off_rounded,
                    ),
                    title: Text(s.name),
                    subtitle: Text(context.priceWithUnit(s.currentPrice!.amount, s.unit)),
                    onTap: () => setState(() => _serviceId = s.id),
                  ),
                ),
              if (selected?.unit == PricingUnit.sqm)
                Row(
                  children: [
                    Expanded(
                      child: TextFormField(
                        controller: _length,
                        keyboardType: const TextInputType.numberWithOptions(decimal: true),
                        decoration: InputDecoration(labelText: l.length, suffixText: l.unitMetre),
                        validator: (v) => MeasurementInput.isSide(v ?? '') ? null : l.sideInvalid,
                      ),
                    ),
                    const SizedBox(width: Gaps.m),
                    Expanded(
                      child: TextFormField(
                        controller: _width,
                        keyboardType: const TextInputType.numberWithOptions(decimal: true),
                        decoration: InputDecoration(labelText: l.width, suffixText: l.unitMetre),
                        validator: (v) => MeasurementInput.isSide(v ?? '') ? null : l.sideInvalid,
                      ),
                    ),
                  ],
                ),
              if (selected?.unit == PricingUnit.piece)
                TextFormField(
                  controller: _quantity,
                  keyboardType: TextInputType.number,
                  decoration: InputDecoration(labelText: l.quantity, suffixText: l.unitPiece),
                  validator: (v) => MeasurementInput.isWholeQuantity(v ?? '') ? null : l.quantityInvalid,
                ),
              const SizedBox(height: Gaps.l),
              FilledButton(
                onPressed: selected == null
                    ? null
                    : () {
                        if (!_form.currentState!.validate()) return;
                        Navigator.of(context).pop(
                          OrderLineInput(
                            serviceId: selected.id,
                            length: selected.unit == PricingUnit.sqm ? MeasurementInput.normalize(_length.text) : null,
                            width: selected.unit == PricingUnit.sqm ? MeasurementInput.normalize(_width.text) : null,
                            quantity: selected.unit == PricingUnit.piece
                                ? MeasurementInput.normalize(_quantity.text)
                                : null,
                          ),
                        );
                      },
                child: Text(l.addItem),
              ),
            ],
          ),
        );
      },
    );
  }
}

/// The factory-internal note (never shown to the customer).
Future<String?> showNoteSheet(BuildContext context, String? current) => _sheet(context, _NoteSheet(current: current));

class _NoteSheet extends StatefulWidget {
  const _NoteSheet({this.current});

  final String? current;

  @override
  State<_NoteSheet> createState() => _NoteSheetState();
}

class _NoteSheetState extends State<_NoteSheet> {
  late final _note = TextEditingController(text: widget.current ?? '');

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      _title(context, context.l10n.internalNote, context.l10n.internalNoteHint),
      TextField(controller: _note, autofocus: true, maxLength: 2000, minLines: 2, maxLines: 5),
      const SizedBox(height: Gaps.m),
      FilledButton(onPressed: () => Navigator.of(context).pop(_note.text), child: Text(context.l10n.save)),
    ],
  );
}
