import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/analytics/analytics.dart';
import '../../../core/providers.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/page_bar.dart';
import '../../../shared/widgets/surfaces.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../factories/application/factory_providers.dart';
import '../../factories/data/factory_models.dart';
import '../../factories/presentation/factory_detail_screen.dart';
import '../application/order_providers.dart';
import '../data/order_models.dart';
import 'final_price_card.dart';
import 'order_timeline_view.dart';
import 'reason_sheet.dart';
import 'review_card.dart';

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

  Future<void> _review(OrderDetail order, int rating) async {
    await _mutate(
      () => ref.read(orderRepositoryProvider).review(order.id, rating),
      success: context.l10n.reviewThanks,
      event: AnalyticsEvent.orderReviewed,
    );
    if (!mounted) return;
    // The company's average has changed.
    ref
      ..invalidate(factoryDetailProvider(order.factory.id))
      ..invalidate(factoryBrowseProvider)
      ..invalidate(nearbyProvider);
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

    final phone = order?.factory.phone;
    final awaiting = (order?.awaitingFinalConfirmation ?? false) && (order?.actions.canConfirmFinal ?? false);

    return Scaffold(
      appBar: PageBar(
        title: order?.orderNumber ?? '',
        subtitle: order == null
            ? null
            : [
                order.factory.displayName,
                awaiting ? context.dateTime(order.createdAt) : context.date(order.createdAt),
              ].join(' · '),
      ),
      // While a price waits for an answer, the answer is the only main action.
      bottomNavigationBar: phone == null || awaiting
          ? null
          : ActionBar(
              child: Tooltip(
                message: context.l10n.callFactory,
                excludeFromSemantics: true,
                child: FilledButton.icon(
                  onPressed: () => callPhone(phone),
                  icon: const LineIcon(Icons.call_outlined, size: 20),
                  label: Text(context.l10n.callFactory),
                ),
              ),
            ),
      body: AsyncBody(
        value: value,
        onRetry: () => ref.invalidate(orderDetailProvider(widget.orderId)),
        data: (order) => RefreshIndicator(
          onRefresh: () async => ref.invalidate(orderDetailProvider(widget.orderId)),
          child: ListView(
            padding: const EdgeInsets.fromLTRB(Gaps.page, 2, Gaps.page, Gaps.page),
            children: [
              if (awaiting) ...[
                FinalPriceCard(
                  order: order,
                  busy: _busy,
                  onConfirm: () => _confirm(order),
                  onDecline: order.actions.cancelDeclinesFinalPrice ? () => _cancel(order, declining: true) : null,
                ),
                _Timeline(order: order),
              ] else
                _StatusBanner(order: order),
              if (order.actions.canReview || order.review != null) ...[
                const SizedBox(height: 14),
                ReviewCard(given: order.review, busy: _busy, onSubmit: (rating) => _review(order, rating)),
              ],
              const SizedBox(height: 14),
              _Items(order: order),
              const SizedBox(height: 14),
              _Payment(payment: order.payment),
              if (!awaiting) _Timeline(order: order),
              const SizedBox(height: 14),
              _Fulfilment(order: order),
              if (order.customerNote != null) ...[
                const SizedBox(height: 14),
                PanelCard(title: context.l10n.yourNote, children: [Text(order.customerNote!)]),
              ],
              const SizedBox(height: Gaps.page),
              if (order.actions.canCancel && !order.actions.cancelDeclinesFinalPrice)
                OutlinedButton.icon(
                  key: const Key('cancel-order'),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: context.colors.error,
                    side: BorderSide(color: context.colors.error),
                  ),
                  onPressed: _busy ? null : () => _cancel(order, declining: false),
                  icon: const LineIcon(Icons.close_rounded),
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

/// Where the order is now, since when and, if it ended early, why.
class _StatusBanner extends StatelessWidget {
  const _StatusBanner({required this.order});

  final OrderDetail order;

  @override
  Widget build(BuildContext context) {
    final text = context.theme.textTheme;
    final status = StatusColors.of(context);
    final (background, tile, icon, color) = switch (order.status) {
      OrderStatus.ready || OrderStatus.delivering || OrderStatus.completed => (
        status.successContainer,
        status.success,
        status.successContainer,
        status.onSuccessContainer,
      ),
      OrderStatus.cancelled || OrderStatus.rejected => (
        context.colors.errorContainer,
        context.colors.error,
        context.colors.onError,
        context.colors.onErrorContainer,
      ),
      _ => (
        context.colors.primaryContainer,
        context.colors.primary,
        context.colors.onPrimary,
        context.colors.onPrimaryContainer,
      ),
    };
    final since = order.history.where((h) => h.isStatusChange && h.to == order.status).lastOrNull?.at;
    final light = context.theme.brightness == Brightness.light;

    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(color: background, borderRadius: BorderRadius.circular(22)),
      child: Row(
        children: [
          IconTile(
            switch (order.status) {
              OrderStatus.ready || OrderStatus.completed => Icons.check_rounded,
              final other => StatusBadge.iconOf(other),
            },
            size: 52,
            color: light ? Colors.white : icon,
            background: tile,
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  context.statusLabel(order.status),
                  style: text.titleLarge?.copyWith(fontSize: 21, height: 1.35, color: color),
                ),
                Text(
                  context.dateTime(since ?? order.createdAt),
                  style: text.bodyMedium?.copyWith(fontSize: 14, color: color),
                ),
                if (order.status.isClosed && order.cancellationReason != null) ...[
                  const SizedBox(height: Gaps.xs),
                  Text(
                    context.l10n.cancellationReason(order.cancellationReason!),
                    style: text.bodyMedium?.copyWith(fontSize: 14, color: color),
                  ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _Timeline extends StatelessWidget {
  const _Timeline({required this.order});

  final OrderDetail order;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      SectionTitle(context.l10n.timeline, inset: 0),
      PanelCard(
        padding: const EdgeInsets.symmetric(horizontal: Gaps.l, vertical: Gaps.m),
        children: [OrderTimelineView(order: order)],
      ),
    ],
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
    final difference = order.difference;
    AmountRow row(String label, int amount, {String? caption, Color? color}) => AmountRow(
      padding: EdgeInsets.zero,
      label: label,
      amount: context.money(amount),
      caption: caption,
      color: color,
    );

    return PanelCard(
      title: l.orderItems,
      children: [
        for (final item in order.items)
          row(
            item.serviceName,
            item.finalMeasurement?.amount ?? item.estimate.amount,
            caption: item.unit == PricingUnit.fixed
                ? null
                : item.finalMeasurement != null
                ? '${l.finalSize}: ${sizeText(context, item.finalMeasurement!, item.unit)}'
                : l.estimatedSize(sizeText(context, item.estimate, item.unit)),
          ),
        Divider(color: AppTheme.hairline(context.colors)),
        if (totals.discount > 0) row(l.discount, -totals.discount),
        if (totals.minimumOrderAdjustment > 0)
          row(
            l.minimumTopUp,
            totals.minimumOrderAdjustment,
            caption: '${l.minimumOrderLabel}: ${context.money(order.minimumOrderAmount)}',
          ),
        if (order.finalTotals != null) ...[
          row(l.estimatedPrice, order.estimated.total),
          if (difference != null && difference != 0)
            AmountRow(
              padding: EdgeInsets.zero,
              label: l.difference,
              amount: context.signedMoney(difference),
              color: difference > 0 ? context.colors.error : StatusColors.of(context).onSuccessContainer,
            ),
        ],
        AmountRow(
          padding: EdgeInsets.zero,
          labelKey: const Key('order-price-label'),
          label: order.finalTotals == null ? l.estimatedPrice : l.finalPrice,
          amount: context.money(totals.total),
          emphasize: true,
        ),
        if (order.finalTotals == null)
          Text(
            l.estimateNote,
            style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
          ),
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
    AmountRow row(String label, int amount) =>
        AmountRow(padding: EdgeInsets.zero, label: label, amount: context.money(amount));

    return PanelCard(
      title: l.paymentTitle,
      trailing: PaymentBadge(payment.state),
      children: [
        row(l.paidAmount, payment.paidAmount),
        if (payment.remainingAmount > 0) row(l.remainingAmount, payment.remainingAmount),
        if (payment.creditAmount > 0) row(l.creditAmount, payment.creditAmount),
        // Gateway methods (Click, Payme, Uzum…) appear here only once the backend offers them (D3).
        Text(l.paymentNote, style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant)),
      ],
    );
  }
}

class _Fulfilment extends StatelessWidget {
  const _Fulfilment({required this.order});

  final OrderDetail order;

  String _address(BuildContext context, AddressSnapshot? a) => a == null
      ? '—'
      : [
          a.title,
          a.addressLine,
          if (a.apartment != null) '${context.l10n.apartment} ${a.apartment}',
        ].whereType<String>().join(' · ');

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final phone = order.factory.phone;

    return PanelCard(
      title: l.fulfilmentOffered,
      children: [
        if (!order.pickupRequired && !order.deliveryRequired)
          Text(l.selfDropoffLabel, style: context.theme.textTheme.bodyMedium),
        if (order.pickupRequired) FactRow(label: l.pickupAddress, text: _address(context, order.pickupAddress)),
        if (order.pickupRequired && order.deliveryRequired) Divider(color: AppTheme.hairline(context.colors)),
        if (order.deliveryRequired) FactRow(label: l.deliveryAddress, text: _address(context, order.deliveryAddress)),
        if (phone != null) ...[
          Divider(color: AppTheme.hairline(context.colors)),
          Row(
            children: [
              Expanded(child: PhoneText(phone)),
              const SizedBox(width: Gaps.s),
              CallButton(phone: phone),
            ],
          ),
        ],
      ],
    );
  }
}
