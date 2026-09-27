import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/catalog_providers.dart';
import '../data/catalog_models.dart';

/// A service: its price history (`pricing.view`), a new price
/// (`pricing.manage` — existing orders keep their price), activate /
/// deactivate and edit (`services.manage`).
class ServiceDetailScreen extends ConsumerStatefulWidget {
  const ServiceDetailScreen({super.key, required this.serviceId});

  final int serviceId;

  @override
  ConsumerState<ServiceDetailScreen> createState() => _ServiceDetailScreenState();
}

class _ServiceDetailScreenState extends ConsumerState<ServiceDetailScreen> {
  var _busy = false;

  Future<void> _mutate(Future<Service> Function() action, String done) async {
    setState(() => _busy = true);
    try {
      await action();
      ref.invalidate(serviceProvider(widget.serviceId));
      ref.invalidate(servicePricesProvider(widget.serviceId));
      ref.invalidate(servicesProvider);
      ref.invalidate(activeServicesProvider);
      if (mounted) context.showMessage(done);
    } on Object catch (e) {
      if (mounted) context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _newPrice(Service s) async {
    final amount = await showModalBottomSheet<int>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _NewPriceSheet(service: s),
    );
    if (amount == null || !mounted) return;
    await _mutate(() => ref.read(catalogRepositoryProvider).setPrice(s.id, amount), context.l10n.priceChanged);
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final org = ref.watch(orgContextProvider);
    final service = ref.watch(serviceProvider(widget.serviceId));

    return Scaffold(
      appBar: AppBar(
        title: Text(service.value?.name ?? l.service, maxLines: 1, overflow: TextOverflow.ellipsis),
        actions: [
          if (org.can(Perm.servicesManage) && service.value != null)
            IconButton(
              tooltip: l.edit,
              icon: const Icon(Icons.edit_outlined),
              onPressed: () => context.push(Routes.editService(widget.serviceId)),
            ),
        ],
      ),
      body: AsyncBody(
        value: service,
        onRetry: () => ref.invalidate(serviceProvider(widget.serviceId)),
        data: (s) => ListView(
          padding: const EdgeInsets.only(bottom: Gaps.xxl),
          children: [
            if (_busy) const LinearProgressIndicator(),
            Padding(
              padding: const EdgeInsets.all(Gaps.l),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(s.name, style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
                  const SizedBox(height: Gaps.xs),
                  Text('${context.kindLabel(s.kind)} · ${context.unitLabel(s.unit)}'),
                  if (s.description != null) ...[const SizedBox(height: Gaps.s), Text(s.description!)],
                  const SizedBox(height: Gaps.s),
                  InfoPill(
                    icon: s.isActive ? Icons.check_circle_outline_rounded : Icons.pause_circle_outline_rounded,
                    label: s.isActive ? l.active : l.inactive,
                    color: s.isActive ? AppColors.success : context.colors.outline,
                  ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
              child: Card(
                child: ListTile(
                  title: Text(l.currentPrice),
                  subtitle: Text(
                    s.currentPrice == null ? l.noPrice : context.priceWithUnit(s.currentPrice!.amount, s.unit),
                    style: context.theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                  ),
                  trailing: org.can(Perm.pricingManage)
                      ? FilledButton.tonal(
                          style: FilledButton.styleFrom(minimumSize: const Size(48, 40)),
                          onPressed: _busy ? null : () => _newPrice(s),
                          child: Text(l.newPrice),
                        )
                      : null,
                ),
              ),
            ),
            if (org.can(Perm.servicesManage))
              Padding(
                padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.l, 0),
                child: OutlinedButton.icon(
                  onPressed: _busy
                      ? null
                      : () => _mutate(
                          () => ref.read(catalogRepositoryProvider).setActive(s.id, active: !s.isActive),
                          s.isActive ? l.serviceDeactivated : l.serviceActivated,
                        ),
                  icon: Icon(s.isActive ? Icons.pause_rounded : Icons.play_arrow_rounded),
                  label: Text(s.isActive ? l.deactivate : l.activate),
                ),
              ),
            if (org.can(Perm.pricingView)) ...[SectionTitle(l.priceHistory), _History(service: s)],
          ],
        ),
      ),
    );
  }
}

class _History extends ConsumerWidget {
  const _History({required this.service});

  final Service service;

  @override
  Widget build(BuildContext context, WidgetRef ref) => AsyncBody(
    value: ref.watch(servicePricesProvider(service.id)),
    onRetry: () => ref.invalidate(servicePricesProvider(service.id)),
    loading: const Padding(padding: EdgeInsets.all(Gaps.l), child: SkeletonBox(height: 120)),
    data: (prices) => Padding(
      padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
      child: Card(
        child: Column(
          children: [
            for (final p in prices)
              ListTile(
                leading: Icon(p.isCurrent ? Icons.radio_button_checked_rounded : Icons.history_rounded),
                title: Text(context.priceWithUnit(p.amount, service.unit)),
                subtitle: Text(
                  [
                    if (p.effectiveFrom != null) context.dateTime(p.effectiveFrom!),
                    p.isCurrent
                        ? context.l10n.current
                        : (p.effectiveTo == null ? '' : context.dateTime(p.effectiveTo!)),
                  ].join(' → '),
                ),
              ),
          ],
        ),
      ),
    ),
  );
}

class _NewPriceSheet extends StatefulWidget {
  const _NewPriceSheet({required this.service});

  final Service service;

  @override
  State<_NewPriceSheet> createState() => _NewPriceSheetState();
}

class _NewPriceSheetState extends State<_NewPriceSheet> {
  final _form = GlobalKey<FormState>();
  final _amount = TextEditingController();

  @override
  void dispose() {
    _amount.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Padding(
      padding: EdgeInsets.fromLTRB(Gaps.xl, 0, Gaps.xl, MediaQuery.viewInsetsOf(context).bottom + Gaps.xl),
      child: Form(
        key: _form,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(l.newPrice, style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
            const SizedBox(height: Gaps.xs),
            Text(l.newPriceHint),
            const SizedBox(height: Gaps.l),
            MoneyField(
              controller: _amount,
              label: '${l.price} (${context.unitLabel(widget.service.unit)})',
              validator: (v) => MoneyField.parse(v ?? '') == null ? l.amountInvalid : null,
            ),
            const SizedBox(height: Gaps.l),
            FilledButton(
              onPressed: () {
                if (_form.currentState!.validate()) Navigator.of(context).pop(MoneyField.parse(_amount.text));
              },
              child: Text(l.save),
            ),
          ],
        ),
      ),
    );
  }
}
