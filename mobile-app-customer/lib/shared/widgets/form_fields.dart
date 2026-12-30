import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../core/theme/app_theme.dart';
import '../../core/utils/uz_phone.dart';
import 'context_ext.dart';

/// `+998 | XX XXX XX XX` — the national part only is typed.
class UzPhoneField extends StatelessWidget {
  const UzPhoneField({super.key, required this.controller, this.errorText, this.textInputAction, this.onSubmitted});

  final TextEditingController controller;
  final String? errorText;
  final TextInputAction? textInputAction;
  final ValueChanged<String>? onSubmitted;

  @override
  Widget build(BuildContext context) => TextFormField(
    controller: controller,
    keyboardType: TextInputType.phone,
    autofillHints: const [AutofillHints.telephoneNumberNational],
    textInputAction: textInputAction,
    onFieldSubmitted: onSubmitted,
    inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[\d +]')), UzPhoneInputFormatter()],
    decoration: InputDecoration(
      labelText: context.l10n.phone,
      prefixText: '${UzPhone.countryCode} ',
      hintText: context.l10n.phoneHint,
      errorText: errorText,
      prefixIcon: const Icon(Icons.phone_iphone_rounded, size: 20),
    ),
    validator: (value) => UzPhone.nationalDigits(value ?? '') == null ? context.l10n.phoneInvalid : null,
  );
}

class PasswordField extends StatefulWidget {
  const PasswordField({
    super.key,
    required this.controller,
    required this.label,
    this.errorText,
    this.validator,
    this.textInputAction,
    this.onSubmitted,
    this.autofillHints,
  });

  final TextEditingController controller;
  final String label;
  final String? errorText;
  final FormFieldValidator<String>? validator;
  final TextInputAction? textInputAction;
  final ValueChanged<String>? onSubmitted;
  final Iterable<String>? autofillHints;

  @override
  State<PasswordField> createState() => _PasswordFieldState();
}

class _PasswordFieldState extends State<PasswordField> {
  var _hidden = true;

  @override
  Widget build(BuildContext context) => TextFormField(
    controller: widget.controller,
    obscureText: _hidden,
    autofillHints: widget.autofillHints,
    textInputAction: widget.textInputAction,
    onFieldSubmitted: widget.onSubmitted,
    validator: widget.validator,
    decoration: InputDecoration(
      labelText: widget.label,
      errorText: widget.errorText,
      prefixIcon: const Icon(Icons.lock_outline_rounded, size: 20),
      suffixIcon: IconButton(
        tooltip: widget.label,
        icon: Icon(_hidden ? Icons.visibility_outlined : Icons.visibility_off_outlined, size: 20),
        onPressed: () => setState(() => _hidden = !_hidden),
      ),
    ),
  );
}

/// A filled button that shows progress and ignores taps while busy.
class BusyButton extends StatelessWidget {
  const BusyButton({super.key, required this.label, required this.busy, required this.onPressed, this.icon});

  final String label;
  final bool busy;
  final VoidCallback? onPressed;
  final IconData? icon;

  @override
  Widget build(BuildContext context) => FilledButton(
    onPressed: busy ? null : onPressed,
    child: busy
        ? SizedBox.square(
            dimension: 20,
            child: CircularProgressIndicator(strokeWidth: 2.5, color: context.colors.primary),
          )
        : Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (icon != null) ...[Icon(icon), const SizedBox(width: 8)],
              Flexible(child: Text(label, overflow: TextOverflow.ellipsis)),
            ],
          ),
  );
}

/// Why the form was refused, above its button.
class FormErrorBox extends StatelessWidget {
  const FormErrorBox(this.message, {super.key, this.textKey});

  final String message;
  final Key? textKey;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(Gaps.m),
    decoration: BoxDecoration(color: context.colors.errorContainer, borderRadius: BorderRadius.circular(Radii.control)),
    child: Row(
      children: [
        Icon(Icons.error_outline_rounded, size: 20, color: context.colors.onErrorContainer),
        const SizedBox(width: Gaps.s),
        Expanded(
          child: Text(
            message,
            style: TextStyle(color: context.colors.onErrorContainer, fontWeight: FontWeight.w500),
            key: textKey,
          ),
        ),
      ],
    ),
  );
}
