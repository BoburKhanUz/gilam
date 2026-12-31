import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/brand.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/page_bar.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/surfaces.dart';
import '../../../shared/widgets/code_field.dart';
import '../application/session_controller.dart';
import '../data/auth_models.dart';
import 'code_entry.dart';

/// Opens a link outside the app; false when nothing on the phone can.
final linkOpenerProvider = Provider<Future<bool> Function(Uri)>(
  (_) =>
      (uri) => launchUrl(uri, mode: LaunchMode.externalApplication),
);

/// Sign-in with a code from the Telegram bot
/// (docs/architecture/TELEGRAM_LOGIN.md): what to do in the bot, then the
/// code. The sign-in starts when the customer opens Telegram.
class TelegramLoginScreen extends ConsumerStatefulWidget {
  const TelegramLoginScreen({super.key});

  @override
  ConsumerState<TelegramLoginScreen> createState() => _TelegramLoginScreenState();
}

class _TelegramLoginScreenState extends ConsumerState<TelegramLoginScreen> {
  final _code = TextEditingController();

  /// The sign-in the bot was opened for.
  TelegramLogin? _login;

  /// The code step shows instead of the steps.
  var _entering = false;
  var _busy = false;
  String? _error;

  @override
  void dispose() {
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
        if (e.code == ApiException.telegramLoginExpired) {
          _login = null;
          _entering = false;
        }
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

  Future<void> _openTelegram() => _run(() async {
    final current = _login;
    final login = current != null && !current.isExpired(DateTime.now())
        ? current
        : await ref.read(authRepositoryProvider).startTelegramLogin(locale: context.l10n.localeName);
    var opened = false;
    try {
      opened = await ref.read(linkOpenerProvider)(login.botUrl);
    } on PlatformException {
      // Nothing can open the link: said below.
    }
    if (!mounted) return;
    setState(() {
      if (opened) {
        _login = login;
        _entering = true;
      } else {
        _error = context.l10n.telegramNotOpened;
      }
    });
  });

  Future<void> _verify() async {
    final login = _login;
    if (login == null || _code.text.length != CodeField.length) return;
    await _run(() => ref.read(sessionProvider.notifier).signInWithTelegram(request: login.request, code: _code.text));
  }

  void _enterCode() => setState(() {
    _entering = _login != null;
    // A code belongs to a sign-in the bot knows about.
    _error = _login == null ? context.l10n.telegramOpenFirst : null;
  });

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return PopScope(
      // Back from the code goes to the steps, not out of the sign-in.
      canPop: !_entering,
      onPopInvokedWithResult: (popped, _) => popped
          ? null
          : setState(() {
              _entering = false;
              _error = null;
            }),
      child: Scaffold(
        backgroundColor: context.colors.surface,
        appBar: PageBar(background: context.colors.surface, title: _entering ? l.telegramCodeTitle : l.telegramSignIn),
        body: SafeArea(
          child: _entering
              ? CodeEntry(
                  fieldKey: const Key('telegram-code'),
                  errorKey: const Key('telegram-error'),
                  hint: Text(l.telegramCodeHint),
                  controller: _code,
                  busy: _busy,
                  error: _error,
                  onConfirm: _verify,
                  onNothingCopied: () => setState(() => _error = l.telegramNoCodeCopied),
                  onEdited: () => _error == null ? null : setState(() => _error = null),
                  footer: [
                    Text(
                      l.telegramNoCode,
                      textAlign: TextAlign.center,
                      style: context.theme.textTheme.bodyMedium?.copyWith(
                        fontSize: 14,
                        color: context.colors.onSurfaceVariant,
                      ),
                    ),
                    TextButton(onPressed: _busy ? null : _openTelegram, child: Text(l.telegramOpenAgain)),
                  ],
                )
              : ListView(
                  padding: const EdgeInsets.fromLTRB(Gaps.page, 6, Gaps.page, Gaps.xl),
                  children: [
                    const _Bridge(),
                    const SizedBox(height: 26),
                    _Step(1, l.telegramStepStart, l.telegramStepStartHint),
                    _Step(2, l.telegramStepPhone, l.telegramStepPhoneHint),
                    _Step(3, l.telegramStepCode, l.telegramStepCodeHint, last: true),
                  ],
                ),
        ),
        // The way out to Telegram is always in sight, however long the steps are.
        bottomNavigationBar: _entering
            ? null
            : ActionBar(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    if (_error != null) ...[
                      FormErrorBox(_error!, textKey: const Key('telegram-error')),
                      const SizedBox(height: Gaps.m),
                    ],
                    BusyButton(
                      label: l.telegramOpen,
                      leading: const LineIcon(Icons.telegram, size: 22),
                      busy: _busy,
                      onPressed: _openTelegram,
                    ),
                    const SizedBox(height: 10),
                    OutlinedButton(
                      style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                      onPressed: _busy ? null : _enterCode,
                      child: Text(l.telegramEnterCode),
                    ),
                  ],
                ),
              ),
      ),
    );
  }
}

/// The app and Telegram, side by side: where the customer goes and returns.
class _Bridge extends StatelessWidget {
  const _Bridge();

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Container(
      height: 168,
      decoration: BoxDecoration(color: BrandColors.navy, borderRadius: BorderRadius.circular(Radii.sheet - 4)),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          const BrandMark(size: 72, framed: true),
          const SizedBox(width: Gaps.l),
          for (final color in const [Colors.white, BrandColors.red, Colors.white])
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 3),
              child: Transform.rotate(angle: 0.7854, child: Container(width: 7, height: 7, color: color)),
            ),
          const SizedBox(width: Gaps.l),
          Container(
            width: 72,
            height: 72,
            alignment: Alignment.center,
            decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(20)),
            child: const LineIcon(Icons.send_outlined, size: 36, color: BrandColors.navy),
          ),
        ],
      ),
    ),
  );
}

class _Step extends StatelessWidget {
  const _Step(this.number, this.title, this.hint, {this.last = false});

  final int number;
  final String title;
  final String hint;
  final bool last;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Column(
            children: [
              Container(
                constraints: const BoxConstraints(minWidth: 36, minHeight: 36),
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: context.colors.primaryContainer,
                  borderRadius: BorderRadius.circular(Radii.tile - 1),
                ),
                child: Text(
                  '$number',
                  style: context.theme.textTheme.titleSmall?.copyWith(
                    color: context.colors.onPrimaryContainer,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
              if (!last)
                Expanded(
                  child: SizedBox(width: 2, child: ColoredBox(color: context.colors.primaryContainer)),
                ),
            ],
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Padding(
              padding: EdgeInsets.only(top: 6, bottom: last ? 0 : 22),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, style: context.theme.textTheme.titleSmall?.copyWith(fontSize: 16)),
                  const SizedBox(height: 3),
                  Text(
                    hint,
                    style: context.theme.textTheme.bodySmall?.copyWith(
                      fontSize: 14,
                      color: context.colors.onSurfaceVariant,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    ),
  );
}
