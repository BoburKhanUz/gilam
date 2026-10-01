import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/network/idempotency.dart';
import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/errors/error_messages.dart';
import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/models/decimal.dart';
import '../../../shared/models/enums.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/order_providers.dart';
import '../data/order_models.dart';
import '../data/order_repository.dart';
import 'order_sheets.dart';
import 'workflow_indicator.dart';

/// One order, staff view. Always loaded live; the buttons are exactly the
/// server's `staff_actions` for this member (no local workflow rules).
class OrderDetailScreen extends ConsumerStatefulWidget {
  const OrderDetailScreen({super.key, required this.orderId});

  final int orderId;

  @override
  ConsumerState<OrderDetailScreen> createState() => _OrderDetailScreenState();
}

class _OrderDetailScreenState extends ConsumerState<OrderDetailScreen> {
  var _busy = false;

  /// One key per payment being recorded: re-entering the same payment after
  /// a timeout reuses it, so it is never recorded twice (Phase 15).
  final _payment = IdempotentSubmission();

  /// One mutation at a time; the server's answer replaces the order.
  Future<void> _run(
    Future<OrderDetail> Function(OrderRepository r) action,
    String done, {
    ErrorContext errorContext = ErrorContext.general,
  }) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await ref.read(orderDetailProvider(widget.orderId).notifier).run(action);
      if (mounted) context.showMessage(done);
    } on Object catch (e) {
      if (!mounted) return;
      context.showError(e, context: errorContext);
      if (e is ApiException && e.kind == ApiErrorKind.forbidden) {
        // Permissions may have changed: reload them and the order's actions.
        await ref.read(sessionProvider.notifier).refreshContext();
        ref.invalidate(orderDetailProvider(widget.orderId));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _reject() async {
    final l = context.l10n;
    final reason = await showReasonSheet(context, title: l.rejectOrder, confirmLabel: l.reject);
    if (reason != null) await _run((r) => r.reject(widget.orderId, reason), l.orderRejected);
  }

  Future<void> _cancel() async {
    final l = context.l10n;
    final reason = await showReasonSheet(context, title: l.cancelOrder, confirmLabel: l.cancelOrder);
    if (reason != null) await _run((r) => r.cancel(widget.orderId, reason), l.orderCancelled);
  }

  Future<void> _measure(OrderItem item) async {
    final input = await showMeasurementSheet(context, item);
    if (input == null || !mounted) return;
    await _run(
      (r) => r.measure(widget.orderId, item.id, length: input.length, width: input.width, quantity: input.quantity),
      context.l10n.measurementSaved,
    );
  }

  Future<void> _pay(OrderDetail order) async {
    final input = await showPaymentSheet(context, remaining: order.payment.remainingAmount);
    if (input == null || !mounted) return;
    await _run(
      (r) => r.recordPayment(
        widget.orderId,
        amount: input.amount,
        method: input.method,
        reference: input.reference,
        submission: _payment,
      ),
      context.l10n.paymentRecorded,
      errorContext: ErrorContext.idempotentWrite,
    );
  }

  Future<void> _refund(OrderDetail order) async {
    final max = order.actions.refundMax;
    if (max == null) return;
    final input = await showRefundSheet(context, max: max);
    if (input == null || !mounted) return;
    final l = context.l10n;
    await _confirm(
      l.refundConfirmTitle,
      l.refundConfirmMessage(context.money(input.amount), context.methodLabel(input.method)),
      l.refund,
      () => _run(
        (r) => r.refund(
          widget.orderId,
          amount: input.amount,
          method: input.method,
          reference: input.reference,
          notes: input.notes,
        ),
        l.refundRecorded,
      ),
    );
  }

  Future<void> _discount(OrderDetail order) async {
    final input = await showDiscountSheet(context, type: order.discountType, value: order.discountValue);
    if (input == null || !mounted) return;
    await _run((r) => r.setDiscount(widget.orderId, type: input.type, value: input.value), context.l10n.saved);
  }

  Future<void> _addItem() async {
    final line = await showAddItemSheet(context);
    if (line == null || !mounted) return;
    await _run((r) => r.addItem(widget.orderId, line), context.l10n.itemAdded);
  }

  Future<void> _note(OrderDetail order) async {
    final note = await showNoteSheet(context, order.internalNote);
    if (note == null || !mounted) return;
    await _run((r) => r.setInternalNote(widget.orderId, note), context.l10n.saved);
  }

  Future<void> _confirm(String title, String message, String action, Future<void> Function() run) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(title),
        content: Text(message),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: Text(context.l10n.back)),
          FilledButton(onPressed: () => Navigator.of(context).pop(true), child: Text(action)),
        ],
      ),
    );
    if (ok == true) await run();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final order = ref.watch(orderDetailProvider(widget.orderId));

    return Scaffold(
      appBar: AppBar(
        title: Text(l.order),
        actions: [
          if (order.value != null)
            IconButton(
              tooltip: l.copyNumber,
              icon: const Icon(Icons.copy_rounded),
              onPressed: () {
                Clipboard.setData(ClipboardData(text: order.value!.orderNumber));
                context.showMessage(l.copied);
              },
            ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(orderDetailProvider(widget.orderId));
          ref.invalidate(orderPaymentsProvider(widget.orderId));
          await ref.read(orderDetailProvider(widget.orderId).future);
        },
        child: AsyncBody(
          value: order,
          onRetry: () => ref.invalidate(orderDetailProvider(widget.orderId)),
          data: (o) => AbsorbPointer(absorbing: _busy, child: _body(o)),
        ),
      ),
    );
  }

  Widget _body(OrderDetail o) {
    final l = context.l10n;
    final a = o.actions;
    final org = ref.watch(orgContextProvider);

    return ListView(
      padding: const EdgeInsets.only(bottom: Gaps.xxl),
      children: [
        if (_busy) const LinearProgressIndicator(),
        _Header(order: o),
        if (o.status == OrderStatus.cancelled || o.status == OrderStatus.rejected)
          _Banner(
            icon: Icons.block_rounded,
            color: context.colors.errorContainer,
            text: '${context.statusLabel(o.status)}${o.cancellationReason == null ? '' : ': ${o.cancellationReason}'}',
          )
        else
          WorkflowIndicator(order: o),
        if (o.awaitingFinalConfirmation)
          _Banner(
            icon: Icons.hourglass_top_rounded,
            color: AppColors.attention.withValues(alpha: 0.12),
            text: l.awaitingCustomerHint,
          ),
        if (a.any) _Actions(order: o, busy: _busy, state: this),
        if (!a.any && !o.status.isClosed)
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
            child: Text(l.noActionsForYou, style: TextStyle(color: context.colors.onSurfaceVariant)),
          ),
        if (o.isFinallyPriced) _FinalPrice(order: o),
        SectionTitle(l.customer),
        _CustomerCard(order: o, canOpen: org.can(Perm.customersView)),
        SectionTitle(
          l.items,
          trailing: a.editItems
              ? TextButton.icon(onPressed: _addItem, icon: const Icon(Icons.add_rounded), label: Text(l.addItem))
              : null,
        ),
        for (final item in o.items.where((i) => i.parentItemId == null))
          _ItemCard(
            item: item,
            extras: o.items.where((i) => i.parentItemId == item.id).toList(),
            onMeasure: a.measure && item.needsMeasurement ? () => _measure(item) : null,
          ),
        for (final item in o.items.where((i) => i.parentItemId != null && !o.items.any((p) => p.id == i.parentItemId)))
          _ItemCard(item: item, extras: const [], onMeasure: null),
        SectionTitle(
          l.moneySection,
          trailing: a.discount
              ? TextButton.icon(
                  onPressed: () => _discount(o),
                  icon: const Icon(Icons.sell_outlined),
                  label: Text(l.discount),
                )
              : null,
        ),
        _MoneyCard(order: o),
        if (org.can(Perm.paymentsView)) _Payments(orderId: o.id),
        if (o.pickupAddress != null ||
            o.deliveryAddress != null ||
            o.customerNote != null ||
            o.internalNote != null ||
            a.updateDetails) ...[
          SectionTitle(l.details),
          _DetailsCard(order: o, onEditNote: a.updateDetails ? () => _note(o) : null),
        ],
        SectionTitle(l.timeline),
        _Timeline(order: o),
      ],
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.order});

  final OrderDetail order;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, Gaps.s),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SelectableText(
          order.orderNumber,
          style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
        ),
        const SizedBox(height: Gaps.xs),
        Text(
          '${context.dateTime(order.createdAt)} · ${order.source == 'app' ? context.l10n.sourceApp : context.l10n.sourceManual}',
          style: TextStyle(color: context.colors.onSurfaceVariant),
        ),
        const SizedBox(height: Gaps.s),
        Wrap(
          spacing: Gaps.s,
          runSpacing: Gaps.xs,
          children: [
            StatusBadge(order.status, awaitingConfirmation: order.awaitingFinalConfirmation),
            PaymentBadge(order.payment.state),
            if (order.pickupRequired)
              InfoPill(
                icon: Icons.local_shipping_outlined,
                label: context.l10n.withPickup,
                color: context.colors.secondary,
              ),
            if (order.deliveryRequired)
              InfoPill(
                icon: Icons.delivery_dining_outlined,
                label: context.l10n.withDelivery,
                color: context.colors.secondary,
              ),
          ],
        ),
      ],
    ),
  );
}

class _Banner extends StatelessWidget {
  const _Banner({required this.icon, required this.color, required this.text});

  final IconData icon;
  final Color color;
  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
    child: Card(
      color: color,
      child: Padding(
        padding: const EdgeInsets.all(Gaps.m),
        child: Row(
          children: [
            Icon(icon),
            const SizedBox(width: Gaps.m),
            Expanded(child: Text(text)),
          ],
        ),
      ),
    ),
  );
}

/// Only the actions the server offers now, primary first.
class _Actions extends StatelessWidget {
  const _Actions({required this.order, required this.busy, required this.state});

  final OrderDetail order;
  final bool busy;
  final _OrderDetailScreenState state;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final a = order.actions;
    final id = order.id;
    final buttons = <Widget>[
      if (a.accept)
        FilledButton.icon(
          key: const Key('action-accept'),
          onPressed: busy ? null : () => state._run((r) => r.accept(id), l.orderAccepted),
          icon: const Icon(Icons.check_rounded),
          label: Text(l.accept),
        ),
      for (final to in a.advanceTo)
        FilledButton.icon(
          key: Key('action-advance-${to.name}'),
          onPressed: busy ? null : () => state._run((r) => r.advance(id, to), l.statusChanged(context.statusLabel(to))),
          icon: Icon(StatusBadge.iconOf(to)),
          label: Text(context.advanceLabel(to)),
        ),
      if (a.finalize)
        FilledButton.icon(
          key: const Key('action-finalize'),
          onPressed: busy
              ? null
              : () => state._confirm(
                  l.finalizeTitle,
                  l.finalizeMessage,
                  l.finalize,
                  () => state._run((r) => r.finalize(id), l.finalPriceReady),
                ),
          icon: const Icon(Icons.calculate_outlined),
          label: Text(l.finalize),
        ),
      if (a.confirmFinal)
        FilledButton.tonalIcon(
          key: const Key('action-confirm-final'),
          onPressed: busy
              ? null
              : () => state._confirm(
                  l.confirmOnBehalfTitle,
                  l.confirmOnBehalfMessage,
                  l.confirmOnBehalf,
                  () => state._run((r) => r.confirmFinal(id), l.finalPriceConfirmed),
                ),
          icon: const Icon(Icons.verified_outlined),
          label: Text(l.confirmOnBehalf),
        ),
      if (a.recordPayment)
        FilledButton.tonalIcon(
          key: const Key('action-payment'),
          onPressed: busy ? null : () => state._pay(order),
          icon: const Icon(Icons.payments_outlined),
          label: Text(l.recordPayment),
        ),
      if (a.refund)
        FilledButton.tonalIcon(
          key: const Key('action-refund'),
          onPressed: busy ? null : () => state._refund(order),
          icon: const Icon(Icons.undo_rounded),
          label: Text(l.refund),
        ),
      if (a.reject)
        OutlinedButton.icon(
          key: const Key('action-reject'),
          onPressed: busy ? null : state._reject,
          icon: const Icon(Icons.block_rounded),
          label: Text(l.reject),
        ),
      if (a.cancel)
        OutlinedButton.icon(
          key: const Key('action-cancel'),
          style: OutlinedButton.styleFrom(foregroundColor: context.colors.error),
          onPressed: busy ? null : state._cancel,
          icon: const Icon(Icons.cancel_outlined),
          label: Text(l.cancelOrder),
        ),
    ];

    return Padding(
      padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.l, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final b in buttons)
            Padding(
              padding: const EdgeInsets.only(bottom: Gaps.s),
              child: b,
            ),
        ],
      ),
    );
  }
}

class _FinalPrice extends StatelessWidget {
  const _FinalPrice({required this.order});

  final OrderDetail order;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final diff = order.difference ?? 0;

    return Padding(
      padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.l, 0),
      child: Card(
        child: Padding(
          padding: const EdgeInsets.all(Gaps.l),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(l.finalPrice, style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
              const SizedBox(height: Gaps.s),
              AmountRow(label: l.estimate, amount: context.money(order.estimated.total)),
              AmountRow(label: l.finalPrice, amount: context.money(order.finalTotals!.total), emphasize: true),
              AmountRow(
                label: l.difference,
                amount: context.signedMoney(diff),
                color: diff > 0 ? AppColors.attention : (diff < 0 ? AppColors.success : null),
              ),
              const SizedBox(height: Gaps.s),
              if (order.awaitingFinalConfirmation)
                InfoPill(icon: Icons.hourglass_top_rounded, label: l.awaitingCustomer, color: AppColors.attention)
              else if (order.finalConfirmedAt != null)
                InfoPill(
                  icon: Icons.verified_rounded,
                  label: l.confirmedAt(context.dateTime(order.finalConfirmedAt!)),
                  color: AppColors.success,
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _CustomerCard extends StatelessWidget {
  const _CustomerCard({required this.order, required this.canOpen});

  final OrderDetail order;
  final bool canOpen;

  @override
  Widget build(BuildContext context) {
    final c = order.customer;
    final l = context.l10n;

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
      child: Card(
        child: Column(
          children: [
            ListTile(
              leading: const Icon(Icons.person_outline_rounded),
              title: Text(c.name, maxLines: 2, overflow: TextOverflow.ellipsis),
              subtitle: Text(
                [
                  UzPhone.format(c.phone),
                  c.type == 'registered' ? l.customerRegistered : l.customerWalkIn,
                  if (c.status == 'blocked') l.customerBlocked,
                ].join(' · '),
              ),
              trailing: canOpen ? const Icon(Icons.chevron_right_rounded) : null,
              onTap: canOpen ? () => context.push(Routes.customer(c.id)) : null,
            ),
            ListTile(
              leading: const Icon(Icons.call_outlined),
              title: Text(l.callCustomer),
              onTap: () => launchUrl(Uri(scheme: 'tel', path: c.phone)),
            ),
          ],
        ),
      ),
    );
  }
}

class _ItemCard extends StatelessWidget {
  const _ItemCard({required this.item, required this.extras, required this.onMeasure});

  final OrderItem item;
  final List<OrderItem> extras;
  final VoidCallback? onMeasure;

  String _size(BuildContext context, ItemMeasurement m) => switch (item.unit) {
    PricingUnit.sqm =>
      '${Decimal.display(m.length ?? '—')} × ${Decimal.display(m.width ?? '—')} ${context.l10n.unitMetre} = '
          '${Decimal.display(m.quantity)} ${context.l10n.unitSqm}',
    PricingUnit.piece => '${Decimal.display(m.quantity)} ${context.l10n.unitPiece}',
    _ => '',
  };

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final muted = TextStyle(color: context.colors.onSurfaceVariant);
    final measured = item.finalMeasurement;

    return Padding(
      padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.s),
      child: Card(
        child: Padding(
          padding: const EdgeInsets.all(Gaps.l),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(item.serviceName, style: context.theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
              Text(
                '${context.kindLabel(item.kind)} · ${context.priceWithUnit(item.unitPrice, item.unit)}',
                style: muted,
              ),
              const SizedBox(height: Gaps.s),
              AmountRow(
                label: l.estimate,
                caption: item.needsMeasurement ? _size(context, item.estimate) : null,
                amount: context.money(item.estimate.amount),
              ),
              if (measured != null)
                AmountRow(
                  label: l.measured,
                  caption: item.needsMeasurement ? _size(context, measured) : null,
                  amount: context.money(measured.amount),
                  emphasize: true,
                )
              else if (item.needsMeasurement)
                Padding(
                  padding: const EdgeInsets.only(top: Gaps.xs),
                  child: InfoPill(
                    icon: Icons.straighten_rounded,
                    label: l.notMeasured,
                    color: context.colors.onSurfaceVariant,
                  ),
                ),
              for (final e in extras)
                AmountRow(
                  label: '+ ${e.serviceName}',
                  amount: context.money((e.finalMeasurement ?? e.estimate).amount),
                ),
              if (onMeasure != null) ...[
                const SizedBox(height: Gaps.s),
                OutlinedButton.icon(
                  key: Key('measure-${item.id}'),
                  onPressed: onMeasure,
                  icon: const Icon(Icons.straighten_rounded),
                  label: Text(measured == null ? l.measure : l.remeasure),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _MoneyCard extends StatelessWidget {
  const _MoneyCard({required this.order});

  final OrderDetail order;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final t = order.finalTotals ?? order.estimated;
    final p = order.payment;

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
      child: Card(
        child: Padding(
          padding: const EdgeInsets.all(Gaps.l),
          child: Column(
            children: [
              AmountRow(label: l.subtotal, amount: context.money(t.subtotal)),
              if (t.additionalTotal != 0) AmountRow(label: l.extras, amount: context.money(t.additionalTotal)),
              if (t.deliveryTotal != 0) AmountRow(label: l.deliveryCharge, amount: context.money(t.deliveryTotal)),
              if (t.discount != 0) AmountRow(label: l.discount, amount: context.money(-t.discount)),
              if (t.minimumOrderAdjustment != 0)
                AmountRow(label: l.minimumAdjustment, amount: context.money(t.minimumOrderAdjustment)),
              const Divider(),
              AmountRow(label: l.payable, amount: context.money(p.payableTotal), emphasize: true),
              AmountRow(label: l.paid, amount: context.money(p.paidAmount), color: AppColors.success),
              AmountRow(
                label: l.remaining,
                amount: context.money(p.remainingAmount),
                emphasize: p.remainingAmount > 0,
                color: p.remainingAmount > 0 ? AppColors.attention : null,
              ),
              if (p.creditAmount > 0) ...[
                AmountRow(label: l.credit, amount: context.money(p.creditAmount), color: AppColors.attention),
                Text(l.creditHint, style: context.theme.textTheme.bodySmall),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _Payments extends ConsumerWidget {
  const _Payments({required this.orderId});

  final int orderId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final payments = ref.watch(orderPaymentsProvider(orderId));
    final list = payments.value ?? const <PaymentRecord>[];
    if (list.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle(l.payments),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
          child: Card(
            child: Column(
              children: [
                for (final p in list)
                  ListTile(
                    leading: Icon(p.isRefund ? Icons.undo_rounded : Icons.payments_outlined),
                    title: Text('${p.isRefund ? '−' : ''}${context.money(p.amount)}'),
                    subtitle: Text(
                      [
                        context.methodLabel(p.method),
                        if (p.paidAt != null) context.dateTime(p.paidAt!),
                        ?p.reference,
                      ].join(' · '),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class _DetailsCard extends StatelessWidget {
  const _DetailsCard({required this.order, required this.onEditNote});

  final OrderDetail order;
  final VoidCallback? onEditNote;

  String _address(AddressSnapshot a) => [
    a.addressLine,
    ?a.apartment,
    ?a.entrance,
    ?a.floor,
    if (a.contactPhone != null) UzPhone.format(a.contactPhone),
  ].join(', ');

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
      child: Card(
        child: Column(
          children: [
            if (order.pickupAddress != null)
              ListTile(
                leading: const Icon(Icons.local_shipping_outlined),
                title: Text(l.pickupAddress),
                subtitle: Text(_address(order.pickupAddress!)),
              ),
            if (order.deliveryAddress != null)
              ListTile(
                leading: const Icon(Icons.delivery_dining_outlined),
                title: Text(l.deliveryAddress),
                subtitle: Text(_address(order.deliveryAddress!)),
              ),
            if (order.customerNote != null)
              ListTile(
                leading: const Icon(Icons.chat_outlined),
                title: Text(l.customerNote),
                subtitle: Text(order.customerNote!),
              ),
            ListTile(
              leading: const Icon(Icons.sticky_note_2_outlined),
              title: Text(l.internalNote),
              subtitle: Text(order.internalNote ?? l.none),
              trailing: onEditNote == null ? null : const Icon(Icons.edit_outlined),
              onTap: onEditNote,
            ),
          ],
        ),
      ),
    );
  }
}

class _Timeline extends StatelessWidget {
  const _Timeline({required this.order});

  final OrderDetail order;

  String _text(BuildContext context, HistoryEntry h) {
    final l = context.l10n;

    return switch (h.event) {
      'created' => l.eventCreated,
      'final_priced' => l.eventFinalPriced,
      'final_price_confirmed' => l.eventFinalConfirmed,
      'final_price_declined' => l.eventFinalDeclined,
      _ => context.statusLabel(h.to),
    };
  }

  String? _actor(BuildContext context, String? role) => switch (role) {
    'customer' => context.l10n.actorCustomer,
    'factory_owner' => context.l10n.roleOwner,
    'employee' => context.l10n.roleEmployee,
    _ => null,
  };

  @override
  Widget build(BuildContext context) {
    final entries = order.history.reversed.toList();

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
      child: Card(
        child: Column(
          children: [
            for (final h in entries)
              ListTile(
                dense: true,
                leading: Icon(StatusBadge.iconOf(h.to), size: 20),
                title: Text(_text(context, h)),
                subtitle: Text(
                  [
                    context.dateTime(h.at),
                    ?_actor(context, h.actorRole),
                    if (h.note != null && h.note!.isNotEmpty) h.note!,
                  ].join(' · '),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
