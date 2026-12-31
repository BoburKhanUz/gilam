import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/page_bar.dart';
import '../../../shared/widgets/surfaces.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../application/address_providers.dart';
import '../data/address_models.dart';

/// The customer's address book. Its rules (≤ 20, one default, promotion
/// on delete) are the server's: this screen shows the server's answer.
class AddressListScreen extends ConsumerWidget {
  const AddressListScreen({super.key});

  Future<void> _run(BuildContext context, WidgetRef ref, Future<void> Function() action, String success) async {
    try {
      await action();
      ref.invalidate(addressesProvider);
      if (context.mounted) context.showMessage(success);
    } on Object catch (e) {
      if (context.mounted) context.showError(e);
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final value = ref.watch(addressesProvider);

    return Scaffold(
      appBar: PageBar(title: l.addresses),
      bottomNavigationBar: ActionBar(
        child: FilledButton.icon(
          onPressed: () async {
            await context.push(Routes.addressNew);
            ref.invalidate(addressesProvider);
          },
          icon: const LineIcon(Icons.add_rounded, size: 20),
          label: Text(l.addAddress),
        ),
      ),
      body: AsyncBody(
        value: value,
        onRetry: () => ref.invalidate(addressesProvider),
        data: (loaded) {
          if (loaded.value.isEmpty) {
            return MessageView(icon: Icons.location_on_outlined, title: l.noAddresses, message: l.noAddressesHint);
          }

          return Column(
            children: [
              if (loaded.isStale) const StaleBanner(),
              Expanded(
                child: ListView.separated(
                  padding: const EdgeInsets.fromLTRB(Gaps.page, 6, Gaps.page, Gaps.page),
                  itemCount: loaded.value.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 14),
                  itemBuilder: (context, i) => _AddressTile(
                    address: loaded.value[i],
                    readOnly: loaded.isStale,
                    onEdit: () async {
                      await context.push(Routes.addressEdit(loaded.value[i].id), extra: loaded.value[i]);
                      ref.invalidate(addressesProvider);
                    },
                    onMakeDefault: () => _run(
                      context,
                      ref,
                      () => ref.read(addressRepositoryProvider).makeDefault(loaded.value[i].id),
                      l.addressSaved,
                    ),
                    onDelete: () async {
                      final ok = await showDialog<bool>(
                        context: context,
                        builder: (context) => AlertDialog(
                          title: Text(l.deleteAddress),
                          content: Text(l.deleteAddressConfirm),
                          actions: [
                            TextButton(onPressed: () => Navigator.pop(context, false), child: Text(l.cancel)),
                            FilledButton(onPressed: () => Navigator.pop(context, true), child: Text(l.delete)),
                          ],
                        ),
                      );
                      if (ok == true && context.mounted) {
                        await _run(
                          context,
                          ref,
                          () => ref.read(addressRepositoryProvider).delete(loaded.value[i].id),
                          l.addressDeleted,
                        );
                      }
                    },
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _AddressTile extends StatelessWidget {
  const _AddressTile({
    required this.address,
    required this.readOnly,
    required this.onEdit,
    required this.onMakeDefault,
    required this.onDelete,
  });

  final CustomerAddress address;
  final bool readOnly;
  final VoidCallback onEdit;
  final VoidCallback onMakeDefault;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final details = [
      if (address.entrance != null) '${l.entrance} ${address.entrance}',
      if (address.floor != null) '${l.floor} ${address.floor}',
      if (address.apartment != null) '${l.apartment} ${address.apartment}',
    ].join(' · ');

    final status = StatusColors.of(context);
    final text = context.theme.textTheme;
    final muted = text.bodySmall?.copyWith(color: context.colors.onSurfaceVariant);
    final soft = FilledButton.styleFrom(
      minimumSize: const Size(0, 44),
      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
      padding: const EdgeInsets.symmetric(horizontal: Gaps.s),
      textStyle: text.labelLarge,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.tile)),
    );

    return PanelCard(
      children: [
        Row(
          children: [
            IconTile(switch (address.title) {
              final t when t == l.titleHome => Icons.home_outlined,
              final t when t == l.titleWork => Icons.storefront_outlined,
              _ => address.isDefault ? Icons.home_outlined : Icons.location_on_outlined,
            }),
            const SizedBox(width: Gaps.m),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(address.title, style: text.titleSmall?.copyWith(fontSize: 16)),
                  const SizedBox(height: 2),
                  Text(address.addressLine, style: muted?.copyWith(fontSize: 14)),
                ],
              ),
            ),
            if (address.isDefault) ...[
              const SizedBox(width: Gaps.s),
              Pill(label: l.defaultBadge, color: status.onSuccessContainer, background: status.successContainer),
            ],
          ],
        ),
        if (details.isNotEmpty) Text(details, style: muted),
        if (!readOnly)
          Row(
            children: [
              Expanded(
                child: FilledButton.tonal(
                  style: soft,
                  onPressed: onEdit,
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [const LineIcon(Icons.edit_outlined, size: 18), const SizedBox(width: 6), Text(l.edit)],
                    ),
                  ),
                ),
              ),
              if (!address.isDefault) ...[
                const SizedBox(width: Gaps.s),
                Expanded(
                  child: FilledButton.tonal(
                    style: soft,
                    onPressed: onMakeDefault,
                    child: FittedBox(fit: BoxFit.scaleDown, child: Text(l.makeDefault)),
                  ),
                ),
              ],
              const SizedBox(width: Gaps.s),
              IconButton(
                tooltip: l.delete,
                style: IconButton.styleFrom(
                  fixedSize: const Size.square(44),
                  minimumSize: const Size.square(44),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  backgroundColor: context.colors.errorContainer,
                  foregroundColor: context.colors.error,
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.tile)),
                ),
                onPressed: onDelete,
                icon: const LineIcon(Icons.delete_outline_rounded, size: 20),
              ),
            ],
          ),
      ],
    );
  }
}
