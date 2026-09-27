import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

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
      prefixIcon: const Icon(Icons.phone_iphone_rounded),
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
      prefixIcon: const Icon(Icons.lock_outline_rounded),
      suffixIcon: IconButton(
        tooltip: widget.label,
        icon: Icon(_hidden ? Icons.visibility_outlined : Icons.visibility_off_outlined),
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
        ? const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2.5))
        : Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (icon != null) ...[Icon(icon), const SizedBox(width: 8)],
              Flexible(child: Text(label, overflow: TextOverflow.ellipsis)),
            ],
          ),
  );
}

/// Whole soʻm only (the API rejects decimals); grouped as typed: `150 000`.
class MoneyField extends StatelessWidget {
  const MoneyField({
    super.key,
    required this.controller,
    required this.label,
    this.helperText,
    this.errorText,
    this.validator,
  });

  final TextEditingController controller;
  final String label;
  final String? helperText;
  final String? errorText;
  final FormFieldValidator<String>? validator;

  /// 150000 → `150 000` (as typed in the field).
  static String format(int amount) {
    final digits = '$amount';
    final buffer = StringBuffer();
    for (var i = 0; i < digits.length; i++) {
      if (i > 0 && (digits.length - i) % 3 == 0) buffer.write(' ');
      buffer.write(digits[i]);
    }

    return buffer.toString();
  }

  /// `150 000` → 150000; null when empty or not a whole number.
  static int? parse(String text) {
    final digits = text.replaceAll(RegExp(r'[\s\u00A0]'), '');

    return RegExp(r'^\d{1,12}$').hasMatch(digits) ? int.parse(digits) : null;
  }

  @override
  Widget build(BuildContext context) => TextFormField(
    controller: controller,
    keyboardType: TextInputType.number,
    inputFormatters: [FilteringTextInputFormatter.digitsOnly, _GroupedDigitsFormatter()],
    validator: validator,
    decoration: InputDecoration(
      labelText: label,
      helperText: helperText,
      helperMaxLines: 3,
      errorText: errorText,
      errorMaxLines: 3,
      suffixText: context.l10n.currency,
      prefixIcon: const Icon(Icons.payments_outlined),
    ),
  );
}

class _GroupedDigitsFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    final digits = newValue.text.replaceAll(RegExp(r'\D'), '');
    final buffer = StringBuffer();
    for (var i = 0; i < digits.length; i++) {
      if (i > 0 && (digits.length - i) % 3 == 0) buffer.write(' ');
      buffer.write(digits[i]);
    }
    final text = buffer.toString();

    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: text.length),
    );
  }
}
