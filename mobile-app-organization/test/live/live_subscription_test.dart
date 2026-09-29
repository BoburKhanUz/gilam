@Tags(['live'])
library;

import 'dart:convert';
import 'dart:io';

import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_organization/features/analytics/data/analytics_repository.dart';
import 'package:carpet_organization/features/auth/data/auth_repository.dart';
import 'package:carpet_organization/features/subscription/data/subscription_models.dart';
import 'package:carpet_organization/features/subscription/data/subscription_repository.dart';
import 'package:carpet_organization/shared/models/report_period.dart';
import 'package:flutter_test/flutter_test.dart';

/// Phase 11 against a running API (credentials from the environment only;
/// read-only: GETs and refused requests). LIVE_LIMITED_LOGIN /
/// LIVE_LIMITED_PASSWORD (an owner whose plan lacks features) are optional.
void main() {
  final env = Platform.environment;
  final base = env['LIVE_API_BASE_URL'];
  final skip = base == null || env['LIVE_LOGIN'] == null || env['LIVE_PASSWORD'] == null
      ? 'set LIVE_API_BASE_URL, LIVE_LOGIN, LIVE_PASSWORD'
      : null;

  Future<ApiClient> signIn(String login, String password) async {
    final tokens = TokenHolder();
    final api = ApiClient(ApiClient.createDio(Uri.parse(base!)), tokens: tokens, onUnauthorized: () {});
    tokens.token = (await AuthRepository(api).login(login: login, password: password)).token;

    return api;
  }

  test('context summary, subscription screen and CSV exports parse from the live API', () async {
    final api = await signIn(env['LIVE_LOGIN']!, env['LIVE_PASSWORD']!);
    final context = await AuthRepository(api).context();
    expect(context.subscription.known, isTrue);
    final repo = SubscriptionRepository(api);
    final overview = await repo.overview();
    expect(overview.summary.state, context.subscription.state);
    expect(overview.employeesAllowed, context.subscription.maxEmployees);

    if (context.subscription.allows(PlanFeature.exports)) {
      final file = await repo.export(ExportKind.payments, const PeriodQuery(PeriodType.month).toQuery());
      expect(file.contentType, startsWith('text/csv'));
      expect(file.filename, startsWith('payments_'));
      expect(file.bytes.take(3), [0xEF, 0xBB, 0xBF], reason: 'UTF-8 BOM for Excel');
      expect(utf8.decode(file.bytes.skip(3).toList()).split('\r\n').first, startsWith('id,paid_at,order_number'));
      final report = await repo.export(ExportKind.report, const PeriodQuery.today().toQuery());
      expect(utf8.decode(report.bytes.skip(3).toList()), contains('net_cash,'));
    }
    await AuthRepository(api).logout();
  }, skip: skip);

  test('a plan without features: the app receives the typed refusals', () async {
    final login = env['LIVE_LIMITED_LOGIN'];
    final password = env['LIVE_LIMITED_PASSWORD'];
    if (login == null || password == null) return markTestSkipped('LIVE_LIMITED_LOGIN not set');
    final api = await signIn(login, password);
    final context = await AuthRepository(api).context();
    expect(context.subscription.allows(PlanFeature.analytics), isFalse);

    for (final call in <Future<Object?> Function()>[
      () => AnalyticsRepository(api).trend(const PeriodQuery.today()),
      () => SubscriptionRepository(api).export(ExportKind.payments, const {}),
    ]) {
      try {
        await call();
        fail('expected a refusal');
      } on ApiException catch (e) {
        expect(e.kind, ApiErrorKind.forbidden);
        expect(e.code, ApiException.featureNotInPlan);
        expect(e.details['feature'], isIn(['analytics', 'exports']));
      }
    }
    await AuthRepository(api).logout();
  }, skip: skip);
}
