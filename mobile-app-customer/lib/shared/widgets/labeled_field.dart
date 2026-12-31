import 'package:flutter/material.dart';

import 'context_ext.dart';

/// A form field under its name; screen readers hear the name with the field.
class LabeledField extends StatelessWidget {
  const LabeledField({super.key, required this.label, required this.child, this.small = false});

  final String label;
  final Widget child;

  /// For fields that stand close together in a card.
  final bool small;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      ExcludeSemantics(
        child: Text(
          label,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: context.theme.textTheme.labelMedium?.copyWith(
            color: context.colors.onSurfaceVariant,
            fontSize: small ? 12 : 13,
            fontWeight: small ? FontWeight.w400 : FontWeight.w500,
          ),
        ),
      ),
      SizedBox(height: small ? 4 : 5),
      Semantics(label: label, child: child),
    ],
  );
}
