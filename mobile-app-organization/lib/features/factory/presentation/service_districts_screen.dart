import 'package:carpet_mobile_core/models/service_area.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/permissions.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/factory_providers.dart';

/// The districts the company drives to, saved as one list
/// (`PUT settings/districts`). A district that is not open yet may be chosen
/// too: the platform opens it when enough companies are ready.
class ServiceDistrictsScreen extends ConsumerStatefulWidget {
  const ServiceDistrictsScreen({super.key});

  @override
  ConsumerState<ServiceDistrictsScreen> createState() => _ServiceDistrictsScreenState();
}

class _ServiceDistrictsScreenState extends ConsumerState<ServiceDistrictsScreen> {
  /// The choice on the screen; null until the stored one is loaded.
  Set<int>? _chosen;
  var _busy = false;

  Future<void> _save() async {
    setState(() => _busy = true);
    try {
      final saved = await ref.read(factoryRepositoryProvider).replaceDistricts(_chosen!);
      ref.invalidate(factoryDistrictsProvider);
      if (!mounted) return;
      setState(() => _chosen = saved);
      context.showMessage(context.l10n.saved);
    } on Object catch (e) {
      if (mounted) context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final canManage = ref.watch(orgContextProvider).can(Perm.settingsManage);
    final choice = ref.watch(districtChoiceProvider);
    final loaded = choice.value;
    if (loaded != null) _chosen ??= {...loaded.chosen};
    final chosen = _chosen ?? const <int>{};

    return Scaffold(
      appBar: AppBar(title: Text(l.serviceDistricts)),
      body: AsyncBody(
        value: choice,
        onRetry: () => ref.invalidate(districtChoiceProvider),
        data: (data) => ListView(
          children: [
            Padding(
              padding: const EdgeInsets.all(Gaps.l),
              child: Text(
                canManage ? l.serviceDistrictsHint : l.readOnlyHint,
                style: TextStyle(color: context.colors.onSurfaceVariant),
              ),
            ),
            for (final region in data.regions)
              _RegionTile(
                region: region,
                chosen: chosen,
                expanded: region.districts.any((d) => data.chosen.contains(d.id)),
                onChanged: canManage && !_busy
                    ? (ids, {required selected}) =>
                          setState(() => selected ? _chosen!.addAll(ids) : _chosen!.removeAll(ids))
                    : null,
              ),
          ],
        ),
      ),
      bottomNavigationBar: loaded != null && canManage
          ? SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(Gaps.l),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      chosen.isEmpty ? l.serviceDistrictsNone : l.serviceDistrictsCount(chosen.length),
                      textAlign: TextAlign.center,
                      style: chosen.isEmpty ? TextStyle(color: context.colors.error) : null,
                    ),
                    const SizedBox(height: Gaps.s),
                    BusyButton(label: l.save, busy: _busy, onPressed: _save),
                  ],
                ),
              ),
            )
          : null,
    );
  }
}

class _RegionTile extends StatelessWidget {
  const _RegionTile({required this.region, required this.chosen, required this.expanded, required this.onChanged});

  final Region region;
  final Set<int> chosen;

  /// Open from the start: the company already serves some district here.
  final bool expanded;
  final void Function(Iterable<int> ids, {required bool selected})? onChanged;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final ids = region.districts.map((d) => d.id);
    final count = ids.where(chosen.contains).length;
    final all = count == region.districts.length;

    return ExpansionTile(
      key: PageStorageKey('region-${region.id}'),
      initiallyExpanded: expanded,
      title: Text(region.name(context.languageCode)),
      subtitle: count > 0 ? Text(l.serviceDistrictsCount(count)) : null,
      children: [
        if (onChanged != null)
          Align(
            alignment: AlignmentDirectional.centerEnd,
            child: TextButton(
              onPressed: () => onChanged!(ids, selected: !all),
              child: Text(all ? l.clearDistricts : l.selectAllDistricts),
            ),
          ),
        for (final district in region.districts)
          CheckboxListTile(
            title: Text(district.name(context.languageCode)),
            subtitle: Text(district.isOpen ? l.districtOpen : l.districtNotOpen),
            value: chosen.contains(district.id),
            onChanged: onChanged == null ? null : (on) => onChanged!([district.id], selected: on ?? false),
          ),
      ],
    );
  }
}
