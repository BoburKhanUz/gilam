import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/errors/error_messages.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../application/session_controller.dart';

/// Staff sign-in with the phone (or e-mail) and password the owner set up.
/// There is no self-registration, OTP or password reset: the owner resets
/// an employee's password (docs/mobile/organization/UX_FLOW.md).
class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _phone = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  var _byEmail = false;
  var _busy = false;
  String? _error;

  @override
  void dispose() {
    _phone.dispose();
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref
          .read(sessionProvider.notifier)
          .signIn(login: _byEmail ? _email.text : UzPhone.toE164(_phone.text)!, password: _password.text);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = ErrorMessage.of(context.l10n, e, context: ErrorContext.signIn).title);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final reason = ref.watch(sessionProvider).value?.reason ?? SignOutReason.none;
    final notice = switch (reason) {
      SignOutReason.expired => l.sessionExpired,
      SignOutReason.noAccess => l.accountNoAccess,
      SignOutReason.factorySuspended => l.factorySuspended,
      SignOutReason.none => null,
    };

    return Scaffold(
      body: SafeArea(
        child: Form(
          key: _form,
          child: AutofillGroup(
            child: ListView(
              padding: const EdgeInsets.all(Gaps.xl),
              children: [
                const SizedBox(height: Gaps.xl),
                Icon(Icons.factory_outlined, size: 56, color: context.colors.primary),
                const SizedBox(height: Gaps.l),
                Text(
                  l.signInTitle,
                  style: context.theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: Gaps.s),
                Text(l.signInSubtitle, style: TextStyle(color: context.colors.onSurfaceVariant)),
                if (notice != null && _error == null) ...[
                  const SizedBox(height: Gaps.l),
                  Card(
                    color: context.colors.secondaryContainer,
                    child: Padding(
                      padding: const EdgeInsets.all(Gaps.m),
                      child: Row(
                        children: [
                          const Icon(Icons.info_outline_rounded),
                          const SizedBox(width: Gaps.m),
                          Expanded(child: Text(notice)),
                        ],
                      ),
                    ),
                  ),
                ],
                const SizedBox(height: Gaps.xl),
                if (_byEmail)
                  TextFormField(
                    controller: _email,
                    keyboardType: TextInputType.emailAddress,
                    autofillHints: const [AutofillHints.email],
                    textInputAction: TextInputAction.next,
                    decoration: InputDecoration(
                      labelText: l.email,
                      prefixIcon: const Icon(Icons.alternate_email_rounded),
                    ),
                    validator: (v) => (v ?? '').contains('@') ? null : l.emailInvalid,
                  )
                else
                  UzPhoneField(controller: _phone, textInputAction: TextInputAction.next),
                Align(
                  alignment: Alignment.centerRight,
                  child: TextButton(
                    onPressed: () => setState(() => _byEmail = !_byEmail),
                    child: Text(_byEmail ? l.loginWithPhone : l.loginWithEmail),
                  ),
                ),
                PasswordField(
                  controller: _password,
                  label: l.password,
                  autofillHints: const [AutofillHints.password],
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _submit(),
                  validator: (v) => (v ?? '').isEmpty ? l.requiredField : null,
                ),
                if (_error != null) ...[
                  const SizedBox(height: Gaps.m),
                  Text(
                    _error!,
                    style: TextStyle(color: context.colors.error),
                    key: const Key('login-error'),
                  ),
                ],
                const SizedBox(height: Gaps.xl),
                BusyButton(label: l.signIn, busy: _busy, onPressed: _submit),
                const SizedBox(height: Gaps.l),
                Text(
                  l.forgotPasswordHint,
                  textAlign: TextAlign.center,
                  style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
