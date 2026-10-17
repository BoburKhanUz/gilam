import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../auth/application/session_controller.dart';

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

  static final _shape = RegExp(r'^(?=.*[A-Za-z])(?=.*\d).{8,72}$');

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
      if (mounted) {
        context.showMessage(context.l10n.passwordChanged);
        context.pop();
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    String? field(String name) => _error?.firstFieldError(name);

    return Scaffold(
      appBar: AppBar(title: Text(l.changePassword)),
      body: Form(
        key: _form,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, Gaps.xl),
          children: [
            PasswordField(
              controller: _current,
              label: l.currentPassword,
              errorText: field('current_password'),
              validator: (v) => (v ?? '').isEmpty ? l.requiredField : null,
            ),
            const SizedBox(height: Gaps.l),
            PasswordField(
              controller: _password,
              label: l.newPassword,
              errorText: field('password'),
              validator: (v) => _shape.hasMatch(v ?? '') ? null : l.passwordRules,
            ),
            const SizedBox(height: Gaps.l),
            PasswordField(
              controller: _confirm,
              label: l.passwordConfirm,
              validator: (v) => v == _password.text ? null : l.passwordsDontMatch,
            ),
            if (_error != null && _error!.fieldErrors.isEmpty)
              Container(
                margin: const EdgeInsets.only(top: Gaps.l),
                padding: const EdgeInsets.all(Gaps.m),
                decoration: BoxDecoration(
                  color: context.colors.errorContainer,
                  borderRadius: BorderRadius.circular(Radii.control),
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Icon(Icons.error_outline_rounded, size: 20, color: context.colors.onErrorContainer),
                    const SizedBox(width: Gaps.s),
                    Expanded(
                      child: Text(
                        ErrorMessage.of(l, _error!).text,
                        style: TextStyle(color: context.colors.onErrorContainer),
                      ),
                    ),
                  ],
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
