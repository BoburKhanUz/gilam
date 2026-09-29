import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/notifications/notification_api.dart';
import 'package:carpet_mobile_core/notifications/stored_notification.dart';
import 'package:carpet_mobile_core/push/push_messaging.dart';
import 'package:carpet_mobile_core/push/push_registrar.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

/// Serves `METHOD path` from [routes] (default 200 `{}`) and records requests.
class _Server implements HttpClientAdapter {
  _Server([this.routes = const {}]);

  final Map<String, (int, Object)> routes;
  final requests = <RequestOptions>[];

  List<String> get calls => [for (final r in requests) '${r.method} ${r.path}'];

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancel) async {
    requests.add(options);
    final (status, data) =
        routes['${options.method} ${options.path}'] ?? (200, {'success': true, 'message': 'OK', 'data': {}});

    return ResponseBody.fromString(
      jsonEncode(data),
      status,
      headers: {
        Headers.contentTypeHeader: ['application/json'],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

NotificationApi _api(_Server server) {
  final dio = Dio(BaseOptions(baseUrl: 'http://api.test/api/v1/'))..httpClientAdapter = server;

  return NotificationApi(ApiClient(dio, tokens: TokenHolder()..token = 'cp_test', onUnauthorized: () {}));
}

Map<String, dynamic> _ok(Map<String, dynamic> data) => {'success': true, 'message': 'OK', 'data': data};

class _FakeMessaging implements PushMessaging {
  _FakeMessaging({this.available = true, this.allowed = true, this.currentToken = 'fcm-token-1'});

  final bool available;
  final bool allowed;
  String? currentToken;
  final refreshes = StreamController<String>.broadcast();
  int permissionRequests = 0;
  int deletions = 0;

  @override
  Future<bool> initialize() async => available;

  @override
  Future<bool> requestPermission() async {
    permissionRequests++;

    return allowed;
  }

  @override
  Future<String?> token() async => currentToken;

  @override
  Stream<String> get tokenRefreshes => refreshes.stream;

  @override
  Stream<PushData> get foregroundMessages => const Stream.empty();

  @override
  Stream<PushData> get openedMessages => const Stream.empty();

  @override
  Future<PushData?> initialMessage() async => null;

  @override
  Future<void> deleteToken() async => deletions++;
}

void main() {
  group('NotificationApi', () {
    test('reads the page, the unread count and the parameters', () async {
      final server = _Server({
        'GET notifications': (
          200,
          {
            ..._ok({
              'items': [
                {
                  'id': '9d7c0e8a-0000-4000-8000-000000000001',
                  'type': 'order.final_priced',
                  'data': {
                    'order_id': 42,
                    'order_number': 'GW-2026-000042',
                    'factory_name': 'Toza',
                    'final_total': 130040,
                  },
                  'read_at': null,
                  'created_at': '2026-10-01T09:00:00+00:00',
                },
                {
                  'id': '9d7c0e8a-0000-4000-8000-000000000002',
                  'type': 'subscription.expiring',
                  'data': {'days': 7, 'ends_at': '2026-10-09T20:00:00+00:00', 'trial': false},
                  'read_at': '2026-10-01T10:00:00+00:00',
                  'created_at': '2026-10-01T08:00:00+00:00',
                },
              ],
              'unread_count': 3,
            }),
            'meta': {
              'pagination': {'current_page': 1, 'per_page': 30, 'total': 32, 'last_page': 2},
            },
          },
        ),
      });

      final result = await _api(server).page();

      expect(server.requests.single.queryParameters, {'page': 1, 'per_page': 30});
      expect(result.unreadCount, 3);
      expect(result.page.hasMore, isTrue);
      final priced = result.page.items.first;
      expect(
        [priced.orderId, priced.orderNumber, priced.factoryName, priced.amount],
        [42, 'GW-2026-000042', 'Toza', 130040],
      );
      expect(priced.isRead, isFalse);
      expect(priced.markedRead(DateTime.utc(2026)).isRead, isTrue);
      final expiring = result.page.items.last;
      expect([expiring.isSubscription, expiring.days, expiring.orderId, expiring.isRead], [true, 7, null, true]);
      expect(expiring.endsAt, DateTime.utc(2026, 10, 9, 20));
    });

    test('marks read and manages devices', () async {
      final server = _Server({
        'POST notifications/abc/read': (200, _ok({'unread_count': 4})),
        'GET notifications/unread-count': (200, _ok({'unread_count': 5})),
      });
      final api = _api(server);

      expect(await api.markRead('abc'), 4);
      expect(await api.unreadCount(), 5);
      await api.markAllRead();
      await api.registerDevice(token: 'tok', platform: 'android', locale: 'ru');
      await api.removeDevice('tok');

      expect(server.calls, [
        'POST notifications/abc/read',
        'GET notifications/unread-count',
        'POST notifications/read-all',
        'POST devices',
        'DELETE devices',
      ]);
      expect(server.requests[3].data, {'token': 'tok', 'platform': 'android', 'locale': 'ru'});
      expect(server.requests[4].data, {'token': 'tok'});
      expect(server.requests.every((r) => r.headers['Authorization'] == 'Bearer cp_test'), isTrue);
    });

    test('a notification without data still parses', () {
      final n = StoredNotification.fromJson({
        'id': 'x',
        'type': 'order.new',
        'data': null,
        'read_at': null,
        'created_at': '2026-10-01T09:00:00Z',
      });
      expect([n.orderId, n.amount, n.endsAt], [null, null, null]);
    });
  });

  group('PushRegistrar', () {
    test(
      'registers the token with the app language after permission, and again on rotation / language change',
      () async {
        final server = _Server();
        final messaging = _FakeMessaging();
        var locale = 'uz';
        final registrar = PushRegistrar(
          api: _api(server),
          messaging: messaging,
          locale: () => locale,
          platform: 'android',
        );

        await registrar.start();
        expect(messaging.permissionRequests, 1);
        expect(server.requests.single.data, {'token': 'fcm-token-1', 'platform': 'android', 'locale': 'uz'});
        expect(registrar.registeredToken, 'fcm-token-1');

        messaging.refreshes.add('fcm-token-2');
        await pumpEventQueue();
        expect(server.requests.last.data, {'token': 'fcm-token-2', 'platform': 'android', 'locale': 'uz'});

        locale = 'ru';
        await registrar.localeChanged();
        expect(server.requests.last.data, {'token': 'fcm-token-2', 'platform': 'android', 'locale': 'ru'});

        await registrar.stop();
        expect(server.calls.last, 'DELETE devices');
        expect(server.requests.last.data, {'token': 'fcm-token-2'});
        expect(messaging.deletions, 1);
        expect(registrar.registeredToken, isNull);

        // After sign-out a rotation registers nothing.
        messaging.refreshes.add('fcm-token-3');
        await pumpEventQueue();
        expect(server.requests, hasLength(4));
      },
    );

    test('nothing is sent without Firebase, without permission or without a token', () async {
      for (final messaging in [
        _FakeMessaging(available: false),
        _FakeMessaging(allowed: false),
        _FakeMessaging(currentToken: null),
      ]) {
        final server = _Server();
        final registrar = PushRegistrar(api: _api(server), messaging: messaging, locale: () => 'uz');
        await registrar.start();
        await registrar.localeChanged();
        await registrar.stop();
        expect(server.requests, isEmpty);
        expect(messaging.deletions, 0);
      }
      await PushRegistrar(api: _api(_Server()), messaging: const DisabledPushMessaging(), locale: () => 'uz').start();
    });

    test('a failing server never breaks sign-in or sign-out', () async {
      final server = _Server({
        'POST devices': (500, {'success': false, 'message': 'Server error'}),
        'DELETE devices': (500, {'success': false, 'message': 'Server error'}),
      });
      final registrar = PushRegistrar(api: _api(server), messaging: _FakeMessaging(), locale: () => 'uz');

      await registrar.start();
      expect(registrar.registeredToken, isNull, reason: 'not registered, so nothing to remove');
      await registrar.stop();
      expect(server.calls, ['POST devices']);
    });

    test('an expired session forgets the token without calling the server', () async {
      final server = _Server();
      final messaging = _FakeMessaging();
      final registrar = PushRegistrar(api: _api(server), messaging: messaging, locale: () => 'uz');
      await registrar.start();

      await registrar.forget();
      messaging.refreshes.add('fcm-token-2');
      await pumpEventQueue();
      await registrar.stop();

      expect(server.calls, ['POST devices']);
      expect(messaging.deletions, 0);
    });

    test('push data exposes the routing fields', () {
      const data = PushData({'notification_id': 'n1', 'type': 'order.ready', 'order_id': '42'});
      expect([data.notificationId, data.type, data.orderId], ['n1', 'order.ready', 42]);
      expect(const PushData({'type': 'subscription.expired'}).orderId, isNull);
    });
  });
}
