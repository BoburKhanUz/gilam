import 'package:carpet_mobile_core/models/json.dart';

import '../../subscription/data/subscription_models.dart';

/// `User` (auth endpoints).
class AppUser {
  const AppUser({required this.id, required this.name, required this.phone, this.email, required this.role});

  final int id;
  final String name;
  final String phone;
  final String? email;
  final String role;

  /// Only factory staff use this app; customers and the Super Admin have their own clients.
  bool get isStaff => role == 'factory_owner' || role == 'employee';

  factory AppUser.fromJson(Map<String, dynamic> json) => AppUser(
    id: Json.integer(json['id']),
    name: json['name'] as String,
    phone: json['phone'] as String,
    email: Json.stringOrNull(json['email']),
    role: json['role'] as String,
  );

  Map<String, dynamic> toJson() => {'id': id, 'name': name, 'phone': phone, 'email': email, 'role': role};
}

/// `AuthSuccess.data`: the user and a new token.
class AuthResult {
  const AuthResult(this.user, this.token, this.expiresAt);

  final AppUser user;
  final String token;
  final DateTime? expiresAt;

  factory AuthResult.fromJson(Map<String, dynamic> data) {
    final token = Json.map(data['token']);

    return AuthResult(
      AppUser.fromJson(Json.map(data['user'])),
      token['access_token'] as String,
      Json.dateOrNull(token['expires_at']),
    );
  }
}

/// `GET organization/context`: the factory the user acts for (resolved by
/// the server — never chosen by the app) and their effective permissions.
class OrgContext {
  const OrgContext({
    required this.factoryId,
    required this.factoryName,
    required this.factoryStatus,
    required this.isOwner,
    required this.permissions,
    this.subscription = SubscriptionSummary.unknown,
  });

  final int factoryId;
  final String factoryName;
  final String factoryStatus;
  final bool isOwner;
  final Set<String> permissions;

  /// Phase 11: state, read-only, plan features and limits (no prices).
  final SubscriptionSummary subscription;

  static const none = OrgContext(factoryId: 0, factoryName: '', factoryStatus: '', isOwner: false, permissions: {});

  /// A UI hint only: the API enforces every permission itself.
  bool can(String permission) => permissions.contains(permission);

  bool canAll(Iterable<String> required) => required.every(permissions.contains);

  factory OrgContext.fromJson(Map<String, dynamic> json) {
    final factory = Json.map(json['factory']);

    return OrgContext(
      factoryId: Json.integer(json['factory_id']),
      factoryName: factory['display_name'] as String,
      factoryStatus: factory['status'] as String,
      isOwner: Json.boolean(json['is_owner']),
      permissions: {...(json['permissions'] as List<dynamic>).cast<String>()},
      subscription: json['subscription'] == null
          ? SubscriptionSummary.unknown
          : SubscriptionSummary.fromJson(Json.map(json['subscription'])),
    );
  }

  Map<String, dynamic> toJson() => {
    'factory_id': factoryId,
    'factory': {'id': factoryId, 'display_name': factoryName, 'status': factoryStatus},
    'is_owner': isOwner,
    'permissions': permissions.toList()..sort(),
    'subscription': ?subscription.toJson(),
  };
}
