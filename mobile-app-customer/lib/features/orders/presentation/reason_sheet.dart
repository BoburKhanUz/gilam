import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';

/// The backend requires a reason (3–500 characters) to cancel or decline.
Future<String?> showReasonSheet(
  BuildContext context, {
  required String title,
  String? explanation,
  required String confirmLabel,
}) => showModalBottomSheet<String>(
  context: context,
  isScrollControlled: true,
  showDragHandle: true,
  builder: (_) => _ReasonSheet(title: title, explanation: explanation, confirmLabel: confirmLabel),
);

class _ReasonSheet extends StatefulWidget {
  const _ReasonSheet({required this.title, this.explanation, required this.confirmLabel});

  final String title;
  final String? explanation;
  final String confirmLabel;

  @override
  State<_ReasonSheet> createState() => _ReasonSheetState();
}

class _ReasonSheetState extends State<_ReasonSheet> {
  final _form = GlobalKey<FormState>();
  final _reason = TextEditingController();

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Padding(
      padding: EdgeInsets.fromLTRB(Gaps.xl, 0, Gaps.xl, MediaQuery.viewInsetsOf(context).bottom + Gaps.xl),
      child: Form(
        key: _form,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(widget.title, style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
            if (widget.explanation != null) ...[
              const SizedBox(height: Gaps.s),
              Text(
                widget.explanation!,
                style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
              ),
            ],
            const SizedBox(height: Gaps.xl),
            TextFormField(
              controller: _reason,
              autofocus: true,
              maxLength: 500,
              minLines: 2,
              maxLines: 4,
              decoration: InputDecoration(labelText: l.cancelReason, hintText: l.reasonHint),
              validator: (v) => (v ?? '').trim().length < 3 ? l.reasonTooShort : null,
            ),
            const SizedBox(height: Gaps.l),
            FilledButton(
              style: FilledButton.styleFrom(
                backgroundColor: context.colors.error,
                foregroundColor: context.colors.onError,
              ),
              onPressed: () {
                if (_form.currentState!.validate()) Navigator.of(context).pop(_reason.text.trim());
              },
              child: Text(widget.confirmLabel),
            ),
            const SizedBox(height: Gaps.s),
            TextButton(onPressed: () => Navigator.of(context).pop(), child: Text(l.back)),
          ],
        ),
      ),
    );
  }
}
