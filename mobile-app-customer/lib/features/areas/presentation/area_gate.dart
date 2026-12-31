import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/state_views.dart';
import '../application/area_providers.dart';
import 'area_picker.dart';

/// Companies are shown for one open district only: without a district the
/// customer is asked for it, and where the service has not started the app
/// says so instead of offering companies from elsewhere (SERVICE_AREAS.md).
class AreaGate extends ConsumerWidget {
  const AreaGate({super.key, required this.builder});

  /// Built once the chosen district is open.
  final WidgetBuilder builder;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;

    return AsyncBody(
      value: ref.watch(areaProvider),
      loading: const Padding(
        padding: EdgeInsets.symmetric(horizontal: Gaps.page),
        child: Align(alignment: Alignment.topCenter, child: SkeletonBox(height: 88)),
      ),
      onRetry: () => ref.invalidate(regionsProvider),
      data: (area) {
        if (area == null) {
          return MessageView(
            icon: Icons.location_on_outlined,
            title: l.areaQuestion,
            message: l.areaQuestionHint,
            action: MessageAction(label: l.areaChoose, onPressed: () => changeArea(context, ref)),
          );
        }

        return area.district.isOpen ? builder(context) : _ClosedArea(area: area);
      },
    );
  }
}

/// The chosen district and the way to change it.
class AreaBar extends ConsumerWidget {
  const AreaBar({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final area = ref.watch(areaProvider).value;
    if (area == null) return const SizedBox.shrink();
    final text = context.theme.textTheme;
    final name = '${area.district.name(context.languageCode)}, ${area.region.name(context.languageCode)}';

    return Material(
      color: context.colors.surface,
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(Radii.control),
        side: BorderSide(color: context.colors.outlineVariant),
      ),
      child: InkWell(
        onTap: () => changeArea(context, ref),
        child: Container(
          constraints: const BoxConstraints(minHeight: 48),
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: Gaps.s),
          child: Row(
            children: [
              LineIcon(Icons.location_on_outlined, size: 20, color: context.colors.error),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  name,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
                ),
              ),
              const SizedBox(width: Gaps.s),
              Text(
                context.l10n.areaChange,
                style: text.bodySmall?.copyWith(color: context.colors.primary, fontWeight: FontWeight.w600),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ClosedArea extends ConsumerStatefulWidget {
  const _ClosedArea({required this.area});

  final Area area;

  @override
  ConsumerState<_ClosedArea> createState() => _ClosedAreaState();
}

class _ClosedAreaState extends ConsumerState<_ClosedArea> {
  var _busy = false;

  Future<void> _toggle({required bool waiting}) async {
    final id = widget.area.district.id;
    final list = ref.read(districtWaitlistProvider.notifier);
    setState(() => _busy = true);
    try {
      waiting ? await list.stopWaiting(id) : await list.tellWhenOpen(id);
    } on Object catch (e) {
      if (mounted) context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final name = widget.area.district.name(context.languageCode);
    final waiting = ref.watch(districtWaitlistProvider).value?.contains(widget.area.district.id) ?? false;

    return MessageView(
      icon: waiting ? Icons.notifications_outlined : Icons.location_off_outlined,
      title: l.areaClosedTitle,
      message: waiting ? l.areaWaiting(name) : l.areaClosedHint(name),
      action: Column(
        children: [
          if (waiting)
            TextButton(onPressed: _busy ? null : () => _toggle(waiting: true), child: Text(l.areaStopWaiting))
          else
            FilledButton(onPressed: _busy ? null : () => _toggle(waiting: false), child: Text(l.areaTellMe)),
          const SizedBox(height: Gaps.s),
          MessageAction(label: l.areaChooseOther, onPressed: () => changeArea(context, ref)),
        ],
      ),
    );
  }
}
