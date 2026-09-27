import 'package:carpet_mobile_core/network/api_client.dart';

import 'factory_models.dart';

/// `organization/profile`, `settings`, `settings/working-hours`, `dashboard`.
class FactoryRepository {
  FactoryRepository(this._api);

  final ApiClient _api;

  Future<FactoryProfile> profile() async =>
      FactoryProfile.fromJson((await _api.get('organization/profile'))['factory'] as Map<String, dynamic>);

  /// Only the changed fields are sent; phones in E.164.
  Future<FactoryProfile> updateProfile(Map<String, dynamic> changes) async => FactoryProfile.fromJson(
    (await _api.patch('organization/profile', body: changes))['factory'] as Map<String, dynamic>,
  );

  Future<FactorySettings> settings() async =>
      FactorySettings.fromJson((await _api.get('organization/settings'))['settings'] as Map<String, dynamic>);

  Future<FactorySettings> updateSettings(Map<String, dynamic> changes) async => FactorySettings.fromJson(
    (await _api.patch('organization/settings', body: changes))['settings'] as Map<String, dynamic>,
  );

  Future<List<WorkingDay>> workingHours() async => [
    for (final d in (await _api.get('organization/settings/working-hours'))['working_hours'] as List<dynamic>)
      WorkingDay.fromJson(d as Map<String, dynamic>),
  ];

  Future<List<WorkingDay>> replaceWorkingHours(List<WorkingDay> days) async => [
    for (final d
        in (await _api.put(
              'organization/settings/working-hours',
              body: {'days': days.map((d) => d.toJson()).toList()},
            ))['working_hours']
            as List<dynamic>)
      WorkingDay.fromJson(d as Map<String, dynamic>),
  ];

  /// Business-timezone dates (`YYYY-MM-DD`), both or neither; default today.
  Future<Dashboard> dashboard({String? from, String? to}) async => Dashboard.fromJson(
    (await _api.get('organization/dashboard', query: {'from': from, 'to': to}))['dashboard'] as Map<String, dynamic>,
  );
}
