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

  /// `X-Request-Id` for support.
  final String? requestId;
  final Duration? retryAfter;

  static const customerBlocked = 'customer_blocked';
  static const factoryNotAcceptingOrders = 'factory_not_accepting_orders';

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
    final body = response.data is Map ? Map<String, dynamic>.from(response.data as Map) : const <String, dynamic>{};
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
      >= 500 => ApiErrorKind.server,
      _ => ApiErrorKind.unknown,
    };

    return ApiException(
      kind,
      statusCode: status,
      message: body['message'] is String ? body['message'] as String : null,
      fieldErrors: errors,
      code: body['code'] is String ? body['code'] as String : null,
      requestId: response.headers.value('x-request-id'),
      retryAfter: retrySeconds == null ? null : Duration(seconds: retrySeconds),
    );
  }

  @override
  String toString() => 'ApiException(${kind.name}, $statusCode, $code)';
}
