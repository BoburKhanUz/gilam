import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../application/session_controller.dart';
import '../data/auth_models.dart';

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

  /// The sign-in the bot was opened for; the code step shows while it is set.
  TelegramLogin? _login;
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
        if (e.code == ApiException.telegramLoginExpired) _login = null;
        _code.clear();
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
      } else {
        _error = context.l10n.telegramNotOpened;
      }
    });
  });

  Future<void> _verify() async {
    final login = _login;
    if (login == null || _code.text.length != _codeLength) return;
    await _run(() => ref.read(sessionProvider.notifier).signInWithTelegram(request: login.request, code: _code.text));
  }

  Future<void> _paste() async {
    final text = (await Clipboard.getData(Clipboard.kTextPlain))?.text ?? '';
    final code = RegExp(r'(?<!\d)\d{3}\s?\d{3}(?!\d)').firstMatch(text)?.group(0)?.replaceAll(RegExp(r'\s'), '');
    if (!mounted) return;
    if (code == null) {
      setState(() => _error = context.l10n.telegramNoCodeCopied);

      return;
    }
    _code.text = code;
    await _verify();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(),
    body: SafeArea(
      child: ListView(padding: const EdgeInsets.all(Gaps.xl), children: _login == null ? _steps() : _codeEntry()),
    ),
  );

  List<Widget> _steps() {
    final l = context.l10n;

    return [
      _Title(l.telegramSignIn),
      const SizedBox(height: Gaps.xl),
      _Step(1, l.telegramStepStart, l.telegramStepStartHint),
      _Step(2, l.telegramStepPhone, l.telegramStepPhoneHint),
      _Step(3, l.telegramStepCode, l.telegramStepCodeHint),
      ..._errorBox(),
      const SizedBox(height: Gaps.l),
      BusyButton(label: l.telegramOpen, icon: Icons.telegram, busy: _busy, onPressed: _openTelegram),
    ];
  }

  List<Widget> _codeEntry() {
    final l = context.l10n;

    return [
      _Title(l.telegramCodeTitle),
      const SizedBox(height: Gaps.s),
      Text(
        l.telegramCodeHint,
        style: context.theme.textTheme.bodyLarge?.copyWith(color: context.colors.onSurfaceVariant),
      ),
      const SizedBox(height: Gaps.xl),
      TextField(
        key: const Key('telegram-code'),
        controller: _code,
        readOnly: _busy,
        autofocus: true,
        keyboardType: TextInputType.number,
        textInputAction: TextInputAction.done,
        textAlign: TextAlign.center,
        maxLength: _codeLength,
        inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(_codeLength)],
        style: context.theme.textTheme.headlineMedium?.copyWith(
          fontWeight: FontWeight.w700,
          letterSpacing: 10,
          fontFeatures: const [FontFeature.tabularFigures()],
        ),
        decoration: InputDecoration(labelText: l.telegramCodeLabel, counterText: ''),
        onChanged: (_) => _verify(),
      ),
      ..._errorBox(),
      const SizedBox(height: Gaps.m),
      TextButton.icon(
        onPressed: _busy ? null : _paste,
        icon: const Icon(Icons.content_paste_rounded),
        label: Text(l.telegramPasteCode),
      ),
      const SizedBox(height: Gaps.l),
      BusyButton(label: l.telegramConfirm, busy: _busy, onPressed: _verify),
      const SizedBox(height: Gaps.xl),
      Text(
        l.telegramNoCode,
        textAlign: TextAlign.center,
        style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
      ),
      TextButton(onPressed: _busy ? null : _openTelegram, child: Text(l.telegramOpenAgain)),
    ];
  }

  List<Widget> _errorBox() => [
    if (_error != null) ...[
      const SizedBox(height: Gaps.l),
      FormErrorBox(_error!, textKey: const Key('telegram-error')),
    ],
  ];

  static const _codeLength = 6;
}

class _Title extends StatelessWidget {
  const _Title(this.text);

  final String text;

  @override
  Widget build(BuildContext context) =>
      Text(text, style: context.theme.textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w700));
}

class _Step extends StatelessWidget {
  const _Step(this.number, this.title, this.hint);

  final int number;
  final String title;
  final String hint;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: Gaps.xl),
    child: MergeSemantics(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            constraints: const BoxConstraints(minWidth: 40, minHeight: 40),
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: context.colors.primaryContainer,
              borderRadius: BorderRadius.circular(Radii.control),
            ),
            child: Text(
              '$number',
              style: context.theme.textTheme.titleMedium?.copyWith(
                color: context.colors.onPrimaryContainer,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
          const SizedBox(width: Gaps.l),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600)),
                const SizedBox(height: Gaps.xs),
                Text(hint, style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant)),
              ],
            ),
          ),
        ],
      ),
    ),
  );
}
