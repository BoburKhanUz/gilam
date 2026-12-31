import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/factory_providers.dart';
import '../data/factory_models.dart';

/// Order-taking settings (`settings.view`; changes need `settings.manage`).
class SettingsScreen extends ConsumerStatefulWidget {
  const SettingsScreen({super.key});

  @override
  ConsumerState<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends ConsumerState<SettingsScreen> {
  var _busy = false;

  Future<void> _update(Map<String, dynamic> change) async {
    setState(() => _busy = true);
    try {
      await ref.read(factoryRepositoryProvider).updateSettings(change);
      ref.invalidate(factorySettingsProvider);
      if (mounted) context.showMessage(context.l10n.saved);
    } on Object catch (e) {
      if (mounted) context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _minimum(FactorySettings s) async {
    final controller = TextEditingController(text: MoneyField.format(s.minimumOrderAmount));
    final amount = await showDialog<int>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(context.l10n.minimumOrder),
        content: MoneyField(controller: controller, label: context.l10n.amount),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(), child: Text(context.l10n.back)),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(MoneyField.parse(controller.text)),
            child: Text(context.l10n.save),
          ),
        ],
      ),
    );
    controller.dispose();
    if (amount != null) await _update({'minimum_order_amount': amount});
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final canManage = ref.watch(orgContextProvider).can(Perm.settingsManage);
    final settings = ref.watch(factorySettingsProvider);

    return Scaffold(
      appBar: AppBar(title: Text(l.settings)),
      body: AsyncBody(
        value: settings,
        onRetry: () => ref.invalidate(factorySettingsProvider),
        data: (s) => ListView(
          padding: const EdgeInsets.symmetric(vertical: Gaps.m),
          children: [
            if (_busy) const LinearProgressIndicator(),
            SwitchListTile(
              title: Text(l.acceptsOrders),
              subtitle: Text(l.acceptsOrdersHint),
              value: s.acceptsOrders,
              onChanged: canManage && !_busy ? (v) => _update({'accepts_orders': v}) : null,
            ),
            SwitchListTile(
              title: Text(l.acceptsPickup),
              value: s.acceptsPickup,
              onChanged: canManage && !_busy ? (v) => _update({'accepts_pickup': v}) : null,
            ),
            SwitchListTile(
              title: Text(l.acceptsDelivery),
              value: s.acceptsDelivery,
              onChanged: canManage && !_busy ? (v) => _update({'accepts_delivery': v}) : null,
            ),
            ListTile(
              title: Text(l.minimumOrder),
              subtitle: Text(context.money(s.minimumOrderAmount)),
              trailing: canManage ? const Icon(Icons.edit_outlined) : null,
              onTap: canManage && !_busy ? () => _minimum(s) : null,
            ),
            const Divider(),
            ListTile(
              leading: const Icon(Icons.schedule_rounded),
              title: Text(l.workingHours),
              trailing: const Icon(Icons.chevron_right_rounded),
              onTap: () => context.push(Routes.workingHours),
            ),
            const _DistrictsTile(),
            if (!canManage)
              Padding(
                padding: const EdgeInsets.all(Gaps.l),
                child: Text(l.readOnlyHint, style: TextStyle(color: context.colors.onSurfaceVariant)),
              ),
          ],
        ),
      ),
    );
  }
}

/// Which districts the company drives to; without any, no customer finds it.
class _DistrictsTile extends ConsumerWidget {
  const _DistrictsTile();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final chosen = ref.watch(factoryDistrictsProvider).value;
    final none = chosen != null && chosen.isEmpty;

    return ListTile(
      leading: const Icon(Icons.map_outlined),
      title: Text(l.serviceDistricts),
      subtitle: chosen == null
          ? null
          : Text(
              none ? l.serviceDistrictsNone : l.serviceDistrictsCount(chosen.length),
              style: none ? TextStyle(color: context.colors.error) : null,
            ),
      trailing: const Icon(Icons.chevron_right_rounded),
      onTap: () => context.push(Routes.districts),
    );
  }
}
