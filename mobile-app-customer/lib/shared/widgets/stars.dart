import 'package:flutter/material.dart';

import '../../features/factories/data/factory_models.dart';
import 'context_ext.dart';

Color _gold(BuildContext context) =>
    context.theme.brightness == Brightness.dark ? const Color(0xFFF2C063) : const Color(0xFFC27C00);

/// A company's average and the number of reviews: ★ 4.7 (12).
class RatingText extends StatelessWidget {
  const RatingText(this.rating, {super.key, this.fontSize = 14});

  final FactoryRating rating;
  final double fontSize;

  @override
  Widget build(BuildContext context) {
    final average = rating.average.toStringAsFixed(1);
    final style = context.theme.textTheme.bodyMedium?.copyWith(
      fontSize: fontSize,
      fontFeatures: const [FontFeature.tabularFigures()],
    );

    return Semantics(
      label: context.l10n.ratingSemantics(average, rating.count),
      excludeSemantics: true,
      child: Text.rich(
        TextSpan(
          children: [
            WidgetSpan(
              alignment: PlaceholderAlignment.middle,
              child: Padding(
                padding: const EdgeInsets.only(right: 3),
                child: Icon(Icons.star_rounded, size: fontSize + 3, color: _gold(context)),
              ),
            ),
            TextSpan(
              text: average,
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
            TextSpan(
              text: ' (${rating.count})',
              style: TextStyle(color: context.colors.onSurfaceVariant),
            ),
          ],
        ),
        style: style,
      ),
    );
  }
}

/// Five stars: buttons to choose with [onChanged], otherwise a picture of [value].
class Stars extends StatelessWidget {
  const Stars({super.key, required this.value, this.onChanged});

  final int value;
  final ValueChanged<int>? onChanged;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    Icon star(int i, double size) => Icon(
      i <= value ? Icons.star_rounded : Icons.star_outline_rounded,
      size: size,
      color: i <= value ? _gold(context) : context.colors.onSurfaceVariant,
    );
    final choose = onChanged;
    if (choose == null) {
      return Semantics(
        label: l.starsOf(value),
        excludeSemantics: true,
        child: Row(mainAxisSize: MainAxisSize.min, children: [for (var i = 1; i <= 5; i++) star(i, 28)]),
      );
    }

    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        for (var i = 1; i <= 5; i++)
          Flexible(
            child: Semantics(
              button: true,
              selected: i == value,
              label: l.starsOf(i),
              onTap: () => choose(i),
              excludeSemantics: true,
              child: InkResponse(
                key: Key('star-$i'),
                onTap: () => choose(i),
                radius: 28,
                child: SizedBox(height: 52, width: 56, child: star(i, 42)),
              ),
            ),
          ),
      ],
    );
  }
}
