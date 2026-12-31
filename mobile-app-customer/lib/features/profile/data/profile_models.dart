import '../../../shared/models/json.dart';

/// `CustomerProfile`.
class CustomerProfile {
  const CustomerProfile({
    required this.name,
    this.firstName,
    this.lastName,
    required this.phone,
    this.email,
    required this.phoneVerified,
    required this.emailVerified,
    required this.preferredLocale,
    this.hasPassword = true,
    this.avatarUrl,
    this.memberSince,
  });

  final String name;
  final String? firstName;
  final String? lastName;
  final String phone;
  final String? email;
  final bool phoneVerified;
  final bool emailVerified;
  final String preferredLocale;

  /// False for an account made with Telegram: no password to change or ask for.
  final bool hasPassword;

  /// Signed, expires after 30 minutes — never cached long-term.
  final String? avatarUrl;
  final DateTime? memberSince;

  String get initials {
    final parts = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
    if (parts.isEmpty) return '?';

    return parts.take(2).map((p) => String.fromCharCode(p.runes.first).toUpperCase()).join();
  }

  factory CustomerProfile.fromJson(Map<String, dynamic> json) {
    final verification = Json.mapOrNull(json['verification']) ?? const {};

    return CustomerProfile(
      name: json['name'] as String,
      firstName: Json.stringOrNull(json['first_name']),
      lastName: Json.stringOrNull(json['last_name']),
      phone: json['phone'] as String,
      email: Json.stringOrNull(json['email']),
      phoneVerified: Json.boolean(verification['phone_verified']),
      emailVerified: Json.boolean(verification['email_verified']),
      preferredLocale: (json['preferred_locale'] as String?) ?? 'uz',
      hasPassword: json['has_password'] != false,
      avatarUrl: Json.stringOrNull(json['avatar_url']),
      memberSince: Json.dateOrNull(json['member_since']),
    );
  }

  /// For the offline cache: everything except the expiring avatar URL.
  Map<String, dynamic> toCacheJson() => {
    'name': name,
    'first_name': firstName,
    'last_name': lastName,
    'phone': phone,
    'email': email,
    'verification': {'phone_verified': phoneVerified, 'email_verified': emailVerified},
    'preferred_locale': preferredLocale,
    'has_password': hasPassword,
    'avatar_url': null,
    'member_since': memberSince?.toIso8601String(),
  };
}
