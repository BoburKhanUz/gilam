import 'package:carpet_mobile_core/network/api_client.dart';

import 'subscription_models.dart';

/// The Excel exports (decisions D6 / D7): the server builds every file.
enum ExportKind {
  payments('payments'),
  expenses('expenses'),
  report('report');

  const ExportKind(this.path);

  final String path;
}

class SubscriptionRepository {
  const SubscriptionRepository(this._api);

  final ApiClient _api;

  Future<SubscriptionOverview> overview() async =>
      SubscriptionOverview.fromJson(await _api.get('organization/subscription'));

  /// The export of [kind] for [query] (the same filters as the screen).
  Future<ApiDownload> export(ExportKind kind, Map<String, dynamic> query) =>
      _api.download('organization/exports/${kind.path}', query: query);
}
