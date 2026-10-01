import 'dart:convert';
import 'dart:math';
import 'dart:typed_data';

import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/network/idempotency.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

/// Phase 15 (QF2): one Idempotency-Key per logical write.
class _Recorder implements HttpClientAdapter {
  _Recorder(this.status, this.body);

  final int status;
  final Map<String, dynamic> body;
  final requests = <RequestOptions>[];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);

    return ResponseBody.fromString(
      jsonEncode(body),
      status,
      headers: {
        Headers.contentTypeHeader: ['application/json'],
        'retry-after': ['30'],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

ApiClient _client(HttpClientAdapter adapter) {
  final dio = ApiClient.createDio(Uri.parse('http://localhost:8080/api/v1'))..httpClientAdapter = adapter;

  return ApiClient(dio, tokens: TokenHolder()..token = 't', onUnauthorized: () {});
}

void main() {
  final uuid = RegExp(r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$');

  test('the key is a UUID v4 the API accepts', () {
    final keys = {for (var i = 0; i < 500; i++) IdempotentSubmission.newKey()};
    expect(keys, hasLength(500));
    for (final k in keys) {
      expect(k, matches(uuid));
      expect(k, matches(RegExp(r'^[A-Za-z0-9_-]{16,100}$')));
    }
  });

  test('a retry of the same write reuses its key; a different write or a completed one gets a new key', () {
    final s = IdempotentSubmission(random: Random(1));
    final first = s.keyFor({'amount': 50000, 'method': 'cash'});

    expect(s.keyFor({'amount': 50000, 'method': 'cash'}), first, reason: 'retry after a timeout');
    final changed = s.keyFor({'amount': 40000, 'method': 'cash'});
    expect(changed, isNot(first), reason: 'the user changed the payment: a different write');
    expect(s.keyFor({'amount': 40000, 'method': 'cash'}), changed);

    s.completed();
    expect(
      s.keyFor({'amount': 40000, 'method': 'cash'}),
      isNot(changed),
      reason: 'a second identical payment is a new write',
    );
  });

  test('post sends the key only when given', () async {
    final adapter = _Recorder(201, {'success': true, 'message': 'OK', 'data': <String, dynamic>{}});
    final api = _client(adapter);

    await api.post('organization/orders/1/payments', body: {'amount': 1}, idempotencyKey: 'abcdefgh-1234-5678');
    await api.post('organization/orders/1/refunds', body: {'amount': 1});

    expect(adapter.requests.first.headers['Idempotency-Key'], 'abcdefgh-1234-5678');
    expect(adapter.requests.last.headers.containsKey('Idempotency-Key'), isFalse);
  });

  test('503 is "unavailable" with its code and Retry-After', () async {
    final api = _client(
      _Recorder(503, {'success': false, 'message': 'x', 'errors': <String, dynamic>{}, 'code': 'storage_unavailable'}),
    );

    await expectLater(
      api.post('organization/expenses', body: {}),
      throwsA(
        isA<ApiException>()
            .having((e) => e.kind, 'kind', ApiErrorKind.unavailable)
            .having((e) => e.code, 'code', ApiException.storageUnavailable)
            .having((e) => e.retryAfter, 'retryAfter', const Duration(seconds: 30)),
      ),
    );
  });
}
