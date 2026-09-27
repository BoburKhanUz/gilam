import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/state_views.dart';
import '../application/customer_providers.dart';
import '../data/customer_models.dart';

/// Create a walk-in customer, or edit a record. Never links to or reveals a
/// platform account (CUSTOMER_MANAGEMENT.md); server field errors are shown
/// on their fields (e.g. a phone already used by another walk-in record).
class CustomerFormScreen extends ConsumerWidget {
  const CustomerFormScreen({super.key, this.customerId});

  final int? customerId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (customerId == null) return const _CustomerForm();
    final customer = ref.watch(customerProvider(customerId!));

    return customer.hasValue
        ? _CustomerForm(customer: customer.value)
        : Scaffold(
            appBar: AppBar(),
            body: AsyncBody(
              value: customer,
              onRetry: () => ref.invalidate(customerProvider(customerId!)),
              data: (_) => const SizedBox(),
            ),
          );
  }
}

class _CustomerForm extends ConsumerStatefulWidget {
  const _CustomerForm({this.customer});

  final Customer? customer;

  @override
  ConsumerState<_CustomerForm> createState() => _CustomerFormState();
}

class _CustomerFormState extends ConsumerState<_CustomerForm> {
  final _form = GlobalKey<FormState>();
  late final _name = TextEditingController(text: widget.customer?.name ?? '');
  late final _phone = TextEditingController(
    text: widget.customer == null ? '' : UzPhone.formatNational(UzPhone.nationalDigits(widget.customer!.phone) ?? ''),
  );
  late final _email = TextEditingController(text: widget.customer?.email ?? '');
  late final _address = TextEditingController(text: widget.customer?.addressLine ?? '');
  late final _notes = TextEditingController(text: widget.customer?.notes ?? '');
  var _busy = false;
  Map<String, List<String>> _errors = const {};

  @override
  void dispose() {
    for (final c in [_name, _phone, _email, _address, _notes]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _errors = const {};
    });
    final repository = ref.read(customerRepositoryProvider);
    try {
      final existing = widget.customer;
      final saved = existing == null
          ? await repository.create(
              name: _name.text,
              phone: UzPhone.toE164(_phone.text)!,
              email: _email.text,
              address: _address.text,
              notes: _notes.text,
            )
          : await repository.update(
              existing.id,
              name: _name.text,
              phone: UzPhone.toE164(_phone.text)!,
              email: _email.text,
              address: _address.text,
              notes: _notes.text,
            );
      ref.invalidate(customersProvider);
      ref.invalidate(customerProvider(saved.id));
      if (!mounted) return;
      context.showMessage(context.l10n.saved);
      existing == null ? context.pushReplacement(Routes.customer(saved.id)) : context.pop();
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.kind == ApiErrorKind.validation) {
        setState(() => _errors = e.fieldErrors);
      } else {
        context.showError(e);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    String? err(String field) => _errors[field]?.firstOrNull;

    return Scaffold(
      appBar: AppBar(title: Text(widget.customer == null ? l.newCustomer : l.editCustomer)),
      body: Form(
        key: _form,
        child: ListView(
          padding: const EdgeInsets.all(Gaps.xl),
          children: [
            TextFormField(
              controller: _name,
              textCapitalization: TextCapitalization.words,
              maxLength: 120,
              decoration: InputDecoration(
                labelText: l.fullName,
                errorText: err('name'),
                prefixIcon: const Icon(Icons.person_outline_rounded),
              ),
              validator: (v) => (v ?? '').trim().length < 2 ? l.nameTooShort : null,
            ),
            const SizedBox(height: Gaps.m),
            UzPhoneField(controller: _phone, errorText: err('phone')),
            const SizedBox(height: Gaps.m),
            TextFormField(
              controller: _email,
              keyboardType: TextInputType.emailAddress,
              decoration: InputDecoration(
                labelText: l.email,
                helperText: l.optional,
                errorText: err('email'),
                prefixIcon: const Icon(Icons.alternate_email_rounded),
              ),
            ),
            const SizedBox(height: Gaps.m),
            TextFormField(
              controller: _address,
              decoration: InputDecoration(
                labelText: l.address,
                helperText: l.optional,
                errorText: err('address_line'),
                prefixIcon: const Icon(Icons.place_outlined),
              ),
            ),
            const SizedBox(height: Gaps.m),
            TextFormField(
              controller: _notes,
              minLines: 2,
              maxLines: 4,
              decoration: InputDecoration(
                labelText: l.internalNote,
                helperText: l.customerNotesHint,
                errorText: err('notes'),
              ),
            ),
            const SizedBox(height: Gaps.xl),
            BusyButton(label: l.save, busy: _busy, onPressed: _save),
          ],
        ),
      ),
    );
  }
}
