import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/uz_phone.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../application/session_controller.dart';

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
      if (!mounted) return;
      final l = context.l10n;
      // Wrong credentials name what the customer actually typed (Q6).
      setState(
        () => _error = _byEmail && e.kind == ApiErrorKind.unauthorized
            ? l.invalidCredentialsEmail
            : ErrorMessage.of(l, e, context: ErrorContext.signIn).title,
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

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
                  l.signInTitle,
                  style: context.theme.textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: Gaps.xl),
                // Phone or e-mail: one visible choice instead of a small link.
                SegmentedButton<bool>(
                  showSelectedIcon: false,
                  segments: [
                    ButtonSegment(value: false, label: Text(l.phone), icon: const Icon(Icons.phone_iphone_rounded)),
                    ButtonSegment(value: true, label: Text(l.email), icon: const Icon(Icons.alternate_email_rounded)),
                  ],
                  selected: {_byEmail},
                  onSelectionChanged: (s) => setState(() {
                    _byEmail = s.first;
                    _error = null;
                  }),
                ),
                const SizedBox(height: Gaps.l),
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
                const SizedBox(height: Gaps.l),
                PasswordField(
                  controller: _password,
                  label: l.password,
                  autofillHints: const [AutofillHints.password],
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _submit(),
                  validator: (v) => (v ?? '').isEmpty ? l.requiredField : null,
                ),
                if (_error != null) ...[
                  const SizedBox(height: Gaps.l),
                  Container(
                    padding: const EdgeInsets.all(Gaps.m),
                    decoration: BoxDecoration(
                      color: context.colors.errorContainer,
                      borderRadius: BorderRadius.circular(Radii.control),
                    ),
                    child: Row(
                      children: [
                        Icon(Icons.error_outline_rounded, size: 20, color: context.colors.onErrorContainer),
                        const SizedBox(width: Gaps.s),
                        Expanded(
                          child: Text(
                            _error!,
                            style: TextStyle(color: context.colors.onErrorContainer, fontWeight: FontWeight.w500),
                            key: const Key('login-error'),
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: Gaps.xl),
                BusyButton(label: l.signIn, busy: _busy, onPressed: _submit),
                const SizedBox(height: Gaps.m),
                TextButton(onPressed: () => context.pushReplacement(Routes.register), child: Text(l.noAccount)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
