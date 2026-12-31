import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';

/// What the server sends with an export.
const xlsxContentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

/// Real API responses captured from the development stack (see
/// docs/mobile/organization/TESTING.md "Contract fixtures").
Map<String, dynamic> fixture(String name) =>
    jsonDecode(File('test/fixtures/$name.json').readAsStringSync()) as Map<String, dynamic>;

/// `data` of a fixture.
Map<String, dynamic> fixtureData(String name) => fixture(name)['data'] as Map<String, dynamic>;

Map<String, dynamic> deepCopy(Map<String, dynamic> json) => jsonDecode(jsonEncode(json)) as Map<String, dynamic>;

class FakeResponse {
  const FakeResponse(this.status, this.body, {this.headers = const {}, this.text});

  /// A file download (e.g. an Excel export): [text] is sent as is.
  factory FakeResponse.file(String text, String filename, {String contentType = xlsxContentType}) => FakeResponse(
    200,
    const {},
    text: text,
    headers: {'content-type': contentType, 'content-disposition': 'attachment; filename="$filename"'},
  );

  factory FakeResponse.ok(Map<String, dynamic> data, {int status = 200}) =>
      FakeResponse(status, {'success': true, 'message': 'OK', 'data': data});

  factory FakeResponse.page(List<Map<String, dynamic>> items) => FakeResponse(200, {
    'success': true,
    'message': 'OK',
    'data': <String, dynamic>{'items': items},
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
  final String? text;
}

typedef FakeHandler = FakeResponse Function(RequestOptions request);

/// A Dio adapter answering like the Laravel API. Routes are
/// `"METHOD path"` relative to `/api/v1/` (e.g. `GET organization/orders/6`);
/// unknown routes answer 404 like the real API.
class FakeBackend implements HttpClientAdapter {
  final routes = <String, FakeHandler>{};
  final requests = <RequestOptions>[];
  var offline = false;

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
    await holds['${options.method} ${_path(options)}']?.future;
    if (offline) {
      throw DioException.connectionError(requestOptions: options, reason: 'offline (fake)');
    }
    final handler = routes['${options.method} ${_path(options)}'];
    final response = handler == null ? FakeResponse.error(404, 'Resource not found.') : handler(options);
    if (response.status == -1) {
      throw DioException.receiveTimeout(timeout: const Duration(seconds: 30), requestOptions: options);
    }

    if (response.text != null) {
      return ResponseBody.fromBytes(
        utf8.encode(response.text!),
        response.status,
        headers: {
          for (final h in response.headers.entries) h.key: [h.value],
        },
      );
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

  /// The development-stack answers for the demo factory owner.
  static FakeBackend withFixtures({Map<String, dynamic>? context}) {
    final b = FakeBackend();
    b.json('GET auth/me', fixture('me'));
    b.json(
      'GET organization/context',
      context == null ? fixture('context') : {'success': true, 'message': 'OK', 'data': context},
    );
    b.json('GET organization/orders/summary', fixture('summary'));
    b.on(
      'GET organization/orders',
      (r) => FakeResponse(
        200,
        fixture(r.queryParameters['attention'] == 'needs_acceptance' ? 'orders_attention_acceptance' : 'orders_page'),
      ),
    );
    for (final state in ['pending', 'awaiting', 'washing', 'ready', 'completed', 'cancelled', 'rejected']) {
      final order = fixtureData('order_$state')['order'] as Map<String, dynamic>;
      b.json('GET organization/orders/${order['id']}', fixture('order_$state'));
      b.json('GET organization/orders/${order['id']}/payments', fixture('order_${state}_payments'));
    }
    b.json('GET organization/customers', fixture('customers_page'));
    final customer = fixtureData('customer')['customer'] as Map<String, dynamic>;
    b.json('GET organization/customers/${customer['id']}', fixture('customer'));
    b.json('GET organization/customers/${customer['id']}/statistics', fixture('customer_statistics'));
    b.json('GET organization/customers/${customer['id']}/orders', fixture('customer_orders'));
    b.json('GET organization/customers/${customer['id']}/payments', fixture('customer_payments'));
    b.json('GET organization/services', fixture('services_page'));
    final service = fixtureData('service')['service'] as Map<String, dynamic>;
    b.json('GET organization/services/${service['id']}', fixture('service'));
    b.json('GET organization/services/${service['id']}/prices', fixture('service_prices'));
    b.json('GET organization/employees', fixture('employees_page'));
    final employee = fixtureData('employee')['employee'] as Map<String, dynamic>;
    b.json('GET organization/employees/${employee['id']}', fixture('employee'));
    b.json('GET organization/permissions', fixture('permissions_catalogue'));
    b.json('GET organization/profile', fixture('profile'));
    b.json('GET organization/settings', fixture('settings'));
    b.json('GET organization/settings/working-hours', fixture('working_hours'));
    b.json('GET regions', fixture('regions'));
    b.on('GET organization/settings/districts', (_) => FakeResponse.ok({'district_ids': <int>[]}));
    b.on(
      'GET organization/dashboard',
      (r) => FakeResponse(200, fixture(r.queryParameters['period'] == 'month' ? 'dashboard_month' : 'dashboard')),
    );
    b.on(
      'GET organization/payments',
      (r) => FakeResponse(200, fixture(r.queryParameters['period'] == 'month' ? 'journal_month' : 'journal')),
    );
    // Phase 10 — finance & analytics (captured like the rest).
    b.json('GET organization/expenses', fixture('expenses_page'));
    final expense = fixtureData('expense')['expense'] as Map<String, dynamic>;
    b.json('GET organization/expenses/${expense['id']}', fixture('expense'));
    b.json('GET organization/analytics/trend', fixture('analytics_trend'));
    b.json('GET organization/analytics/services', fixture('analytics_services'));
    b.json('GET organization/analytics/customers', fixture('analytics_customers'));
    final credit = fixtureData('order_credit')['order'] as Map<String, dynamic>;
    b.json('GET organization/orders/${credit['id']}', fixture('order_credit'));
    b.json('GET organization/orders/${credit['id']}/payments', fixture('order_credit_payments'));
    b.json('GET organization/activity', fixture('activity_customers'));
    b.json('POST organization/pricing/preview', fixture('pricing_preview'));
    // Phase 11 — subscription.
    b.json('GET organization/subscription', fixture('subscription'));
    // Phase 13: stored notifications and push devices.
    b.json('GET notifications', fixture('stored_notifications'));
    b.json('GET notifications/unread-count', fixture('notifications_unread_count'));
    for (final n in fixtureData('stored_notifications')['items'] as List<dynamic>) {
      final item = n as Map<String, dynamic>;
      b.json('POST notifications/${item['id']}/read', {
        'success': true,
        'message': 'OK',
        'data': {'notification': item, 'unread_count': 0},
      });
    }
    b.json('POST notifications/read-all', {
      'success': true,
      'message': 'OK',
      'data': {'marked': 1, 'unread_count': 0},
    });
    b.json('POST devices', {
      'success': true,
      'message': 'Device registered.',
      'data': {
        'device': {'id': 1, 'platform': 'android', 'locale': 'uz', 'last_used_at': '2026-10-01T09:00:00+00:00'},
      },
    }, status: 201);
    b.json('DELETE devices', {'success': true, 'message': 'Device removed.', 'data': <String, dynamic>{}});
    b.json('POST auth/logout', {'success': true, 'message': 'Logged out.', 'data': <String, dynamic>{}});

    return b;
  }
}

/// A context for an employee with exactly [permissions] (shape of the real response).
Map<String, dynamic> employeeContext(List<String> permissions) {
  final data = deepCopy(fixtureData('context'));
  data['is_owner'] = false;
  data['permissions'] = permissions;

  return data;
}
