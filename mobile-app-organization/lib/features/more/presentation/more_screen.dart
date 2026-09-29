import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../auth/application/session_controller.dart';

/// Ko‘proq: every other area, each only with its permission; profile,
/// language, password and sign-out for everyone.
class MoreScreen extends ConsumerWidget {
  const MoreScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final org = ref.watch(orgContextProvider);
    final user = ref.watch(sessionProvider).value?.user;

    Widget item(IconData icon, String title, String route) => ListTile(
      leading: Icon(icon),
      title: Text(title),
      trailing: const Icon(Icons.chevron_right_rounded),
      onTap: () => context.push(route),
    );

    final work = [
      if (org.can(Perm.ordersView)) item(Icons.notifications_outlined, l.activity, Routes.activity),
      if (org.can(Perm.servicesView)) item(Icons.inventory_2_outlined, l.servicesAndPrices, Routes.services),
      if (org.can(Perm.employeesView)) item(Icons.badge_outlined, l.employees, Routes.employees),
      if (org.can(Perm.reportsView)) item(Icons.insights_outlined, l.report, Routes.report),
      if (org.can(Perm.analyticsView)) item(Icons.bar_chart_rounded, l.analytics, Routes.analytics),
      if (org.can(Perm.expensesView)) item(Icons.receipt_long_outlined, l.expenses, Routes.expenses),
    ];
    final factory = [
      if (org.can(Perm.factoryView)) item(Icons.factory_outlined, l.factoryProfile, Routes.factory),
      if (org.can(Perm.settingsView)) item(Icons.tune_rounded, l.settings, Routes.settings),
      if (org.can(Perm.settingsView)) item(Icons.schedule_rounded, l.workingHours, Routes.workingHours),
      if (org.can(Perm.subscriptionView)) item(Icons.workspace_premium_outlined, l.subscription, Routes.subscription),
    ];

    return Scaffold(
      appBar: AppBar(title: Text(l.navMore)),
      body: ListView(
        padding: const EdgeInsets.only(bottom: Gaps.xxl),
        children: [
          if (user != null)
            ListTile(
              leading: CircleAvatar(child: Text(user.name.isEmpty ? '?' : user.name.characters.first.toUpperCase())),
              title: Text(user.name, maxLines: 1, overflow: TextOverflow.ellipsis),
              subtitle: Text(
                '${org.isOwner ? l.roleOwner : l.roleEmployee} · ${org.factoryName}',
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
              ),
            ),
          if (work.isNotEmpty) ...[SectionTitle(l.work), ...work],
          if (factory.isNotEmpty) ...[SectionTitle(l.factory), ...factory],
          SectionTitle(l.account),
          item(Icons.translate_rounded, l.language, Routes.language),
          item(Icons.password_rounded, l.changePassword, Routes.password),
          ListTile(
            leading: Icon(Icons.logout_rounded, color: context.colors.error),
            title: Text(l.logout, style: TextStyle(color: context.colors.error)),
            onTap: () async {
              final ok = await showDialog<bool>(
                context: context,
                builder: (context) => AlertDialog(
                  title: Text(l.logoutConfirm),
                  actions: [
                    TextButton(onPressed: () => Navigator.of(context).pop(false), child: Text(l.back)),
                    FilledButton(onPressed: () => Navigator.of(context).pop(true), child: Text(l.logout)),
                  ],
                ),
              );
              if (ok == true) await ref.read(sessionProvider.notifier).signOut();
            },
          ),
        ],
      ),
    );
  }
}
