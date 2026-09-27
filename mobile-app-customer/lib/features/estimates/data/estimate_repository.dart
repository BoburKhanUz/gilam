import '../../../core/network/api_client.dart';
import '../../orders/data/order_models.dart';
import 'breakdown_models.dart';

/// `POST factories/{factory}/estimate` — the server's estimate; stores nothing.
class EstimateRepository {
  EstimateRepository(this._api);

  final ApiClient _api;

  Future<CalculationBreakdown> estimate(int factoryId, List<OrderLineInput> lines) async {
    final data = await _api.post(
      'factories/$factoryId/estimate',
      body: {'items': lines.map((l) => l.toJson()).toList()},
    );

    return CalculationBreakdown.fromJson(data['estimate'] as Map<String, dynamic>);
  }
}
