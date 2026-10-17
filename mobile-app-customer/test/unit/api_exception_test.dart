import 'package:carpet_customer/core/errors/api_exception.dart';
import 'package:carpet_customer/core/errors/error_messages.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

Response<dynamic> _response(int status, Map<String, dynamic> body, {Map<String, List<String>> headers = const {}}) =>
    Response(
      requestOptions: RequestOptions(path: '/x'),
      statusCode: status,
      data: body,
      headers: Headers.fromMap(headers),
    );

void main() {
  test('maps every status the API documents', () {
    final cases = {
      401: ApiErrorKind.unauthorized,
      403: ApiErrorKind.forbidden,
      404: ApiErrorKind.notFound,
      409: ApiErrorKind.conflict,
      429: ApiErrorKind.rateLimited,
      500: ApiErrorKind.server,
      502: ApiErrorKind.server,
      503: ApiErrorKind.unavailable,
      418: ApiErrorKind.unknown,
    };
    cases.forEach((status, kind) {
      expect(
        ApiException.fromResponse(_response(status, {'success': false, 'message': 'x', 'errors': <String, dynamic>{}}))
            .kind,
        kind,
        reason: '$status',
      );
    });
  });

  test('422 with field errors is validation; the real API response parses', () {
    final e = ApiException.fromResponse(
      _response(
        422,
        fixture('error_validation'),
        headers: {
          'x-request-id': ['abc'],
        },
      ),
    );
    expect(e.kind, ApiErrorKind.validation);
    expect(e.fieldErrors.keys, containsAll(['total', 'items.0.length']));
    expect(e.firstFieldError('total'), isNotEmpty);
    expect(e.requestId, 'abc');
  });

  test('422 without field errors is a rule refusal, keeping the server message and code', () {
    final rule = ApiException.fromResponse(_response(422, fixture('error_rule')));
    expect(rule.kind, ApiErrorKind.rule);
    expect(rule.message, isNotEmpty);
    expect(rule.code, isNull);

    final blocked = ApiException.fromResponse(
      _response(422, {
        'success': false,
        'message': 'blocked',
        'errors': <String, dynamic>{},
        'code': 'customer_blocked',
      }),
    );
    expect(blocked.code, ApiException.customerBlocked);
  });

  test('429 carries Retry-After', () {
    final e = ApiException.fromResponse(
      _response(
        429,
        {'success': false, 'message': 'x', 'errors': <String, dynamic>{}},
        headers: {
          'retry-after': ['42'],
        },
      ),
    );
    expect(e.retryAfter, const Duration(seconds: 42));
  });

  test('transport failures are network or timeout', () {
    final options = RequestOptions(path: '/x');
    expect(
      ApiException.fromDio(DioException.connectionError(requestOptions: options, reason: 'x')).kind,
      ApiErrorKind.network,
    );
    expect(
      ApiException.fromDio(DioException.connectionTimeout(requestOptions: options, timeout: Duration.zero)).kind,
      ApiErrorKind.timeout,
    );
    expect(
      ApiException.fromDio(DioException.receiveTimeout(requestOptions: options, timeout: Duration.zero)).kind,
      ApiErrorKind.timeout,
    );
    expect(const ApiException(ApiErrorKind.network).isOffline, isTrue);
  });

  group('friendly messages (uz)', () {
    final l = l10n('uz');

    test('status codes become plain Uzbek', () {
      expect(ErrorMessage.of(l, const ApiException(ApiErrorKind.network)).title, 'Internet aloqasi mavjud emas.');
      expect(ErrorMessage.of(l, const ApiException(ApiErrorKind.validation)).title, 'Maʼlumotlarni tekshiring.');
      expect(ErrorMessage.of(l, const ApiException(ApiErrorKind.rateLimited)).title, l.errorRateLimited);
      expect(ErrorMessage.of(l, const ApiException(ApiErrorKind.server)).title, l.errorServer);
      expect(ErrorMessage.of(l, StateError('x')).title, l.errorUnknown);
    });

    test('rule codes are explained specifically', () {
      expect(
        ErrorMessage.of(l, const ApiException(ApiErrorKind.rule, code: 'customer_blocked')).title,
        'Buyurtma berish hozircha mavjud emas.',
      );
      expect(
        ErrorMessage.of(l, const ApiException(ApiErrorKind.rule, code: 'factory_not_accepting_orders')).title,
        'Ushbu xizmat hozircha buyurtma qabul qilmayapti.',
      );
    });

    test('a suspended / unknown factory reads as "not taking orders"; sign-in errors read as such', () {
      expect(
        ErrorMessage.of(l, const ApiException(ApiErrorKind.notFound), context: ErrorContext.factory).title,
        l.errorFactoryUnavailable,
      );
      expect(ErrorMessage.of(l, const ApiException(ApiErrorKind.notFound)).title, l.errorNotFound);
      expect(
        ErrorMessage.of(l, const ApiException(ApiErrorKind.unauthorized), context: ErrorContext.signIn).title,
        l.invalidCredentials,
      );
      expect(
        ErrorMessage.of(l, const ApiException(ApiErrorKind.forbidden), context: ErrorContext.signIn).title,
        l.accountSuspended,
      );
      // Phase 16c: a two-factor challenge (a Super Admin) is not a suspension.
      for (final code in ['uz', 'ru']) {
        expect(
          ErrorMessage.of(
            l10n(code),
            const ApiException(ApiErrorKind.forbidden, statusCode: 202, code: ApiException.twoFactorChallenge),
            context: ErrorContext.signIn,
          ).title,
          l10n(code).accountForAdminPanel,
        );
        // Nor is an account of another app (staff, a Super Admin without a challenge).
        expect(
          ErrorMessage.of(
            l10n(code),
            const ApiException(ApiErrorKind.forbidden, code: ApiException.staffAccount),
            context: ErrorContext.signIn,
          ).title,
          l10n(code).accountForOrganizationApp,
        );
        expect(
          ErrorMessage.of(
            l10n(code),
            const ApiException(ApiErrorKind.forbidden, code: ApiException.adminAccount),
            context: ErrorContext.signIn,
          ).title,
          l10n(code).accountForAdminPanel,
        );
      }
      expect(l10n('ru').accountForOrganizationApp, contains('приложения предприятия'));
    });

    test('a meaningful backend rule message is never hidden', () {
      final message = ErrorMessage.of(
        l,
        const ApiException(ApiErrorKind.rule, message: 'This order can no longer be cancelled.'),
      );
      expect(message.title, l.errorRule);
      expect(message.detail, 'This order can no longer be cancelled.');
      expect(message.text, contains('no longer be cancelled'));
    });

    test('Phase 15: an outage says nothing was saved; a timed-out order says retrying is safe', () {
      final storage = ApiException.fromResponse(
        _response(
          503,
          {
            'success': false,
            'message': 'File storage is temporarily unavailable.',
            'errors': <String, dynamic>{},
            'code': 'storage_unavailable',
          },
          headers: {
            'retry-after': ['30'],
          },
        ),
      );
      expect(storage.kind, ApiErrorKind.unavailable);
      expect(storage.retryAfter, const Duration(seconds: 30));
      expect(ErrorMessage.of(l, storage).title, l.errorStorageUnavailable);
      expect(l.errorStorageUnavailable, contains('Hech narsa saqlanmadi'));
      expect(
        ErrorMessage.of(l, const ApiException(ApiErrorKind.unavailable, code: 'service_unavailable')).title,
        l.errorServiceUnavailable,
      );
      expect(ErrorMessage.of(l, const ApiException(ApiErrorKind.timeout)).title, l.errorTimeout);
      expect(
        ErrorMessage.of(l, const ApiException(ApiErrorKind.timeout), context: ErrorContext.placeOrder).title,
        l.errorTimeoutSafeRetry,
      );
      expect(
        ErrorMessage.of(l, const ApiException(ApiErrorKind.conflict, code: 'idempotency_request_in_progress')).title,
        l.errorStillProcessing,
      );
    });
  });
}
