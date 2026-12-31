import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';
import 'context_ext.dart';
import 'line_icon.dart';

/// An icon on a soft rounded square.
class IconTile extends StatelessWidget {
  const IconTile(this.icon, {super.key, this.color, this.background, this.size = 44});

  final IconData icon;
  final Color? color;
  final Color? background;
  final double size;

  @override
  Widget build(BuildContext context) => Container(
    width: size,
    height: size,
    alignment: Alignment.center,
    decoration: BoxDecoration(
      color: background ?? context.colors.primaryContainer,
      borderRadius: BorderRadius.circular(Radii.tile),
    ),
    child: LineIcon(icon, size: 22, color: color ?? context.colors.onPrimaryContainer),
  );
}

/// The screen's main action on a bar of its own, above the system's.
class ActionBar extends StatelessWidget {
  const ActionBar({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: BoxDecoration(
      color: context.colors.surface,
      border: Border(top: BorderSide(color: context.colors.outlineVariant)),
    ),
    child: SafeArea(
      top: false,
      child: Padding(
        padding: EdgeInsets.fromLTRB(
          Gaps.page,
          Gaps.m,
          Gaps.page,
          // The phone's own bar already leaves some room below.
          MediaQuery.paddingOf(context).bottom > 0 ? Gaps.m : Gaps.page,
        ),
        child: child,
      ),
    ),
  );
}

/// A card with the design's padding and, when named, its heading.
class PanelCard extends StatelessWidget {
  const PanelCard({
    super.key,
    this.title,
    this.trailing,
    required this.children,
    this.color,
    this.padding = const EdgeInsets.all(Gaps.l),
    this.gap = Gaps.m,
    this.radius = Radii.container,
  });

  final String? title;
  final Widget? trailing;
  final List<Widget> children;

  /// A tinted card has no edge.
  final Color? color;
  final EdgeInsetsGeometry padding;
  final double gap;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final rows = [
      if (title != null)
        // The badge moves below the heading when both do not fit.
        Wrap(
          alignment: WrapAlignment.spaceBetween,
          crossAxisAlignment: WrapCrossAlignment.center,
          spacing: Gaps.s,
          runSpacing: Gaps.s,
          children: [
            Semantics(header: true, child: Text(title!, style: context.theme.textTheme.titleMedium)),
            ?trailing,
          ],
        ),
      ...children,
    ];

    return Card(
      color: color,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(radius),
        side: color == null ? BorderSide(color: context.colors.outlineVariant) : BorderSide.none,
      ),
      child: Padding(
        // The edge takes a point of its own, as in the design.
        padding: color == null ? padding.add(const EdgeInsets.all(1)) : padding,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final (i, row) in rows.indexed) ...[if (i > 0) SizedBox(height: gap), row],
          ],
        ),
      ),
    );
  }
}

/// Rows of one group on a single card, separated by hairlines.
class GroupCard extends StatelessWidget {
  const GroupCard({super.key, required this.children, this.dividerIndent = Gaps.l, this.radius = Radii.container});

  final List<Widget> children;

  /// Where the hairline starts.
  final double dividerIndent;
  final double radius;

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    shape: RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(radius),
      side: BorderSide(color: context.colors.outlineVariant),
    ),
    child: Padding(
      padding: const EdgeInsets.symmetric(horizontal: 1, vertical: Gaps.xs),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (i, child) in children.indexed) ...[
            if (i > 0) Divider(indent: dividerIndent, endIndent: 14, color: AppTheme.hairline(context.colors)),
            child,
          ],
        ],
      ),
    ),
  );
}

/// The tinted track of a segmented control.
class SegmentTrack extends StatelessWidget {
  const SegmentTrack({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(Gaps.xs),
    decoration: BoxDecoration(
      color: AppTheme.track(context.colors),
      borderRadius: BorderRadius.circular(Radii.control),
    ),
    child: child,
  );
}

/// One of the parts of a segmented control that is not a tab bar.
class SegmentButton extends StatelessWidget {
  const SegmentButton({
    super.key,
    required this.icon,
    required this.label,
    required this.selected,
    required this.onPressed,
  });

  final IconData icon;
  final String label;
  final bool selected;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final light = context.theme.brightness == Brightness.light;
    final color = !selected
        ? AppTheme.quiet(context.colors)
        : light
        ? context.colors.primary
        : context.colors.onSurface;

    return Semantics(
      button: true,
      selected: selected,
      inMutuallyExclusiveGroup: true,
      child: Material(
        color: !selected
            ? Colors.transparent
            : light
            ? context.colors.surface
            : context.colors.primaryContainer,
        borderRadius: BorderRadius.circular(Radii.segment),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onPressed,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 42),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                LineIcon(icon, size: 18, color: color),
                const SizedBox(width: 6),
                Flexible(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: context.theme.textTheme.bodyMedium?.copyWith(
                      color: color,
                      fontWeight: selected ? FontWeight.w600 : FontWeight.w500,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// A square check at the end of a choice, 24 px as in the design.
class CheckMark extends StatelessWidget {
  const CheckMark({super.key, required this.checked});

  final bool checked;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Container(
      width: 24,
      height: 24,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: checked ? context.colors.primary : context.colors.surface,
        borderRadius: BorderRadius.circular(5),
        border: Border.all(color: checked ? context.colors.primary : context.colors.outline, width: 1.5),
      ),
      child: checked ? LineIcon(Icons.check_rounded, size: 18, stroke: 3, color: context.colors.onPrimary) : null,
    ),
  );
}

/// An address or another fact: a pin, its name and the text.
class FactRow extends StatelessWidget {
  const FactRow({super.key, this.icon = Icons.location_on_outlined, required this.label, required this.text});

  final IconData icon;
  final String label;
  final String text;

  @override
  Widget build(BuildContext context) => Row(
    children: [
      LineIcon(icon, size: 20, color: context.colors.primary),
      const SizedBox(width: 10),
      Expanded(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              label,
              style: context.theme.textTheme.bodySmall?.copyWith(fontSize: 12, color: context.colors.onSurfaceVariant),
            ),
            Text(text, style: context.theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500)),
          ],
        ),
      ),
    ],
  );
}
