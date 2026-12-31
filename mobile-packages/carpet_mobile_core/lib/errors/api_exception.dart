import 'dart:convert';

import 'package:dio/dio.dart';

/// Every failure of an API call, typed (docs/api/README.md "Errors").
enum ApiErrorKind {
  network,
  timeout,
  unauthorized,
  forbidden,
  notFound,
  conflict,

  /// 422 with field errors.
  validation,

  /// 422 business-rule refusal (no field errors), maybe with a [ApiException.code].
  rule,
  rateLimited,

  /// 503: a dependency (storage, cache) is down; nothing was saved
  /// (Phase 15) — with a [ApiException.code] and a [ApiException.retryAfter].
  unavailable,
  server,
  unknown,
}

class ApiException implements Exception {
  const ApiException(
    this.kind, {
    this.statusCode,
    this.message,
    this.fieldErrors = const {},
    this.code,
    this.details = const {},
    this.requestId,
    this.retryAfter,
  });

  final ApiErrorKind kind;
  final int? statusCode;

  /// The server's `message` (English, shown as secondary detail only).
  final String? message;
  final Map<String, List<String>> fieldErrors;

  /// Stable rule code, e.g. `customer_blocked` (Phase 8, G5).
  final String? code;

  /// Machine-readable fields that come with some codes (Phase 11):
  /// `feature` with `feature_not_in_plan`; `limit`, `allowed`, `used` with
  /// `plan_limit_reached`.
  final Map<String, Object?> details;

  /// `X-Request-Id` for support.
  final String? requestId;
  final Duration? retryAfter;

  static const customerBlocked = 'customer_blocked';
  static const orderAlreadyReviewed = 'order_already_reviewed';
  static const factoryNotAcceptingOrders = 'factory_not_accepting_orders';

  /// The order's address (SERVICE_AREAS.md): the service has not started in
  /// its district, the company does not go there, or it names no district.
  static const districtNotOpen = 'district_not_open';
  static const districtNotServed = 'district_not_served';
  static const districtRequired = 'district_required';
  static const districtAlreadyOpen = 'district_already_open';
  static const subscriptionReadOnly = 'subscription_read_only';
  static const featureNotInPlan = 'feature_not_in_plan';
  static const planLimitReached = 'plan_limit_reached';
  static const storageUnavailable = 'storage_unavailable';
  static const serviceUnavailable = 'service_unavailable';
  static const idempotencyKeyReused = 'idempotency_key_reused';
  static const idempotencyInProgress = 'idempotency_request_in_progress';

  /// 403 for the owner and staff of a suspended factory: only the platform
  /// can lift it (FINAL_SYSTEM_CHECK C2).
  static const factorySuspended = 'factory_suspended';

  /// Not sent by the server: the sign-in answered 202 with a two-factor
  /// challenge instead of a token (Phase 16b). Only Super Admins have
  /// two-factor authentication, and they use the web panel (Phase 16c).
  static const twoFactorChallenge = 'two_factor_challenge';

  /// The customer sign-in with Telegram: this server has no bot; the sign-in
  /// expired, was used or ran out of attempts (TELEGRAM_LOGIN.md).
  static const telegramLoginUnavailable = 'telegram_login_unavailable';
  static const telegramLoginExpired = 'telegram_login_expired';

  /// The customer sign-in with an SMS code: no provider or the message was
  /// not taken; the sign-in expired, was used or ran out of attempts
  /// (SMS_LOGIN.md).
  static const smsLoginUnavailable = 'sms_login_unavailable';
  static const smsLoginExpired = 'sms_login_expired';

  /// An account of another app — a factory owner's or employee's, or a Super
  /// Admin's: sent by the server for a sign-in with a code; the
  /// customer app also refuses one itself (Phase 16c).
  static const staffAccount = 'staff_account';
  static const adminAccount = 'admin_account';

  static const _detailKeys = ['feature', 'limit', 'allowed', 'used'];

  bool get isOffline => kind == ApiErrorKind.network || kind == ApiErrorKind.timeout;

  String? firstFieldError(String field) => fieldErrors[field]?.firstOrNull;

  factory ApiException.fromDio(DioException e) {
    switch (e.type) {
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.sendTimeout:
      case DioExceptionType.receiveTimeout:
      case DioExceptionType.transformTimeout:
        return const ApiException(ApiErrorKind.timeout);
      case DioExceptionType.connectionError:
        return const ApiException(ApiErrorKind.network);
      case DioExceptionType.badResponse:
        return ApiException.fromResponse(e.response!);
      case DioExceptionType.cancel:
      case DioExceptionType.badCertificate:
      case DioExceptionType.unknown:
        return ApiException(e.error is ApiException ? (e.error! as ApiException).kind : ApiErrorKind.network);
    }
  }

  factory ApiException.fromResponse(Response<dynamic> response) {
    final status = response.statusCode ?? 0;
    final body = _bodyOf(response.data);
    final errors = <String, List<String>>{};
    final rawErrors = body['errors'];
    if (rawErrors is Map) {
      rawErrors.forEach((key, value) {
        if (value is List) errors['$key'] = value.map((v) => '$v').toList();
      });
    }
    final retryHeader = response.headers.value('retry-after');
    final retrySeconds = retryHeader == null ? null : int.tryParse(retryHeader);

    final kind = switch (status) {
      401 => ApiErrorKind.unauthorized,
      403 => ApiErrorKind.forbidden,
      404 => ApiErrorKind.notFound,
      409 => ApiErrorKind.conflict,
      422 => errors.isEmpty ? ApiErrorKind.rule : ApiErrorKind.validation,
      429 => ApiErrorKind.rateLimited,
      503 => ApiErrorKind.unavailable,
      >= 500 => ApiErrorKind.server,
      _ => ApiErrorKind.unknown,
    };

    return ApiException(
      kind,
      statusCode: status,
      message: body['message'] is String ? body['message'] as String : null,
      fieldErrors: errors,
      code: body['code'] is String ? body['code'] as String : null,
      details: {
        for (final key in _detailKeys)
          if (body.containsKey(key)) key: body[key],
      },
      requestId: response.headers.value('x-request-id'),
      retryAfter: retrySeconds == null ? null : Duration(seconds: retrySeconds),
    );
  }

  /// The error envelope, also when the request asked for bytes (downloads).
  static Map<String, dynamic> _bodyOf(Object? data) {
    if (data is Map) return Map<String, dynamic>.from(data);
    if (data is List<int>) {
      try {
        final decoded = jsonDecode(utf8.decode(data));
        if (decoded is Map) return Map<String, dynamic>.from(decoded);
      } on FormatException {
        // Not JSON: no envelope.
      }
    }

    return const <String, dynamic>{};
  }

  @override
  String toString() => 'ApiException(${kind.name}, $statusCode, $code)';
}
