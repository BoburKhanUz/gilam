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
import '../../../shared/widgets/brand.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/stars.dart';
import '../../../shared/widgets/state_views.dart';
import '../../../shared/widgets/surfaces.dart';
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
      appBar: AppBar(
        toolbarHeight: _Header.barHeight,
        backgroundColor: BrandColors.navy,
        foregroundColor: Colors.white,
        leadingWidth: 62,
        leading: Navigator.of(context).canPop()
            ? Padding(
                padding: const EdgeInsets.only(left: Gaps.m, right: 6),
                child: Center(
                  child: BackButton(
                    style: IconButton.styleFrom(
                      fixedSize: const Size.square(44),
                      minimumSize: const Size.square(44),
                      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                      backgroundColor: BrandColors.navyDeep,
                      foregroundColor: Colors.white,
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.field)),
                    ),
                  ),
                ),
              )
            : null,
        flexibleSpace: const CustomPaint(
          painter: DiamondFieldPainter(above: -_Header.barHeight),
          child: SizedBox.expand(),
        ),
      ),
      body: AsyncBody(
        value: value,
        errorContext: ErrorContext.factory,
        onRetry: () => ref.invalidate(factoryDetailProvider(factoryId)),
        data: (factory) => _Profile(factory: factory),
      ),
      bottomNavigationBar: value.hasValue
          ? ActionBar(
              child: FilledButton.icon(
                onPressed: value.value!.acceptsOrders ? () => context.push(Routes.newOrder(factoryId)) : null,
                icon: const LineIcon(Icons.add_rounded, size: 20),
                label: Text(value.value!.acceptsOrders ? context.l10n.placeOrder : context.l10n.notAcceptingOrders),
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

    final text = context.theme.textTheme;
    final muted = text.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant);

    return ListView(
      padding: const EdgeInsets.only(bottom: Gaps.page),
      children: [
        _Header(factory: factory),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: Gaps.page),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (factory.description != null && factory.description!.isNotEmpty) ...[
                const SizedBox(height: 14),
                Text(factory.description!, style: muted),
              ],
              if (factory.fullAddress.isNotEmpty) ...[
                SizedBox(height: (factory.description ?? '').isEmpty ? 14 : 6),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    LineIcon(Icons.place_outlined, size: 18, color: context.colors.primary),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        [
                          factory.fullAddress,
                          if (factory.distanceKm != null) l.distanceKm(factory.distanceKm!.toStringAsFixed(1)),
                        ].join(' · '),
                        style: text.bodyMedium?.copyWith(fontSize: 14),
                      ),
                    ),
                  ],
                ),
              ],
              const SizedBox(height: 14),
              Wrap(
                spacing: Gaps.s,
                runSpacing: Gaps.s,
                children: [
                  _Offer(label: l.pickupAvailable, offered: factory.acceptsPickup),
                  _Offer(label: l.deliveryAvailable, offered: factory.acceptsDelivery),
                  if (factory.minimumOrderAmount > 0)
                    Pill(
                      padding: _Offer.padding,
                      label: l.minimumOrder(context.money(factory.minimumOrderAmount)),
                      color: context.colors.onPrimaryContainer,
                      background: context.colors.primaryContainer,
                    ),
                ],
              ),
              for (final phone in [factory.phone, factory.secondaryPhone].whereType<String>()) ...[
                const SizedBox(height: 14),
                PanelCard(
                  radius: Radii.panel,
                  padding: const EdgeInsets.fromLTRB(Gaps.l, 10, 10, 10),
                  children: [
                    // The button moves below the number when both do not fit.
                    Wrap(
                      alignment: WrapAlignment.spaceBetween,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      spacing: Gaps.s,
                      runSpacing: Gaps.s,
                      children: [
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              l.contacts,
                              style: text.bodySmall?.copyWith(fontSize: 12, color: context.colors.onSurfaceVariant),
                            ),
                            PhoneText(phone),
                          ],
                        ),
                        CallButton(phone: phone),
                      ],
                    ),
                  ],
                ),
              ],
              SectionTitle(l.services, inset: 0),
              if (factory.services.isEmpty) Text(l.noServices, style: muted),
              for (final (kind, title) in [
                (ServiceKind.main, null),
                (ServiceKind.additional, l.servicesExtra),
                (ServiceKind.delivery, l.servicesDelivery),
              ])
                if (factory.servicesOf(kind).isNotEmpty) ...[
                  if (title != null)
                    Padding(
                      padding: const EdgeInsets.only(top: 14, bottom: Gaps.s),
                      child: Semantics(
                        header: true,
                        child: Text(
                          title,
                          style: text.bodySmall?.copyWith(
                            fontWeight: FontWeight.w600,
                            color: context.colors.onSurfaceVariant,
                          ),
                        ),
                      ),
                    ),
                  GroupCard(
                    radius: Radii.panel,
                    dividerIndent: Gaps.l,
                    children: [for (final service in factory.servicesOf(kind)) _ServiceRow(service: service)],
                  ),
                ],
              if (factory.workingHours.isNotEmpty) ...[
                SectionTitle(l.workingHours, inset: 0),
                PanelCard(
                  radius: Radii.panel,
                  padding: const EdgeInsets.symmetric(horizontal: Gaps.l, vertical: Gaps.s),
                  gap: 0,
                  children: [
                    for (final hour in factory.workingHours)
                      _HourRow(
                        day: context.weekdayName(hour.dayOfWeek),
                        hours: hour.isClosed ? l.dayOff : '${hour.opensAt ?? ''} – ${hour.closesAt ?? ''}',
                        today: hour.dayOfWeek == today,
                      ),
                  ],
                ),
              ],
            ],
          ),
        ),
      ],
    );
  }
}

class PhoneText extends StatelessWidget {
  const PhoneText(this.phone, {super.key});

  final String phone;

  @override
  Widget build(BuildContext context) => Text(
    UzPhone.format(phone),
    style: context.theme.textTheme.titleSmall?.copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
  );
}

class CallButton extends StatelessWidget {
  const CallButton({super.key, required this.phone});

  final String phone;

  @override
  Widget build(BuildContext context) => FilledButton.tonalIcon(
    style: FilledButton.styleFrom(
      minimumSize: const Size(48, 44),
      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
      padding: const EdgeInsets.symmetric(horizontal: Gaps.m),
      textStyle: context.theme.textTheme.labelLarge,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.tile)),
    ),
    onPressed: () => callPhone(phone),
    icon: const LineIcon(Icons.call_outlined, size: 18),
    label: Text(context.l10n.call),
  );
}

/// The logo overlaps the navy band that continues the app bar.
class _Header extends StatelessWidget {
  const _Header({required this.factory});

  final PublicFactory factory;

  static const barHeight = 68.0;
  static const _band = 48.0;

  /// The logo starts this far above the end of the band.
  static const _overlap = 38.0;

  @override
  Widget build(BuildContext context) => Stack(
    children: [
      const Positioned(
        left: 0,
        right: 0,
        top: 0,
        height: _band,
        child: ColoredBox(
          color: BrandColors.navy,
          child: CustomPaint(painter: DiamondFieldPainter(above: barHeight)),
        ),
      ),
      Padding(
        padding: const EdgeInsets.fromLTRB(Gaps.page, _band - _overlap, Gaps.page, 0),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Container(
              padding: const EdgeInsets.all(3),
              decoration: BoxDecoration(
                color: context.colors.surface,
                borderRadius: BorderRadius.circular(22),
                boxShadow: const [BoxShadow(color: Color(0x2E141B52), blurRadius: 10, offset: Offset(0, 2))],
              ),
              child: FactoryLogo(factory: factory, size: 70),
            ),
            const SizedBox(width: Gaps.m),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.only(top: 44),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      factory.displayName,
                      style: context.theme.textTheme.titleLarge?.copyWith(fontSize: 22, height: 1.2),
                    ),
                    const SizedBox(height: 2),
                    Wrap(
                      spacing: Gaps.m,
                      runSpacing: 2,
                      children: [
                        if (factory.rating != null) RatingText(factory.rating!),
                        OpenNowChip(openNow: factory.openNow, strong: true),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    ],
  );
}

class _ServiceRow extends StatelessWidget {
  const _ServiceRow({required this.service});

  final FactoryService service;

  @override
  Widget build(BuildContext context) => Container(
    constraints: const BoxConstraints(minHeight: 50),
    padding: const EdgeInsets.symmetric(horizontal: Gaps.l, vertical: Gaps.s),
    child: Row(
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(service.name, style: context.theme.textTheme.bodyMedium),
              if (service.description != null)
                Text(
                  service.description!,
                  style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
                ),
            ],
          ),
        ),
        const SizedBox(width: Gaps.m),
        // At most half of a narrow screen, so the name keeps its room.
        ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 160),
          child: Text(
            context.priceWithUnit(service.price!, service.unit),
            textAlign: TextAlign.end,
            style: context.theme.textTheme.titleSmall?.copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
          ),
        ),
      ],
    ),
  );
}

class _HourRow extends StatelessWidget {
  const _HourRow({required this.day, required this.hours, required this.today});

  final String day;
  final String hours;
  final bool today;

  @override
  Widget build(BuildContext context) {
    final style = context.theme.textTheme.bodyMedium?.copyWith(
      fontWeight: today ? FontWeight.w700 : FontWeight.w400,
      color: today ? context.colors.primary : null,
      fontFeatures: const [FontFeature.tabularFigures()],
    );

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        children: [
          Expanded(child: Text(day, style: style)),
          const SizedBox(width: Gaps.s),
          FittedAmount(hours, style: style),
        ],
      ),
    );
  }
}

class _Offer extends StatelessWidget {
  const _Offer({required this.label, required this.offered});

  static const padding = EdgeInsets.symmetric(horizontal: 12, vertical: 7);

  final String label;
  final bool offered;

  @override
  Widget build(BuildContext context) {
    final status = StatusColors.of(context);

    return offered
        ? Pill(
            padding: padding,
            icon: Icons.check_rounded,
            label: label,
            color: status.onSuccessContainer,
            background: status.successContainer,
          )
        : Pill(
            padding: padding,
            icon: Icons.close_rounded,
            label: label,
            color: context.colors.onSurfaceVariant,
            background: context.colors.surfaceContainerHigh,
          );
  }
}
