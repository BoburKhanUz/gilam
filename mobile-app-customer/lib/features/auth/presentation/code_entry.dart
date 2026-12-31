import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/code_field.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/line_icon.dart';

/// Typing or pasting the 6-digit code of a sign-in, by SMS or from the bot.
/// The sixth digit confirms by itself.
class CodeEntry extends StatelessWidget {
  const CodeEntry({
    super.key,
    required this.hint,
    required this.controller,
    required this.busy,
    required this.error,
    required this.onConfirm,
    required this.onNothingCopied,
    required this.onEdited,
    required this.footer,
    this.fieldKey,
    this.errorKey,
  });

  final Widget hint;
  final TextEditingController controller;
  final bool busy;
  final String? error;
  final Future<void> Function() onConfirm;
  final VoidCallback onNothingCopied;

  /// The code changed: an earlier error no longer describes it.
  final VoidCallback onEdited;
  final List<Widget> footer;
  final Key? fieldKey;
  final Key? errorKey;

  Future<void> _paste(BuildContext context) async {
    final code = CodeField.codeIn((await Clipboard.getData(Clipboard.kTextPlain))?.text ?? '');
    if (!context.mounted) return;
    if (code == null) {
      onNothingCopied();

      return;
    }
    controller.text = code;
    await onConfirm();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return ListView(
      padding: const EdgeInsets.fromLTRB(Gaps.page, Gaps.xs, Gaps.page, Gaps.xl),
      children: [
        DefaultTextStyle.merge(
          style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant, height: 1.35),
          child: hint,
        ),
        const SizedBox(height: 18),
        CodeField(
          controller: controller,
          label: l.codeLabel,
          fieldKey: fieldKey,
          readOnly: busy,
          hasError: error != null,
          onChanged: (code) {
            onEdited();
            if (code.length == CodeField.length) onConfirm();
          },
        ),
        if (error != null) ...[
          const SizedBox(height: 18),
          Semantics(
            liveRegion: true,
            child: Text(
              error!,
              key: errorKey,
              style: TextStyle(fontSize: 14, fontWeight: FontWeight.w500, color: context.colors.error),
            ),
          ),
        ],
        const SizedBox(height: 18),
        FilledButton.icon(
          style: FilledButton.styleFrom(
            minimumSize: const Size.fromHeight(48),
            backgroundColor: context.colors.primaryContainer,
            foregroundColor: context.colors.onPrimaryContainer,
            textStyle: context.theme.textTheme.titleSmall,
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.field)),
          ),
          onPressed: busy ? null : () => _paste(context),
          icon: const LineIcon(Icons.content_paste_rounded, size: 20),
          label: Text(l.telegramPasteCode, textAlign: TextAlign.center),
        ),
        const SizedBox(height: 18),
        ListenableBuilder(
          listenable: controller,
          builder: (context, _) => BusyButton(
            label: l.telegramConfirm,
            icon: controller.text.length == CodeField.length ? Icons.check_rounded : null,
            busy: busy,
            onPressed: controller.text.length == CodeField.length ? onConfirm : null,
          ),
        ),
        const SizedBox(height: Gaps.xl),
        ...footer,
      ],
    );
  }
}
