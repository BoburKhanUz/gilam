import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/password_rules.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/employee_providers.dart';
import '../data/employee_models.dart';
import 'employees_screen.dart';
import 'permission_labels.dart';

/// An employee: account, permissions (the owner edits them), access
/// actions (owner only; the server revokes sessions where it says so).
class EmployeeDetailScreen extends ConsumerStatefulWidget {
  const EmployeeDetailScreen({super.key, required this.employeeId});

  final int employeeId;

  @override
  ConsumerState<EmployeeDetailScreen> createState() => _EmployeeDetailScreenState();
}

class _EmployeeDetailScreenState extends ConsumerState<EmployeeDetailScreen> {
  var _busy = false;
  Set<String>? _draft;

  Future<void> _do(Future<void> Function() action, String done, {bool leave = false}) async {
    setState(() => _busy = true);
    try {
      await action();
      ref.invalidate(employeeProvider(widget.employeeId));
      ref.invalidate(employeesProvider);
      if (!mounted) return;
      context.showMessage(done);
      if (leave) context.pop();
    } on Object catch (e) {
      if (mounted) context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<bool> _confirm(String title, String message, String action) async =>
      await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: Text(title),
          content: Text(message),
          actions: [
            TextButton(onPressed: () => Navigator.of(context).pop(false), child: Text(context.l10n.back)),
            FilledButton(onPressed: () => Navigator.of(context).pop(true), child: Text(action)),
          ],
        ),
      ) ??
      false;

  Future<void> _resetPassword() async {
    final password = await showModalBottomSheet<(String, String)>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => const _ResetPasswordSheet(),
    );
    if (password == null || !mounted) return;
    await _do(
      () => ref
          .read(employeeRepositoryProvider)
          .resetPassword(widget.employeeId, password: password.$1, confirmation: password.$2),
      context.l10n.passwordReset,
    );
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final isOwner = ref.watch(orgContextProvider).can(Perm.employeesUpdate);
    final employee = ref.watch(employeeProvider(widget.employeeId));

    return Scaffold(
      appBar: AppBar(title: Text(employee.value?.name ?? l.employee, maxLines: 1, overflow: TextOverflow.ellipsis)),
      body: AsyncBody(
        value: employee,
        onRetry: () => ref.invalidate(employeeProvider(widget.employeeId)),
        data: (e) => ListView(
          padding: const EdgeInsets.only(bottom: Gaps.xxl),
          children: [
            if (_busy) const LinearProgressIndicator(),
            Padding(
              padding: const EdgeInsets.all(Gaps.l),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(e.name, style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
                  if (e.position != null) Text(e.position!),
                  const SizedBox(height: Gaps.s),
                  EmployeeStatusPill(employee: e),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
              child: Card(
                child: Column(
                  children: [
                    ListTile(leading: const Icon(Icons.phone_iphone_rounded), title: Text(UzPhone.format(e.phone))),
                    if (e.email != null)
                      ListTile(leading: const Icon(Icons.alternate_email_rounded), title: Text(e.email!)),
                    ListTile(
                      leading: const Icon(Icons.login_rounded),
                      title: Text(l.lastLogin),
                      subtitle: Text(e.lastLoginAt == null ? l.never : context.dateTime(e.lastLoginAt!)),
                    ),
                  ],
                ),
              ),
            ),
            SectionTitle(l.permissions),
            _Permissions(
              employee: e,
              editable: isOwner,
              draft: _draft,
              onChanged: (next) => setState(() => _draft = next),
            ),
            if (isOwner && _draft != null && !_sameSet(_draft!, e.permissions ?? const []))
              Padding(
                padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.l, 0),
                child: BusyButton(
                  label: l.savePermissions,
                  busy: _busy,
                  onPressed: () => _do(() async {
                    await ref.read(employeeRepositoryProvider).replacePermissions(e.id, _draft!.toList()..sort());
                    _draft = null;
                  }, l.permissionsSaved),
                ),
              ),
            if (isOwner) ...[
              SectionTitle(l.access),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
                child: Card(
                  child: Column(
                    children: [
                      if (e.isSuspended || !e.isActive)
                        ListTile(
                          leading: const Icon(Icons.play_circle_outline_rounded, color: AppColors.success),
                          title: Text(l.activateEmployee),
                          onTap: _busy
                              ? null
                              : () => _do(
                                  () => ref.read(employeeRepositoryProvider).setAccess(e.id, 'activate'),
                                  l.saved,
                                ),
                        ),
                      if (e.isActive && !e.isSuspended)
                        ListTile(
                          leading: const Icon(Icons.pause_circle_outline_rounded),
                          title: Text(l.deactivateEmployee),
                          subtitle: Text(l.deactivateEmployeeHint),
                          onTap: _busy
                              ? null
                              : () => _do(
                                  () => ref.read(employeeRepositoryProvider).setAccess(e.id, 'deactivate'),
                                  l.saved,
                                ),
                        ),
                      if (!e.isSuspended)
                        ListTile(
                          leading: Icon(Icons.block_rounded, color: context.colors.error),
                          title: Text(l.suspendEmployee),
                          subtitle: Text(l.suspendEmployeeHint),
                          onTap: _busy
                              ? null
                              : () async {
                                  if (await _confirm(l.suspendEmployee, l.suspendEmployeeHint, l.suspendEmployee)) {
                                    await _do(
                                      () => ref.read(employeeRepositoryProvider).setAccess(e.id, 'suspend'),
                                      l.saved,
                                    );
                                  }
                                },
                        ),
                      ListTile(
                        leading: const Icon(Icons.logout_rounded),
                        title: Text(l.signOutEverywhere),
                        onTap: _busy
                            ? null
                            : () =>
                                  _do(() => ref.read(employeeRepositoryProvider).revokeSessions(e.id), l.sessionsEnded),
                      ),
                      ListTile(
                        leading: const Icon(Icons.password_rounded),
                        title: Text(l.resetPassword),
                        onTap: _busy ? null : _resetPassword,
                      ),
                      ListTile(
                        leading: Icon(Icons.person_remove_outlined, color: context.colors.error),
                        title: Text(l.removeEmployee, style: TextStyle(color: context.colors.error)),
                        onTap: _busy
                            ? null
                            : () async {
                                if (await _confirm(l.removeEmployee, l.removeEmployeeHint, l.removeEmployee)) {
                                  await _do(
                                    () => ref.read(employeeRepositoryProvider).remove(e.id),
                                    l.employeeRemoved,
                                    leave: true,
                                  );
                                }
                              },
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  static bool _sameSet(Set<String> a, List<String> b) => a.length == b.length && a.containsAll(b);
}

/// Grouped permission list: checkboxes are the right control here (a real
/// multi-select); read-only for anyone but the owner.
class _Permissions extends ConsumerWidget {
  const _Permissions({required this.employee, required this.editable, required this.draft, required this.onChanged});

  final Employee employee;
  final bool editable;
  final Set<String>? draft;
  final ValueChanged<Set<String>> onChanged;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final granted = draft ?? {...?employee.permissions};

    return AsyncBody(
      value: ref.watch(permissionCatalogueProvider),
      onRetry: () => ref.invalidate(permissionCatalogueProvider),
      loading: const Padding(padding: EdgeInsets.all(Gaps.l), child: SkeletonBox(height: 200)),
      data: (catalogue) {
        final groups = <String, List<GrantablePermission>>{};
        for (final p in catalogue) {
          groups.putIfAbsent(p.group, () => []).add(p);
        }
        if (!editable && granted.isEmpty) {
          return Padding(
            padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
            child: Text(l.noPermissionsGranted),
          );
        }

        return Padding(
          padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
          child: Card(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final entry in groups.entries)
                  if (editable || entry.value.any((p) => granted.contains(p.key))) ...[
                    Padding(
                      padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.l, 0),
                      child: Text(permissionGroupLabel(l, entry.key), style: context.theme.textTheme.titleSmall),
                    ),
                    for (final p in entry.value)
                      if (editable)
                        CheckboxListTile(
                          dense: true,
                          value: granted.contains(p.key),
                          title: Text(permissionLabel(l, p.key, p.label)),
                          onChanged: (on) =>
                              onChanged(on == true ? ({...granted, p.key}) : ({...granted}..remove(p.key))),
                        )
                      else if (granted.contains(p.key))
                        ListTile(
                          dense: true,
                          leading: const Icon(Icons.check_rounded, color: AppColors.success),
                          title: Text(permissionLabel(l, p.key, p.label)),
                        ),
                  ],
              ],
            ),
          ),
        );
      },
    );
  }
}

class _ResetPasswordSheet extends StatefulWidget {
  const _ResetPasswordSheet();

  @override
  State<_ResetPasswordSheet> createState() => _ResetPasswordSheetState();
}

class _ResetPasswordSheetState extends State<_ResetPasswordSheet> {
  final _form = GlobalKey<FormState>();
  final _password = TextEditingController();
  final _confirmation = TextEditingController();

  @override
  void dispose() {
    _password.dispose();
    _confirmation.dispose();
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
            Text(l.resetPassword, style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
            const SizedBox(height: Gaps.xs),
            Text(l.resetPasswordHint),
            const SizedBox(height: Gaps.l),
            PasswordField(
              controller: _password,
              label: l.newPassword,
              validator: (v) => passwordShape.hasMatch(v ?? '') ? null : l.passwordRules,
            ),
            const SizedBox(height: Gaps.m),
            PasswordField(
              controller: _confirmation,
              label: l.confirmPassword,
              validator: (v) => v != _password.text ? l.passwordsDoNotMatch : null,
            ),
            const SizedBox(height: Gaps.l),
            FilledButton(
              onPressed: () {
                if (_form.currentState!.validate()) Navigator.of(context).pop((_password.text, _confirmation.text));
              },
              child: Text(l.resetPassword),
            ),
          ],
        ),
      ),
    );
  }
}
