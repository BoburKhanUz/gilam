import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../core/theme/app_theme.dart';
import 'context_ext.dart';

/// Six boxes for a sign-in code. One invisible field over them takes the
/// typing, so pasting and the phone's own SMS code suggestion work as usual.
class CodeField extends StatefulWidget {
  const CodeField({
    super.key,
    required this.controller,
    required this.label,
    required this.onChanged,
    this.fieldKey,
    this.readOnly = false,
    this.hasError = false,
  });

  static const length = 6;

  /// The only code in a copied text ("482915", "482 915"); null when there is none.
  static String? codeIn(String text) =>
      RegExp(r'(?<!\d)\d{3}\s?\d{3}(?!\d)').firstMatch(text)?.group(0)?.replaceAll(RegExp(r'\s'), '');

  final TextEditingController controller;
  final String label;
  final ValueChanged<String> onChanged;
  final Key? fieldKey;
  final bool readOnly;
  final bool hasError;

  @override
  State<CodeField> createState() => _CodeFieldState();
}

class _CodeFieldState extends State<CodeField> {
  final _focus = FocusNode();

  @override
  void dispose() {
    _focus.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Stack(
    children: [
      ExcludeSemantics(
        child: ListenableBuilder(
          listenable: Listenable.merge([widget.controller, _focus]),
          builder: (context, _) {
            final code = widget.controller.text;

            return Row(
              children: [
                for (var i = 0; i < CodeField.length; i++) ...[
                  if (i > 0) const SizedBox(width: Gaps.s),
                  Expanded(
                    child: _Box(
                      digit: i < code.length ? code[i] : '',
                      active: i == code.length.clamp(0, CodeField.length - 1),
                      hasError: widget.hasError,
                    ),
                  ),
                ],
              ],
            );
          },
        ),
      ),
      Positioned.fill(
        child: Semantics(
          label: widget.label,
          child: TextField(
            key: widget.fieldKey,
            controller: widget.controller,
            focusNode: _focus,
            readOnly: widget.readOnly,
            autofocus: true,
            expands: true,
            maxLines: null,
            showCursor: false,
            keyboardType: TextInputType.number,
            autofillHints: const [AutofillHints.oneTimeCode],
            inputFormatters: [
              FilteringTextInputFormatter.digitsOnly,
              LengthLimitingTextInputFormatter(CodeField.length),
            ],
            style: const TextStyle(color: Colors.transparent, fontSize: 16),
            decoration: const InputDecoration(
              filled: false,
              border: InputBorder.none,
              enabledBorder: InputBorder.none,
              focusedBorder: InputBorder.none,
            ),
            onChanged: widget.onChanged,
          ),
        ),
      ),
    ],
  );
}

class _Box extends StatelessWidget {
  const _Box({required this.digit, required this.active, required this.hasError});

  final String digit;
  final bool active;
  final bool hasError;

  @override
  Widget build(BuildContext context) => Container(
    height: 62,
    alignment: Alignment.center,
    decoration: BoxDecoration(
      color: context.colors.surface,
      borderRadius: BorderRadius.circular(Radii.control),
      border: Border.all(
        width: 2,
        color: hasError
            ? BrandColors.red
            : active
            ? context.colors.primary
            : AppTheme.fieldEdge(context.colors),
      ),
    ),
    child: FittedBox(
      child: Text(digit, style: context.theme.textTheme.headlineSmall?.copyWith(fontSize: 26, height: 1.2)),
    ),
  );
}
