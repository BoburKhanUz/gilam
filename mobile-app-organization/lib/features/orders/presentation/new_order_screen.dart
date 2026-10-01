import 'dart:async';

import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/network/idempotency.dart';
import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/error_messages.dart';
import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../../catalog/application/catalog_providers.dart';
import '../../customers/application/customer_providers.dart';
import '../../customers/data/customer_models.dart';
import '../../customers/data/customer_repository.dart';
import '../application/order_providers.dart';
import '../data/order_models.dart';
import 'order_sheets.dart';

/// A manual order (walk-in or phone): the customer, the items with their
/// estimated sizes, pickup / delivery. The quote is the server's
/// (`pricing/preview`, `pricing.view`); the order's totals are calculated by
/// the server when it is created.
class NewOrderScreen extends ConsumerStatefulWidget {
  const NewOrderScreen({super.key, this.customerId});

  final int? customerId;

  @override
  ConsumerState<NewOrderScreen> createState() => _NewOrderScreenState();
}

class _NewOrderScreenState extends ConsumerState<NewOrderScreen> {
  Customer? _customer;
  final _lines = <OrderLineInput>[];
  var _pickup = false;
  var _delivery = false;
  final _pickupAddress = TextEditingController();
  final _deliveryAddress = TextEditingController();
  final _note = TextEditingController();
  var _busy = false;

  /// One key per order being created: a retry after a timeout reuses it, so
  /// the server never creates the order twice (Phase 15).
  final _submission = IdempotentSubmission();
  Quote? _quote;
  Object? _quoteError;
  Timer? _quoteTimer;
  Map<String, List<String>> _errors = const {};

  @override
  void initState() {
    super.initState();
    if (widget.customerId != null) {
      ref.read(customerRepositoryProvider).show(widget.customerId!).then((c) {
        if (mounted) setState(() => _customer = c);
      }, onError: (Object _) {});
    }
  }

  @override
  void dispose() {
    _quoteTimer?.cancel();
    _pickupAddress.dispose();
    _deliveryAddress.dispose();
    _note.dispose();
    super.dispose();
  }

  /// Debounced server quote after the items change.
  void _requote() {
    _quoteTimer?.cancel();
    if (_lines.isEmpty || !ref.read(orgContextProvider).can(Perm.pricingView)) {
      setState(() => _quote = null);
      return;
    }
    _quoteTimer = Timer(const Duration(milliseconds: 350), () async {
      try {
        final quote = await ref.read(orderRepositoryProvider).preview(List.of(_lines));
        if (mounted) {
          setState(() {
            _quote = quote;
            _quoteError = null;
          });
        }
      } on Object catch (e) {
        if (mounted) {
          setState(() {
            _quote = null;
            _quoteError = e;
          });
        }
      }
    });
  }

  Future<void> _addLine() async {
    final line = await showAddItemSheet(context);
    if (line == null) return;
    setState(() => _lines.add(line));
    _requote();
  }

  Future<void> _pickCustomer() async {
    final picked = await showModalBottomSheet<Customer>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => const _CustomerPicker(),
    );
    if (picked != null) setState(() => _customer = picked);
  }

  Future<void> _submit() async {
    final l = context.l10n;
    if (_customer == null || _lines.isEmpty) return;
    if ((_pickup && _pickupAddress.text.trim().isEmpty) || (_delivery && _deliveryAddress.text.trim().isEmpty)) {
      context.showMessage(l.addressRequired);
      return;
    }
    setState(() {
      _busy = true;
      _errors = const {};
    });
    try {
      final order = await ref
          .read(orderRepositoryProvider)
          .create(
            customerId: _customer!.id,
            lines: _lines,
            pickup: _pickup,
            delivery: _delivery,
            pickupAddress: _pickupAddress.text,
            deliveryAddress: _deliveryAddress.text,
            internalNote: _note.text,
            submission: _submission,
          );
      refreshOrderLists(ref.invalidate);
      if (!mounted) return;
      context.showMessage(l.orderCreated(order.orderNumber));
      context.pushReplacement(Routes.order(order.id));
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.kind == ApiErrorKind.validation) setState(() => _errors = e.fieldErrors);
      context.showError(e, context: ErrorContext.idempotentWrite);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final services = ref.watch(activeServicesProvider).value ?? const [];
    String serviceName(int id) => services.where((s) => s.id == id).firstOrNull?.name ?? '#$id';
    final canQuote = ref.watch(orgContextProvider).can(Perm.pricingView);

    return Scaffold(
      appBar: AppBar(title: Text(l.newOrder)),
      body: ListView(
        padding: const EdgeInsets.only(bottom: Gaps.xxl),
        children: [
          SectionTitle(l.customer),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
            child: Card(
              child: ListTile(
                key: const Key('pick-customer'),
                leading: const Icon(Icons.person_search_rounded),
                title: Text(_customer?.name ?? l.chooseCustomer, maxLines: 2, overflow: TextOverflow.ellipsis),
                subtitle: _customer == null ? null : Text(UzPhone.format(_customer!.phone)),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: _busy ? null : _pickCustomer,
              ),
            ),
          ),
          if (_customer?.isBlocked ?? false)
            Padding(
              padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
              child: Text(l.errorCustomerBlocked, style: TextStyle(color: context.colors.error)),
            ),
          if (_errors['factory_customer_id'] != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
              child: Text(_errors['factory_customer_id']!.first, style: TextStyle(color: context.colors.error)),
            ),
          SectionTitle(
            l.items,
            trailing: TextButton.icon(
              onPressed: _busy ? null : _addLine,
              icon: const Icon(Icons.add_rounded),
              label: Text(l.addItem),
            ),
          ),
          if (_lines.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
              child: Text(l.noItemsYet),
            ),
          for (var i = 0; i < _lines.length; i++)
            Padding(
              padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.s),
              child: Card(
                child: ListTile(
                  title: Text(serviceName(_lines[i].serviceId)),
                  subtitle: Text(
                    _lines[i].length != null
                        ? '${_lines[i].length} × ${_lines[i].width} ${l.unitMetre}'
                        : _lines[i].quantity != null
                        ? '${_lines[i].quantity} ${l.unitPiece}'
                        : l.unitFixed,
                  ),
                  trailing: IconButton(
                    tooltip: l.delete,
                    icon: const Icon(Icons.delete_outline_rounded),
                    onPressed: () {
                      setState(() => _lines.removeAt(i));
                      _requote();
                    },
                  ),
                ),
              ),
            ),
          if (_lines.isNotEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
              child: Card(
                child: Padding(
                  padding: const EdgeInsets.all(Gaps.l),
                  child: !canQuote
                      ? Text(l.quoteOnCreate)
                      : _quote != null
                      ? Column(
                          children: [
                            for (final (name, _, amount) in _quote!.lines)
                              AmountRow(label: name, amount: context.money(amount)),
                            if (_quote!.minimumOrderAdjustment > 0)
                              AmountRow(
                                label: l.minimumAdjustment,
                                amount: context.money(_quote!.minimumOrderAdjustment),
                              ),
                            AmountRow(label: l.estimate, amount: context.money(_quote!.total), emphasize: true),
                            Text(l.estimateHint, style: context.theme.textTheme.bodySmall),
                          ],
                        )
                      : _quoteError != null
                      ? Text(ErrorText.of(context, _quoteError!))
                      : const SkeletonBox(height: 60),
                ),
              ),
            ),
          SectionTitle(l.fulfilment),
          SwitchListTile(
            title: Text(l.withPickup),
            value: _pickup,
            onChanged: _busy ? null : (v) => setState(() => _pickup = v),
          ),
          if (_pickup)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
              child: TextField(
                controller: _pickupAddress,
                decoration: InputDecoration(
                  labelText: l.pickupAddress,
                  errorText: _errors['pickup_address.address_line']?.first,
                ),
              ),
            ),
          SwitchListTile(
            title: Text(l.withDelivery),
            value: _delivery,
            onChanged: _busy ? null : (v) => setState(() => _delivery = v),
          ),
          if (_delivery)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
              child: TextField(
                controller: _deliveryAddress,
                decoration: InputDecoration(
                  labelText: l.deliveryAddress,
                  errorText: _errors['delivery_address.address_line']?.first,
                ),
              ),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, 0),
            child: TextField(
              controller: _note,
              minLines: 2,
              maxLines: 4,
              decoration: InputDecoration(labelText: l.internalNote, helperText: l.internalNoteHint),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.xl, Gaps.l, 0),
            child: BusyButton(
              label: l.createOrder,
              busy: _busy,
              onPressed: _customer == null || _lines.isEmpty || (_customer?.isBlocked ?? false) ? null : _submit,
            ),
          ),
        ],
      ),
    );
  }
}

/// A short error text for inline places.
abstract final class ErrorText {
  static String of(BuildContext context, Object error) {
    if (error is ApiException && error.message != null && error.kind == ApiErrorKind.rule) return error.message!;

    return context.l10n.quoteUnavailable;
  }
}

class _CustomerPicker extends ConsumerStatefulWidget {
  const _CustomerPicker();

  @override
  ConsumerState<_CustomerPicker> createState() => _CustomerPickerState();
}

class _CustomerPickerState extends ConsumerState<_CustomerPicker> {
  Timer? _timer;
  var _search = '';

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final customers = ref.watch(customersProvider(CustomerFilter(search: _search)));
    final canCreate = ref.watch(orgContextProvider).can(Perm.customersCreate);

    return SizedBox(
      height: MediaQuery.sizeOf(context).height * 0.8,
      child: Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.s),
              child: TextField(
                autofocus: true,
                decoration: InputDecoration(
                  hintText: l.searchCustomersHint,
                  prefixIcon: const Icon(Icons.search_rounded),
                ),
                onChanged: (text) {
                  _timer?.cancel();
                  _timer = Timer(const Duration(milliseconds: 400), () {
                    if (mounted) setState(() => _search = text.trim());
                  });
                },
              ),
            ),
            if (canCreate)
              ListTile(
                leading: const Icon(Icons.person_add_alt_rounded),
                title: Text(l.newCustomer),
                onTap: () {
                  Navigator.of(context).pop();
                  context.push(Routes.newCustomer);
                },
              ),
            Expanded(
              child: AsyncBody(
                value: customers,
                onRetry: () => ref.invalidate(customersProvider),
                data: (page) => page.items.isEmpty
                    ? Center(child: Text(l.customersNoMatch))
                    : ListView(
                        children: [
                          for (final c in page.items)
                            ListTile(
                              title: Text(c.name, maxLines: 1, overflow: TextOverflow.ellipsis),
                              subtitle: Text(UzPhone.format(c.phone)),
                              trailing: c.isBlocked
                                  ? InfoPill(
                                      icon: Icons.block_rounded,
                                      label: l.customerBlocked,
                                      color: context.colors.error,
                                    )
                                  : null,
                              onTap: () => Navigator.of(context).pop(c),
                            ),
                        ],
                      ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
