import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/utils/money.dart';
import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:carpet_organization/features/subscription/application/subscription_providers.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Phase 11 (SUBSCRIPTION_SAAS.md §13): the app adapts to the server's
/// subscription summary and refusals; it never decides entitlement itself.
void main() {
  final uz = l10n('uz');
  final ru = l10n('ru');
  String som(int amount) => uz.money(Money.group(amount));

  Map<String, dynamic> contextWith(String fixtureName, {void Function(Map<String, dynamic> subscription)? change}) {
    final data = deepCopy(fixtureData(fixtureName));
    change?.call(data['subscription'] as Map<String, dynamic>);

    return data;
  }

  Map<String, dynamic> refusal(String fixtureName, {String? feature}) {
    final body = deepCopy(fixture(fixtureName));
    if (feature != null) body['feature'] = feature;

    return body;
  }

  group('subscription screen', () {
    testWidgets('plan, state, paid term, what the plan includes, usage and payments', (tester) async {
      final data = fixtureData('subscription');
      final payment = (data['payments'] as List).first as Map<String, dynamic>;
      await pumpApp(tester);
      await goTo(tester, Routes.subscription);

      expect(find.text('Business'), findsOneWidget);
      expect(find.text(uz.subStateActive), findsOneWidget);
      expect(find.text(uz.paidUntil('11.11.2026')), findsOneWidget);
      expect(find.text(uz.pricePerMonth(som(199000))), findsOneWidget);
      for (final key in ['feature-analytics', 'feature-exports', 'feature-advanced_reports', 'feature-employees']) {
        expect(
          find.descendant(of: find.byKey(Key(key)), matching: find.byIcon(Icons.check_circle_rounded)),
          findsOneWidget,
          reason: key,
        );
      }
      final usage = (data['usage'] as Map)['max_employees'] as Map;
      expect(find.text(uz.employeesUsage(usage['used'] as int, usage['allowed'] as int)), findsOneWidget);
      await scrollTo(tester, find.byKey(Key('subscription-payment-${payment['id']}')));
      expect(find.text(som(payment['amount'] as int)), findsOneWidget);
      await scrollTo(tester, find.text(uz.renewalNote));
    });

    testWidgets('a limited plan shows what is missing (ru)', (tester) async {
      final b = FakeBackend.withFixtures(context: fixtureData('context_limited'))
        ..json('GET organization/subscription', fixture('subscription_limited'));
      await pumpApp(tester, backend: b, language: 'ru');
      await goTo(tester, Routes.subscription);

      expect(find.text('Starter'), findsOneWidget);
      expect(find.text(ru.subStateTrialing), findsOneWidget);
      for (final key in ['feature-analytics', 'feature-exports', 'feature-advanced_reports']) {
        expect(
          find.descendant(of: find.byKey(Key(key)), matching: find.byIcon(Icons.remove_circle_outline_rounded)),
          findsOneWidget,
          reason: key,
        );
      }
      expect(find.text(ru.employeesUsage(2, 2)), findsOneWidget);
      expect(
        find.descendant(
          of: find.byKey(const Key('feature-employees')),
          matching: find.byIcon(Icons.error_outline_rounded),
        ),
        findsOneWidget,
        reason: 'the limit is used up',
      );
      expect(find.text(ru.noSubscriptionPayments), findsOneWidget);
    });

    testWidgets('the owner finds Obuna in Ko‘proq', (tester) async {
      await pumpApp(tester);
      await goTo(tester, Routes.more);
      await scrollTo(tester, find.text(uz.subscription));
    });

    testWidgets('an employee without subscription.view does not', (tester) async {
      final b = FakeBackend.withFixtures(context: employeeContext(['orders.view']));
      await pumpApp(tester, backend: b);
      await goTo(tester, Routes.more);
      expect(find.text(uz.subscription), findsNothing);
    });
  });

  group('banners', () {
    testWidgets('read-only: a notice on every tab; the server refusal reads "subscription ended"', (tester) async {
      final b = FakeBackend.withFixtures(context: fixtureData('context_read_only'))
        ..on('PATCH organization/settings', (_) => FakeResponse(403, fixture('error_read_only')));
      await pumpApp(tester, backend: b);

      for (final location in [Routes.home, Routes.orders, Routes.more]) {
        await goTo(tester, location);
        expect(find.byKey(const Key('subscription-banner')), findsOneWidget, reason: location);
        expect(find.text(uz.noSubscriptionBanner), findsOneWidget, reason: '$location: the factory never had a plan');
      }
    });

    testWidgets('expired: the subscription ended', (tester) async {
      final b = FakeBackend.withFixtures(
        context: contextWith(
          'context',
          change: (s) => s
            ..['state'] = 'expired'
            ..['read_only'] = true,
        ),
      );
      await pumpApp(tester, backend: b, language: 'ru');
      expect(find.text(ru.readOnlyBanner), findsOneWidget);
    });

    testWidgets('past due: the grace end date', (tester) async {
      final b = FakeBackend.withFixtures(
        context: contextWith(
          'context',
          change: (s) => s
            ..['state'] = 'past_due'
            ..['grace_ends_at'] = '2026-10-18T06:31:09+00:00',
        ),
      );
      await pumpApp(tester, backend: b);

      expect(find.text(uz.pastDueBanner('18.10.2026')), findsOneWidget);
    });

    testWidgets('no banner while the subscription runs', (tester) async {
      await pumpApp(tester);
      expect(find.byKey(const Key('subscription-banner')), findsNothing);
    });
  });

  group('plan features', () {
    testWidgets('analytics outside the plan: an explanation, and no request is made', (tester) async {
      final h = await pumpApp(tester, backend: FakeBackend.withFixtures(context: fixtureData('context_limited')));
      await goTo(tester, Routes.analytics);

      expect(find.byKey(const Key('feature-unavailable')), findsOneWidget);
      expect(find.text(uz.featureUnavailableAnalytics), findsOneWidget);
      expect(h.backend.sent('GET organization/analytics/trend'), isEmpty);
    });

    testWidgets('report: quarter and year carry a lock; the refusal cannot be retried', (tester) async {
      final b = FakeBackend.withFixtures(context: fixtureData('context_limited'));
      final dashboard = b.routes['GET organization/dashboard']!;
      b.on(
        'GET organization/dashboard',
        (r) => r.queryParameters['period'] == 'quarter'
            ? FakeResponse(403, refusal('error_feature_not_in_plan', feature: 'advanced_reports'))
            : dashboard(r),
      );
      await pumpApp(tester, backend: b);
      await goTo(tester, Routes.report);

      for (final type in ['quarter', 'year']) {
        expect(
          find.descendant(of: find.byKey(Key('period-$type')), matching: find.byIcon(Icons.lock_outline_rounded)),
          findsOneWidget,
        );
      }
      expect(
        find.descendant(of: find.byKey(const Key('period-month')), matching: find.byIcon(Icons.lock_outline_rounded)),
        findsNothing,
      );
      await tester.tap(find.byKey(const Key('period-quarter')));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('period-label')), findsNothing, reason: 'no server period to show or step from');
      expect(find.text(uz.featureUnavailable), findsOneWidget);
      expect(find.text(uz.featureUnavailableAdvanced), findsOneWidget);
      expect(find.text(uz.retry), findsNothing);
    });

    testWidgets('employees at the plan limit: the count, and adding explains the limit', (tester) async {
      final h = await pumpApp(tester, backend: FakeBackend.withFixtures(context: fixtureData('context_limited')));
      await goTo(tester, Routes.employees);
      final listed = (fixtureData('employees_page')['items'] as List).length;

      expect(find.text(uz.employeesUsage(listed, 2)), findsOneWidget);
      await tester.tap(find.byKey(const Key('employee-add')));
      await tester.pumpAndSettle();
      expect(find.text(uz.errorPlanLimit(2)), findsOneWidget);
      expect(containerOf(tester).read(routerProvider).state.matchedLocation, Routes.employees);
      expect(h.backend.sent('POST organization/employees'), isEmpty);
    });

    testWidgets('below the limit (or unlimited) adding opens the form', (tester) async {
      await pumpApp(tester);
      await goTo(tester, Routes.employees);
      await tester.tap(find.byKey(const Key('employee-add')));
      await tester.pumpAndSettle();
      expect(containerOf(tester).read(routerProvider).state.matchedLocation, Routes.newEmployee);
    });
  });

  group('Excel export', () {
    const file = 'PK workbook bytes';

    testWidgets('report, expenses and journal hand the server file for the shown filter to the share sheet', (
      tester,
    ) async {
      final shared = <ApiDownload>[];
      final b = FakeBackend.withFixtures()
        ..on('GET organization/exports/report', (_) => FakeResponse.file(file, 'report_2026-09-29_2026-09-29.xlsx'))
        ..on('GET organization/exports/expenses', (_) => FakeResponse.file(file, 'expenses_all.xlsx'))
        ..on(
          'GET organization/exports/payments',
          (_) => FakeResponse.file(file, 'payments_2026-09-29_2026-09-29.xlsx'),
        );
      final h = await pumpApp(
        tester,
        backend: b,
        overrides: [fileSharerProvider.overrideWithValue((file) async => shared.add(file))],
      );

      await goTo(tester, Routes.report);
      await tester.tap(find.byKey(const Key('period-month')));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('export-report')));
      await tester.pumpAndSettle();
      expect(h.backend.sent('GET organization/exports/report').single.queryParameters, {'period': 'month'});
      expect(shared.single.filename, 'report_2026-09-29_2026-09-29.xlsx');
      expect(shared.single.contentType, xlsxContentType);
      expect(shared.single.bytes.length, greaterThan(10));

      await goTo(tester, Routes.expenses);
      await tester.tap(find.byKey(const Key('export-expenses')));
      await tester.pumpAndSettle();
      expect(shared.last.filename, 'expenses_all.xlsx');

      await goTo(tester, Routes.payments);
      await tester.tap(find.byKey(const Key('export-payments')));
      await tester.pumpAndSettle();
      expect(h.backend.sent('GET organization/exports/payments').single.queryParameters, {'period': 'today'});
      expect(shared, hasLength(3));
    });

    testWidgets('no export action when the plan lacks exports', (tester) async {
      await pumpApp(tester, backend: FakeBackend.withFixtures(context: fixtureData('context_limited')));
      await goTo(tester, Routes.report);
      expect(find.byKey(const Key('export-report')), findsNothing);
      await goTo(tester, Routes.expenses);
      expect(find.byKey(const Key('export-expenses')), findsNothing);
    });

    testWidgets('a refused export explains why and shares nothing', (tester) async {
      final shared = <ApiDownload>[];
      final b = FakeBackend.withFixtures()
        ..on(
          'GET organization/exports/report',
          (_) => FakeResponse(403, refusal('error_feature_not_in_plan', feature: 'exports')),
        );
      await pumpApp(tester, backend: b, overrides: [fileSharerProvider.overrideWithValue((f) async => shared.add(f))]);
      await goTo(tester, Routes.report);
      await tester.tap(find.byKey(const Key('export-report')));
      await tester.pumpAndSettle();

      expect(find.textContaining(uz.featureUnavailableExports), findsOneWidget);
      expect(shared, isEmpty);
    });
  });

  test('refusal fixtures carry the codes the app maps', () {
    expect(fixture('error_read_only')['code'], ApiException.subscriptionReadOnly);
    expect(fixture('error_feature_not_in_plan')['code'], ApiException.featureNotInPlan);
    expect(fixture('error_plan_limit')['code'], ApiException.planLimitReached);
    expect(fixture('error_plan_limit')['allowed'], 2);
  });
}
