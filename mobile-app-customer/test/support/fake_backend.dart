import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';

/// Real API responses captured from the development stack (see
/// docs/mobile/TESTING.md "Contract fixtures").
Map<String, dynamic> fixture(String name) =>
    jsonDecode(File('test/fixtures/$name.json').readAsStringSync()) as Map<String, dynamic>;

/// `data` of a fixture.
Map<String, dynamic> fixtureData(String name) => fixture(name)['data'] as Map<String, dynamic>;

Map<String, dynamic> deepCopy(Map<String, dynamic> json) => jsonDecode(jsonEncode(json)) as Map<String, dynamic>;

/// The regions with every district of one region open for customers.
List<Map<String, dynamic>> regionsWithOpen(String? code) => [
  for (final r in (fixtureData('regions')['regions'] as List<dynamic>).cast<Map<String, dynamic>>())
    {
      ...r,
      'districts': [
        for (final d in r['districts'] as List<dynamic>) {...d as Map<String, dynamic>, 'is_open': r['code'] == code},
      ],
    },
];

class FakeResponse {
  const FakeResponse(this.status, this.body, {this.headers = const {}});

  factory FakeResponse.ok(Map<String, dynamic> data, {int status = 200}) =>
      FakeResponse(status, {'success': true, 'message': 'OK', 'data': data});

  factory FakeResponse.page(List<Map<String, dynamic>> items) => FakeResponse(200, {
    'success': true,
    'message': 'OK',
    'data': {'items': items},
    'meta': {
      'pagination': {'current_page': 1, 'per_page': 20, 'total': items.length, 'last_page': 1},
    },
  });

  factory FakeResponse.error(int status, String message, {Map<String, List<String>> errors = const {}, String? code}) =>
      FakeResponse(status, {'success': false, 'message': message, 'errors': errors, 'code': ?code});

  /// The server received the request but the answer never arrived
  /// (receive timeout) — Phase 15 retry tests.
  factory FakeResponse.timeout() => const FakeResponse(-1, {});

  final int status;
  final Map<String, dynamic> body;
  final Map<String, String> headers;
}

typedef FakeHandler = FakeResponse Function(RequestOptions request);

/// A Dio adapter answering like the Laravel API. Routes are
/// `"METHOD path"` relative to `/api/v1/` (e.g. `GET customer/orders/6`);
/// unknown routes answer 404 like the real API.
class FakeBackend implements HttpClientAdapter {
  final routes = <String, FakeHandler>{};
  final requests = <RequestOptions>[];
  var offline = false;

  /// Simulated server time per request (loading states; Phase 15).
  var latency = Duration.zero;

  /// A slow answer: the route answers once the test completes its completer.
  final holds = <String, Completer<void>>{};

  void on(String route, FakeHandler handler) => routes[route] = handler;

  void json(String route, Map<String, dynamic> body, {int status = 200}) =>
      routes[route] = (_) => FakeResponse(status, body);

  List<RequestOptions> sent(String route) => requests.where((r) => '${r.method} ${_path(r)}' == route).toList();

  static String _path(RequestOptions r) => r.uri.path.replaceFirst(RegExp(r'^/api/v1/'), '');

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    if (latency > Duration.zero) await Future<void>.delayed(latency);
    await holds['${options.method} ${_path(options)}']?.future;
    if (offline) {
      throw DioException.connectionError(requestOptions: options, reason: 'offline (fake)');
    }
    final handler = routes['${options.method} ${_path(options)}'];
    final response = handler == null ? FakeResponse.error(404, 'Resource not found.') : handler(options);
    if (response.status == -1) {
      throw DioException.receiveTimeout(timeout: const Duration(seconds: 30), requestOptions: options);
    }

    return ResponseBody.fromString(
      jsonEncode(response.body),
      response.status,
      headers: {
        Headers.contentTypeHeader: ['application/json'],
        'x-request-id': ['test-request'],
        for (final h in response.headers.entries) h.key: [h.value],
      },
    );
  }

  @override
  void close({bool force = false}) {}

  /// The development-stack answers for a signed-in demo customer.
  static FakeBackend withFixtures() {
    final b = FakeBackend();
    b.json('GET auth/me', fixture('me'));
    b.json('GET customer/profile', fixture('profile'));
    b.json('GET customer/addresses', fixture('addresses'));
    b.on('GET regions', (_) => FakeResponse.ok({'regions': regionsWithOpen('andijan')}));
    b.on('GET customer/district-waitlist', (_) => FakeResponse.ok({'district_ids': <int>[]}));
    b.json('GET factories', fixture('factories_page'));
    b.json('GET factories/1', fixture('factory_1'));
    b.json('GET factories/nearby', fixture('factories_nearby'));
    b.json('POST factories/1/estimate', fixture('estimate_factory_1'));
    b.on(
      'GET customer/orders',
      (r) => FakeResponse(200, fixture(r.queryParameters['state'] == 'closed' ? 'orders_closed' : 'orders_open')),
    );
    for (final (id, name) in [
      (2, 'order_pending'),
      (3, 'order_completed'),
      (4, 'order_cancelled'),
      (6, 'order_awaiting'),
      (7, 'order_washing'),
      (8, 'order_overpaid'),
    ]) {
      b.json('GET customer/orders/$id', fixture(name));
    }
    b.json('GET customer/notifications', fixture('notifications'));
    // Phase 13: stored notifications and push devices.
    b.json('GET notifications', fixture('stored_notifications'));
    b.json('GET notifications/unread-count', fixture('notifications_unread_count'));
    for (final n in fixtureData('stored_notifications')['items'] as List<dynamic>) {
      b.json('POST notifications/${(n as Map<String, dynamic>)['id']}/read', fixture('notification_read'));
    }
    b.json('POST notifications/read-all', {
      'success': true,
      'message': 'OK',
      'data': {'marked': 1, 'unread_count': 0},
    });
    b.json('POST devices', fixture('device_registered'), status: 201);
    b.json('DELETE devices', {'success': true, 'message': 'Device removed.', 'data': <String, dynamic>{}});
    b.json('POST auth/logout', {'success': true, 'message': 'Logged out.', 'data': <String, dynamic>{}});

    return b;
  }
}
