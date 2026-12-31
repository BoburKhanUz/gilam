import 'package:flutter/material.dart';

import '../../core/errors/error_messages.dart';
import '../../core/utils/money.dart';
import '../../core/utils/tashkent_time.dart';
import '../../features/factories/data/factory_models.dart';
import '../../features/orders/data/order_models.dart';
import '../../l10n/app_localizations.dart';

extension AppContext on BuildContext {
  AppLocalizations get l10n => AppLocalizations.of(this);
  ThemeData get theme => Theme.of(this);
  ColorScheme get colors => Theme.of(this).colorScheme;
  String get languageCode => Localizations.localeOf(this).languageCode;

  /// `189 980 soʻm`.
  String money(int amount) => l10n.money(Money.group(amount));

  /// `+6 840 soʻm`.
  String signedMoney(int amount) => switch (amount) {
    > 0 => '+${money(amount)}',
    < 0 => '−${money(-amount)}',
    _ => money(amount),
  };

  String dateTime(DateTime instant) => TashkentTime.dateTime(instant, languageCode);
  String date(DateTime instant) => TashkentTime.date(instant, languageCode);

  String unitLabel(PricingUnit unit) => switch (unit) {
    PricingUnit.sqm => l10n.unitSqm,
    PricingUnit.piece => l10n.unitPiece,
    _ => '',
  };

  /// `12 000 soʻm / m²`, `35 000 soʻm / dona`, `20 000 soʻm`.
  String priceWithUnit(int price, PricingUnit unit) => switch (unit) {
    PricingUnit.sqm => l10n.perSqm(money(price)),
    PricingUnit.piece => l10n.perPiece(money(price)),
    _ => money(price),
  };

  String statusLabel(OrderStatus status) => switch (status) {
    OrderStatus.pending => l10n.statusPending,
    OrderStatus.accepted => l10n.statusAccepted,
    OrderStatus.rejected => l10n.statusRejected,
    OrderStatus.pickup => l10n.statusPickup,
    OrderStatus.received => l10n.statusReceived,
    OrderStatus.measuring => l10n.statusMeasuring,
    OrderStatus.washing => l10n.statusWashing,
    OrderStatus.drying => l10n.statusDrying,
    OrderStatus.ready => l10n.statusReady,
    OrderStatus.delivering => l10n.statusDelivering,
    OrderStatus.completed => l10n.statusCompleted,
    OrderStatus.cancelled => l10n.statusCancelled,
    OrderStatus.unknown => l10n.statusUnknown,
  };

  String paymentLabel(PaymentState state) => switch (state) {
    PaymentState.unpaid => l10n.paymentUnpaid,
    PaymentState.partiallyPaid => l10n.paymentPartial,
    PaymentState.paid => l10n.paymentPaid,
    PaymentState.overpaid => l10n.paymentOverpaid,
    PaymentState.unknown => '',
  };

  String weekdayName(int isoDay) => switch (isoDay) {
    1 => l10n.weekday1,
    2 => l10n.weekday2,
    3 => l10n.weekday3,
    4 => l10n.weekday4,
    5 => l10n.weekday5,
    6 => l10n.weekday6,
    _ => l10n.weekday7,
  };

  void showMessage(String message) {
    ScaffoldMessenger.of(this)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  void showError(Object error, {ErrorContext context = ErrorContext.general}) =>
      showMessage(ErrorMessage.of(l10n, error, context: context).text);
}
