import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/uz_phone.dart';
import '../../../shared/widgets/brand.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/line_icon.dart';
import '../application/sms_sign_in.dart';

/// The phone number for a code by SMS, or Telegram. New and returning
/// customers sign in the same way.
class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _phone = TextEditingController();
  var _busy = false;
  String? _error;

  @override
  void dispose() {
    _phone.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_busy || !_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    final l = context.l10n;
    try {
      await ref.read(smsSignInProvider.notifier).start(UzPhone.toE164(_phone.text)!, locale: l.localeName);
      if (mounted) unawaited(context.push(Routes.smsCode));
    } on ApiException catch (e) {
      if (mounted) {
        setState(
          () => _error = e.firstFieldError('phone') != null
              ? l.phoneInvalid
              : ErrorMessage.of(l, e, context: ErrorContext.signIn).title,
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Scaffold(
      backgroundColor: context.colors.surface,
      appBar: AppBar(backgroundColor: context.colors.surface, toolbarHeight: 60),
      body: SafeArea(
        child: Form(
          key: _form,
          child: CustomScrollView(
            slivers: [
              SliverFillRemaining(
                hasScrollBody: false,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(Gaps.page, 6, Gaps.page, Gaps.l),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      AuthHeading(title: l.signIn, subtitle: l.signInSubtitle),
                      const SizedBox(height: Gaps.xl),
                      UzPhoneField(
                        controller: _phone,
                        textInputAction: TextInputAction.done,
                        onSubmitted: (_) => _submit(),
                      ),
                      if (_error != null) ...[
                        const SizedBox(height: Gaps.l),
                        FormErrorBox(_error!, textKey: const Key('login-error')),
                      ],
                      const SizedBox(height: Gaps.xl),
                      BusyButton(label: l.continueAction, busy: _busy, onPressed: _submit),
                      const SizedBox(height: Gaps.xl),
                      Row(
                        children: [
                          const Expanded(child: Divider()),
                          Padding(
                            padding: const EdgeInsets.symmetric(horizontal: Gaps.m),
                            child: Text(
                              l.orDivider,
                              style: TextStyle(fontSize: 14, color: context.colors.onSurfaceVariant),
                            ),
                          ),
                          const Expanded(child: Divider()),
                        ],
                      ),
                      const SizedBox(height: Gaps.xl),
                      OutlinedButton(
                        onPressed: _busy ? null : () => context.push(Routes.telegramLogin),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            const LineIcon(Icons.telegram, size: 22),
                            const SizedBox(width: Gaps.s),
                            Flexible(child: Text(l.telegramSignIn, textAlign: TextAlign.center)),
                          ],
                        ),
                      ),
                      const SizedBox(height: Gaps.xl),
                      const Spacer(),
                      const _Consent(),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The sign with the name, a title and what the screen is for.
class AuthHeading extends StatelessWidget {
  const AuthHeading({super.key, required this.title, required this.subtitle});

  final String title;
  final String subtitle;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      const BrandName(size: 56),
      const SizedBox(height: 14),
      Semantics(header: true, child: Text(title, style: context.theme.textTheme.headlineMedium)),
      const SizedBox(height: 6),
      Text(
        subtitle,
        style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant, height: 1.35),
      ),
    ],
  );
}

class _Consent extends StatelessWidget {
  const _Consent();

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final style = context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant);
    final parts = l.privacyConsent(l.privacy).split(l.privacy);

    // The whole line opens the text: a link inside a sentence is a small target.
    return Semantics(
      link: true,
      child: InkWell(
        borderRadius: BorderRadius.circular(Radii.tile),
        onTap: () => context.push(Routes.privacy),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: Gaps.s),
          child: Text.rich(
            TextSpan(
              children: [
                TextSpan(text: parts.first),
                TextSpan(
                  text: l.privacy,
                  style: TextStyle(
                    color: context.colors.primary,
                    fontWeight: FontWeight.w600,
                    decoration: TextDecoration.underline,
                    decorationColor: context.colors.primary,
                  ),
                ),
                TextSpan(text: parts.skip(1).join(l.privacy)),
              ],
            ),
            textAlign: TextAlign.center,
            style: style,
          ),
        ),
      ),
    );
  }
}
