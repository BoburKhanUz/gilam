import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:carpet_mobile_core/utils/uz_phone.dart';

import 'employee_models.dart';

/// `organization/employees*` and the grantable permission catalogue.
/// Creating, editing and access changes are owner-only on the server.
class EmployeeRepository {
  EmployeeRepository(this._api);

  final ApiClient _api;

  static Employee _employee(Map<String, dynamic> data) => Employee.fromJson(data['employee'] as Map<String, dynamic>);

  Future<ApiPage<Employee>> list({String? search, String? status, int page = 1}) => _api.getPage(
    'organization/employees',
    Employee.fromJson,
    query: {'search': search, 'status': status, 'page': page, 'per_page': 50},
  );

  Future<Employee> show(int id) async => _employee(await _api.get('organization/employees/$id'));

  Future<List<GrantablePermission>> catalogue() async => [
    for (final p in (await _api.get('organization/permissions'))['permissions'] as List<dynamic>)
      GrantablePermission.fromJson(p as Map<String, dynamic>),
  ];

  Future<Employee> create({
    required String firstName,
    required String lastName,
    required String phone,
    String? email,
    required String password,
    required String passwordConfirmation,
    String? position,
    required List<String> permissions,
  }) async => _employee(
    await _api.post(
      'organization/employees',
      body: {
        'first_name': firstName.trim(),
        'last_name': lastName.trim(),
        'phone': UzPhone.toE164(phone) ?? phone,
        if (email != null && email.trim().isNotEmpty) 'email': email.trim(),
        'password': password,
        'password_confirmation': passwordConfirmation,
        if (position != null && position.trim().isNotEmpty) 'position': position.trim(),
        'permissions': permissions,
      },
    ),
  );

  /// The complete new set (`[]` removes all).
  Future<List<String>> replacePermissions(int id, List<String> permissions) async =>
      ((await _api.put('organization/employees/$id/permissions', body: {'permissions': permissions}))['permissions']
              as List<dynamic>)
          .cast<String>();

  /// `activate` | `deactivate` | `suspend`.
  Future<Employee> setAccess(int id, String action) async =>
      _employee(await _api.post('organization/employees/$id/$action'));

  Future<void> revokeSessions(int id) => _api.post('organization/employees/$id/revoke-access');

  Future<void> resetPassword(int id, {required String password, required String confirmation}) => _api.post(
    'organization/employees/$id/reset-password',
    body: {'password': password, 'password_confirmation': confirmation},
  );

  Future<void> remove(int id) => _api.delete('organization/employees/$id');
}
