import 'package:carpet_mobile_core/models/json.dart';

/// `Employee` with its login account.
class Employee {
  const Employee({
    required this.id,
    this.position,
    this.hiredOn,
    required this.status,
    required this.hasAccess,
    required this.userId,
    this.firstName,
    this.lastName,
    required this.name,
    required this.phone,
    this.email,
    required this.accountStatus,
    this.lastLoginAt,
    this.permissions,
  });

  final int id;
  final String? position;
  final String? hiredOn;

  /// Employment: `active` | `inactive`.
  final String status;

  /// Employment and login both active.
  final bool hasAccess;
  final int userId;
  final String? firstName;
  final String? lastName;
  final String name;
  final String phone;
  final String? email;

  /// Login: `active` | `suspended`.
  final String accountStatus;
  final DateTime? lastLoginAt;

  /// Present on the detail.
  final List<String>? permissions;

  bool get isSuspended => accountStatus == 'suspended';
  bool get isActive => status == 'active';

  factory Employee.fromJson(Map<String, dynamic> json) {
    final account = Json.map(json['account']);

    return Employee(
      id: Json.integer(json['id']),
      position: Json.stringOrNull(json['position']),
      hiredOn: Json.stringOrNull(json['hired_on']),
      status: json['status'] as String,
      hasAccess: Json.boolean(json['has_access']),
      userId: Json.integer(account['id']),
      firstName: Json.stringOrNull(account['first_name']),
      lastName: Json.stringOrNull(account['last_name']),
      name: account['name'] as String,
      phone: account['phone'] as String,
      email: Json.stringOrNull(account['email']),
      accountStatus: account['status'] as String,
      lastLoginAt: Json.dateOrNull(account['last_login_at']),
      permissions: (json['permissions'] as List<dynamic>?)?.cast<String>(),
    );
  }
}

/// One grantable permission (`GET organization/permissions`).
class GrantablePermission {
  const GrantablePermission({required this.key, required this.group, required this.label});

  final String key;
  final String group;
  final String label;

  factory GrantablePermission.fromJson(Map<String, dynamic> json) =>
      GrantablePermission(key: json['key'] as String, group: json['group'] as String, label: json['label'] as String);
}
