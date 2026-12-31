import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/stars.dart';
import '../data/factory_models.dart';

/// Directory card: only public fields; the rating once somebody gave one.
class FactoryCard extends StatelessWidget {
  const FactoryCard({
    super.key,
    required this.factory,
    required this.onTap,
    this.compact = false,
    this.showPrice = false,
  });

  final PublicFactory factory;
  final VoidCallback onTap;

  /// Only what is needed to choose a company: name, address, open or not.
  final bool compact;

  /// What a square metre costs, to compare companies.
  final bool showPrice;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final text = context.theme.textTheme;
    final address = factory.fullAddress;
    final muted = context.colors.onSurfaceVariant;

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: EdgeInsets.all(compact ? Gaps.m : 14),
          child: Row(
            crossAxisAlignment: compact ? CrossAxisAlignment.center : CrossAxisAlignment.start,
            children: [
              FactoryLogo(factory: factory, size: compact ? 56 : 60),
              const SizedBox(width: Gaps.m),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      factory.displayName,
                      style: text.titleSmall?.copyWith(fontSize: compact ? 16 : 17),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                    if (address.isNotEmpty) ...[
                      SizedBox(height: compact ? 3 : 4),
                      Text(
                        address,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: text.bodyMedium?.copyWith(fontSize: compact ? 13 : 14, color: muted),
                      ),
                    ],
                    if (showPrice && factory.pricePerSqmFrom != null) ...[
                      SizedBox(height: compact ? 3 : 4),
                      Text(
                        l.pricePerSqmFrom(context.money(factory.pricePerSqmFrom!)),
                        style: text.titleSmall?.copyWith(fontSize: 14, color: context.colors.primary),
                      ),
                    ],
                    SizedBox(height: compact ? 3 : 4),
                    Wrap(
                      spacing: Gaps.m,
                      runSpacing: Gaps.xs,
                      children: [
                        if (factory.rating != null) RatingText(factory.rating!, fontSize: compact ? 13 : 14),
                        OpenNowChip(openNow: factory.openNow, large: !compact),
                        if (factory.distanceKm != null)
                          Text(
                            l.distanceKm(factory.distanceKm!.toStringAsFixed(1)),
                            style: text.bodyMedium?.copyWith(fontSize: compact ? 13 : 14, color: muted),
                          ),
                      ],
                    ),
                    if (!compact && (factory.acceptsPickup || factory.acceptsDelivery)) ...[
                      const SizedBox(height: Gaps.s),
                      Wrap(
                        spacing: 6,
                        runSpacing: 6,
                        children: [
                          for (final offer in [
                            if (factory.acceptsPickup) l.pickupAvailable,
                            if (factory.acceptsDelivery) l.deliveryAvailable,
                          ])
                            Pill(
                              label: offer,
                              color: context.colors.onPrimaryContainer,
                              background: context.colors.primaryContainer,
                            ),
                        ],
                      ),
                    ],
                    if (!factory.acceptsOrders)
                      Padding(
                        padding: const EdgeInsets.only(top: Gaps.s),
                        child: Text(
                          l.notAcceptingOrders,
                          style: text.titleSmall?.copyWith(color: context.colors.error),
                        ),
                      )
                    else if (!compact && factory.minimumOrderAmount > 0)
                      Padding(
                        padding: const EdgeInsets.only(top: Gaps.s),
                        child: Text(
                          l.minimumOrder(context.money(factory.minimumOrderAmount)),
                          style: text.bodySmall?.copyWith(color: muted),
                        ),
                      ),
                  ],
                ),
              ),
              if (compact) ...[
                const SizedBox(width: Gaps.m),
                LineIcon(Icons.chevron_right_rounded, size: 20, color: context.colors.primary),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class FactoryLogo extends StatelessWidget {
  const FactoryLogo({super.key, required this.factory, this.size = 56});

  final PublicFactory factory;
  final double size;

  /// "Toza Gilam" → TG.
  String get _initials {
    final letters = RegExp(
      r'[\p{L}\p{N}][\p{L}\p{N}ʻʼ’]*',
      unicode: true,
    ).allMatches(factory.displayName).take(2).map((m) => m.group(0)!.characters.first).join();

    return letters.isEmpty ? '?' : letters.toUpperCase();
  }

  @override
  Widget build(BuildContext context) {
    final fallback = Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: context.colors.primaryContainer,
        borderRadius: BorderRadius.circular(size * 0.28),
      ),
      alignment: Alignment.center,
      child: Text(
        _initials,
        style: Fonts.heading(
          TextStyle(fontSize: size * 0.38, fontWeight: FontWeight.w800, color: context.colors.onPrimaryContainer),
        ),
      ),
    );
    final url = factory.logoUrl;
    if (url == null) return ExcludeSemantics(child: fallback);

    return ClipRRect(
      borderRadius: BorderRadius.circular(size * 0.28),
      child: Image.network(url, width: size, height: size, fit: BoxFit.cover, errorBuilder: (_, _, _) => fallback),
    );
  }
}

class OpenNowChip extends StatelessWidget {
  const OpenNowChip({super.key, required this.openNow, this.large = false, this.strong = false});

  final bool? openNow;

  /// Words alone, a little larger.
  final bool large;
  final bool strong;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final (text, color) = switch (openNow) {
      true => (l.openNow, StatusColors.of(context).onSuccessContainer),
      false => (l.closedNow, context.colors.error),
      null => (l.hoursUnknown, context.colors.onSurfaceVariant),
    };

    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (!large) ...[LineIcon(Icons.schedule_rounded, size: 14, color: color), const SizedBox(width: 4)],
        Flexible(
          child: Text(
            text,
            style: TextStyle(
              fontSize: large ? 14 : 13,
              height: 1.35,
              fontWeight: large || strong ? FontWeight.w600 : FontWeight.w500,
              color: color,
            ),
            overflow: TextOverflow.ellipsis,
          ),
        ),
      ],
    );
  }
}

/// Finds the companies near the customer.
class LocateButton extends StatelessWidget {
  const LocateButton({super.key, required this.onPressed, this.onSurface = false});

  final VoidCallback onPressed;
  final bool onSurface;

  @override
  Widget build(BuildContext context) => OutlinedButton.icon(
    style: OutlinedButton.styleFrom(
      minimumSize: Size.fromHeight(onSurface ? 46 : 44),
      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
      backgroundColor: onSurface ? context.colors.surface : null,
      textStyle: context.theme.textTheme.titleSmall?.copyWith(fontSize: onSurface ? 16 : 15),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(onSurface ? Radii.control : Radii.field)),
    ),
    onPressed: onPressed,
    icon: LineIcon(Icons.my_location_rounded, size: onSurface ? 20 : 18),
    label: Text(context.l10n.useMyLocation),
  );
}
