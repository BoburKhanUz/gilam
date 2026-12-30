import '../../../shared/models/json.dart';

/// `User` (auth endpoints).
class AppUser {
  const AppUser({
    required this.id,
    required this.name,
    required this.phone,
    this.email,
    required this.role,
    this.phoneVerifiedAt,
  });

  final int id;
  final String name;
  final String phone;
  final String? email;
  final String role;
  final DateTime? phoneVerifiedAt;

  bool get isCustomer => role == 'customer';
  bool get isSuperAdmin => role == 'super_admin';

  factory AppUser.fromJson(Map<String, dynamic> json) => AppUser(
    id: Json.integer(json['id']),
    name: json['name'] as String,
    phone: json['phone'] as String,
    email: Json.stringOrNull(json['email']),
    role: json['role'] as String,
    phoneVerifiedAt: Json.dateOrNull(json['phone_verified_at']),
  );

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'phone': phone,
    'email': email,
    'role': role,
    'phone_verified_at': phoneVerifiedAt?.toIso8601String(),
  };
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

/// `TelegramLogin`: a sign-in waiting for the bot's code. [request] is this
/// app's secret — never shown, logged or put in a link.
class TelegramLogin {
  const TelegramLogin({required this.request, required this.botUrl, required this.expiresAt});

  final String request;
  final Uri botUrl;
  final DateTime expiresAt;

  bool isExpired(DateTime now) => !now.isBefore(expiresAt);

  factory TelegramLogin.fromJson(Map<String, dynamic> json) => TelegramLogin(
    request: json['request'] as String,
    botUrl: Uri.parse(json['bot_url'] as String),
    expiresAt: DateTime.parse(json['expires_at'] as String),
  );
}
