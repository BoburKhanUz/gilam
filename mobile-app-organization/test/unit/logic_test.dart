import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_organization/core/errors/error_messages.dart';
import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:carpet_organization/features/auth/application/session_controller.dart';
import 'package:carpet_organization/features/auth/data/auth_models.dart';
import 'package:carpet_organization/features/orders/data/order_repository.dart';
import 'package:carpet_organization/features/payments/application/payment_providers.dart';
import 'package:carpet_organization/shared/models/decimal.dart';
import 'package:carpet_organization/shared/models/report_period.dart';
import 'package:carpet_organization/shared/models/enums.dart';
import 'package:carpet_organization/shared/widgets/form_fields.dart';
import 'package:dio/dio.dart';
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

  test('report periods are sent as the server resolves them — no client date arithmetic', () {
    expect(const PeriodQuery.today().toQuery(), {'period': 'today', 'date': null});
    expect(const PeriodQuery(PeriodType.month, date: '2026-08-01').toQuery(), {
      'period': 'month',
      'date': '2026-08-01',
    });
    expect(const PeriodQuery.custom('2026-09-01', '2026-09-10').toQuery(), {
      'period': 'custom',
      'from': '2026-09-01',
      'to': '2026-09-10',
    });
    // ‹ › re-ask with the server's own previous / next ranges.
    final period = ReportPeriod.fromJson({
      'type': 'week',
      'from': '2026-09-21',
      'to': '2026-09-27',
      'timezone': 'Asia/Tashkent',
      'previous': {'from': '2026-09-14', 'to': '2026-09-20'},
      'next': null,
    });
    expect(period.previousQuery, const PeriodQuery(PeriodType.week, date: '2026-09-14'));
    expect(period.nextQuery, isNull);
    final custom = ReportPeriod.fromJson({
      'type': 'custom',
      'from': '2026-09-01',
      'to': '2026-09-10',
      'previous': {'from': '2026-08-22', 'to': '2026-08-31'},
      'next': {'from': '2026-09-11', 'to': '2026-09-20'},
    });
    expect(custom.previousQuery, const PeriodQuery.custom('2026-08-22', '2026-08-31'));
    expect(custom.nextQuery, const PeriodQuery.custom('2026-09-11', '2026-09-20'));
    expect(const JournalFilter().period, const PeriodQuery.today());
    expect(const JournalFilter().withPeriod(null).period, isNull);
  });

  test('basis points display as a percentage string', () {
    expect(Decimal.basisPoints(6889), '68,89');
    expect(Decimal.basisPoints(10000), '100');
    expect(Decimal.basisPoints(50), '0,5');
    expect(Decimal.basisPoints(5), '0,05');
    expect(Decimal.basisPoints(0), '0');
    expect(Decimal.basisPoints(1230), '12,3');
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
    // FINAL_SYSTEM_CHECK C2: a suspended factory, at sign-in and on any screen.
    for (final context in [ErrorContext.signIn, ErrorContext.general]) {
      expect(
        ErrorMessage.of(
          l,
          const ApiException(ApiErrorKind.forbidden, code: ApiException.factorySuspended),
          context: context,
        ).title,
        l.factorySuspended,
      );
    }
    // Phase 16c: a two-factor challenge (a Super Admin) names the admin panel.
    for (final code in ['uz', 'ru']) {
      expect(
        ErrorMessage.of(
          l10n(code),
          const ApiException(ApiErrorKind.forbidden, statusCode: 202, code: ApiException.twoFactorChallenge),
          context: ErrorContext.signIn,
        ).title,
        l10n(code).accountForAdminPanel,
      );
    }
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

  test('errors: subscription refusals read as plan / subscription problems (captured responses)', () {
    ApiException refused(String name, int status) =>
        ApiException.fromResponse(Response(requestOptions: RequestOptions(), statusCode: status, data: fixture(name)));

    for (final code in ['uz', 'ru']) {
      final l = l10n(code);
      expect(ErrorMessage.of(l, refused('error_read_only', 403)).title, l.errorReadOnly);
      final feature = ErrorMessage.of(l, refused('error_feature_not_in_plan', 403));
      expect([feature.title, feature.detail], [l.featureUnavailable, l.featureUnavailableAnalytics]);
      expect(ErrorMessage.of(l, refused('error_plan_limit', 422)).title, l.errorPlanLimit(2));
    }
    expect(ErrorMessage.isSubscriptionRefusal(refused('error_read_only', 403)), isTrue);
    expect(ErrorMessage.isSubscriptionRefusal(refused('error_plan_limit', 422)), isFalse);
    expect(ErrorMessage.isSubscriptionRefusal(const ApiException(ApiErrorKind.forbidden)), isFalse);
  });
}
