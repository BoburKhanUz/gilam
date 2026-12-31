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
import '../../../shared/widgets/brand.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/surfaces.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/labeled_field.dart';
import '../../../shared/widgets/page_bar.dart';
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

  /// The last estimate stays in sight while a new one is on its way.
  CalculationBreakdown? _estimate;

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

  /// The draft lives only while the wizard is open: anything chosen would be lost.
  bool _hasProgress(OrderDraft draft) => _step > 0 || draft.lines.isNotEmpty;

  /// Close (×) and back from the first step: ask first when something
  /// would be lost (Q1).
  Future<void> _close(OrderDraft draft) async {
    if (_placing) return;
    if (_hasProgress(draft)) {
      final l = context.l10n;
      final leave = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: Text(l.wizardLeaveTitle),
          content: Text(l.wizardLeaveMessage),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context, false), child: Text(l.wizardStay)),
            FilledButton(onPressed: () => Navigator.pop(context, true), child: Text(l.wizardLeave)),
          ],
        ),
      );
      if (leave != true) return;
    }
    if (!mounted) return;
    context.canPop() ? context.pop() : context.go(Routes.factory(widget.factoryId));
  }

  /// System back: one step back, and only from the first step out.
  void _back(OrderDraft draft) {
    if (_placing) return;
    if (_step > 0) {
      setState(() => _step--);
    } else {
      _close(draft);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final factoryValue = ref.watch(factoryDetailProvider(widget.factoryId));
    // Watched here (this widget's build), not inside AsyncBody's callback.
    final draft = ref.watch(orderDraftProvider(widget.factoryId));
    final company = factoryValue.value;
    final estimate = company == null
        ? const AsyncData<CalculationBreakdown?>(null)
        : ref.watch(draftEstimateProvider(EstimateQuery(company, draft)));
    if (estimate.hasValue) _estimate = estimate.value;
    final step = [l.stepServices, l.stepFulfilment, l.stepReview][_step];
    final stepStyle = context.theme.textTheme.bodySmall?.copyWith(
      color: context.theme.brightness == Brightness.light ? context.colors.primary : context.colors.onSurface,
      fontWeight: FontWeight.w600,
    );

    return PopScope(
      canPop: !_placing && !_hasProgress(draft),
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _back(draft);
      },
      child: Scaffold(
        appBar: PageBar(
          // Always a way out, also when the wizard was opened by a link.
          leading: _step == 0
              ? IconButton(
                  tooltip: l.closeWizard,
                  icon: const LineIcon(Icons.close_rounded, size: 22),
                  onPressed: () => _close(draft),
                )
              : BackButton(onPressed: () => _back(draft)),
          title: l.wizardTitle,
          subtitle: company?.displayName,
          actions: [
            if (company?.acceptsOrders ?? false)
              Semantics(
                label: '${_step + 1}/3 $step',
                excludeSemantics: true,
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text('${_step + 1}/3', style: stepStyle),
                    Text(' · ', style: stepStyle),
                    Text(step, style: stepStyle),
                  ],
                ),
              ),
          ],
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
                _Progress(step: _step),
                Expanded(
                  child: switch (_step) {
                    0 => _ServicesStep(factory: factory, value: estimate, shown: _estimate),
                    1 => _FulfilmentStep(factory: factory),
                    _ => _ReviewStep(factory: factory, value: estimate, shown: _estimate, error: _placeError),
                  },
                ),
                // The actions stay on a bar of their own above the scrolling step.
                ActionBar(
                  child: _step == 0
                      ? _TotalAndNext(
                          total: _estimate?.total,
                          onNext: draft.servicesReady ? () => setState(() => _step++) : null,
                        )
                      : Row(
                          children: [
                            Expanded(
                              child: OutlinedButton(
                                style: OutlinedButton.styleFrom(
                                  padding: const EdgeInsets.symmetric(horizontal: Gaps.s),
                                ),
                                onPressed: _placing ? null : () => setState(() => _step--),
                                child: FittedBox(fit: BoxFit.scaleDown, child: Text(l.back)),
                              ),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              flex: 2,
                              child: _step == 1
                                  ? FilledButton(
                                      key: const Key('wizard-next'),
                                      onPressed: draft.addressesReady ? () => setState(() => _step++) : null,
                                      child: Text(l.continueAction),
                                    )
                                  : BusyButton(
                                      label: l.placeOrder,
                                      icon: Icons.check_rounded,
                                      busy: _placing,
                                      onPressed: () => _place(factory, draft),
                                    ),
                            ),
                          ],
                        ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// How far the order is; the step itself is named in the title bar.
class _Progress extends StatelessWidget {
  const _Progress({required this.step});

  final int step;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(Gaps.page, 2, Gaps.page, 0),
    child: Row(
      children: [
        for (var i = 0; i < 3; i++) ...[
          if (i > 0) const SizedBox(width: 6),
          Expanded(
            child: Container(
              height: 6,
              decoration: BoxDecoration(
                color: i <= step ? context.colors.primary : context.colors.outlineVariant,
                borderRadius: BorderRadius.circular(3),
              ),
            ),
          ),
        ],
      ],
    ),
  );
}

/// The first step's bar: what the order comes to and the way on.
class _TotalAndNext extends StatelessWidget {
  const _TotalAndNext({required this.total, required this.onNext});

  final int? total;
  final VoidCallback? onNext;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final text = context.theme.textTheme;
    final price = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(l.estimatedPrice, style: text.bodySmall?.copyWith(fontSize: 12, color: context.colors.onSurfaceVariant)),
        FittedBox(
          fit: BoxFit.scaleDown,
          child: Text(
            total == null ? '—' : context.money(total!),
            style: text.titleLarge?.copyWith(
              fontSize: 21,
              height: 1.35,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ),
      ],
    );
    final next = FilledButton(
      key: const Key('wizard-next'),
      style: FilledButton.styleFrom(
        minimumSize: const Size(48, 52),
        padding: const EdgeInsets.symmetric(horizontal: 22),
      ),
      onPressed: onNext,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Flexible(child: Text(l.continueAction, maxLines: 1, overflow: TextOverflow.ellipsis)),
          const SizedBox(width: Gaps.s),
          const LineIcon(Icons.chevron_right_rounded, size: 18, stroke: 2.2),
        ],
      ),
    );

    // Enlarged text needs a line for each.
    if (MediaQuery.textScalerOf(context).scale(16) > 20) {
      return Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          price,
          const SizedBox(height: Gaps.s),
          next,
        ],
      );
    }

    return Row(
      children: [
        Expanded(child: price),
        const SizedBox(width: Gaps.m),
        next,
      ],
    );
  }
}

/// The company's price in short: `12 000 soʻm/m²`.
String _shortPrice(BuildContext context, FactoryService service) =>
    context.priceWithUnit(service.price!, service.unit).replaceAll(' / ', '/');

// ── Step 1: services & sizes ─────────────────────────────────────────────

class _ServicesStep extends ConsumerWidget {
  const _ServicesStep({required this.factory, required this.value, required this.shown});

  final PublicFactory factory;
  final AsyncValue<CalculationBreakdown?> value;
  final CalculationBreakdown? shown;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final draft = ref.watch(orderDraftProvider(factory.id));
    final notifier = ref.read(orderDraftProvider(factory.id).notifier);
    final main = factory.servicesOf(ServiceKind.main);
    final extras = factory.servicesOf(ServiceKind.additional);

    return ListView(
      padding: const EdgeInsets.fromLTRB(Gaps.page, 14, Gaps.page, Gaps.page),
      children: [
        for (final line in draft.lines.where((l) => l.service.kind == ServiceKind.main))
          Padding(
            padding: const EdgeInsets.only(bottom: 14),
            child: _LineEditor(factory: factory, line: line),
          ),
        Semantics(
          header: true,
          child: Text(
            draft.hasMainService ? l.addMore : l.servicesMain,
            style: context.theme.textTheme.bodySmall?.copyWith(
              color: context.colors.onSurfaceVariant,
              fontWeight: FontWeight.w600,
            ),
          ),
        ),
        const SizedBox(height: Gaps.s),
        Wrap(
          spacing: Gaps.s,
          runSpacing: Gaps.s,
          children: [
            for (final service in main)
              // A real button (chips are announced as checkboxes by some screen readers).
              OutlinedButton(
                key: Key('add-service-${service.id}'),
                style: OutlinedButton.styleFrom(
                  minimumSize: const Size(48, 44),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                  backgroundColor: context.colors.surface,
                  textStyle: context.theme.textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w500),
                  shape: const StadiumBorder(),
                ),
                onPressed: () => notifier.addService(service),
                child: Text('+ ${service.name} · ${_shortPrice(context, service)}'),
              ),
          ],
        ),
        if (!draft.hasMainService)
          Padding(
            padding: const EdgeInsets.only(top: Gaps.s),
            child: Text(
              l.needMainService,
              style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
            ),
          ),
        for (final service in extras) ...[
          const SizedBox(height: 14),
          _ExtraService(
            service: service,
            chosen: draft.lines.any((line) => line.service.id == service.id),
            onChanged: (chosen) {
              final existing = draft.lines.where((line) => line.service.id == service.id).firstOrNull;
              if (chosen && existing == null) notifier.addService(service);
              if (!chosen && existing != null) notifier.removeLine(existing.key);
            },
          ),
        ],
        const SizedBox(height: 14),
        _EstimatePanel(value: value, shown: shown, detailed: true),
      ],
    );
  }
}

class _ExtraService extends StatelessWidget {
  const _ExtraService({required this.service, required this.chosen, required this.onChanged});

  final FactoryService service;
  final bool chosen;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    shape: RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(Radii.panel),
      side: BorderSide(color: context.colors.outlineVariant),
    ),
    child: Semantics(
      container: true,
      checked: chosen,
      child: InkWell(
        onTap: () => onChanged(!chosen),
        child: Container(
          constraints: const BoxConstraints(minHeight: 58),
          padding: const EdgeInsets.symmetric(horizontal: Gaps.l, vertical: Gaps.s),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Text(service.name, style: context.theme.textTheme.titleSmall),
                    Text(
                      context.l10n.extraService(context.priceWithUnit(service.price!, service.unit)),
                      style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: Gaps.m),
              Padding(
                padding: const EdgeInsets.only(right: 3),
                child: CheckMark(checked: chosen),
              ),
            ],
          ),
        ),
      ),
    ),
  );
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
    final text = context.theme.textTheme;

    Widget side(
      String label,
      String id,
      TextEditingController controller,
      String value,
      ValueChanged<String> onChanged,
    ) {
      OutlineInputBorder edge(Color color, double width) => OutlineInputBorder(
        borderRadius: BorderRadius.circular(Radii.segment),
        borderSide: BorderSide(color: color, width: width),
      );

      return LabeledField(
        small: true,
        label: '$label, ${l.unitMetre}',
        child: TextField(
          key: Key('$id-${line.key}'),
          controller: controller,
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          inputFormatters: decimal,
          style: text.titleSmall?.copyWith(fontSize: 17, height: 1.2),
          decoration: InputDecoration(
            isDense: true,
            contentPadding: const EdgeInsets.symmetric(horizontal: Gaps.s, vertical: 14),
            enabledBorder: edge(AppTheme.fieldEdge(context.colors), 1),
            focusedBorder: edge(context.colors.primary, 2),
            errorText: sideError(value),
            errorMaxLines: 3,
          ),
          onChanged: onChanged,
        ),
      );
    }

    return PanelCard(
      padding: const EdgeInsets.fromLTRB(Gaps.l, 5, Gaps.l, Gaps.l),
      gap: 0,
      children: [
        Row(
          children: [
            Expanded(child: Text(line.service.name, style: text.titleSmall?.copyWith(fontSize: 16))),
            // Its box reaches the card's padding, so the bin lines up with the fields.
            Transform.translate(
              offset: const Offset(10, 0),
              child: IconButton(
                tooltip: l.removeLine,
                style: IconButton.styleFrom(
                  minimumSize: const Size.square(44),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
                icon: LineIcon(Icons.delete_outline_rounded, size: 20, color: context.colors.onSurfaceVariant),
                onPressed: () => notifier.removeLine(line.key),
              ),
            ),
          ],
        ),
        if (line.service.unit == PricingUnit.sqm) ...[
          const SizedBox(height: 2),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              CarpetShape(length: line.length, width: line.width),
              const SizedBox(width: Gaps.m),
              Expanded(
                child: side(l.length, 'length', _length, line.length, (v) => notifier.updateLine(line.key, length: v)),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: side(l.width, 'width', _width, line.width, (v) => notifier.updateLine(line.key, width: v)),
              ),
            ],
          ),
        ] else if (line.service.unit == PricingUnit.piece)
          _QuantityStepper(
            value: int.tryParse(line.quantity) ?? 1,
            onChanged: (v) => notifier.updateLine(line.key, quantity: '$v'),
          ),
        if (priced != null) ...[
          const SizedBox(height: Gaps.m),
          Divider(color: AppTheme.hairline(context.colors)),
          const SizedBox(height: Gaps.m),
          Row(
            children: [
              Expanded(
                child: line.service.unit == PricingUnit.sqm
                    ? Text.rich(
                        TextSpan(
                          text: '${l.area}: ',
                          style: text.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
                          children: [
                            TextSpan(
                              text: '${trimDecimal(priced.quantity)} ${l.unitSqm}',
                              style: TextStyle(color: context.colors.onSurface, fontWeight: FontWeight.w600),
                            ),
                          ],
                        ),
                      )
                    : Text(
                        context.priceWithUnit(priced.unitPrice, priced.unit),
                        style: text.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
                      ),
              ),
              const SizedBox(width: Gaps.m),
              FittedAmount(
                context.money(priced.amount),
                style: text.titleSmall?.copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
              ),
            ],
          ),
        ],
      ],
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
      Expanded(child: Text(context.l10n.quantity, style: context.theme.textTheme.bodyMedium)),
      IconButton.outlined(
        tooltip: '−',
        onPressed: value > 1 ? () => onChanged(value - 1) : null,
        icon: const LineIcon(Icons.remove_rounded, size: 20),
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
        icon: const LineIcon(Icons.add_rounded, size: 20),
      ),
    ],
  );
}

/// The live server estimate; [shown] is the last one that arrived.
class _EstimatePanel extends StatelessWidget {
  const _EstimatePanel({required this.value, required this.shown, this.detailed = false});

  final AsyncValue<CalculationBreakdown?> value;
  final CalculationBreakdown? shown;

  /// Line by line, without the total (it is on the bar below).
  final bool detailed;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final quiet = context.theme.textTheme.bodyMedium?.copyWith(fontSize: 14, color: AppTheme.quiet(context.colors));

    return PanelCard(
      color: context.colors.primaryContainer,
      radius: detailed ? Radii.panel : Radii.container,
      padding: detailed ? const EdgeInsets.symmetric(horizontal: Gaps.l, vertical: 14) : const EdgeInsets.all(Gaps.l),
      gap: detailed ? 8 : 10,
      children: [
        // The note moves below the heading when both do not fit.
        Wrap(
          alignment: WrapAlignment.spaceBetween,
          spacing: Gaps.s,
          children: [
            Semantics(
              header: true,
              child: Text(
                l.estimateTitle,
                style: context.theme.textTheme.titleMedium?.copyWith(fontSize: detailed ? 15 : 17),
              ),
            ),
            if (value.isLoading) Text(l.estimateUpdating, style: quiet),
          ],
        ),
        if (value.hasError && !value.isLoading)
          Text(ErrorMessage.of(l, value.error!).text, style: quiet?.copyWith(color: context.colors.error))
        else if (shown == null && !value.isLoading)
          Text(l.estimateEmpty, style: quiet)
        else if (shown != null)
          BreakdownView(breakdown: shown!, byLine: detailed, showTotal: !detailed),
      ],
    );
  }
}

// ── Step 2: fulfilment & address ─────────────────────────────────────────

class _FulfilmentStep extends ConsumerStatefulWidget {
  const _FulfilmentStep({required this.factory});

  final PublicFactory factory;

  @override
  ConsumerState<_FulfilmentStep> createState() => _FulfilmentStepState();
}

class _FulfilmentStepState extends ConsumerState<_FulfilmentStep> {
  late final _note = TextEditingController(text: ref.read(orderDraftProvider(widget.factory.id)).note);

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final factory = widget.factory;
    final draft = ref.watch(orderDraftProvider(factory.id));
    final notifier = ref.read(orderDraftProvider(factory.id).notifier);
    final addresses = ref.watch(addressesProvider);
    final defaultId = addresses.value?.value.where((a) => a.isDefault).firstOrNull?.id;
    final offered = factory.acceptsPickup || factory.acceptsDelivery;

    return ListView(
      padding: const EdgeInsets.fromLTRB(Gaps.page, 14, Gaps.page, Gaps.page),
      children: [
        Semantics(header: true, child: Text(l.fulfilmentTitle, style: context.theme.textTheme.titleMedium)),
        const SizedBox(height: 14),
        // Each option and, once on, its address in one card.
        if (factory.acceptsPickup) ...[
          _Option(
            switchKey: const Key('pickup-switch'),
            icon: Icons.home_outlined,
            title: l.pickupOption,
            hint: l.pickupOptionHint,
            chosen: draft.pickup,
            onChanged: (v) => notifier.setPickup(v, defaultAddressId: defaultId),
            address: _AddressBox(
              label: l.pickupAddress,
              selected: draft.pickupAddressId,
              onSelected: notifier.setPickupAddress,
            ),
          ),
          const SizedBox(height: 14),
        ],
        if (factory.acceptsDelivery) ...[
          _Option(
            switchKey: const Key('delivery-switch'),
            icon: Icons.local_shipping_outlined,
            title: l.deliveryOption,
            hint: l.deliveryOptionHint,
            chosen: draft.delivery,
            onChanged: (v) => notifier.setDelivery(v, defaultAddressId: defaultId),
            address: _AddressBox(
              label: l.deliveryAddress,
              selected: draft.deliveryAddressId,
              onSelected: notifier.setDeliveryAddress,
            ),
          ),
          const SizedBox(height: 14),
        ],
        if (!offered) ...[_Hint(l.fulfilmentNotOffered), const SizedBox(height: 14)],
        if (offered && !draft.pickup && !draft.delivery) ...[
          Text(
            l.selfDropoffLabel,
            style: context.theme.textTheme.bodyMedium?.copyWith(fontSize: 14, color: context.colors.onSurfaceVariant),
          ),
          const SizedBox(height: 14),
        ],
        LabeledField(
          label: l.noteToFactory,
          child: TextField(
            key: const Key('order-note'),
            controller: _note,
            maxLength: 1000,
            minLines: 3,
            maxLines: 5,
            textCapitalization: TextCapitalization.sentences,
            decoration: const InputDecoration(
              counterText: '',
              contentPadding: EdgeInsets.symmetric(horizontal: 10, vertical: 10),
            ),
            onChanged: notifier.setNote,
          ),
        ),
        if ((draft.pickup || draft.delivery) && factory.servicesOf(ServiceKind.delivery).isNotEmpty) ...[
          const SizedBox(height: 14),
          _Hint(l.deliveryChargeNote),
        ],
      ],
    );
  }
}

class _Hint extends StatelessWidget {
  const _Hint(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      LineIcon(Icons.info_outline_rounded, size: 18, color: context.colors.onSurfaceVariant),
      const SizedBox(width: Gaps.s),
      Expanded(
        child: Text(text, style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant)),
      ),
    ],
  );
}

class _Option extends StatelessWidget {
  const _Option({
    required this.switchKey,
    required this.icon,
    required this.title,
    required this.hint,
    required this.chosen,
    required this.onChanged,
    required this.address,
  });

  final Key switchKey;
  final IconData icon;
  final String title;
  final String hint;
  final bool chosen;
  final ValueChanged<bool> onChanged;
  final Widget address;

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Semantics(
          container: true,
          checked: chosen,
          child: InkWell(
            key: switchKey,
            onTap: () => onChanged(!chosen),
            child: Padding(
              padding: EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, chosen ? Gaps.m : Gaps.l),
              child: Row(
                children: [
                  IconTile(icon),
                  const SizedBox(width: Gaps.m),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(title, style: context.theme.textTheme.titleSmall?.copyWith(fontSize: 16)),
                        Text(
                          hint,
                          style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: Gaps.m),
                  Padding(
                    padding: const EdgeInsets.only(right: 3),
                    child: CheckMark(checked: chosen),
                  ),
                ],
              ),
            ),
          ),
        ),
        if (chosen) Padding(padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.l), child: address),
      ],
    ),
  );
}

/// The chosen address; a tap opens the address book.
class _AddressBox extends ConsumerWidget {
  const _AddressBox({required this.label, required this.selected, required this.onSelected});

  final String label;
  final int? selected;
  final ValueChanged<int> onSelected;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final book = ref.watch(addressesProvider);
    final address = book.value?.value.where((a) => a.id == selected).firstOrNull;
    final link = context.theme.brightness == Brightness.light ? context.colors.primary : context.colors.onSurface;

    return Material(
      color: context.theme.scaffoldBackgroundColor,
      borderRadius: BorderRadius.circular(Radii.field),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () async {
          final id = await _chooseAddress(context, selected: selected);
          if (id != null) onSelected(id);
        },
        child: Container(
          constraints: const BoxConstraints(minHeight: 52),
          padding: const EdgeInsets.symmetric(horizontal: Gaps.m, vertical: Gaps.s),
          child: Row(
            children: [
              Expanded(
                child: FactRow(label: label, text: address == null ? l.chooseAddress : addressInShort(address)),
              ),
              const SizedBox(width: 10),
              Text(l.choose, style: context.theme.textTheme.labelLarge?.copyWith(color: link)),
            ],
          ),
        ),
      ),
    );
  }
}

/// `Uy · Chilonzor 12-45`.
String addressInShort(CustomerAddress address) => [address.title, address.addressLine].join(' · ');

/// The address book as a sheet; a new address can be added from it.
Future<int?> _chooseAddress(BuildContext context, {required int? selected}) => showModalBottomSheet<int>(
  context: context,
  useRootNavigator: true,
  isScrollControlled: true,
  useSafeArea: true,
  showDragHandle: true,
  builder: (_) => _AddressSheet(selected: selected),
);

class _AddressSheet extends ConsumerWidget {
  const _AddressSheet({required this.selected});

  final int? selected;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final value = ref.watch(addressesProvider);

    return SafeArea(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.page, 0, Gaps.page, Gaps.s),
            child: Semantics(header: true, child: Text(l.chooseAddress, style: context.theme.textTheme.titleLarge)),
          ),
          Flexible(
            child: value.when(
              data: (loaded) => loaded.value.isEmpty
                  ? Padding(
                      padding: const EdgeInsets.symmetric(horizontal: Gaps.page, vertical: Gaps.s),
                      child: Text(l.noAddressesHint, style: context.theme.textTheme.bodyMedium),
                    )
                  : RadioGroup<int>(
                      groupValue: selected,
                      onChanged: (id) => Navigator.of(context).pop(id),
                      child: ListView(
                        shrinkWrap: true,
                        children: [
                          for (final a in loaded.value)
                            RadioListTile<int>(
                              contentPadding: const EdgeInsets.symmetric(horizontal: Gaps.page),
                              toggleable: true,
                              value: a.id,
                              title: Text(a.title),
                              subtitle: Text(a.addressLine, maxLines: 2, overflow: TextOverflow.ellipsis),
                            ),
                        ],
                      ),
                    ),
              loading: () => const Padding(padding: EdgeInsets.all(Gaps.page), child: LinearProgressIndicator()),
              error: (e, _) => TextButton(
                onPressed: () => ref.invalidate(addressesProvider),
                child: Text(ErrorMessage.of(l, e).title),
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.page, Gaps.s, Gaps.page, Gaps.page),
            child: FilledButton.tonalIcon(
              icon: const LineIcon(Icons.add_rounded, size: 20),
              label: Text(l.addAddress),
              onPressed: () async {
                final created = await context.push<CustomerAddress>(Routes.addressNew);
                ref.invalidate(addressesProvider);
                if (created != null && context.mounted) Navigator.of(context).pop(created.id);
              },
            ),
          ),
        ],
      ),
    );
  }
}

// ── Step 3: review ───────────────────────────────────────────────────────

class _ReviewStep extends ConsumerWidget {
  const _ReviewStep({required this.factory, required this.value, required this.shown, required this.error});

  final PublicFactory factory;
  final AsyncValue<CalculationBreakdown?> value;
  final CalculationBreakdown? shown;
  final ErrorMessage? error;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final text = context.theme.textTheme;
    final draft = ref.watch(orderDraftProvider(factory.id));
    final book = ref.watch(addressesProvider).value?.value ?? const <CustomerAddress>[];
    String address(int? id) => book.where((a) => a.id == id).map(addressInShort).firstOrNull ?? '—';
    final muted = text.bodySmall?.copyWith(color: context.colors.onSurfaceVariant);
    final lines = [...?shown?.lines.where((line) => line.kind != ServiceKind.delivery)];

    return ListView(
      padding: const EdgeInsets.fromLTRB(Gaps.page, 14, Gaps.page, Gaps.page),
      children: [
        if (error != null) ...[
          Card(
            color: context.colors.errorContainer,
            child: ListTile(
              key: const Key('place-error'),
              leading: LineIcon(Icons.error_outline_rounded, color: context.colors.onErrorContainer),
              title: Text(error!.title, style: TextStyle(color: context.colors.onErrorContainer)),
              subtitle: error!.detail == null
                  ? null
                  : Text(error!.detail!, style: TextStyle(color: context.colors.onErrorContainer)),
            ),
          ),
          const SizedBox(height: 14),
        ],
        PanelCard(
          padding: const EdgeInsets.symmetric(horizontal: Gaps.l, vertical: 14),
          children: [
            Row(
              children: [
                const IconTile(Icons.storefront_outlined),
                const SizedBox(width: Gaps.m),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(factory.displayName, style: text.titleSmall?.copyWith(fontSize: 16)),
                      if (factory.fullAddress.isNotEmpty) Text(factory.fullAddress, style: muted),
                    ],
                  ),
                ),
              ],
            ),
          ],
        ),
        if (lines.isNotEmpty) ...[
          const SizedBox(height: 14),
          PanelCard(
            title: l.stepServices,
            children: [
              for (final line in lines)
                AmountRow(
                  padding: EdgeInsets.zero,
                  label: line.serviceName,
                  amount: context.money(line.amount),
                  caption: line.unit == PricingUnit.fixed
                      ? null
                      : [
                          if (line.length != null && line.width != null)
                            '${line.length} × ${line.width} ${l.unitMetre}',
                          ?lineFormula(context, line),
                        ].join(' · '),
                ),
            ],
          ),
        ],
        const SizedBox(height: 14),
        PanelCard(
          children: [
            if (!draft.pickup && !draft.delivery)
              Row(
                children: [
                  LineIcon(Icons.storefront_outlined, size: 20, color: context.colors.primary),
                  const SizedBox(width: 10),
                  Expanded(child: Text(l.selfDropoffLabel, style: text.bodyMedium)),
                ],
              ),
            if (draft.pickup) FactRow(label: l.pickupAddress, text: address(draft.pickupAddressId)),
            if (draft.pickup && draft.delivery) Divider(color: AppTheme.hairline(context.colors)),
            if (draft.delivery) FactRow(label: l.deliveryAddress, text: address(draft.deliveryAddressId)),
          ],
        ),
        if (draft.note.trim().isNotEmpty) ...[
          const SizedBox(height: 14),
          PanelCard(
            children: [FactRow(icon: Icons.edit_outlined, label: l.yourNote, text: draft.note.trim())],
          ),
        ],
        const SizedBox(height: 14),
        _EstimatePanel(value: value, shown: shown),
      ],
    );
  }
}
