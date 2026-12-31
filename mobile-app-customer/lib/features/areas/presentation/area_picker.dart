import 'package:carpet_mobile_core/models/service_area.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/state_views.dart';
import '../application/area_providers.dart';

/// Region, then district; the chosen district's id, or null when closed.
Future<int?> pickDistrict(BuildContext context, {int? selected}) => showModalBottomSheet<int>(
  context: context,
  useRootNavigator: true,
  isScrollControlled: true,
  useSafeArea: true,
  showDragHandle: true,
  builder: (_) => _DistrictSheet(selected: selected),
);

/// Lets the customer change the district every list of companies is for.
Future<void> changeArea(BuildContext context, WidgetRef ref) async {
  final chosen = ref.read(chosenDistrictProvider.notifier);
  final id = await pickDistrict(context, selected: ref.read(chosenDistrictProvider));
  if (id != null) await chosen.choose(id);
}

class _DistrictSheet extends ConsumerStatefulWidget {
  const _DistrictSheet({this.selected});

  final int? selected;

  @override
  ConsumerState<_DistrictSheet> createState() => _DistrictSheetState();
}

class _DistrictSheetState extends ConsumerState<_DistrictSheet> {
  Region? _region;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final region = _region;
    final language = context.languageCode;

    return PopScope(
      canPop: region == null,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) setState(() => _region = null);
      },
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.75),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: EdgeInsets.fromLTRB(region == null ? Gaps.l : Gaps.xs, 0, Gaps.l, Gaps.s),
              child: Row(
                children: [
                  if (region != null) BackButton(onPressed: () => setState(() => _region = null)),
                  Expanded(
                    child: Semantics(
                      header: true,
                      child: Text(region?.name(language) ?? l.areaRegion, style: context.theme.textTheme.titleLarge),
                    ),
                  ),
                ],
              ),
            ),
            Flexible(
              child: AsyncBody(
                value: ref.watch(regionsProvider),
                onRetry: () => ref.invalidate(regionsProvider),
                data: (regions) => ListView(
                  key: ValueKey(region?.id),
                  shrinkWrap: true,
                  padding: const EdgeInsets.only(bottom: Gaps.l),
                  children: region == null
                      ? [
                          for (final r in regions)
                            _Choice(
                              name: r.name(language),
                              open: r.isOpen,
                              selected: r.districts.any((d) => d.id == widget.selected),
                              trailing: const LineIcon(Icons.chevron_right_rounded, size: 20),
                              onTap: () => setState(() => _region = r),
                            ),
                        ]
                      : [
                          for (final d in region.districts)
                            _Choice(
                              name: d.name(language),
                              open: d.isOpen,
                              selected: d.id == widget.selected,
                              trailing: d.id == widget.selected
                                  ? LineIcon(Icons.check_rounded, size: 20, color: context.colors.primary)
                                  : null,
                              onTap: () => Navigator.of(context).pop(d.id),
                            ),
                        ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Choice extends StatelessWidget {
  const _Choice({required this.name, required this.open, required this.selected, required this.onTap, this.trailing});

  final String name;
  final bool open;
  final bool selected;
  final VoidCallback onTap;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) => ListTile(
    contentPadding: const EdgeInsets.symmetric(horizontal: Gaps.l),
    title: Text(
      name,
      style: context.theme.textTheme.bodyLarge?.copyWith(fontWeight: selected ? FontWeight.w600 : FontWeight.w500),
    ),
    subtitle: open
        ? null
        : Text(
            context.l10n.areaNotOpenYet,
            style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
          ),
    trailing: trailing,
    onTap: onTap,
  );
}
