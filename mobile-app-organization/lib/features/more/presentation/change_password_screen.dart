import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/error_messages.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/password_rules.dart';
import '../../auth/application/session_controller.dart';

/// `POST auth/change-password` (the server revokes the other sessions).
class ChangePasswordScreen extends ConsumerStatefulWidget {
  const ChangePasswordScreen({super.key});

  @override
  ConsumerState<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends ConsumerState<ChangePasswordScreen> {
  final _form = GlobalKey<FormState>();
  final _current = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  var _busy = false;
  ApiException? _error;

  @override
  void dispose() {
    for (final c in [_current, _password, _confirm]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref
          .read(authRepositoryProvider)
          .changePassword(current: _current.text, password: _password.text, confirmation: _confirm.text);
      if (!mounted) return;
      context.showMessage(context.l10n.passwordChanged);
      context.pop();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final e = _error;

    return Scaffold(
      appBar: AppBar(title: Text(l.changePassword)),
      body: Form(
        key: _form,
        child: ListView(
          padding: const EdgeInsets.all(Gaps.xl),
          children: [
            PasswordField(
              controller: _current,
              label: l.currentPassword,
              errorText: e?.firstFieldError('current_password'),
              validator: (v) => (v ?? '').isEmpty ? l.requiredField : null,
            ),
            const SizedBox(height: Gaps.m),
            PasswordField(
              controller: _password,
              label: l.newPassword,
              errorText: e?.firstFieldError('password'),
              validator: (v) => passwordShape.hasMatch(v ?? '') ? null : l.passwordRules,
            ),
            const SizedBox(height: Gaps.m),
            PasswordField(
              controller: _confirm,
              label: l.confirmPassword,
              validator: (v) => v == _password.text ? null : l.passwordsDoNotMatch,
            ),
            if (e != null && e.fieldErrors.isEmpty) ...[
              const SizedBox(height: Gaps.m),
              Text(ErrorMessage.of(l, e).text, style: TextStyle(color: context.colors.error)),
            ],
            const SizedBox(height: Gaps.xl),
            BusyButton(label: l.save, busy: _busy, onPressed: _save),
          ],
        ),
      ),
    );
  }
}
