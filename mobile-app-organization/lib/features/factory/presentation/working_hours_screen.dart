import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/permissions.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/factory_providers.dart';
import '../data/factory_models.dart';

/// The whole week at once (`PUT settings/working-hours`); the server checks
/// opening < closing and reports it on the day.
class WorkingHoursScreen extends ConsumerStatefulWidget {
  const WorkingHoursScreen({super.key});

  @override
  ConsumerState<WorkingHoursScreen> createState() => _WorkingHoursScreenState();
}

class _WorkingHoursScreenState extends ConsumerState<WorkingHoursScreen> {
  List<WorkingDay>? _days;
  var _busy = false;
  Map<String, List<String>> _errors = const {};

  static List<WorkingDay> _week(List<WorkingDay> stored) => [
    for (var d = 1; d <= 7; d++) stored.where((w) => w.day == d).firstOrNull ?? WorkingDay(day: d, isClosed: true),
  ];

  Future<void> _pick(int index, {required bool opening}) async {
    final day = _days![index];
    final current = (opening ? day.opensAt : day.closesAt) ?? (opening ? '09:00' : '19:00');
    final parts = current.split(':');
    final picked = await showTimePicker(
      context: context,
      initialTime: TimeOfDay(hour: int.parse(parts[0]), minute: int.parse(parts[1])),
      builder: (context, child) =>
          MediaQuery(data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true), child: child!),
    );
    if (picked == null) return;
    final text = '${picked.hour.toString().padLeft(2, '0')}:${picked.minute.toString().padLeft(2, '0')}';
    setState(() => _days![index] = opening ? day.copyWith(opensAt: text) : day.copyWith(closesAt: text));
  }

  Future<void> _save() async {
    setState(() {
      _busy = true;
      _errors = const {};
    });
    try {
      final saved = await ref.read(factoryRepositoryProvider).replaceWorkingHours(_days!);
      ref.invalidate(workingHoursProvider);
      if (!mounted) return;
      setState(() => _days = _week(saved));
      context.showMessage(context.l10n.saved);
    } on ApiException catch (e) {
      if (!mounted) return;
      e.kind == ApiErrorKind.validation ? setState(() => _errors = e.fieldErrors) : context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final canManage = ref.watch(orgContextProvider).can(Perm.settingsManage);
    final hours = ref.watch(workingHoursProvider);

    return Scaffold(
      appBar: AppBar(title: Text(l.workingHours)),
      body: AsyncBody(
        value: hours,
        onRetry: () => ref.invalidate(workingHoursProvider),
        data: (stored) {
          final days = _days ??= _week(stored);

          return ListView(
            padding: const EdgeInsets.all(Gaps.l),
            children: [
              for (var i = 0; i < 7; i++)
                Card(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: Gaps.m, vertical: Gaps.s),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(context.weekdayName(days[i].day), style: context.theme.textTheme.titleSmall),
                            ),
                            Text(days[i].isClosed ? l.closed : l.open),
                            Switch(
                              value: !days[i].isClosed,
                              onChanged: canManage
                                  ? (open) => setState(
                                      () => days[i] = open
                                          ? days[i].copyWith(
                                              isClosed: false,
                                              opensAt: days[i].opensAt ?? '09:00',
                                              closesAt: days[i].closesAt ?? '19:00',
                                            )
                                          : days[i].copyWith(isClosed: true),
                                    )
                                  : null,
                            ),
                          ],
                        ),
                        if (!days[i].isClosed)
                          Wrap(
                            spacing: Gaps.s,
                            children: [
                              OutlinedButton(
                                style: OutlinedButton.styleFrom(minimumSize: const Size(96, 40)),
                                onPressed: canManage ? () => _pick(i, opening: true) : null,
                                child: Text('${l.opensAt} ${days[i].opensAt ?? '—'}'),
                              ),
                              OutlinedButton(
                                style: OutlinedButton.styleFrom(minimumSize: const Size(96, 40)),
                                onPressed: canManage ? () => _pick(i, opening: false) : null,
                                child: Text('${l.closesAt} ${days[i].closesAt ?? '—'}'),
                              ),
                            ],
                          ),
                        if (_errors['days.$i.closes_at'] != null || _errors['days.$i.opens_at'] != null)
                          Text(
                            (_errors['days.$i.closes_at'] ?? _errors['days.$i.opens_at'])!.first,
                            style: TextStyle(color: context.colors.error),
                          ),
                      ],
                    ),
                  ),
                ),
              if (canManage) ...[
                const SizedBox(height: Gaps.l),
                BusyButton(label: l.save, busy: _busy, onPressed: _save),
              ],
            ],
          );
        },
      ),
    );
  }
}
