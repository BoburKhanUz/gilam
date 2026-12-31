import 'package:flutter/material.dart';

import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/stars.dart';
import '../../../shared/widgets/surfaces.dart';

/// The customer's stars for a completed order: asked for once, then shown.
class ReviewCard extends StatefulWidget {
  const ReviewCard({super.key, required this.given, required this.busy, required this.onSubmit});

  /// null until the order is reviewed.
  final int? given;
  final bool busy;
  final ValueChanged<int> onSubmit;

  @override
  State<ReviewCard> createState() => _ReviewCardState();
}

class _ReviewCardState extends State<ReviewCard> {
  var _chosen = 0;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final given = widget.given;
    if (given != null) {
      return PanelCard(
        title: l.yourReview,
        trailing: Stars(value: given),
        children: const [],
      );
    }

    return PanelCard(
      title: l.reviewQuestion,
      children: [
        Text(l.reviewHint, style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant)),
        Stars(value: _chosen, onChanged: widget.busy ? (_) {} : (stars) => setState(() => _chosen = stars)),
        FilledButton(
          key: const Key('send-review'),
          onPressed: widget.busy || _chosen == 0 ? null : () => widget.onSubmit(_chosen),
          child: Text(l.sendReview),
        ),
      ],
    );
  }
}
