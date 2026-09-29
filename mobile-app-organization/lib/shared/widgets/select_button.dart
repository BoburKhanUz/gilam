import 'package:flutter/material.dart';

/// One option of a single-choice group: a real button announced as
/// "selected" within a mutually exclusive group (not a checkbox).
class SelectButton extends StatelessWidget {
  const SelectButton({
    super.key,
    required this.label,
    required this.selected,
    required this.onPressed,
    this.icon,
    this.alwaysShowIcon = false,
  });

  final String label;
  final bool selected;
  final VoidCallback onPressed;
  final IconData? icon;

  /// Show [icon] also when not selected (e.g. a lock on a preset the plan lacks).
  final bool alwaysShowIcon;

  @override
  Widget build(BuildContext context) {
    final child = Text(label, overflow: TextOverflow.ellipsis);
    const style = ButtonStyle(
      minimumSize: WidgetStatePropertyAll(Size(48, 40)),
      visualDensity: VisualDensity.compact,
      padding: WidgetStatePropertyAll(EdgeInsets.symmetric(horizontal: 14)),
      // Same text size selected or not (the filled theme uses a larger one).
      textStyle: WidgetStatePropertyAll(TextStyle(fontSize: 14, fontWeight: FontWeight.w500)),
    );

    // One merged node: "label, selected, button" for screen readers.
    return MergeSemantics(
      child: Semantics(
        selected: selected,
        inMutuallyExclusiveGroup: true,
        child: selected
            ? FilledButton.tonalIcon(
                style: style,
                onPressed: onPressed,
                icon: Icon(icon ?? Icons.check_rounded, size: 18),
                label: child,
              )
            : alwaysShowIcon && icon != null
            ? OutlinedButton.icon(style: style, onPressed: onPressed, icon: Icon(icon, size: 18), label: child)
            : OutlinedButton(style: style, onPressed: onPressed, child: child),
      ),
    );
  }
}
