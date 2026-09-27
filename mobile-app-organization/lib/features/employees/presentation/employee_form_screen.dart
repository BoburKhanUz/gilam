import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/password_rules.dart';
import '../../../shared/widgets/state_views.dart';
import '../application/employee_providers.dart';
import 'permission_labels.dart';

/// Owner only: a login for a new employee. Permissions default to none
/// (Decision 2); the owner picks exactly what the person may do.
class EmployeeFormScreen extends ConsumerStatefulWidget {
  const EmployeeFormScreen({super.key});

  @override
  ConsumerState<EmployeeFormScreen> createState() => _EmployeeFormScreenState();
}

class _EmployeeFormScreenState extends ConsumerState<EmployeeFormScreen> {
  final _form = GlobalKey<FormState>();
  final _first = TextEditingController();
  final _last = TextEditingController();
  final _phone = TextEditingController();
  final _email = TextEditingController();
  final _position = TextEditingController();
  final _password = TextEditingController();
  final _confirmation = TextEditingController();
  final _permissions = <String>{};
  var _busy = false;
  Map<String, List<String>> _errors = const {};

  @override
  void dispose() {
    for (final c in [_first, _last, _phone, _email, _position, _password, _confirmation]) {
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
    try {
      final created = await ref
          .read(employeeRepositoryProvider)
          .create(
            firstName: _first.text,
            lastName: _last.text,
            phone: UzPhone.toE164(_phone.text)!,
            email: _email.text,
            password: _password.text,
            passwordConfirmation: _confirmation.text,
            position: _position.text,
            permissions: _permissions.toList()..sort(),
          );
      ref.invalidate(employeesProvider);
      if (!mounted) return;
      context.showMessage(context.l10n.saved);
      context.pushReplacement(Routes.employee(created.id));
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
    final catalogue = ref.watch(permissionCatalogueProvider);

    return Scaffold(
      appBar: AppBar(title: Text(l.newEmployee)),
      body: Form(
        key: _form,
        child: ListView(
          padding: const EdgeInsets.all(Gaps.xl),
          children: [
            TextFormField(
              controller: _first,
              textCapitalization: TextCapitalization.words,
              decoration: InputDecoration(labelText: l.firstName, errorText: err('first_name')),
              validator: (v) => (v ?? '').trim().isEmpty ? l.requiredField : null,
            ),
            const SizedBox(height: Gaps.m),
            TextFormField(
              controller: _last,
              textCapitalization: TextCapitalization.words,
              decoration: InputDecoration(labelText: l.lastName, errorText: err('last_name')),
              validator: (v) => (v ?? '').trim().isEmpty ? l.requiredField : null,
            ),
            const SizedBox(height: Gaps.m),
            UzPhoneField(controller: _phone, errorText: err('phone')),
            const SizedBox(height: Gaps.m),
            TextFormField(
              controller: _email,
              keyboardType: TextInputType.emailAddress,
              decoration: InputDecoration(labelText: l.email, helperText: l.optional, errorText: err('email')),
            ),
            const SizedBox(height: Gaps.m),
            TextFormField(
              controller: _position,
              decoration: InputDecoration(labelText: l.position, helperText: l.optional, errorText: err('position')),
            ),
            const SizedBox(height: Gaps.m),
            PasswordField(
              controller: _password,
              label: l.password,
              errorText: err('password'),
              validator: (v) => passwordShape.hasMatch(v ?? '') ? null : l.passwordRules,
            ),
            const SizedBox(height: Gaps.m),
            PasswordField(
              controller: _confirmation,
              label: l.confirmPassword,
              validator: (v) => v != _password.text ? l.passwordsDoNotMatch : null,
            ),
            const SizedBox(height: Gaps.l),
            Text(l.permissions, style: context.theme.textTheme.titleMedium),
            Text(l.permissionsDefaultNone, style: context.theme.textTheme.bodySmall),
            AsyncBody(
              value: catalogue,
              onRetry: () => ref.invalidate(permissionCatalogueProvider),
              loading: const SkeletonBox(height: 160),
              data: (list) => Column(
                children: [
                  for (final p in list)
                    CheckboxListTile(
                      dense: true,
                      contentPadding: EdgeInsets.zero,
                      value: _permissions.contains(p.key),
                      title: Text(permissionLabel(l, p.key, p.label)),
                      subtitle: Text(permissionGroupLabel(l, p.group)),
                      onChanged: (on) =>
                          setState(() => on == true ? _permissions.add(p.key) : _permissions.remove(p.key)),
                    ),
                ],
              ),
            ),
            if (err('permissions') != null) Text(err('permissions')!, style: TextStyle(color: context.colors.error)),
            const SizedBox(height: Gaps.xl),
            BusyButton(label: l.save, busy: _busy, onPressed: _save),
          ],
        ),
      ),
    );
  }
}
