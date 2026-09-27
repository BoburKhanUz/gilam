import 'package:carpet_mobile_core/models/paged.dart';
import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../../orders/data/order_models.dart';
import '../data/customer_models.dart';
import '../data/customer_repository.dart';

final customerRepositoryProvider = Provider(
  (ref) => CustomerRepository(ref.watch(apiClientProvider), ref.watch(localStoreProvider)),
);

class CustomersController extends AsyncNotifier<Paged<Customer>> with PagedLoading<Customer> {
  CustomersController(this.filter);

  final CustomerFilter filter;

  @override
  Future<Paged<Customer>> build() async => Paged.first(await ref.watch(customerRepositoryProvider).list(filter));

  @override
  Future<ApiPage<Customer>> fetchPage(int page) async =>
      (await ref.read(customerRepositoryProvider).list(filter, page: page)).value;
}

final customersProvider = AsyncNotifierProvider.autoDispose
    .family<CustomersController, Paged<Customer>, CustomerFilter>(CustomersController.new);

final customerProvider = FutureProvider.autoDispose.family<Customer, int>(
  (ref, id) => ref.watch(customerRepositoryProvider).show(id),
);

final customerStatisticsProvider = FutureProvider.autoDispose.family<CustomerStatistics, int>(
  (ref, id) => ref.watch(customerRepositoryProvider).statistics(id),
);

final customerOrdersProvider = FutureProvider.autoDispose.family<ApiPage<CustomerOrder>, int>(
  (ref, id) => ref.watch(customerRepositoryProvider).orders(id),
);

final customerPaymentsProvider = FutureProvider.autoDispose.family<ApiPage<PaymentRecord>, int>(
  (ref, id) => ref.watch(customerRepositoryProvider).payments(id),
);
