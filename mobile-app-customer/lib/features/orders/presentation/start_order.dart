import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/state_views.dart';
import '../../areas/application/area_providers.dart';
import '../../areas/presentation/area_gate.dart';
import '../../factories/application/factory_providers.dart';
import '../../factories/application/location_service.dart';
import '../../factories/application/order_companies.dart';
import '../../factories/presentation/factory_card.dart';

/// "New order" from anywhere: pick a company, then its order wizard opens.
Future<void> startOrder(BuildContext context) async {
  final location = await showModalBottomSheet<String>(
    context: context,
    useRootNavigator: true,
    isScrollControlled: true,
    useSafeArea: true,
    showDragHandle: true,
    builder: (_) => const _CompanySheet(),
  );
  if (location == null || !context.mounted) return;
  location == Routes.factories ? context.go(location) : context.push(location);
}

/// Companies taking orders now, near and cheap ones first; the whole
/// directory is one tap away.
class _CompanySheet extends ConsumerStatefulWidget {
  const _CompanySheet();

  @override
  ConsumerState<_CompanySheet> createState() => _CompanySheetState();
}

class _CompanySheetState extends ConsumerState<_CompanySheet> {
  late final AppLifecycleListener _lifecycle;
  var _inSettings = false;

  @override
  void initState() {
    super.initState();
    _lifecycle = AppLifecycleListener(
      onResume: () {
        if (!_inSettings) return;
        _inSettings = false;
        ref.invalidate(orderCompaniesProvider);
      },
    );
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    super.dispose();
  }

  void _allow(LocationStatus status) {
    if (!status.needsSettings) return ref.invalidate(orderCompaniesProvider);
    _inSettings = true;
    ref.read(locationServiceProvider).openSettings(status);
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final text = context.theme.textTheme;
    // The location is asked for only once there is a district to look in.
    final open = ref.watch(areaProvider).value?.district.isOpen ?? false;
    final value = open ? ref.watch(orderCompaniesProvider) : null;
    final found = value == null || value.isLoading ? null : value.value;

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.75),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.m),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Semantics(header: true, child: Text(l.startOrderTitle, style: text.titleLarge)),
                if (found != null && found.companies.length > 1)
                  Text(
                    found.byDistance ? l.nearAndCheapFirst : l.cheapFirst,
                    style: text.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
                  ),
                const Padding(
                  padding: EdgeInsets.only(top: Gaps.m),
                  child: AreaBar(),
                ),
              ],
            ),
          ),
          Flexible(
            child: value == null
                // The question or "not here yet", as high as its text.
                ? SingleChildScrollView(child: AreaGate(builder: (_) => const SizedBox.shrink()))
                : value.when(
                    skipLoadingOnRefresh: false,
                    data: (found) {
                      final status = found.location.status;

                      return ListView(
                        shrinkWrap: true,
                        padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
                        children: [
                          if (status.isRefused || status.needsSettings)
                            Padding(
                              padding: const EdgeInsets.only(bottom: Gaps.m),
                              child: _AllowLocation(status: status, onPressed: () => _allow(status)),
                            ),
                          if (found.companies.isEmpty)
                            MessageView(icon: Icons.storefront_outlined, title: l.areaNoCompanies)
                          else
                            for (final factory in found.companies)
                              Padding(
                                padding: const EdgeInsets.only(bottom: Gaps.s),
                                child: FactoryCard(
                                  factory: factory,
                                  compact: true,
                                  showPrice: true,
                                  onTap: () => Navigator.of(context).pop(Routes.newOrder(factory.id)),
                                ),
                              ),
                        ],
                      );
                    },
                    loading: () => const Padding(
                      padding: EdgeInsets.symmetric(horizontal: Gaps.l),
                      child: SkeletonBox(height: 88),
                    ),
                    error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(orderCompaniesProvider)),
                  ),
          ),
          if (open)
            Padding(
              padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, Gaps.s),
              child: TextButton(
                onPressed: () => Navigator.of(context).pop(Routes.factories),
                child: Text(l.allFactories),
              ),
            ),
        ],
      ),
    );
  }
}

/// Why the location is needed and the way to allow it.
class _AllowLocation extends StatelessWidget {
  const _AllowLocation({required this.status, required this.onPressed});

  final LocationStatus status;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final color = context.colors.onPrimaryContainer;

    return Container(
      padding: const EdgeInsets.all(Gaps.m),
      decoration: BoxDecoration(
        color: context.colors.primaryContainer,
        borderRadius: BorderRadius.circular(Radii.control),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              LineIcon(Icons.my_location_rounded, size: 20, color: color),
              const SizedBox(width: Gaps.s),
              Expanded(
                child: Text(
                  status == LocationStatus.disabled ? l.enableLocationHint : l.allowLocationHint,
                  style: context.theme.textTheme.bodyMedium?.copyWith(color: color),
                ),
              ),
            ],
          ),
          const SizedBox(height: Gaps.s),
          FilledButton(
            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(46)),
            onPressed: onPressed,
            child: Text(status.needsSettings ? l.openSettings : l.allowLocation),
          ),
        ],
      ),
    );
  }
}
