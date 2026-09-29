import 'package:carpet_mobile_core/utils/uz_phone.dart';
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
import '../application/employee_providers.dart';
import '../data/employee_models.dart';
import '../../subscription/application/subscription_providers.dart';

/// Xodimlar (`employees.view`); only the owner adds or changes employees.
class EmployeesScreen extends ConsumerWidget {
  const EmployeesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final employees = ref.watch(employeesProvider(''));
    final canCreate = ref.watch(orgContextProvider).can(Perm.employeesCreate);
    // Phase 11 (D4): a hint only — the server enforces the plan's limit.
    final limit = ref.watch(subscriptionSummaryProvider).maxEmployees;
    final used = employees.value?.length;
    final atLimit = limit != null && used != null && used >= limit;

    return Scaffold(
      appBar: AppBar(title: Text(l.employees)),
      floatingActionButton: canCreate
          ? FloatingActionButton.extended(
              key: const Key('employee-add'),
              onPressed: atLimit
                  ? () => ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(l.errorPlanLimit(limit))))
                  : () => context.push(Routes.newEmployee),
              icon: const Icon(Icons.person_add_alt_rounded),
              label: Text(l.newEmployee),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(employeesProvider);
          await ref.read(employeesProvider('').future);
        },
        child: AsyncBody(
          value: employees,
          onRetry: () => ref.invalidate(employeesProvider),
          data: (list) => list.isEmpty
              ? ListView(
                  children: [
                    const SizedBox(height: Gaps.xxl),
                    MessageView(icon: Icons.badge_outlined, title: l.employeesEmpty),
                  ],
                )
              : ListView.separated(
                  padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.l, 96),
                  itemCount: list.length + (limit == null ? 0 : 1),
                  separatorBuilder: (_, _) => const SizedBox(height: Gaps.s),
                  itemBuilder: (context, i) => limit == null
                      ? _EmployeeTile(employee: list[i])
                      : i == 0
                      ? Text(
                          l.employeesUsage(list.length, limit),
                          key: const Key('employees-usage'),
                          style: TextStyle(color: atLimit ? context.colors.error : context.colors.onSurfaceVariant),
                        )
                      : _EmployeeTile(employee: list[i - 1]),
                ),
        ),
      ),
    );
  }
}

class _EmployeeTile extends StatelessWidget {
  const _EmployeeTile({required this.employee});

  final Employee employee;

  @override
  Widget build(BuildContext context) {
    final e = employee;

    return Card(
      child: ListTile(
        onTap: () => context.push(Routes.employee(e.id)),
        leading: CircleAvatar(child: Text(e.name.isEmpty ? '?' : e.name.characters.first.toUpperCase())),
        title: Text(e.name, maxLines: 1, overflow: TextOverflow.ellipsis),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text([?e.position, UzPhone.format(e.phone)].join(' · '), maxLines: 2, overflow: TextOverflow.ellipsis),
            Padding(
              padding: const EdgeInsets.only(top: Gaps.xs),
              child: EmployeeStatusPill(employee: e),
            ),
          ],
        ),
        trailing: const Icon(Icons.chevron_right_rounded),
      ),
    );
  }
}

class EmployeeStatusPill extends StatelessWidget {
  const EmployeeStatusPill({super.key, required this.employee});

  final Employee employee;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    if (employee.isSuspended) {
      return InfoPill(icon: Icons.block_rounded, label: l.employeeSuspended, color: context.colors.error);
    }
    if (!employee.isActive) {
      return InfoPill(
        icon: Icons.pause_circle_outline_rounded,
        label: l.employeeInactive,
        color: context.colors.outline,
      );
    }

    return InfoPill(icon: Icons.check_circle_outline_rounded, label: l.active, color: AppColors.success);
  }
}
