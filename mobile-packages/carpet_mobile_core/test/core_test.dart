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

  test('money and phones in Uzbek style', () {
    expect(Money.format(189980, 'soʻm'), '189${Money.nbsp}980${Money.nbsp}soʻm');
    expect(Money.format(1234567890, 'сум'), ['1', '234', '567', '890', 'сум'].join(Money.nbsp));
    expect(UzPhone.format('+998901234567'), '+998 90 123 45 67');
    expect(UzPhone.toE164('90 123-45-67'), '+998901234567');
  });
}
