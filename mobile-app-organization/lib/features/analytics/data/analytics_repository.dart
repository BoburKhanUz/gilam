import 'package:carpet_mobile_core/network/api_client.dart';

import '../../../shared/models/report_period.dart';
import 'analytics_models.dart';

/// `organization/analytics/*` (`analytics.view`, Phase 10).
class AnalyticsRepository {
  AnalyticsRepository(this._api);

  final ApiClient _api;

  Future<Trend> trend(PeriodQuery period) async => Trend.fromJson(
    (await _api.get('organization/analytics/trend', query: period.toQuery()))['trend'] as Map<String, dynamic>,
  );

  Future<ServicesReport> services(PeriodQuery period) async => ServicesReport.fromJson(
    (await _api.get('organization/analytics/services', query: period.toQuery()))['services'] as Map<String, dynamic>,
  );

  Future<CustomersReport> customers(PeriodQuery period) async => CustomersReport.fromJson(
    (await _api.get('organization/analytics/customers', query: period.toQuery()))['customers'] as Map<String, dynamic>,
  );
}
