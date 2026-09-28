import 'package:carpet_mobile_core/utils/money.dart';
import 'package:carpet_mobile_core/utils/tashkent_time.dart';
import 'package:flutter/material.dart';

import '../../core/errors/error_messages.dart';
import '../../l10n/app_localizations.dart';
import '../models/enums.dart';

extension AppContext on BuildContext {
  AppLocalizations get l10n => AppLocalizations.of(this);
  ThemeData get theme => Theme.of(this);
  ColorScheme get colors => Theme.of(this).colorScheme;
  String get languageCode => Localizations.localeOf(this).languageCode;

  /// `189 980 soʻm` (amounts always come from the server).
  String money(int amount) => l10n.money(Money.group(amount));

  /// `+6 840 soʻm`.
  String signedMoney(int amount) => amount > 0 ? '+${money(amount)}' : money(amount);

  String dateTime(DateTime instant) => TashkentTime.dateTime(instant, languageCode);
  String date(DateTime instant) => TashkentTime.date(instant, languageCode);

  String unitLabel(PricingUnit unit) => switch (unit) {
    PricingUnit.sqm => l10n.unitSqm,
    PricingUnit.piece => l10n.unitPiece,
    PricingUnit.fixed => l10n.unitFixed,
    PricingUnit.unknown => '',
  };

  /// `12 000 soʻm / m²`, `35 000 soʻm / dona`, `20 000 soʻm`.
  String priceWithUnit(int price, PricingUnit unit) => switch (unit) {
    PricingUnit.sqm => l10n.perSqm(money(price)),
    PricingUnit.piece => l10n.perPiece(money(price)),
    _ => money(price),
  };

  String kindLabel(ServiceKind kind) => switch (kind) {
    ServiceKind.main => l10n.kindMain,
    ServiceKind.additional => l10n.kindAdditional,
    ServiceKind.delivery => l10n.kindDelivery,
    ServiceKind.unknown => '',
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

  /// The verb on the button that moves an order to [status].
  String advanceLabel(OrderStatus status) => switch (status) {
    OrderStatus.pickup => l10n.advancePickup,
    OrderStatus.received => l10n.advanceReceived,
    OrderStatus.measuring => l10n.advanceMeasuring,
    OrderStatus.washing => l10n.advanceWashing,
    OrderStatus.drying => l10n.advanceDrying,
    OrderStatus.ready => l10n.advanceReady,
    OrderStatus.delivering => l10n.advanceDelivering,
    OrderStatus.completed => l10n.advanceCompleted,
    _ => statusLabel(status),
  };

  String paymentLabel(PaymentState state) => switch (state) {
    PaymentState.unpaid => l10n.paymentUnpaid,
    PaymentState.partiallyPaid => l10n.paymentPartial,
    PaymentState.paid => l10n.paymentPaid,
    PaymentState.overpaid => l10n.paymentOverpaid,
    PaymentState.unknown => '',
  };

  String methodLabel(PaymentMethod method) => switch (method) {
    PaymentMethod.cash => l10n.methodCash,
    PaymentMethod.card => l10n.methodCard,
    PaymentMethod.bankTransfer => l10n.methodBankTransfer,
    PaymentMethod.online => l10n.methodOnline,
    PaymentMethod.unknown => '',
  };

  String categoryLabel(ExpenseCategory c) => switch (c) {
    ExpenseCategory.electricity => l10n.categoryElectricity,
    ExpenseCategory.water => l10n.categoryWater,
    ExpenseCategory.gas => l10n.categoryGas,
    ExpenseCategory.rent => l10n.categoryRent,
    ExpenseCategory.salary => l10n.categorySalary,
    ExpenseCategory.detergent => l10n.categoryDetergent,
    ExpenseCategory.transport => l10n.categoryTransport,
    ExpenseCategory.equipmentRepair => l10n.categoryEquipmentRepair,
    ExpenseCategory.advertising => l10n.categoryAdvertising,
    ExpenseCategory.other => l10n.categoryOther,
    ExpenseCategory.unknown => l10n.categoryOther,
  };

  IconData categoryIcon(ExpenseCategory c) => switch (c) {
    ExpenseCategory.electricity => Icons.bolt_rounded,
    ExpenseCategory.water => Icons.water_drop_outlined,
    ExpenseCategory.gas => Icons.local_fire_department_outlined,
    ExpenseCategory.rent => Icons.home_work_outlined,
    ExpenseCategory.salary => Icons.badge_outlined,
    ExpenseCategory.detergent => Icons.soap_outlined,
    ExpenseCategory.transport => Icons.local_shipping_outlined,
    ExpenseCategory.equipmentRepair => Icons.build_outlined,
    ExpenseCategory.advertising => Icons.campaign_outlined,
    _ => Icons.receipt_long_outlined,
  };

  String attentionLabel(Attention a) => switch (a) {
    Attention.needsAcceptance => l10n.attentionNeedsAcceptance,
    Attention.needsMeasurement => l10n.attentionNeedsMeasurement,
    Attention.awaitingCustomerConfirmation => l10n.attentionAwaitingConfirmation,
    Attention.readyToWash => l10n.attentionReadyToWash,
    Attention.readyForDelivery => l10n.attentionReadyForDelivery,
    Attention.readyForCollection => l10n.attentionReadyForCollection,
    Attention.outstandingBalance => l10n.attentionOutstanding,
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
