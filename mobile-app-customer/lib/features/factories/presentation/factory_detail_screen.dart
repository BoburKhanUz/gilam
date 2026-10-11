import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/errors/error_messages.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/tashkent_time.dart';
import '../../../core/utils/uz_phone.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../application/factory_providers.dart';
import '../data/factory_models.dart';
import 'factory_card.dart';

Future<void> callPhone(String phone) => launchUrl(Uri(scheme: 'tel', path: phone));

class FactoryDetailScreen extends ConsumerWidget {
  const FactoryDetailScreen({super.key, required this.factoryId});

  final int factoryId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(factoryDetailProvider(factoryId));

    return Scaffold(
      appBar: AppBar(title: Text(value.value?.displayName ?? '')),
      body: AsyncBody(
        value: value,
        errorContext: ErrorContext.factory,
        onRetry: () => ref.invalidate(factoryDetailProvider(factoryId)),
        data: (factory) => _Profile(factory: factory),
      ),
      bottomNavigationBar: value.hasValue
          ? SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(Gaps.l),
                child: FilledButton.icon(
                  onPressed: value.value!.acceptsOrders ? () => context.push(Routes.newOrder(factoryId)) : null,
                  icon: const Icon(Icons.add_rounded),
                  label: Text(value.value!.acceptsOrders ? context.l10n.placeOrder : context.l10n.notAcceptingOrders),
                ),
              ),
            )
          : null,
    );
  }
}

class _Profile extends StatelessWidget {
  const _Profile({required this.factory});

  final PublicFactory factory;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final today = TashkentTime.weekday(DateTime.now());

    return ListView(
      padding: const EdgeInsets.only(bottom: Gaps.xl),
      children: [
        Padding(
          padding: const EdgeInsets.all(Gaps.l),
          child: Row(
            children: [
              FactoryLogo(factory: factory, size: 72),
              const SizedBox(width: Gaps.l),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      factory.displayName,
                      style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
                    ),
                    const SizedBox(height: Gaps.xs),
                    OpenNowChip(openNow: factory.openNow),
                  ],
                ),
              ),
            ],
          ),
        ),
        if (factory.description != null && factory.description!.isNotEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
            child: Text(factory.description!),
          ),
        if (factory.fullAddress.isNotEmpty)
          ListTile(
            leading: const Icon(Icons.place_outlined),
            title: Text(factory.fullAddress),
            subtitle: factory.distanceKm == null ? null : Text(l.distanceKm(factory.distanceKm!.toStringAsFixed(1))),
          ),
        SectionTitle(l.contacts),
        for (final phone in [factory.phone, factory.secondaryPhone].whereType<String>())
          ListTile(
            leading: const Icon(Icons.call_outlined),
            title: Text(UzPhone.format(phone)),
            trailing: TextButton(onPressed: () => callPhone(phone), child: Text(l.call)),
          ),
        SectionTitle(l.fulfilmentOffered),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
          child: Wrap(
            spacing: Gaps.s,
            runSpacing: Gaps.s,
            children: [
              _Offer(label: l.pickupAvailable, offered: factory.acceptsPickup),
              _Offer(label: l.deliveryAvailable, offered: factory.acceptsDelivery),
              if (factory.minimumOrderAmount > 0)
                Chip(
                  avatar: const Icon(Icons.info_outline_rounded, size: 18),
                  label: Text(l.minimumOrder(context.money(factory.minimumOrderAmount))),
                ),
            ],
          ),
        ),
        SectionTitle(l.services),
        if (factory.services.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
            child: Text(l.noServices),
          ),
        for (final (kind, title) in [
          (ServiceKind.main, l.servicesMain),
          (ServiceKind.additional, l.servicesExtra),
          (ServiceKind.delivery, l.servicesDelivery),
        ])
          if (factory.servicesOf(kind).isNotEmpty) ...[
            Padding(
              padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, 0),
              child: Text(
                title,
                style: context.theme.textTheme.labelLarge?.copyWith(color: context.colors.onSurfaceVariant),
              ),
            ),
            for (final service in factory.servicesOf(kind))
              ListTile(
                title: Text(service.name),
                subtitle: service.description == null ? null : Text(service.description!),
                trailing: Text(
                  context.priceWithUnit(service.price!, service.unit),
                  style: const TextStyle(fontWeight: FontWeight.w600),
                ),
              ),
          ],
        if (factory.workingHours.isNotEmpty) ...[
          SectionTitle(l.workingHours),
          for (final hour in factory.workingHours)
            ListTile(
              dense: true,
              title: Text(
                context.weekdayName(hour.dayOfWeek),
                style: TextStyle(fontWeight: hour.dayOfWeek == today ? FontWeight.w700 : null),
              ),
              trailing: Text(
                hour.isClosed ? l.dayOff : '${hour.opensAt ?? ''} – ${hour.closesAt ?? ''}',
                style: TextStyle(fontWeight: hour.dayOfWeek == today ? FontWeight.w700 : null),
              ),
            ),
        ],
      ],
    );
  }
}

class _Offer extends StatelessWidget {
  const _Offer({required this.label, required this.offered});

  final String label;
  final bool offered;

  @override
  Widget build(BuildContext context) => Chip(
    avatar: Icon(
      offered ? Icons.check_circle_rounded : Icons.remove_circle_outline_rounded,
      size: 18,
      color: offered ? StatusColors.of(context).success : context.colors.onSurfaceVariant,
    ),
    label: Text(label, style: TextStyle(decoration: offered ? null : TextDecoration.lineThrough)),
  );
}
