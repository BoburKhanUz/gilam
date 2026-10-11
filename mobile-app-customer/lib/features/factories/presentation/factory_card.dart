import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../data/factory_models.dart';

/// Directory card: only public fields; no rating (none exists yet).
class FactoryCard extends StatelessWidget {
  const FactoryCard({super.key, required this.factory, required this.onTap});

  final PublicFactory factory;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final address = factory.fullAddress;

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(Gaps.l),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              FactoryLogo(factory: factory),
              const SizedBox(width: Gaps.m),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      factory.displayName,
                      style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                    if (address.isNotEmpty)
                      Padding(
                        padding: const EdgeInsets.only(top: 2),
                        child: Text(
                          address,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(color: context.colors.onSurfaceVariant),
                        ),
                      ),
                    const SizedBox(height: Gaps.s),
                    Wrap(
                      spacing: Gaps.s,
                      runSpacing: Gaps.xs,
                      children: [
                        OpenNowChip(openNow: factory.openNow),
                        if (factory.distanceKm != null)
                          _Tag(
                            icon: Icons.near_me_outlined,
                            text: l.distanceKm(factory.distanceKm!.toStringAsFixed(1)),
                          ),
                        if (factory.acceptsPickup) _Tag(icon: Icons.local_shipping_outlined, text: l.pickupAvailable),
                        if (factory.acceptsDelivery)
                          _Tag(icon: Icons.delivery_dining_outlined, text: l.deliveryAvailable),
                      ],
                    ),
                    if (!factory.acceptsOrders)
                      Padding(
                        padding: const EdgeInsets.only(top: Gaps.s),
                        child: Text(
                          l.notAcceptingOrders,
                          style: TextStyle(color: context.colors.error, fontWeight: FontWeight.w600),
                        ),
                      )
                    else if (factory.minimumOrderAmount > 0)
                      Padding(
                        padding: const EdgeInsets.only(top: Gaps.s),
                        child: Text(
                          l.minimumOrder(context.money(factory.minimumOrderAmount)),
                          style: context.theme.textTheme.bodySmall,
                        ),
                      ),
                  ],
                ),
              ),
              const Icon(Icons.chevron_right_rounded),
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

  @override
  Widget build(BuildContext context) {
    final fallback = Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: context.colors.primaryContainer,
        borderRadius: BorderRadius.circular(Radii.control),
      ),
      alignment: Alignment.center,
      child: Text(
        factory.displayName.isEmpty ? '?' : factory.displayName.substring(0, 1).toUpperCase(),
        style: TextStyle(fontSize: size * 0.42, fontWeight: FontWeight.w700, color: context.colors.onPrimaryContainer),
      ),
    );
    final url = factory.logoUrl;
    if (url == null) return ExcludeSemantics(child: fallback);

    return ClipRRect(
      borderRadius: BorderRadius.circular(Radii.control),
      child: Image.network(url, width: size, height: size, fit: BoxFit.cover, errorBuilder: (_, _, _) => fallback),
    );
  }
}

class OpenNowChip extends StatelessWidget {
  const OpenNowChip({super.key, required this.openNow});

  final bool? openNow;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final (icon, text, color) = switch (openNow) {
      true => (Icons.schedule_rounded, l.openNow, StatusColors.of(context).success),
      false => (Icons.schedule_rounded, l.closedNow, context.colors.error),
      null => (Icons.schedule_outlined, l.hoursUnknown, context.colors.onSurfaceVariant),
    };

    return _Tag(icon: icon, text: text, color: color);
  }
}

class _Tag extends StatelessWidget {
  const _Tag({required this.icon, required this.text, this.color});

  final IconData icon;
  final String text;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final c = color ?? context.colors.onSurfaceVariant;

    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 15, color: c),
        const SizedBox(width: 3),
        Flexible(
          child: Text(
            text,
            style: TextStyle(fontSize: 13, color: c),
            overflow: TextOverflow.ellipsis,
          ),
        ),
      ],
    );
  }
}
