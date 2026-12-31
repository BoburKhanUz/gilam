import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';
import 'context_ext.dart';

/// A screen's title bar: a way back when there is one, the title and, under
/// it, a short line about what is shown.
class PageBar extends StatelessWidget implements PreferredSizeWidget {
  const PageBar({super.key, required this.title, this.subtitle, this.leading, this.actions, this.background});

  final String title;
  final String? subtitle;

  /// In place of the back arrow.
  final Widget? leading;
  final List<Widget>? actions;
  final Color? background;

  static const height = 68.0;

  @override
  Size get preferredSize => const Size.fromHeight(height);

  @override
  Widget build(BuildContext context) {
    final back = leading ?? ((ModalRoute.of(context)?.impliesAppBarDismissal ?? false) ? const BackButton() : null);
    final name = Text(title, maxLines: 1, overflow: TextOverflow.ellipsis);

    return AppBar(
      backgroundColor: background,
      automaticallyImplyLeading: false,
      leadingWidth: 62,
      leading: back == null ? null : Padding(padding: const EdgeInsets.only(left: 8, right: 6), child: back),
      titleSpacing: back == null ? Gaps.page : 0,
      title: subtitle == null || subtitle!.isEmpty
          ? name
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                name,
                Text(
                  subtitle!,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
                ),
              ],
            ),
      actions: actions,
      actionsPadding: const EdgeInsets.only(right: Gaps.page),
    );
  }
}
