import 'package:carpet_mobile_core/network/idempotency.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/analytics/analytics.dart';
import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/providers.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/measurement_input.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/state_views.dart';
import '../../addresses/application/address_providers.dart';
import '../../addresses/data/address_models.dart';
import '../../estimates/data/breakdown_models.dart';
import '../../estimates/presentation/breakdown_view.dart';
import '../../factories/application/factory_providers.dart';
import '../../factories/data/factory_models.dart';
import '../application/order_draft.dart';
import '../application/order_providers.dart';

/// The order wizard (CUSTOMER_MOBILE_APP.md §9): services & sizes →
/// fulfilment & address → review. Every amount is the server's estimate.
class NewOrderScreen extends ConsumerStatefulWidget {
  const NewOrderScreen({super.key, required this.factoryId});

  final int factoryId;

  @override
  ConsumerState<NewOrderScreen> createState() => _NewOrderScreenState();
}

class _NewOrderScreenState extends ConsumerState<NewOrderScreen> {
  var _step = 0;
  var _placing = false;
  ErrorMessage? _placeError;

  /// One key per order being placed: a retry after a timeout reuses it, so
  /// the server never creates the order twice (Phase 15).
  final _submission = IdempotentSubmission();

  Future<void> _place(PublicFactory factory, OrderDraft draft) async {
    setState(() {
      _placing = true;
      _placeError = null;
    });
    try {
      final order = await ref
          .read(orderRepositoryProvider)
          .place(
            factoryId: factory.id,
            lines: draft.inputs(factory),
            pickup: draft.pickup,
            delivery: draft.delivery,
            pickupAddressId: draft.pickupAddressId,
            deliveryAddressId: draft.deliveryAddressId,
            note: draft.note,
            submission: _submission,
          );
      ref.read(analyticsProvider).track(AnalyticsEvent.orderCreated, {
        'factory_id': factory.id,
        'items': order.items.length,
      });
      refreshOrders(ref.invalidate);
      if (mounted) context.go(Routes.orderPlaced(order.id));
    } on Object catch (e) {
      if (!mounted) return;
      final message = ErrorMessage.of(context.l10n, e, context: ErrorContext.placeOrder);
      final fieldDetail = e is ApiException ? e.fieldErrors.values.expand((v) => v).firstOrNull : null;
      setState(() => _placeError = fieldDetail == null ? message : ErrorMessage(message.title, fieldDetail));
    } finally {
      if (mounted) setState(() => _placing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final factoryValue = ref.watch(factoryDetailProvider(widget.factoryId));
    // Watched here (this widget's build), not inside AsyncBody's callback.
    final draft = ref.watch(orderDraftProvider(widget.factoryId));

    return Scaffold(
      appBar: AppBar(
        // Always a way out, also when the wizard was opened by a link.
        leading: IconButton(
          tooltip: l.closeWizard,
          icon: const Icon(Icons.close_rounded),
          onPressed: () => context.canPop() ? context.pop() : context.go(Routes.factory(widget.factoryId)),
        ),
        title: Text(l.wizardTitle),
      ),
      body: AsyncBody(
        value: factoryValue,
        errorContext: ErrorContext.factory,
        onRetry: () => ref.invalidate(factoryDetailProvider(widget.factoryId)),
        data: (factory) {
          if (!factory.acceptsOrders) {
            return MessageView(icon: Icons.storefront_outlined, title: l.errorFactoryUnavailable);
          }

          return Column(
            children: [
              _StepHeader(step: _step, factory: factory),
              Expanded(
                child: switch (_step) {
                  0 => _ServicesStep(factory: factory),
                  1 => _FulfilmentStep(factory: factory),
                  _ => _ReviewStep(factory: factory, error: _placeError),
                },
              ),
              SafeArea(
                top: false,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, Gaps.l),
                  child: Row(
                    children: [
                      if (_step > 0) ...[
                        Expanded(
                          child: OutlinedButton(
                            onPressed: _placing ? null : () => setState(() => _step--),
                            child: Text(l.back),
                          ),
                        ),
                        const SizedBox(width: Gaps.m),
                      ],
                      Expanded(
                        flex: 2,
                        child: _step < 2
                            ? FilledButton(
                                key: const Key('wizard-next'),
                                onPressed: (_step == 0 ? draft.servicesReady : draft.addressesReady)
                                    ? () => setState(() => _step++)
                                    : null,
                                child: Text(l.continueAction),
                              )
                            : BusyButton(label: l.placeOrder, busy: _placing, onPressed: () => _place(factory, draft)),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _StepHeader extends StatelessWidget {
  const _StepHeader({required this.step, required this.factory});

  final int step;
  final PublicFactory factory;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final titles = [l.stepServices, l.stepFulfilment, l.stepReview];

    return Padding(
      padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.s),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(factory.displayName, style: TextStyle(color: context.colors.onSurfaceVariant)),
          const SizedBox(height: Gaps.s),
          Semantics(
            label: '${step + 1}/3 ${titles[step]}',
            excludeSemantics: true,
            child: Row(
              children: [
                for (var i = 0; i < 3; i++) ...[
                  Expanded(
                    child: Container(
                      height: 4,
                      decoration: BoxDecoration(
                        color: i <= step ? context.colors.primary : context.colors.outlineVariant,
                        borderRadius: BorderRadius.circular(2),
                      ),
                    ),
                  ),
                  if (i < 2) const SizedBox(width: Gaps.xs),
                ],
              ],
            ),
          ),
          const SizedBox(height: Gaps.s),
          Text(
            '${step + 1}/3 · ${titles[step]}',
            style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
          ),
        ],
      ),
    );
  }
}

// ── Step 1: services & sizes ─────────────────────────────────────────────

class _ServicesStep extends ConsumerWidget {
  const _ServicesStep({required this.factory});

  final PublicFactory factory;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final draft = ref.watch(orderDraftProvider(factory.id));
    final notifier = ref.read(orderDraftProvider(factory.id).notifier);
    final main = factory.servicesOf(ServiceKind.main);
    final extras = factory.servicesOf(ServiceKind.additional);

    return ListView(
      padding: const EdgeInsets.all(Gaps.l),
      children: [
        for (final line in draft.lines.where((l) => l.service.kind == ServiceKind.main))
          Padding(
            padding: const EdgeInsets.only(bottom: Gaps.m),
            child: _LineEditor(factory: factory, line: line),
          ),
        Text(l.servicesMain, style: context.theme.textTheme.labelLarge),
        const SizedBox(height: Gaps.s),
        Wrap(
          spacing: Gaps.s,
          runSpacing: Gaps.s,
          children: [
            for (final service in main)
              // A real button (chips are announced as checkboxes by some screen readers).
              OutlinedButton.icon(
                key: Key('add-service-${service.id}'),
                style: OutlinedButton.styleFrom(minimumSize: const Size(48, 44), shape: const StadiumBorder()),
                icon: const Icon(Icons.add_rounded, size: 18),
                label: Text('${service.name} · ${context.priceWithUnit(service.price!, service.unit)}'),
                onPressed: () => notifier.addService(service),
              ),
          ],
        ),
        if (!draft.hasMainService)
          Padding(
            padding: const EdgeInsets.only(top: Gaps.s),
            child: Text(l.needMainService, style: TextStyle(color: context.colors.onSurfaceVariant)),
          ),
        if (extras.isNotEmpty) ...[
          const SizedBox(height: Gaps.xl),
          Text(l.servicesExtra, style: context.theme.textTheme.labelLarge),
          for (final service in extras)
            CheckboxListTile(
              contentPadding: EdgeInsets.zero,
              value: draft.lines.any((line) => line.service.id == service.id),
              title: Text(service.name),
              subtitle: Text(context.priceWithUnit(service.price!, service.unit)),
              onChanged: (checked) {
                final existing = draft.lines.where((line) => line.service.id == service.id).firstOrNull;
                if (checked == true && existing == null) notifier.addService(service);
                if (checked != true && existing != null) notifier.removeLine(existing.key);
              },
            ),
        ],
        const SizedBox(height: Gaps.l),
        _EstimatePanel(factory: factory),
      ],
    );
  }
}

/// Sizes for one line. The area and amount shown come from the server's
/// estimate line, never from a local multiplication.
class _LineEditor extends ConsumerStatefulWidget {
  const _LineEditor({required this.factory, required this.line});

  final PublicFactory factory;
  final DraftLine line;

  @override
  ConsumerState<_LineEditor> createState() => _LineEditorState();
}

class _LineEditorState extends ConsumerState<_LineEditor> {
  late final _length = TextEditingController(text: widget.line.length);
  late final _width = TextEditingController(text: widget.line.width);

  @override
  void dispose() {
    _length.dispose();
    _width.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final line = widget.line;
    final notifier = ref.read(orderDraftProvider(widget.factory.id).notifier);
    final draft = ref.watch(orderDraftProvider(widget.factory.id));
    final estimate = ref.watch(draftEstimateProvider(EstimateQuery(widget.factory, draft))).value;
    final priced = _estimateLine(draft, estimate);
    final decimal = [FilteringTextInputFormatter.allow(RegExp(r'[0-9.,]')), LengthLimitingTextInputFormatter(6)];
    String? sideError(String text) => text.isEmpty || MeasurementInput.isSide(text) ? null : l.sizeInvalid;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(Gaps.l),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    line.service.name,
                    style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600),
                  ),
                ),
                IconButton(
                  tooltip: l.removeLine,
                  icon: const Icon(Icons.delete_outline_rounded),
                  onPressed: () => notifier.removeLine(line.key),
                ),
              ],
            ),
            if (line.service.unit == PricingUnit.sqm)
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: TextField(
                      key: Key('length-${line.key}'),
                      controller: _length,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      inputFormatters: decimal,
                      decoration: InputDecoration(
                        labelText: l.length,
                        suffixText: l.unitMetre,
                        errorText: sideError(line.length),
                      ),
                      onChanged: (v) => notifier.updateLine(line.key, length: v),
                    ),
                  ),
                  const Padding(padding: EdgeInsets.fromLTRB(Gaps.s, 16, Gaps.s, 0), child: Text('×')),
                  Expanded(
                    child: TextField(
                      key: Key('width-${line.key}'),
                      controller: _width,
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      inputFormatters: decimal,
                      decoration: InputDecoration(
                        labelText: l.width,
                        suffixText: l.unitMetre,
                        errorText: sideError(line.width),
                      ),
                      onChanged: (v) => notifier.updateLine(line.key, width: v),
                    ),
                  ),
                ],
              )
            else if (line.service.unit == PricingUnit.piece)
              _QuantityStepper(
                value: int.tryParse(line.quantity) ?? 1,
                onChanged: (v) => notifier.updateLine(line.key, quantity: '$v'),
              ),
            if (priced != null) ...[
              const SizedBox(height: Gaps.s),
              AmountRow(
                label: line.service.unit == PricingUnit.sqm
                    ? '${l.area}: ${trimDecimal(priced.quantity)} ${l.unitSqm}'
                    : context.priceWithUnit(priced.unitPrice, priced.unit),
                amount: context.money(priced.amount),
              ),
            ],
          ],
        ),
      ),
    );
  }

  /// The estimate line of this draft line (same position among the priced inputs).
  CalculationLine? _estimateLine(OrderDraft draft, CalculationBreakdown? estimate) {
    if (estimate == null || !widget.line.isComplete) return null;
    final index = draft.lines.where((l) => l.isComplete).toList().indexWhere((l) => l.key == widget.line.key);

    return index >= 0 && index < estimate.lines.length && estimate.lines[index].serviceId == widget.line.service.id
        ? estimate.lines[index]
        : null;
  }
}

class _QuantityStepper extends StatelessWidget {
  const _QuantityStepper({required this.value, required this.onChanged});

  final int value;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) => Row(
    children: [
      Text(context.l10n.quantity),
      const Spacer(),
      IconButton.outlined(
        tooltip: '−',
        onPressed: value > 1 ? () => onChanged(value - 1) : null,
        icon: const Icon(Icons.remove_rounded),
      ),
      SizedBox(
        width: 56,
        child: Text(
          '$value ${context.l10n.unitPiece}',
          textAlign: TextAlign.center,
          style: const TextStyle(fontWeight: FontWeight.w600),
        ),
      ),
      IconButton.outlined(
        tooltip: '+',
        onPressed: value < 999 ? () => onChanged(value + 1) : null,
        icon: const Icon(Icons.add_rounded),
      ),
    ],
  );
}

/// Live server estimate; the last result stays visible while recalculating.
class _EstimatePanel extends ConsumerStatefulWidget {
  const _EstimatePanel({required this.factory});

  final PublicFactory factory;

  @override
  ConsumerState<_EstimatePanel> createState() => _EstimatePanelState();
}

class _EstimatePanelState extends ConsumerState<_EstimatePanel> {
  CalculationBreakdown? _last;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final draft = ref.watch(orderDraftProvider(widget.factory.id));
    final value = ref.watch(draftEstimateProvider(EstimateQuery(widget.factory, draft)));
    if (value.hasValue) _last = value.value;
    final shown = value.hasValue ? value.value : _last;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(Gaps.l),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    l.estimateTitle,
                    style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                  ),
                ),
                if (value.isLoading) Text(l.estimateUpdating, style: TextStyle(color: context.colors.onSurfaceVariant)),
              ],
            ),
            const SizedBox(height: Gaps.s),
            if (value.hasError && !value.isLoading)
              Text(ErrorMessage.of(l, value.error!).text, style: TextStyle(color: context.colors.error))
            else if (shown == null && !value.isLoading)
              Text(l.estimateEmpty, style: TextStyle(color: context.colors.onSurfaceVariant))
            else if (shown != null)
              BreakdownView(breakdown: shown),
          ],
        ),
      ),
    );
  }
}

// ── Step 2: fulfilment & address ─────────────────────────────────────────

class _FulfilmentStep extends ConsumerWidget {
  const _FulfilmentStep({required this.factory});

  final PublicFactory factory;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final draft = ref.watch(orderDraftProvider(factory.id));
    final notifier = ref.read(orderDraftProvider(factory.id).notifier);
    final addresses = ref.watch(addressesProvider);
    final defaultId = addresses.value?.value.where((a) => a.isDefault).firstOrNull?.id;

    return ListView(
      padding: const EdgeInsets.all(Gaps.l),
      children: [
        Text(l.fulfilmentTitle, style: context.theme.textTheme.titleMedium),
        const SizedBox(height: Gaps.s),
        if (!factory.acceptsPickup && !factory.acceptsDelivery)
          Card(
            child: ListTile(leading: const Icon(Icons.info_outline_rounded), title: Text(l.fulfilmentNotOffered)),
          ),
        if (factory.acceptsPickup)
          SwitchListTile(
            key: const Key('pickup-switch'),
            contentPadding: EdgeInsets.zero,
            value: draft.pickup,
            title: Text(l.pickupOption),
            subtitle: Text(l.pickupOptionHint),
            secondary: const Icon(Icons.local_shipping_outlined),
            onChanged: (v) => notifier.setPickup(v, defaultAddressId: defaultId),
          ),
        if (draft.pickup)
          _AddressChoice(
            label: l.pickupAddress,
            selected: draft.pickupAddressId,
            onSelected: notifier.setPickupAddress,
          ),
        if (factory.acceptsDelivery)
          SwitchListTile(
            key: const Key('delivery-switch'),
            contentPadding: EdgeInsets.zero,
            value: draft.delivery,
            title: Text(l.deliveryOption),
            subtitle: Text(l.deliveryOptionHint),
            secondary: const Icon(Icons.delivery_dining_outlined),
            onChanged: (v) => notifier.setDelivery(v, defaultAddressId: defaultId),
          ),
        if (draft.delivery)
          _AddressChoice(
            label: l.deliveryAddress,
            selected: draft.deliveryAddressId,
            onSelected: notifier.setDeliveryAddress,
          ),
        if (!draft.pickup && !draft.delivery && (factory.acceptsPickup || factory.acceptsDelivery))
          Padding(
            padding: const EdgeInsets.only(top: Gaps.s),
            child: Text(l.selfDropoffLabel, style: TextStyle(color: context.colors.onSurfaceVariant)),
          ),
        if ((draft.pickup || draft.delivery) && factory.servicesOf(ServiceKind.delivery).isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: Gaps.m),
            child: Text(l.deliveryChargeNote, style: TextStyle(color: context.colors.onSurfaceVariant)),
          ),
      ],
    );
  }
}

class _AddressChoice extends ConsumerWidget {
  const _AddressChoice({required this.label, required this.selected, required this.onSelected});

  final String label;
  final int? selected;
  final ValueChanged<int> onSelected;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final value = ref.watch(addressesProvider);

    return Padding(
      padding: const EdgeInsets.only(left: Gaps.xl, bottom: Gaps.m),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(label, style: context.theme.textTheme.labelLarge),
          value.when(
            data: (loaded) => RadioGroup<int>(
              groupValue: selected,
              onChanged: (id) => id == null ? null : onSelected(id),
              child: Column(
                children: [
                  for (final a in loaded.value)
                    RadioListTile<int>(
                      contentPadding: EdgeInsets.zero,
                      value: a.id,
                      title: Text(a.title),
                      subtitle: Text(a.addressLine, maxLines: 2, overflow: TextOverflow.ellipsis),
                    ),
                ],
              ),
            ),
            loading: () => const Padding(padding: EdgeInsets.all(Gaps.s), child: LinearProgressIndicator()),
            error: (e, _) => TextButton(
              onPressed: () => ref.invalidate(addressesProvider),
              child: Text(ErrorMessage.of(l, e).title),
            ),
          ),
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton.icon(
              icon: const Icon(Icons.add_location_alt_outlined),
              label: Text(l.addAddress),
              onPressed: () async {
                final created = await context.push<CustomerAddress>(Routes.addressNew);
                ref.invalidate(addressesProvider);
                if (created != null) onSelected(created.id);
              },
            ),
          ),
        ],
      ),
    );
  }
}

// ── Step 3: review ───────────────────────────────────────────────────────

class _ReviewStep extends ConsumerStatefulWidget {
  const _ReviewStep({required this.factory, required this.error});

  final PublicFactory factory;
  final ErrorMessage? error;

  @override
  ConsumerState<_ReviewStep> createState() => _ReviewStepState();
}

class _ReviewStepState extends ConsumerState<_ReviewStep> {
  late final _note = TextEditingController(text: ref.read(orderDraftProvider(widget.factory.id)).note);

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final draft = ref.watch(orderDraftProvider(widget.factory.id));
    final addresses = ref.watch(addressesProvider).value?.value ?? const <CustomerAddress>[];
    String addressTitle(int? id) =>
        addresses.where((a) => a.id == id).map((a) => '${a.title} — ${a.addressLine}').firstOrNull ?? '—';

    return ListView(
      padding: const EdgeInsets.all(Gaps.l),
      children: [
        if (widget.error != null)
          Card(
            color: context.colors.errorContainer,
            child: ListTile(
              key: const Key('place-error'),
              leading: Icon(Icons.error_outline_rounded, color: context.colors.onErrorContainer),
              title: Text(widget.error!.title, style: TextStyle(color: context.colors.onErrorContainer)),
              subtitle: widget.error!.detail == null
                  ? null
                  : Text(widget.error!.detail!, style: TextStyle(color: context.colors.onErrorContainer)),
            ),
          ),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(Gaps.l),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  widget.factory.displayName,
                  style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: Gaps.s),
                if (!draft.pickup && !draft.delivery) Text(l.selfDropoffLabel),
                if (draft.pickup) Text('${l.pickupAddress}: ${addressTitle(draft.pickupAddressId)}'),
                if (draft.delivery) Text('${l.deliveryAddress}: ${addressTitle(draft.deliveryAddressId)}'),
              ],
            ),
          ),
        ),
        const SizedBox(height: Gaps.m),
        _EstimatePanel(factory: widget.factory),
        const SizedBox(height: Gaps.m),
        TextField(
          key: const Key('order-note'),
          controller: _note,
          maxLength: 1000,
          minLines: 2,
          maxLines: 4,
          decoration: InputDecoration(labelText: l.noteToFactory),
          onChanged: ref.read(orderDraftProvider(widget.factory.id).notifier).setNote,
        ),
      ],
    );
  }
}
