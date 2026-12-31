@Tags(['live'])
library;

import 'dart:io';

import 'package:carpet_customer/core/errors/api_exception.dart';
import 'package:carpet_customer/core/network/api_client.dart';
import 'package:carpet_customer/core/storage/local_store.dart';
import 'package:carpet_customer/features/addresses/data/address_repository.dart';
import 'package:carpet_customer/features/auth/data/auth_models.dart';
import 'package:carpet_customer/features/auth/data/auth_repository.dart';
import 'package:carpet_customer/features/estimates/data/estimate_repository.dart';
import 'package:carpet_customer/features/factories/data/factory_models.dart';
import 'package:carpet_customer/features/factories/data/factory_repository.dart';
import 'package:carpet_customer/features/orders/data/order_models.dart';
import 'package:carpet_customer/features/orders/data/order_repository.dart';
import 'package:carpet_customer/features/profile/data/profile_repository.dart';
import 'package:carpet_mobile_core/notifications/notification_api.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// The app's real repositories against a running API (docs/mobile/TESTING.md):
///   LIVE_API_BASE_URL=http://localhost:8080/api/v1 LIVE_LOGIN=… LIVE_PASSWORD=… flutter test test/live
/// Credentials come from the environment only. Places one order and cancels it.
void main() {
  final env = Platform.environment;
  final base = env['LIVE_API_BASE_URL'];
  final skip = base == null || env['LIVE_LOGIN'] == null || env['LIVE_PASSWORD'] == null
      ? 'set LIVE_API_BASE_URL, LIVE_LOGIN, LIVE_PASSWORD'
      : null;

  test('customer journey against the live API', () async {
    SharedPreferences.setMockInitialValues({});
    final store = LocalStore(await SharedPreferences.getInstance());
    final tokens = TokenHolder();
    var unauthorized = 0;
    final api = ApiClient(ApiClient.createDio(Uri.parse(base!)), tokens: tokens, onUnauthorized: () => unauthorized++);

    final auth = AuthRepository(api);
    // The app signs in with a code; a test account still has a password at the API.
    final session = AuthResult.fromJson(
      await api.post(
        'auth/login',
        anonymous: true,
        body: {'login': env['LIVE_LOGIN'], 'password': env['LIVE_PASSWORD'], 'device_name': AuthRepository.deviceName},
      ),
    );
    expect(session.user.isCustomer, isTrue);
    tokens.token = session.token;

    try {
      final profile = await ProfileRepository(api, store).fetch();
      expect(profile.value.phone, startsWith('+998'));
      final addresses = (await AddressRepository(api, store).list()).value;

      final factories = FactoryRepository(api, store);
      final page = (await factories.browse()).value;
      expect(page.items, isNotEmpty);
      final factory = await factories.show(page.items.firstWhere((f) => f.acceptsOrders).id);
      final carpet = factory.servicesOf(ServiceKind.main).first;
      expect(await factories.nearby(latitude: factory.latitude!, longitude: factory.longitude!), isNotEmpty);

      final line = carpet.unit == PricingUnit.sqm
          ? OrderLineInput(serviceId: carpet.id, length: '2.00', width: '1.50')
          : OrderLineInput(serviceId: carpet.id, quantity: '1');
      final estimate = await EstimateRepository(api).estimate(factory.id, [line]);
      expect(estimate.total, greaterThan(0));

      final orders = OrderRepository(api, store);
      final open = (await orders.list(state: OrderListState.open)).value;
      final closed = (await orders.list(state: OrderListState.closed)).value;
      for (final summary in [...open.items, ...closed.items].take(8)) {
        final detail = await orders.show(summary.id);
        expect(detail.payment.state, summary.paymentState);
        expect(detail.actions.canConfirmFinal, summary.awaitingFinalConfirmation);
      }

      // Place (self drop-off) and cancel: the server prices and decides.
      final placed = await orders.place(
        factoryId: factory.id,
        lines: [line],
        pickup: false,
        delivery: false,
        note: 'Live contract test',
      );
      expect(placed.status, OrderStatus.pending);
      expect(placed.estimated.total, estimate.total, reason: 'order priced like the estimate');
      expect(placed.actions.canCancel, isTrue);
      final cancelled = await orders.cancel(placed.id, 'Live contract test');
      expect(cancelled.status, OrderStatus.cancelled);
      expect(cancelled.payment.payableTotal, 0);
      await expectLater(
        orders.cancel(placed.id, 'Again please'),
        throwsA(isA<ApiException>().having((e) => e.kind, 'kind', ApiErrorKind.rule)),
      );

      final stored = await NotificationApi(api).page();
      expect(stored.unreadCount, greaterThanOrEqualTo(0));
      expect(stored.page.items.every((n) => n.type.startsWith('order.') || n.type.startsWith('payment.')), isTrue);
      expect(addresses.where((a) => a.isDefault).length, lessThanOrEqualTo(1));
    } finally {
      await auth.logout();
    }
    expect(unauthorized, 0);
  }, skip: skip);
}
