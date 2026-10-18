import 'dart:convert';
import 'dart:typed_data';

import 'package:carpet_mobile_core/config/app_config.dart';
import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:carpet_mobile_core/utils/money.dart';
import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

/// Answers every request with [status] and [body], recording the request.
class _Adapter implements HttpClientAdapter {
  _Adapter(this.status, this.body);

  final int status;
  final Object body;
  RequestOptions? last;

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    last = options;

    return ResponseBody.fromString(
      jsonEncode(body),
      status,
      headers: {
        Headers.contentTypeHeader: ['application/json'],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

/// Answers with raw bytes (a file download).
class _BytesAdapter implements HttpClientAdapter {
  _BytesAdapter(this.status, this.bytes, this.headers);

  final int status;
  final Uint8List bytes;
  final Map<String, List<String>> headers;
  RequestOptions? last;

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    last = options;

    return ResponseBody.fromBytes(bytes, status, headers: headers);
  }

  @override
  void close({bool force = false}) {}
}

class _Client {
  _Client(this.token);

  final String? token;

  ApiClient withAdapter(HttpClientAdapter adapter) {
    final dio = ApiClient.createDio(Uri.parse('http://localhost:8080/api/v1'))..httpClientAdapter = adapter;

    return ApiClient(dio, tokens: TokenHolder()..token = token, onUnauthorized: () {});
  }
}

void main() {
  ApiClient client(_Adapter adapter, {void Function()? onUnauthorized, String? token}) {
    final dio = ApiClient.createDio(Uri.parse('http://localhost:8080/api/v1'))..httpClientAdapter = adapter;

    return ApiClient(dio, tokens: TokenHolder()..token = token, onUnauthorized: onUnauthorized ?? () {});
  }

  test('an app without maps needs no tile provider, one with maps does', () {
    final noMap = AppConfig.resolve(
      env: 'production',
      apiBaseUrl: 'https://api.example.uz/api/v1/',
      mapTileUrl: '',
      isWeb: false,
      usesMap: false,
    );
    expect(noMap.apiBaseUrl.toString(), 'https://api.example.uz/api/v1');
    expect(noMap.mapTileUrl, '');
    expect(
      () => AppConfig.resolve(
        env: 'production',
        apiBaseUrl: 'https://api.example.uz/api/v1',
        mapTileUrl: '',
        isWeb: false,
      ),
      throwsA(isA<ConfigException>()),
    );
    expect(
      () => AppConfig.resolve(
        env: 'staging',
        apiBaseUrl: 'http://api.example.uz/api/v1',
        mapTileUrl: '',
        isWeb: false,
        usesMap: false,
      ),
      throwsA(isA<ConfigException>()),
      reason: 'https outside development',
    );
  });

  test('an error DSN is optional, must be a DSN, and https outside development (Phase 16c)', () {
    AppConfig production(String dsn) => AppConfig.resolve(
      env: 'production',
      apiBaseUrl: 'https://api.example.uz/api/v1',
      mapTileUrl: '',
      isWeb: false,
      usesMap: false,
      errorDsn: dsn,
    );

    expect(production('').errorDsn, isNull);
    expect(production('  ').errorDsn, isNull);
    expect(production('https://abc123@errors.example.uz/7').errorDsn, 'https://abc123@errors.example.uz/7');
    for (final bad in [
      'not a dsn',
      'https://errors.example.uz/7',
      'https://abc@errors.example.uz/x',
      'http://abc@errors.example.uz/7',
    ]) {
      expect(() => production(bad), throwsA(isA<ConfigException>()), reason: bad);
    }
    final dev = AppConfig.resolve(
      env: 'development',
      apiBaseUrl: '',
      mapTileUrl: '',
      isWeb: false,
      errorDsn: 'http://abc@10.0.2.2:8000/3',
    );
    expect(dev.errorDsn, 'http://abc@10.0.2.2:8000/3', reason: 'a local GlitchTip in development');
  });

  test('pages keep the other data keys (journal totals)', () {
    final page = ApiPage.parse({
      'data': {
        'items': [
          {'id': 1},
        ],
        'totals': {'payments': 50000, 'net': 50000},
      },
      'meta': {
        'pagination': {'current_page': 1, 'per_page': 20, 'total': 1, 'last_page': 1},
      },
    }, (json) => json['id'] as int);
    expect(page.items, [1]);
    expect(page.hasMore, isFalse);
    expect(page.extra, {
      'totals': {'payments': 50000, 'net': 50000},
    });
  });

  test('PUT sends the body with the bearer token and unwraps data', () async {
    final adapter = _Adapter(200, {
      'success': true,
      'message': 'OK',
      'data': {
        'permissions': ['orders.view'],
      },
    });
    final data = await client(adapter, token: 'cp_secret').put(
      'organization/employees/5/permissions',
      body: {
        'permissions': ['orders.view'],
      },
    );
    expect(data['permissions'], ['orders.view']);
    expect(adapter.last!.method, 'PUT');
    expect(adapter.last!.headers['Authorization'], 'Bearer cp_secret');
  });

  test('403 becomes a typed forbidden error; 401 with a token signs out', () async {
    Future<ApiException> fail(int status, {void Function()? onUnauthorized}) async {
      try {
        await client(
          _Adapter(status, {'success': false, 'message': 'No', 'errors': <String, Object>{}}),
          onUnauthorized: onUnauthorized,
          token: 't',
        ).post('organization/orders/1/accept');
      } on ApiException catch (e) {
        return e;
      }
      throw StateError('no error');
    }

    expect((await fail(403)).kind, ApiErrorKind.forbidden);
    var signedOut = false;
    expect((await fail(401, onUnauthorized: () => signedOut = true)).kind, ApiErrorKind.unauthorized);
    expect(signedOut, isTrue);
  });

  test('subscription refusals keep their code and details', () async {
    Future<ApiException> fail(Map<String, Object> body, int status) async {
      try {
        await client(_Adapter(status, body), token: 't').post('organization/employees');
      } on ApiException catch (e) {
        return e;
      }
      throw StateError('no error');
    }

    final feature = await fail({
      'success': false,
      'message': 'No',
      'errors': <String, Object>{},
      'code': 'feature_not_in_plan',
      'feature': 'exports',
    }, 403);
    expect(feature.kind, ApiErrorKind.forbidden);
    expect(feature.code, ApiException.featureNotInPlan);
    expect(feature.details, {'feature': 'exports'});

    final limit = await fail({
      'success': false,
      'message': 'No',
      'errors': <String, Object>{},
      'code': 'plan_limit_reached',
      'limit': 'max_employees',
      'allowed': 2,
      'used': 2,
    }, 422);
    expect(limit.kind, ApiErrorKind.rule);
    expect(limit.details, {'limit': 'max_employees', 'allowed': 2, 'used': 2});
  });

  test('a download returns bytes and the file name; its errors are typed', () async {
    final csv = Uint8List.fromList(utf8.encode('\u{FEFF}id,amount\r\n1,100\r\n'));
    final ok = _BytesAdapter(200, csv, {
      Headers.contentTypeHeader: ['text/csv; charset=UTF-8'],
      'content-disposition': ['attachment; filename="payments_2026-10-01_2026-10-31.csv"'],
    });
    final file = await _Client('t')
        .withAdapter(ok)
        .download('organization/exports/payments', query: {'period': 'month', 'type': null});
    expect(file.bytes, csv);
    expect(file.filename, 'payments_2026-10-01_2026-10-31.csv');
    expect(file.contentType, 'text/csv; charset=UTF-8');
    expect(ok.last!.queryParameters, {'period': 'month'});

    final refused = _BytesAdapter(
      403,
      Uint8List.fromList(
        utf8.encode(
          jsonEncode({
            'success': false,
            'message': 'No',
            'errors': <String, Object>{},
            'code': 'feature_not_in_plan',
            'feature': 'exports',
          }),
        ),
      ),
      {
        Headers.contentTypeHeader: ['application/json'],
      },
    );
    try {
      await _Client('t').withAdapter(refused).download('organization/exports/payments');
      fail('no error');
    } on ApiException catch (e) {
      expect(e.kind, ApiErrorKind.forbidden);
      expect(e.code, ApiException.featureNotInPlan);
      expect(e.details['feature'], 'exports');
    }
  });

  test('money and phones in Uzbek style', () {
    expect(Money.format(189980, 'soʻm'), '189${Money.nbsp}980${Money.nbsp}soʻm');
    expect(Money.format(1234567890, 'сум'), ['1', '234', '567', '890', 'сум'].join(Money.nbsp));
    expect(UzPhone.format('+998901234567'), '+998 90 123 45 67');
    expect(UzPhone.toE164('90 123-45-67'), '+998901234567');
  });
}
