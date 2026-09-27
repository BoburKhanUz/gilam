import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/network/api_page.dart';
import 'package:carpet_mobile_core/storage/local_store.dart';
import 'package:carpet_mobile_core/storage/read_through.dart';
import 'package:carpet_mobile_core/utils/uz_phone.dart';

import '../../orders/data/order_models.dart';
import 'customer_models.dart';

/// Server-side filters of `GET organization/customers`.
class CustomerFilter {
  const CustomerFilter({this.search = '', this.type, this.status, this.outstandingOnly = false});

  final String search;
  final String? type;
  final String? status;
  final bool outstandingOnly;

  bool get isDefault => search.isEmpty && type == null && status == null && !outstandingOnly;

  Map<String, dynamic> toQuery() => {
    'search': search.trim(),
    'type': type,
    'status': status,
    if (outstandingOnly) 'balance': 'outstanding',
  };

  @override
  bool operator ==(Object other) =>
      other is CustomerFilter &&
      other.search == search &&
      other.type == type &&
      other.status == status &&
      other.outstandingOnly == outstandingOnly;

  @override
  int get hashCode => Object.hash(search, type, status, outstandingOnly);
}

/// `organization/customers*` (docs/api/v1/organization.md "Customers").
class CustomerRepository {
  CustomerRepository(this._api, this._store);

  final ApiClient _api;
  final LocalStore _store;

  static Customer _customer(Map<String, dynamic> data) => Customer.fromJson(data['customer'] as Map<String, dynamic>);

  Future<Loaded<ApiPage<Customer>>> list(CustomerFilter filter, {int page = 1}) {
    Future<ApiPage<Customer>> fetch() => _api.getPage(
      'organization/customers',
      Customer.fromJson,
      query: {...filter.toQuery(), 'page': page, 'per_page': 20},
    );
    if (page != 1 || !filter.isDefault) return fetch().then(Loaded.new);

    return readThrough(
      store: _store,
      key: 'customers.first',
      fetch: fetch,
      encode: (p) => {'items': p.items.map((c) => c.toJson()).toList(), 'total': p.total, 'last_page': p.lastPage},
      decode: (json) {
        final m = json! as Map<String, dynamic>;

        return ApiPage(
          items: (m['items'] as List<dynamic>).map((e) => Customer.fromJson(e as Map<String, dynamic>)).toList(),
          currentPage: 1,
          lastPage: m['last_page'] as int,
          total: m['total'] as int,
        );
      },
    );
  }

  Future<Customer> show(int id) async => _customer(await _api.get('organization/customers/$id'));

  Future<CustomerStatistics> statistics(int id) async => CustomerStatistics.fromJson(
    (await _api.get('organization/customers/$id/statistics'))['statistics'] as Map<String, dynamic>,
  );

  Future<ApiPage<CustomerOrder>> orders(int id, {int page = 1}) =>
      _api.getPage('organization/customers/$id/orders', CustomerOrder.fromJson, query: {'page': page, 'per_page': 10});

  Future<ApiPage<PaymentRecord>> payments(int id, {int page = 1}) => _api.getPage(
    'organization/customers/$id/payments',
    PaymentRecord.fromJson,
    query: {'page': page, 'per_page': 10},
  );

  Map<String, dynamic> _body({
    required String name,
    required String phone,
    String? email,
    String? address,
    String? notes,
  }) => {
    'name': name.trim(),
    'phone': UzPhone.toE164(phone) ?? phone,
    'email': (email?.trim().isEmpty ?? true) ? null : email!.trim(),
    'address_line': (address?.trim().isEmpty ?? true) ? null : address!.trim(),
    'notes': (notes?.trim().isEmpty ?? true) ? null : notes!.trim(),
  };

  Future<Customer> create({
    required String name,
    required String phone,
    String? email,
    String? address,
    String? notes,
  }) async => _customer(
    await _api.post(
      'organization/customers',
      body: _body(name: name, phone: phone, email: email, address: address, notes: notes),
    ),
  );

  Future<Customer> update(
    int id, {
    required String name,
    required String phone,
    String? email,
    String? address,
    String? notes,
  }) async => _customer(
    await _api.patch(
      'organization/customers/$id',
      body: _body(name: name, phone: phone, email: email, address: address, notes: notes),
    ),
  );

  Future<Customer> block(int id, String reason) async =>
      _customer(await _api.post('organization/customers/$id/block', body: {'reason': reason.trim()}));

  Future<Customer> unblock(int id) async => _customer(await _api.post('organization/customers/$id/unblock'));
}
