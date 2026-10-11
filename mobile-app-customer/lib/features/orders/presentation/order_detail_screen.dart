import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/analytics/analytics.dart';
import '../../../core/providers.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/uz_phone.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../factories/data/factory_models.dart';
import '../../factories/presentation/factory_detail_screen.dart';
import '../application/order_providers.dart';
import '../data/order_models.dart';
import 'final_price_card.dart';
import 'order_timeline_view.dart';
import 'reason_sheet.dart';

class OrderDetailScreen extends ConsumerStatefulWidget {
  const OrderDetailScreen({super.key, required this.orderId});

  final int orderId;

  @override
  ConsumerState<OrderDetailScreen> createState() => _OrderDetailScreenState();
}

class _OrderDetailScreenState extends ConsumerState<OrderDetailScreen> {
  var _busy = false;

  Future<void> _mutate(Future<OrderDetail> Function() action, {required String success, AnalyticsEvent? event}) async {
    setState(() => _busy = true);
    try {
      await action();
      if (event != null) ref.read(analyticsProvider).track(event, {'order_id': widget.orderId});
      refreshOrders(ref.invalidate, widget.orderId);
      if (mounted) context.showMessage(success);
    } on Object catch (e) {
      if (mounted) context.showError(e);
      // The server state may have moved on (e.g. staff confirmed meanwhile).
      ref.invalidate(orderDetailProvider(widget.orderId));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _confirm(OrderDetail order) async {
    final l = context.l10n;
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(l.confirmPrice),
        content: Text(l.confirmPriceQuestion(context.money(order.finalTotals?.total ?? order.payment.payableTotal))),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: Text(l.back)),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: Text(l.confirmPrice)),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    await _mutate(
      () => ref.read(orderRepositoryProvider).confirmFinal(order.id),
      success: l.priceConfirmedToast,
      event: AnalyticsEvent.finalPriceConfirmed,
    );
  }

  Future<void> _cancel(OrderDetail order, {required bool declining}) async {
    final l = context.l10n;
    final reason = await showReasonSheet(
      context,
      title: declining ? l.declineTitle : l.cancelOrder,
      explanation: declining ? l.declineExplain : null,
      confirmLabel: declining ? l.declinePrice : l.cancelOrder,
    );
    if (reason == null || !mounted) return;
    await _mutate(
      () => ref.read(orderRepositoryProvider).cancel(order.id, reason),
      success: l.orderCancelled,
      event: declining ? AnalyticsEvent.finalPriceDeclined : AnalyticsEvent.orderCancelled,
    );
  }

  @override
  Widget build(BuildContext context) {
    final value = ref.watch(orderDetailProvider(widget.orderId));
    final order = value.value;

    return Scaffold(
      appBar: AppBar(
        title: Text(order?.orderNumber ?? ''),
        actions: [
          if (order?.factory.phone != null)
            IconButton(
              tooltip: context.l10n.callFactory,
              icon: const Icon(Icons.call_outlined),
              onPressed: () => callPhone(order!.factory.phone!),
            ),
        ],
      ),
      body: AsyncBody(
        value: value,
        onRetry: () => ref.invalidate(orderDetailProvider(widget.orderId)),
        data: (order) => RefreshIndicator(
          onRefresh: () async => ref.invalidate(orderDetailProvider(widget.orderId)),
          child: ListView(
            padding: const EdgeInsets.all(Gaps.l),
            children: [
              _Header(order: order),
              if (order.awaitingFinalConfirmation && order.actions.canConfirmFinal) ...[
                const SizedBox(height: Gaps.l),
                FinalPriceCard(
                  order: order,
                  busy: _busy,
                  onConfirm: () => _confirm(order),
                  onDecline: order.actions.cancelDeclinesFinalPrice ? () => _cancel(order, declining: true) : null,
                ),
              ],
              _Section(
                title: context.l10n.timeline,
                child: OrderTimelineView(order: order),
              ),
              _Section(
                title: context.l10n.orderItems,
                child: _Items(order: order),
              ),
              _Section(
                title: context.l10n.paymentTitle,
                child: _Payment(payment: order.payment),
              ),
              _Section(
                title: context.l10n.fulfilmentOffered,
                child: _Fulfilment(order: order),
              ),
              if (order.customerNote != null) _Section(title: context.l10n.yourNote, child: Text(order.customerNote!)),
              const SizedBox(height: Gaps.xl),
              if (order.actions.canCancel && !order.actions.cancelDeclinesFinalPrice)
                OutlinedButton.icon(
                  key: const Key('cancel-order'),
                  style: OutlinedButton.styleFrom(foregroundColor: context.colors.error),
                  onPressed: _busy ? null : () => _cancel(order, declining: false),
                  icon: const Icon(Icons.close_rounded),
                  label: Text(context.l10n.cancelOrder),
                )
              else if (!order.status.isClosed && !order.actions.canCancel)
                Text(
                  context.l10n.cannotCancelHint,
                  textAlign: TextAlign.center,
                  style: TextStyle(color: context.colors.onSurfaceVariant),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.order});

  final OrderDetail order;

  /// An open header on the page background (no card): status, the amount
  /// that matters now, then who and when.
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(Gaps.xs, Gaps.s, Gaps.xs, 0),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        StatusBadge(order.status, awaitingConfirmation: order.awaitingFinalConfirmation),
        const SizedBox(height: Gaps.l),
        Text(
          order.finalTotals == null ? context.l10n.estimatedPrice : context.l10n.finalPrice,
          key: const Key('order-price-label'),
          style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
        ),
        Text(
          context.money(order.finalTotals?.total ?? order.estimated.total),
          style: context.theme.textTheme.headlineSmall?.copyWith(
            fontWeight: FontWeight.w700,
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
        const SizedBox(height: Gaps.m),
        Text(
          order.factory.displayName,
          style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
        ),
        const SizedBox(height: 2),
        Text(
          context.l10n.createdAtLabel(context.dateTime(order.createdAt)),
          style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
        ),
        if (order.status == OrderStatus.cancelled || order.status == OrderStatus.rejected)
          if (order.cancellationReason != null)
            Padding(
              padding: const EdgeInsets.only(top: Gaps.s),
              child: Text(context.l10n.cancellationReason(order.cancellationReason!)),
            ),
      ],
    ),
  );
}

class _Section extends StatelessWidget {
  const _Section({required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: Gaps.l),
    child: Card(
      child: Padding(
        padding: const EdgeInsets.all(Gaps.l),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Semantics(
              header: true,
              child: Text(title, style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
            ),
            const SizedBox(height: Gaps.m),
            child,
          ],
        ),
      ),
    ),
  );
}

/// Lines with the estimate and, once measured, the final size and amount;
/// then the server's totals (estimate vs final).
class _Items extends StatelessWidget {
  const _Items({required this.order});

  final OrderDetail order;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final totals = order.finalTotals ?? order.estimated;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final item in order.items)
          AmountRow(
            label: item.serviceName,
            amount: context.money(item.finalMeasurement?.amount ?? item.estimate.amount),
            caption: item.unit == PricingUnit.fixed
                ? null
                : [
                    if (item.finalMeasurement != null)
                      '${l.finalSize}: ${sizeText(context, item.finalMeasurement!, item.unit)}',
                    l.estimatedSize(sizeText(context, item.estimate, item.unit)),
                    context.priceWithUnit(item.unitPrice, item.unit),
                  ].join('\n'),
          ),
        const Divider(height: Gaps.xl),
        if (totals.discount > 0) AmountRow(label: l.discount, amount: context.money(-totals.discount)),
        if (totals.minimumOrderAdjustment > 0)
          AmountRow(
            label: l.minimumTopUp,
            caption: '${l.minimumOrderLabel}: ${context.money(order.minimumOrderAmount)}',
            amount: context.money(totals.minimumOrderAdjustment),
            color: StatusColors.of(context).onAttentionContainer,
          ),
        if (order.finalTotals != null) ...[
          AmountRow(label: l.estimatedPrice, amount: context.money(order.estimated.total)),
          if (order.difference != null) AmountRow(label: l.difference, amount: context.signedMoney(order.difference!)),
          AmountRow(label: l.finalPrice, amount: context.money(order.finalTotals!.total), emphasize: true),
        ] else ...[
          AmountRow(label: l.estimatedPrice, amount: context.money(order.estimated.total), emphasize: true),
          Text(l.estimateNote, style: TextStyle(color: context.colors.onSurfaceVariant)),
        ],
      ],
    );
  }
}

class _Payment extends StatelessWidget {
  const _Payment({required this.payment});

  final PaymentInfo payment;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Align(alignment: Alignment.centerLeft, child: PaymentBadge(payment.state)),
        const SizedBox(height: Gaps.s),
        AmountRow(label: l.payableTotal, amount: context.money(payment.payableTotal)),
        AmountRow(label: l.paidAmount, amount: context.money(payment.paidAmount)),
        if (payment.remainingAmount > 0)
          AmountRow(label: l.remainingAmount, amount: context.money(payment.remainingAmount), emphasize: true),
        if (payment.creditAmount > 0)
          AmountRow(
            label: l.creditAmount,
            amount: context.money(payment.creditAmount),
            emphasize: true,
            color: StatusColors.of(context).success,
          ),
        const SizedBox(height: Gaps.s),
        // Gateway methods (Click, Payme, Uzum…) appear here only once the backend offers them (D3).
        Text(l.paymentNote, style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant)),
      ],
    );
  }
}

class _Fulfilment extends StatelessWidget {
  const _Fulfilment({required this.order});

  final OrderDetail order;

  String _address(BuildContext context, AddressSnapshot a) => [
    a.title,
    a.addressLine,
    if (a.apartment != null) '${context.l10n.apartment} ${a.apartment}',
  ].whereType<String>().join(', ');

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    if (!order.pickupRequired && !order.deliveryRequired) return Text(l.selfDropoffLabel);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (order.pickupRequired)
          ListTile(
            contentPadding: EdgeInsets.zero,
            leading: const Icon(Icons.local_shipping_outlined),
            title: Text(l.pickupAddress),
            subtitle: Text(order.pickupAddress == null ? '—' : _address(context, order.pickupAddress!)),
          ),
        if (order.deliveryRequired)
          ListTile(
            contentPadding: EdgeInsets.zero,
            leading: const Icon(Icons.delivery_dining_outlined),
            title: Text(l.deliveryAddress),
            subtitle: Text(order.deliveryAddress == null ? '—' : _address(context, order.deliveryAddress!)),
          ),
        if (order.factory.phone != null)
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton.icon(
              onPressed: () => callPhone(order.factory.phone!),
              icon: const Icon(Icons.call_outlined),
              label: Text('${l.callFactory} · ${UzPhone.format(order.factory.phone)}'),
            ),
          ),
      ],
    );
  }
}
