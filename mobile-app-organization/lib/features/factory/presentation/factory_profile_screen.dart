import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/permissions.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/factory_providers.dart';
import '../data/factory_models.dart';

/// Korxona profili (`factory.view`); editable with `factory.manage`.
class FactoryProfileScreen extends ConsumerStatefulWidget {
  const FactoryProfileScreen({super.key});

  @override
  ConsumerState<FactoryProfileScreen> createState() => _FactoryProfileScreenState();
}

class _FactoryProfileScreenState extends ConsumerState<FactoryProfileScreen> {
  var _editing = false;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final profile = ref.watch(factoryProfileProvider);
    final canManage = ref.watch(orgContextProvider).can(Perm.factoryManage);

    return Scaffold(
      appBar: AppBar(
        title: Text(l.factoryProfile),
        actions: [
          if (canManage && profile.hasValue && !_editing)
            IconButton(
              tooltip: l.edit,
              icon: const Icon(Icons.edit_outlined),
              onPressed: () => setState(() => _editing = true),
            ),
        ],
      ),
      body: AsyncBody(
        value: profile,
        onRetry: () => ref.invalidate(factoryProfileProvider),
        data: (f) => _editing
            ? _ProfileForm(
                profile: f,
                onDone: () {
                  ref.invalidate(factoryProfileProvider);
                  ref.read(sessionProvider.notifier).refreshContext(); // the header shows the display name
                  setState(() => _editing = false);
                },
              )
            : ListView(
                padding: const EdgeInsets.all(Gaps.l),
                children: [
                  Text(f.displayName, style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
                  if (f.legalName != null) Text(f.legalName!),
                  const SizedBox(height: Gaps.l),
                  Card(
                    child: Column(
                      children: [
                        if (f.phone != null)
                          ListTile(leading: const Icon(Icons.call_outlined), title: Text(UzPhone.format(f.phone))),
                        if (f.secondaryPhone != null)
                          ListTile(
                            leading: const Icon(Icons.phone_outlined),
                            title: Text(UzPhone.format(f.secondaryPhone)),
                          ),
                        if (f.email != null)
                          ListTile(leading: const Icon(Icons.alternate_email_rounded), title: Text(f.email!)),
                        ListTile(
                          leading: const Icon(Icons.place_outlined),
                          title: Text([?f.addressLine, ?f.district, ?f.city].join(', ')),
                        ),
                      ],
                    ),
                  ),
                  if (f.description != null) ...[const SizedBox(height: Gaps.l), Text(f.description!)],
                ],
              ),
      ),
    );
  }
}

class _ProfileForm extends ConsumerStatefulWidget {
  const _ProfileForm({required this.profile, required this.onDone});

  final FactoryProfile profile;
  final VoidCallback onDone;

  @override
  ConsumerState<_ProfileForm> createState() => _ProfileFormState();
}

class _ProfileFormState extends ConsumerState<_ProfileForm> {
  final _form = GlobalKey<FormState>();
  late final _name = TextEditingController(text: widget.profile.displayName);
  late final _phone = TextEditingController(
    text: UzPhone.formatNational(UzPhone.nationalDigits(widget.profile.phone ?? '') ?? ''),
  );
  late final _email = TextEditingController(text: widget.profile.email ?? '');
  late final _address = TextEditingController(text: widget.profile.addressLine ?? '');
  late final _description = TextEditingController(text: widget.profile.description ?? '');
  var _busy = false;
  Map<String, List<String>> _errors = const {};

  @override
  void dispose() {
    for (final c in [_name, _phone, _email, _address, _description]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    final p = widget.profile;
    String? clean(String text) => text.trim().isEmpty ? null : text.trim();
    // Only the fields that changed are sent.
    final changes = <String, dynamic>{
      if (_name.text.trim() != p.displayName) 'display_name': _name.text.trim(),
      if (UzPhone.toE164(_phone.text) != p.phone) 'phone': UzPhone.toE164(_phone.text),
      if (clean(_email.text) != p.email) 'email': clean(_email.text),
      if (clean(_address.text) != p.addressLine) 'address_line': clean(_address.text),
      if (clean(_description.text) != p.description) 'description': clean(_description.text),
    };
    if (changes.isEmpty) return widget.onDone();
    setState(() {
      _busy = true;
      _errors = const {};
    });
    try {
      await ref.read(factoryRepositoryProvider).updateProfile(changes);
      if (!mounted) return;
      context.showMessage(context.l10n.saved);
      widget.onDone();
    } on ApiException catch (e) {
      if (!mounted) return;
      e.kind == ApiErrorKind.validation ? setState(() => _errors = e.fieldErrors) : context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    String? err(String f) => _errors[f]?.firstOrNull;

    return Form(
      key: _form,
      child: ListView(
        padding: const EdgeInsets.all(Gaps.xl),
        children: [
          TextFormField(
            controller: _name,
            decoration: InputDecoration(labelText: l.displayName, errorText: err('display_name')),
            validator: (v) => (v ?? '').trim().length < 2 ? l.nameTooShort : null,
          ),
          const SizedBox(height: Gaps.m),
          UzPhoneField(controller: _phone, errorText: err('phone')),
          const SizedBox(height: Gaps.m),
          TextFormField(
            controller: _email,
            decoration: InputDecoration(labelText: l.email, errorText: err('email')),
          ),
          const SizedBox(height: Gaps.m),
          TextFormField(
            controller: _address,
            decoration: InputDecoration(labelText: l.address, errorText: err('address_line')),
          ),
          const SizedBox(height: Gaps.m),
          TextFormField(
            controller: _description,
            minLines: 2,
            maxLines: 5,
            decoration: InputDecoration(labelText: l.description, errorText: err('description')),
          ),
          const SizedBox(height: Gaps.xl),
          BusyButton(label: l.save, busy: _busy, onPressed: _save),
        ],
      ),
    );
  }
}
