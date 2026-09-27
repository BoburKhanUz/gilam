import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/catalog_providers.dart';

/// Xizmatlar va narxlar: the catalogue in display order with current prices.
class ServicesScreen extends ConsumerWidget {
  const ServicesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final services = ref.watch(servicesProvider);
    final canManage = ref.watch(orgContextProvider).can(Perm.servicesManage);

    return Scaffold(
      appBar: AppBar(title: Text(l.servicesAndPrices)),
      floatingActionButton: canManage
          ? FloatingActionButton.extended(
              onPressed: () => context.push(Routes.newService),
              icon: const Icon(Icons.add_rounded),
              label: Text(l.newService),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(servicesProvider);
          await ref.read(servicesProvider.future);
        },
        child: AsyncBody(
          value: services,
          onRetry: () => ref.invalidate(servicesProvider),
          data: (list) => list.isEmpty
              ? ListView(
                  children: [
                    const SizedBox(height: Gaps.xxl),
                    MessageView(icon: Icons.inventory_2_outlined, title: l.servicesEmpty),
                  ],
                )
              : ListView.separated(
                  padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.l, 96),
                  itemCount: list.length,
                  separatorBuilder: (_, _) => const SizedBox(height: Gaps.s),
                  itemBuilder: (context, i) {
                    final s = list[i];

                    return Card(
                      child: ListTile(
                        onTap: () => context.push(Routes.service(s.id)),
                        title: Text(s.name, maxLines: 2, overflow: TextOverflow.ellipsis),
                        subtitle: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              '${context.kindLabel(s.kind)} · ${s.currentPrice == null ? l.noPrice : context.priceWithUnit(s.currentPrice!.amount, s.unit)}',
                            ),
                            if (!s.isActive)
                              Padding(
                                padding: const EdgeInsets.only(top: Gaps.xs),
                                child: InfoPill(
                                  icon: Icons.pause_circle_outline_rounded,
                                  label: l.inactive,
                                  color: context.colors.outline,
                                ),
                              ),
                          ],
                        ),
                        trailing: const Icon(Icons.chevron_right_rounded),
                      ),
                    );
                  },
                ),
        ),
      ),
    );
  }
}
