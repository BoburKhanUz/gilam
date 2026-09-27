import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_organization/core/errors/error_messages.dart';
import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:carpet_organization/features/auth/application/session_controller.dart';
import 'package:carpet_organization/features/auth/data/auth_models.dart';
import 'package:carpet_organization/features/orders/data/order_repository.dart';
import 'package:carpet_organization/features/payments/application/payment_providers.dart';
import 'package:carpet_organization/shared/models/decimal.dart';
import 'package:carpet_organization/shared/models/enums.dart';
import 'package:carpet_organization/shared/widgets/form_fields.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

void main() {
  final owner = AppUser.fromJson(fixtureData('me')['user'] as Map<String, dynamic>);
  Session signedInWith(List<String> permissions) =>
      Session.signedIn(owner, OrgContext.fromJson(employeeContext(permissions)));

  test('router: splash while restoring, login when signed out, home after sign-in', () {
    expect(redirectFor(const AsyncLoading(), '/orders'), Routes.splash);
    expect(redirectFor(const AsyncData(Session.signedOut()), '/orders'), Routes.login);
    expect(redirectFor(const AsyncData(Session.signedOut()), Routes.login), isNull);
    expect(redirectFor(AsyncData(signedInWith(['orders.view'])), Routes.login), Routes.home);
  });

  test('router: a location needs its permission (deep links included)', () {
    final viewer = AsyncData(signedInWith(['orders.view']));
    expect(redirectFor(viewer, '/orders/6'), isNull);
    expect(redirectFor(viewer, '/customers/1'), Routes.home);
    expect(redirectFor(viewer, Routes.payments), Routes.home);
    expect(redirectFor(viewer, Routes.newOrder), Routes.home, reason: 'orders.create + customers.view');
    expect(redirectFor(viewer, Routes.employees), Routes.home);
    expect(redirectFor(viewer, Routes.activity), isNull);
    expect(redirectFor(viewer, Routes.more), isNull, reason: 'Ko‘proq is always there');
    final nobody = AsyncData(signedInWith([]));
    expect(redirectFor(nobody, Routes.home), isNull);
    expect(redirectFor(nobody, Routes.orders), Routes.home);
    expect(permissionsFor('/more/settings'), ['settings.view']);
    expect(permissionsFor('/more/report'), ['reports.view']);
  });

  test('order filters become server query parameters (search, status, attention, payment)', () {
    const filter = OrderFilter(
      search: ' GW-2026 ',
      status: OrderStatus.ready,
      attention: Attention.readyForDelivery,
      paymentState: PaymentState.partiallyPaid,
    );
    expect(filter.toQuery(), {
      'search': 'GW-2026',
      'status': 'ready',
      'attention': 'ready_for_delivery',
      'payment_state': 'partially_paid',
      'factory_customer_id': null,
    });
    expect(filter.copyWith(status: () => null).status, isNull);
    expect(filter.copyWith(search: 'x').attention, Attention.readyForDelivery);
    expect(const OrderFilter().isDefault, isTrue);
    expect(const OrderFilter(customerId: 1).isDefault, isFalse);
  });

  test('journal periods are Tashkent days', () {
    // 20:30 UTC on the 27th is already the 28th in Tashkent (UTC+5).
    final now = DateTime.utc(2026, 9, 27, 20, 30);
    expect(const JournalFilter().range(now), (from: '2026-09-28', to: '2026-09-28'));
    expect(const JournalFilter(period: JournalPeriod.week).range(now), (from: '2026-09-22', to: '2026-09-28'));
    expect(const JournalFilter(period: JournalPeriod.all).range(now), (from: null, to: null));
  });

  test('server decimals display with a comma and no trailing zeros', () {
    expect(Decimal.display('7.9200'), '7,92');
    expect(Decimal.display('2.0000'), '2');
    expect(Decimal.display('3.60'), '3,6');
    expect(Decimal.display('9998.0001'), '9998,0001');
    expect(Decimal.display('12'), '12');
    expect(Decimal.display('—'), '—');
  });

  test('money input: whole soʻm only', () {
    expect(MoneyField.parse('150 000'), 150000);
    expect(MoneyField.parse('1 234 567 890'), 1234567890);
    expect(MoneyField.parse('12,5'), isNull);
    expect(MoneyField.parse(''), isNull);
    expect(MoneyField.format(189980), '189 980');
  });

  test('errors: 403 reads "no permission", rule refusals keep the server detail', () {
    final l = l10n('uz');
    expect(ErrorMessage.of(l, const ApiException(ApiErrorKind.forbidden)).title, 'Bu amal uchun ruxsatingiz yoʻq.');
    final rule = ErrorMessage.of(
      l,
      const ApiException(ApiErrorKind.rule, message: 'The payment exceeds the remaining amount (80040 UZS).'),
    );
    expect(rule.text, contains('80040'));
    expect(ErrorMessage.of(l, const ApiException(ApiErrorKind.notFound)).title, 'Maʼlumot topilmadi.');
    expect(
      ErrorMessage.of(l, const ApiException(ApiErrorKind.forbidden), context: ErrorContext.signIn).title,
      l.accountNoAccess,
    );
    expect(
      ErrorMessage.of(
        l,
        const ApiException(
          ApiErrorKind.validation,
          fieldErrors: {
            'reason': ['The reason must be at least 3 characters.'],
          },
        ),
      ).text,
      contains('at least 3'),
      reason: "the backend's own minimum is shown, not a local one",
    );
  });
}
