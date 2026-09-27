import '../../../core/network/api_client.dart';
import '../../../core/network/api_page.dart';
import 'notification_models.dart';

/// `customer/notifications` (G4) — a feed derived from order history.
class NotificationRepository {
  NotificationRepository(this._api);

  final ApiClient _api;

  Future<ApiPage<AppNotification>> page({int page = 1}) =>
      _api.getPage('customer/notifications', AppNotification.fromJson, query: {'page': page, 'per_page': 30});
}
