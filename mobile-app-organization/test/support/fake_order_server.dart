import 'package:dio/dio.dart';

import 'fake_backend.dart';

/// A stateful stand-in for the server's workflow of ONE order, built from a
/// captured response. It only moves the fields the app reads (status,
/// `staff_actions`, items' measurements, totals, payment, history) the way
/// the real endpoints do (OrganizationAppSupportTest pins the real rules);
/// money values are placeholders the app merely displays. The live contract
/// test runs the same journey against the real API.
class FakeOrderServer {
  FakeOrderServer(this.backend, Map<String, dynamic> orderFixture) : order = deepCopy(orderFixture) {
    id = order['id'] as int;
    final base = 'organization/orders/$id';
    backend.on('GET $base', (_) => _ok());
    backend.on('GET $base/payments', (_) => FakeResponse.ok({'payments': payments}));
    backend.on('POST $base/accept', (_) => _move('accepted'));
    backend.on('POST $base/reject', (r) => _move('rejected', note: (r.data as Map)['reason'] as String?));
    backend.on('POST $base/cancel', (r) => _move('cancelled', note: (r.data as Map)['reason'] as String?));
    backend.on('POST $base/status', (r) => _move((r.data as Map)['status'] as String));
    backend.on('POST $base/finalize', (_) => _finalize());
    backend.on('POST $base/confirm-final', (_) => _confirm());
    backend.on('POST $base/payments', (r) => _pay(r));
    backend.on('POST $base/refunds', (r) => _refund(r));
    for (final item in items) {
      backend.on('POST $base/items/${item['id']}/measurement', (r) => _measure(item, r));
    }
  }

  final FakeBackend backend;
  final Map<String, dynamic> order;
  late final int id;
  final payments = <Map<String, dynamic>>[];

  List<Map<String, dynamic>> get items => (order['items'] as List<dynamic>).cast<Map<String, dynamic>>();
  Map<String, dynamic> get payment => order['payment'] as Map<String, dynamic>;
  String get status => order['status'] as String;

  FakeResponse _ok() => FakeResponse.ok({'order': deepCopy(order)});

  void _history(String to, {String event = 'status_changed', String? note}) => (order['history'] as List<dynamic>).add({
    'from_status': status,
    'to_status': to,
    'event': event,
    'note': note,
    'actor_role': 'factory_owner',
    'changed_by': 1,
    'created_at': DateTime.now().toUtc().toIso8601String(),
  });

  bool get _priced => order['final'] != null;
  bool get _confirmed => order['final_confirmed_at'] != null;

  /// Mirrors App\Domain\Orders\StaffActions for an owner.
  void _recomputeActions() {
    final s = status;
    final closed = ['completed', 'cancelled', 'rejected'].contains(s);
    final remaining = payment['remaining_amount'] as int;
    final advance = <String>[
      if (s == 'accepted') order['pickup_required'] == true ? 'pickup' : 'received',
      if (s == 'pickup') 'received',
      if (s == 'received') 'measuring',
      if (s == 'measuring' && _priced && _confirmed) 'washing',
      if (s == 'washing') 'drying',
      if (s == 'drying') 'ready',
      if (s == 'ready') order['delivery_required'] == true ? 'delivering' : 'completed',
      if (s == 'delivering') 'completed',
    ];
    final measuringUnpriced = s == 'measuring' && !_priced;
    order['awaiting_final_confirmation'] = s == 'measuring' && _priced && !_confirmed;
    order['staff_actions'] = {
      'accept': s == 'pending',
      'reject': s == 'pending',
      'cancel': ['pending', 'accepted', 'pickup', 'received', 'measuring'].contains(s),
      'advance_to': advance,
      'confirm_final': order['awaiting_final_confirmation'],
      'measure': measuringUnpriced,
      'finalize': measuringUnpriced && items.every((i) => i['pricing_unit'] == 'fixed' || i['final'] != null),
      'edit_items': !closed && !_priced,
      'edit_estimates': s == 'pending' || s == 'accepted',
      'update_details': true,
      'discount': !_priced,
      'record_payment': !['cancelled', 'rejected'].contains(s) && remaining > 0,
      if ((payment['credit_amount'] as int) > 0) 'refund': {'max_amount': payment['credit_amount']},
    };
  }

  FakeResponse _move(String to, {String? note}) {
    final actions = order['staff_actions'] as Map<String, dynamic>;
    final allowed = switch (to) {
      'accepted' => actions['accept'] == true,
      'rejected' => actions['reject'] == true,
      'cancelled' => actions['cancel'] == true,
      _ => (actions['advance_to'] as List<dynamic>).contains(to),
    };
    if (!allowed) return FakeResponse.error(422, 'This status change is not allowed now.');
    _history(to, note: note);
    order['status'] = to;
    if (to == 'completed') order['completed_at'] = DateTime.now().toUtc().toIso8601String();
    if (to == 'cancelled' || to == 'rejected') {
      order['cancellation_reason'] = note;
      _setPayable(0); // cancelled / rejected orders are worth nothing: all paid is credit
    }
    _recomputeActions();

    return _ok();
  }

  FakeResponse _measure(Map<String, dynamic> item, RequestOptions r) {
    if ((order['staff_actions'] as Map)['measure'] != true) {
      return FakeResponse.error(422, 'Items can only be measured while the order is in MEASURING and not yet priced.');
    }
    final body = r.data as Map;
    final quantity = item['pricing_unit'] == 'sqm'
        ? double.parse(body['length'] as String) * double.parse(body['width'] as String)
        : double.parse(body['quantity'] as String);
    item['final'] = {
      'length': body['length'],
      'width': body['width'],
      'quantity': quantity.toStringAsFixed(4),
      'amount': (quantity * (item['unit_price'] as int)).round(),
    };
    _recomputeActions();

    return _ok();
  }

  FakeResponse _finalize() {
    if ((order['staff_actions'] as Map)['finalize'] != true) {
      return FakeResponse.error(422, 'Every item must be measured before the order is priced.');
    }
    for (final i in items.where((i) => i['final'] == null)) {
      i['final'] = {'length': null, 'width': null, 'quantity': '1.0000', 'amount': i['unit_price']};
    }
    final total = items.fold<int>(0, (sum, i) => sum + ((i['final'] as Map)['amount'] as int));
    final estimated = (order['estimated'] as Map)['total'] as int;
    order['final'] = {
      'subtotal': total,
      'additional_total': 0,
      'delivery_total': 0,
      'discount': 0,
      'minimum_order_adjustment': 0,
      'total': total,
    };
    order['difference'] = total - estimated;
    order['final_priced_at'] = DateTime.now().toUtc().toIso8601String();
    _setPayable(total);
    _history(status, event: 'final_priced');
    _recomputeActions();

    return _ok();
  }

  FakeResponse _confirm() {
    if ((order['staff_actions'] as Map)['confirm_final'] != true) {
      return FakeResponse.error(422, 'The order is not awaiting confirmation.');
    }
    order['final_confirmed_at'] = DateTime.now().toUtc().toIso8601String();
    _history(status, event: 'final_price_confirmed');
    _recomputeActions();

    return _ok();
  }

  FakeResponse _pay(RequestOptions r) {
    final body = r.data as Map;
    final amount = body['amount'] as int;
    final remaining = payment['remaining_amount'] as int;
    if (amount > remaining) {
      return FakeResponse.error(422, 'The payment exceeds the remaining amount ($remaining UZS).');
    }
    payments.add({
      'id': payments.length + 100,
      'order_id': id,
      'order_number': order['order_number'],
      'type': 'payment',
      'method': body['method'],
      'status': 'completed',
      'amount': amount,
      'reference': body['reference'],
      'paid_at': DateTime.now().toUtc().toIso8601String(),
      'created_at': DateTime.now().toUtc().toIso8601String(),
    });
    payment['paid_amount'] = (payment['paid_amount'] as int) + amount;
    _setPayable(payment['payable_total'] as int);
    _recomputeActions();

    return FakeResponse.ok({'payment': payments.last, 'order': deepCopy(order)}, status: 201);
  }

  /// Mirrors App\Domain\Payments\RecordRefund: only the credit, never more.
  FakeResponse _refund(RequestOptions r) {
    final body = r.data as Map;
    final amount = body['amount'] as int;
    final credit = payment['credit_amount'] as int;
    if (credit == 0) return FakeResponse.error(422, 'This order has no credit to refund.', code: 'no_credit');
    if (amount > credit) {
      return FakeResponse.error(422, "The refund exceeds the order's credit ($credit).", code: 'refund_exceeds_credit');
    }
    payments.add({
      'id': payments.length + 100,
      'order_id': id,
      'order_number': order['order_number'],
      'type': 'refund',
      'method': body['method'],
      'status': 'completed',
      'amount': amount,
      'reference': body['reference'],
      'paid_at': DateTime.now().toUtc().toIso8601String(),
      'created_at': DateTime.now().toUtc().toIso8601String(),
    });
    payment['paid_amount'] = (payment['paid_amount'] as int) - amount;
    _setPayable(payment['payable_total'] as int);
    _recomputeActions();

    return FakeResponse.ok({'payment': payments.last, 'order': deepCopy(order)}, status: 201);
  }

  void _setPayable(int payable) {
    final paid = payment['paid_amount'] as int;
    payment['payable_total'] = payable;
    payment['remaining_amount'] = paid >= payable ? 0 : payable - paid;
    payment['credit_amount'] = paid > payable ? paid - payable : 0;
    payment['state'] = paid == 0
        ? 'unpaid'
        : (paid < payable ? 'partially_paid' : (paid == payable ? 'paid' : 'overpaid'));
  }
}
