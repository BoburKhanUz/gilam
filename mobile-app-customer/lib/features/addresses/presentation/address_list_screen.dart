import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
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
      appBar: AppBar(title: Text(l.addresses)),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () async {
          await context.push(Routes.addressNew);
          ref.invalidate(addressesProvider);
        },
        icon: const Icon(Icons.add_location_alt_outlined),
        label: Text(l.addAddress),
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
                  padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, 96),
                  itemCount: loaded.value.length,
                  separatorBuilder: (_, _) => const SizedBox(height: Gaps.m),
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
      if (address.apartment != null) '${l.apartment} ${address.apartment}',
      if (address.entrance != null) '${l.entrance} ${address.entrance}',
      if (address.floor != null) '${l.floor} ${address.floor}',
    ].join(', ');

    return Card(
      clipBehavior: Clip.antiAlias,
      child: ListTile(
        contentPadding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.xs, Gaps.m),
        leading: Container(
          width: 40,
          height: 40,
          decoration: BoxDecoration(
            color: context.colors.primaryContainer,
            borderRadius: BorderRadius.circular(Radii.control),
          ),
          child: Icon(
            address.isDefault ? Icons.home_rounded : Icons.location_on_outlined,
            size: 22,
            color: context.colors.primary,
          ),
        ),
        title: Row(
          children: [
            Flexible(
              child: Text(
                address.title,
                style: context.theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
              ),
            ),
            if (address.isDefault) ...[
              const SizedBox(width: Gaps.s),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: Gaps.s, vertical: 2),
                decoration: BoxDecoration(
                  color: context.colors.secondaryContainer,
                  borderRadius: BorderRadius.circular(Radii.tag),
                ),
                child: Text(
                  l.defaultBadge,
                  style: context.theme.textTheme.labelMedium?.copyWith(color: context.colors.onSecondaryContainer),
                ),
              ),
            ],
          ],
        ),
        subtitle: Padding(
          padding: const EdgeInsets.only(top: Gaps.xs),
          child: Text([address.addressLine, if (details.isNotEmpty) details].join('\n')),
        ),
        isThreeLine: details.isNotEmpty,
        trailing: readOnly
            ? null
            : PopupMenuButton<String>(
                onSelected: (action) => switch (action) {
                  'edit' => onEdit(),
                  'default' => onMakeDefault(),
                  _ => onDelete(),
                },
                itemBuilder: (_) => [
                  PopupMenuItem(value: 'edit', child: Text(l.edit)),
                  if (!address.isDefault) PopupMenuItem(value: 'default', child: Text(l.makeDefault)),
                  PopupMenuItem(value: 'delete', child: Text(l.delete)),
                ],
              ),
      ),
    );
  }
}
