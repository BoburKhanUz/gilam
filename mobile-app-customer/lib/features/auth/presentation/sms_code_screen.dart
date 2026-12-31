import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/utils/uz_phone.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/page_bar.dart';
import '../application/sms_sign_in.dart';
import 'code_entry.dart';

/// The code sent by SMS (docs/architecture/SMS_LOGIN.md).
class SmsCodeScreen extends ConsumerStatefulWidget {
  const SmsCodeScreen({super.key});

  @override
  ConsumerState<SmsCodeScreen> createState() => _SmsCodeScreenState();
}

class _SmsCodeScreenState extends ConsumerState<SmsCodeScreen> {
  final _code = TextEditingController();
  Timer? _tick;
  var _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    // Moves the "ask again in" countdown.
    _tick = Timer.periodic(const Duration(seconds: 1), (_) => setState(() {}));
  }

  @override
  void dispose() {
    _tick?.cancel();
    _code.dispose();
    super.dispose();
  }

  Future<void> _run(Future<void> Function() action) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await action();
    } on ApiException catch (e) {
      if (!mounted) return;
      final l = context.l10n;
      setState(() {
        // Without network the typed code stays for the next try.
        if (!e.isOffline) _code.clear();
        _error = e.firstFieldError('code') != null
            ? l.telegramCodeWrong
            : ErrorMessage.of(l, e, context: ErrorContext.signIn).title;
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _resend(String phone) => _run(() async {
    await ref.read(smsSignInProvider.notifier).start(phone, locale: context.l10n.localeName);
    _code.clear();
  });

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final login = ref.watch(smsSignInProvider);
    final phone = login == null ? '' : UzPhone.format(login.phone);
    final sent = l.smsCodeSent(phone).split(phone);
    final wait = login?.resendIn(DateTime.now()) ?? Duration.zero;
    final seconds = (wait.inMilliseconds / 1000).ceil();
    final muted = context.theme.textTheme.bodyMedium?.copyWith(fontSize: 14, color: context.colors.onSurfaceVariant);

    return Scaffold(
      backgroundColor: context.colors.surface,
      appBar: PageBar(background: context.colors.surface, title: l.smsCodeTitle),
      body: SafeArea(
        child: CodeEntry(
          fieldKey: const Key('sms-code'),
          errorKey: const Key('sms-error'),
          controller: _code,
          busy: _busy,
          error: _error,
          hint: phone.isEmpty
              ? const SizedBox.shrink()
              : Text.rich(
                  TextSpan(
                    children: [
                      TextSpan(text: sent.first),
                      TextSpan(
                        text: phone.replaceAll(' ', '\u00a0'),
                        style: TextStyle(color: context.colors.onSurface, fontWeight: FontWeight.w600),
                      ),
                      TextSpan(text: sent.skip(1).join(phone)),
                    ],
                  ),
                ),
          onConfirm: () => _run(() => ref.read(smsSignInProvider.notifier).verify(_code.text)),
          onNothingCopied: () => setState(() => _error = l.smsNoCodeCopied),
          onEdited: () => _error == null ? null : setState(() => _error = null),
          footer: [
            Text(
              seconds > 0
                  ? l.smsResendIn('${seconds ~/ 60}:${(seconds % 60).toString().padLeft(2, '0')}')
                  : l.smsNotReceived,
              textAlign: TextAlign.center,
              style: muted,
            ),
            if (seconds == 0 && login != null)
              TextButton(onPressed: _busy ? null : () => _resend(login.phone), child: Text(l.smsResend)),
            TextButton(
              onPressed: _busy ? null : () => context.pushReplacement(Routes.telegramLogin),
              child: Text(l.telegramSignIn),
            ),
          ],
        ),
      ),
    );
  }
}
