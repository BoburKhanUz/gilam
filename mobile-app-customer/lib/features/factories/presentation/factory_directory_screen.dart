import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:latlong2/latlong.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/map_view.dart';
import '../../../shared/widgets/state_views.dart';
import '../application/factory_providers.dart';
import '../application/location_service.dart';
import '../data/factory_models.dart';
import 'factory_card.dart';

enum _Mode { all, nearby }

/// One search submitted on Home, handed to the directory as navigation
/// `extra`. Each submission is a new object (identity, no `==`), so
/// submitting the same text again is still a new request and replaces
/// whatever the customer typed in the directory meanwhile.
class DirectorySearchRequest {
  DirectorySearchRequest(this.query);

  final String query;
}

class FactoryDirectoryScreen extends ConsumerStatefulWidget {
  const FactoryDirectoryScreen({super.key, this.initialQuery, this.searchRequest});

  /// Search text from the location (`/factories?q=…`), e.g. a restored route.
  final String? initialQuery;

  /// The latest Home search submission, if the directory was opened by one.
  final DirectorySearchRequest? searchRequest;

  @override
  ConsumerState<FactoryDirectoryScreen> createState() => _FactoryDirectoryScreenState();
}

class _FactoryDirectoryScreenState extends ConsumerState<FactoryDirectoryScreen> {
  final _search = TextEditingController();
  Timer? _debounce;
  var _query = '';
  var _mode = _Mode.all;
  var _map = false;

  @override
  void initState() {
    super.initState();
    _applyQuery(widget.searchRequest?.query ?? widget.initialQuery);
  }

  /// The tab stays alive between visits: a new search from Home replaces
  /// the current one (and shows all companies, where the search runs),
  /// also when it repeats the previous text.
  @override
  void didUpdateWidget(FactoryDirectoryScreen old) {
    super.didUpdateWidget(old);
    final request = widget.searchRequest;
    if (request != null && !identical(request, old.searchRequest)) {
      setState(() => _applyQuery(request.query));
    } else if (widget.initialQuery != old.initialQuery) {
      setState(() => _applyQuery(widget.initialQuery));
    }
  }

  void _applyQuery(String? query) {
    final text = query?.trim() ?? '';
    if (text.isEmpty) return;
    _debounce?.cancel();
    _search.text = text;
    _query = text;
    _mode = _Mode.all;
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  void _onSearch(String text) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () => setState(() => _query = text.trim()));
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Scaffold(
      appBar: AppBar(
        title: Text(l.navFactories),
        actions: [
          IconButton(
            tooltip: _map ? l.listView : l.mapView,
            icon: Icon(_map ? Icons.view_list_rounded : Icons.map_outlined),
            onPressed: () => setState(() => _map = !_map),
          ),
        ],
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.s),
            child: TextField(
              controller: _search,
              onChanged: _onSearch,
              textInputAction: TextInputAction.search,
              decoration: InputDecoration(hintText: l.searchFactories, prefixIcon: const Icon(Icons.search_rounded)),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
            child: Wrap(
              spacing: Gaps.s,
              runSpacing: Gaps.xs,
              children: [
                ChoiceChip(
                  label: Text(l.allFactories),
                  selected: _mode == _Mode.all,
                  onSelected: (_) => setState(() => _mode = _Mode.all),
                ),
                ChoiceChip(
                  avatar: const Icon(Icons.near_me_outlined, size: 18),
                  label: Text(l.nearby),
                  selected: _mode == _Mode.nearby,
                  onSelected: (_) {
                    setState(() => _mode = _Mode.nearby);
                    if (!(ref.read(nearbyProvider).value?.location.hasPosition ?? false)) {
                      ref.read(nearbyProvider.notifier).locate();
                    }
                  },
                ),
              ],
            ),
          ),
          const SizedBox(height: Gaps.s),
          Expanded(child: _mode == _Mode.all ? _browse() : _nearby()),
        ],
      ),
    );
  }

  Widget _browse() {
    final value = ref.watch(factoryBrowseProvider(_query));

    return AsyncBody(
      value: value,
      onRetry: () => ref.invalidate(factoryBrowseProvider(_query)),
      data: (page) {
        if (page.items.isEmpty) {
          return MessageView(
            icon: Icons.search_off_rounded,
            title: context.l10n.noFactories,
            message: context.l10n.noFactoriesHint,
          );
        }
        if (_map) return _FactoryMap(factories: page.items);

        return Column(
          children: [
            if (page.staleSince != null) const StaleBanner(),
            Expanded(
              child: RefreshIndicator(
                onRefresh: () async => ref.invalidate(factoryBrowseProvider(_query)),
                child: ListView.separated(
                  padding: const EdgeInsets.all(Gaps.l),
                  itemCount: page.items.length + (page.hasMore ? 1 : 0),
                  separatorBuilder: (_, _) => const SizedBox(height: Gaps.m),
                  itemBuilder: (context, i) => i == page.items.length
                      ? LoadMoreFooter(
                          loading: page.loadingMore,
                          error: page.loadMoreError,
                          onLoadMore: () => ref.read(factoryBrowseProvider(_query).notifier).loadMore(),
                        )
                      : FactoryCard(factory: page.items[i], onTap: () => context.go(Routes.factory(page.items[i].id))),
                ),
              ),
            ),
          ],
        );
      },
    );
  }

  Widget _nearby() {
    final value = ref.watch(nearbyProvider);

    return AsyncBody(
      value: value,
      onRetry: () => ref.read(nearbyProvider.notifier).locate(),
      data: (result) {
        final l = context.l10n;
        if (!result.location.hasPosition) {
          return MessageView(
            icon: Icons.location_off_outlined,
            title: result.location.status == LocationStatus.denied ? l.locationDenied : l.locationUnavailable,
            action: FilledButton.tonalIcon(
              onPressed: () => ref.read(nearbyProvider.notifier).locate(),
              icon: const Icon(Icons.my_location_rounded),
              label: Text(l.useMyLocation),
            ),
          );
        }
        final query = _query.toLowerCase();
        final factories = result.factories
            .where(
              (f) =>
                  query.isEmpty ||
                  f.displayName.toLowerCase().contains(query) ||
                  f.fullAddress.toLowerCase().contains(query),
            )
            .toList();
        if (factories.isEmpty) return MessageView(icon: Icons.search_off_rounded, title: l.noNearbyFactories);
        if (_map) {
          return _FactoryMap(
            factories: factories,
            center: LatLng(result.location.latitude!, result.location.longitude!),
          );
        }

        return ListView.separated(
          padding: const EdgeInsets.all(Gaps.l),
          itemCount: factories.length,
          separatorBuilder: (_, _) => const SizedBox(height: Gaps.m),
          itemBuilder: (context, i) =>
              FactoryCard(factory: factories[i], onTap: () => context.go(Routes.factory(factories[i].id))),
        );
      },
    );
  }
}

class _FactoryMap extends StatefulWidget {
  const _FactoryMap({required this.factories, this.center});

  final List<PublicFactory> factories;
  final LatLng? center;

  @override
  State<_FactoryMap> createState() => _FactoryMapState();
}

class _FactoryMapState extends State<_FactoryMap> {
  PublicFactory? _selected;

  @override
  Widget build(BuildContext context) {
    final located = widget.factories.where((f) => f.latitude != null && f.longitude != null).toList();

    return Stack(
      children: [
        AppMap(
          center: widget.center ?? (located.isEmpty ? null : LatLng(located.first.latitude!, located.first.longitude!)),
          markers: [
            for (final f in located)
              Marker(
                point: LatLng(f.latitude!, f.longitude!),
                width: 48,
                height: 48,
                child: Semantics(
                  button: true,
                  label: f.displayName,
                  child: GestureDetector(
                    onTap: () => setState(() => _selected = f),
                    child: Icon(
                      Icons.location_on_rounded,
                      size: 44,
                      color: _selected == f ? StatusColors.of(context).attention : context.colors.primary,
                    ),
                  ),
                ),
              ),
          ],
        ),
        if (_selected != null)
          Positioned(
            left: Gaps.l,
            right: Gaps.l,
            bottom: Gaps.l,
            child: FactoryCard(factory: _selected!, onTap: () => context.go(Routes.factory(_selected!.id))),
          ),
      ],
    );
  }
}
