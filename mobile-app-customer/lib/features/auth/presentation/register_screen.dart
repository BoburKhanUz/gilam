import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../application/session_controller.dart';

/// Only CUSTOMER accounts are created here (the backend enforces it).
/// Phone OTP is not available yet (D4): no fake verification step.
class RegisterScreen extends ConsumerStatefulWidget {
  const RegisterScreen({super.key});

  @override
  ConsumerState<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends ConsumerState<RegisterScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _phone = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  var _busy = false;
  ApiException? _error;

  static final _passwordShape = RegExp(r'^(?=.*[A-Za-z])(?=.*\d).{8,72}$');

  @override
  void dispose() {
    for (final c in [_name, _phone, _email, _password, _confirm]) {
      c.dispose();
    }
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
          .register(
            name: _name.text,
            phone: _phone.text,
            email: _email.text,
            password: _password.text,
            passwordConfirmation: _confirm.text,
          );
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    // The server's field messages are shown under the fields they belong to.
    String? field(String name) => _error?.firstFieldError(name);

    return Scaffold(
      appBar: AppBar(),
      body: SafeArea(
        child: Form(
          key: _form,
          child: AutofillGroup(
            child: ListView(
              padding: const EdgeInsets.all(Gaps.xl),
              children: [
                Text(
                  l.signUpTitle,
                  style: context.theme.textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: Gaps.xl),
                TextFormField(
                  controller: _name,
                  textCapitalization: TextCapitalization.words,
                  autofillHints: const [AutofillHints.name],
                  textInputAction: TextInputAction.next,
                  decoration: InputDecoration(
                    labelText: l.name,
                    errorText: field('name'),
                    prefixIcon: const Icon(Icons.person_outline_rounded),
                  ),
                  validator: (v) => (v ?? '').trim().length < 2 ? l.nameRequired : null,
                ),
                const SizedBox(height: Gaps.l),
                UzPhoneField(controller: _phone, errorText: field('phone'), textInputAction: TextInputAction.next),
                const SizedBox(height: Gaps.xs),
                Text(
                  l.phoneVerificationLater,
                  style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
                ),
                const SizedBox(height: Gaps.l),
                TextFormField(
                  controller: _email,
                  keyboardType: TextInputType.emailAddress,
                  autofillHints: const [AutofillHints.email],
                  textInputAction: TextInputAction.next,
                  decoration: InputDecoration(
                    labelText: l.emailOptional,
                    errorText: field('email'),
                    prefixIcon: const Icon(Icons.alternate_email_rounded),
                  ),
                  validator: (v) => (v ?? '').isEmpty || (v ?? '').contains('@') ? null : l.emailInvalid,
                ),
                const SizedBox(height: Gaps.l),
                PasswordField(
                  controller: _password,
                  label: l.password,
                  errorText: field('password'),
                  autofillHints: const [AutofillHints.newPassword],
                  textInputAction: TextInputAction.next,
                  validator: (v) => _passwordShape.hasMatch(v ?? '') ? null : l.passwordRules,
                ),
                const SizedBox(height: Gaps.s),
                // The same rule as the validator, shown while typing (Q8).
                ListenableBuilder(
                  listenable: _password,
                  builder: (context, _) => PasswordChecklist(password: _password.text),
                ),
                const SizedBox(height: Gaps.l),
                PasswordField(
                  controller: _confirm,
                  label: l.passwordConfirm,
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _submit(),
                  validator: (v) => v == _password.text ? null : l.passwordsDontMatch,
                ),
                if (_error != null && _error!.fieldErrors.isEmpty) ...[
                  const SizedBox(height: Gaps.m),
                  Text(ErrorMessage.of(l, _error!).text, style: TextStyle(color: context.colors.error)),
                ],
                const SizedBox(height: Gaps.xl),
                BusyButton(label: l.signUp, busy: _busy, onPressed: _submit),
                const SizedBox(height: Gaps.m),
                TextButton(onPressed: () => context.pushReplacement(Routes.login), child: Text(l.haveAccount)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// The registration password rule, item by item: 8+ characters, a letter,
/// a digit. Display only; the form validator still decides.
class PasswordChecklist extends StatelessWidget {
  const PasswordChecklist({super.key, required this.password});

  final String password;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final rules = [
      (l.passwordRuleLength, password.length >= 8),
      (l.passwordRuleLetter, RegExp('[A-Za-z]').hasMatch(password)),
      (l.passwordRuleDigit, RegExp(r'\d').hasMatch(password)),
    ];

    return Padding(
      padding: const EdgeInsets.only(left: Gaps.xs),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          for (final (text, met) in rules)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 2),
              child: Semantics(
                checked: met,
                child: Row(
                  children: [
                    Icon(
                      met ? Icons.check_circle_rounded : Icons.radio_button_unchecked_rounded,
                      size: 16,
                      color: met ? StatusColors.of(context).success : context.colors.onSurfaceVariant,
                    ),
                    const SizedBox(width: Gaps.s),
                    Flexible(
                      child: Text(
                        text,
                        style: context.theme.textTheme.bodySmall?.copyWith(
                          color: met ? StatusColors.of(context).success : context.colors.onSurfaceVariant,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}
