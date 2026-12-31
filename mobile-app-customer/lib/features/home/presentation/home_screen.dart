import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/models/paged.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/brand.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../areas/application/area_providers.dart';
import '../../areas/presentation/area_gate.dart';
import '../../auth/application/session_controller.dart';
import '../../factories/application/factory_providers.dart';
import '../../factories/data/factory_models.dart';
import '../../factories/presentation/factory_card.dart';
import '../../factories/presentation/factory_directory_screen.dart';
import '../../notifications/application/notification_providers.dart';
import '../../orders/application/order_providers.dart';
import '../../orders/data/order_models.dart';
import '../../orders/data/order_repository.dart';
import '../../orders/presentation/order_card.dart';
import '../../orders/presentation/start_order.dart';

class HomeScreen extends ConsumerWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final user = ref.watch(sessionProvider).value?.user;
    final firstName = user?.name.split(' ').first ?? '';
    final open = ref.watch(ordersProvider(OrderListState.open));

    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: () async {
            refreshOrders(ref.invalidate);
            ref.invalidate(regionsProvider);
            ref.invalidate(nearbyProvider);
            ref.invalidate(factoryBrowseProvider);
            ref.invalidate(unreadCountProvider);
          },
          child: ListView(
            padding: const EdgeInsets.only(bottom: Gaps.page),
            children: [
              if (open.value?.staleSince != null) const StaleBanner(),
              Padding(
                padding: const EdgeInsets.fromLTRB(Gaps.page, 14, Gaps.page, Gaps.m),
                child: Row(
                  children: [
                    // The greeting gets what the name leaves; the narrowest phones have no room for it.
                    if (MediaQuery.sizeOf(context).width < 360)
                      const Expanded(
                        child: Align(alignment: Alignment.centerLeft, child: BrandName()),
                      )
                    else ...[
                      const BrandName(),
                      const SizedBox(width: Gaps.s),
                      Expanded(
                        child: Text(
                          firstName.isEmpty ? '' : l.homeGreeting(firstName),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          textAlign: TextAlign.end,
                          style: context.theme.textTheme.bodyMedium?.copyWith(
                            fontSize: 14,
                            color: context.colors.onSurfaceVariant,
                          ),
                        ),
                      ),
                    ],
                    const SizedBox(width: Gaps.s),
                    const _NotificationBell(),
                  ],
                ),
              ),
              const Padding(
                padding: EdgeInsets.symmetric(horizontal: Gaps.page),
                child: _Hero(),
              ),
              ..._awaitingBanners(context, open.value?.items ?? const []),
              _ActiveOrder(orders: open),
              AreaGate(builder: (_) => const _NearbySection()),
              _RecentOrders(),
            ],
          ),
        ),
      ),
    );
  }

  /// "Final price ready" — the one moment the customer must act.
  List<Widget> _awaitingBanners(BuildContext context, List<OrderSummary> orders) => [
    for (final order in orders.where((o) => o.awaitingFinalConfirmation))
      Padding(
        padding: const EdgeInsets.fromLTRB(Gaps.page, 14, Gaps.page, 0),
        child: _PriceBanner(order: order),
      ),
  ];
}

class _PriceBanner extends StatelessWidget {
  const _PriceBanner({required this.order});

  final OrderSummary order;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final light = context.theme.brightness == Brightness.light;

    return Material(
      color: context.colors.errorContainer,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(Radii.panel),
        side: BorderSide(color: light ? const Color(0xFFF0C4BE) : context.colors.outlineVariant),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => context.go(Routes.order(order.id)),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: Gaps.m),
          child: Row(
            children: [
              Container(
                width: 40,
                height: 40,
                alignment: Alignment.center,
                padding: const EdgeInsets.symmetric(horizontal: 2),
                decoration: BoxDecoration(color: BrandColors.red, borderRadius: BorderRadius.circular(Radii.segment)),
                child: ExcludeSemantics(
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    child: Text(
                      l.currency,
                      style: Fonts.heading(
                        const TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: Colors.white),
                      ),
                    ),
                  ),
                ),
              ),
              const SizedBox(width: Gaps.m),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(l.finalPriceBannerTitle, style: context.theme.textTheme.titleSmall),
                    const SizedBox(height: 2),
                    Text(
                      [order.orderNumber, context.money(order.displayTotal)].join(' · '),
                      style: context.theme.textTheme.bodySmall?.copyWith(
                        color: context.colors.onSurfaceVariant,
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: Gaps.m),
              LineIcon(Icons.chevron_right_rounded, size: 20, color: context.colors.error),
            ],
          ),
        ),
      ),
    );
  }
}

/// What the app does and its main action, on the brand's navy.
class _Hero extends StatelessWidget {
  const _Hero();

  @override
  Widget build(BuildContext context) => ClipRRect(
    borderRadius: BorderRadius.circular(24),
    child: ColoredBox(
      color: BrandColors.navy,
      child: CustomPaint(
        painter: const DiamondCornerPainter(),
        child: Padding(
          padding: const EdgeInsets.all(20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                // Clear of the diamond in the corner.
                padding: const EdgeInsets.only(right: 56),
                child: Text(
                  context.l10n.homeHeadline,
                  style: context.theme.textTheme.titleLarge?.copyWith(
                    fontSize: 22,
                    height: 1.25,
                    fontWeight: FontWeight.w700,
                    color: Colors.white,
                  ),
                ),
              ),
              const SizedBox(height: Gaps.l),
              FilledButton.icon(
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(48),
                  backgroundColor: Colors.white,
                  foregroundColor: BrandColors.navy,
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.field)),
                ),
                onPressed: () => startOrder(context),
                icon: const LineIcon(Icons.add_rounded, size: 20),
                label: Text(context.l10n.placeOrder),
              ),
            ],
          ),
        ),
      ),
    ),
  );
}

class _ActiveOrder extends StatelessWidget {
  const _ActiveOrder({required this.orders});

  final AsyncValue<Paged<OrderSummary>> orders;

  @override
  Widget build(BuildContext context) {
    final items = orders.value?.items ?? const <OrderSummary>[];
    final active = items.where((o) => !o.awaitingFinalConfirmation).firstOrNull ?? items.firstOrNull;
    if (orders.isLoading && !orders.hasValue) {
      return const Padding(padding: EdgeInsets.fromLTRB(Gaps.page, 14, Gaps.page, 0), child: SkeletonBox(height: 140));
    }
    if (active == null) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle(
          context.l10n.activeOrder,
          linkLabel: items.length > 1 ? context.l10n.seeAll : null,
          onLink: () => context.go(Routes.orders),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: Gaps.page),
          child: OrderCard(order: active, onTap: () => context.go(Routes.order(active.id))),
        ),
      ],
    );
  }
}

class _NearbySection extends ConsumerWidget {
  const _NearbySection();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final nearby = ref.watch(nearbyProvider);
    final located = nearby.value?.location.hasPosition ?? false;
    // The district's other companies when none is around the customer.
    final around = located && nearby.value!.factories.isNotEmpty;
    final browse = ref.watch(factoryBrowseProvider(''));

    Widget cards(List<PublicFactory> factories) => Column(
      children: [
        for (final f in factories.take(3))
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.page, 0, Gaps.page, 10),
            child: FactoryCard(factory: f, compact: true, onTap: () => context.go(Routes.factory(f.id))),
          ),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle(
          around ? l.nearbyServices : l.popularServices,
          linkLabel: l.seeAll,
          onLink: () => context.go(Routes.factories),
        ),
        const Padding(padding: EdgeInsets.fromLTRB(Gaps.page, 0, Gaps.page, 10), child: _HomeSearch()),
        const Padding(padding: EdgeInsets.fromLTRB(Gaps.page, 0, Gaps.page, 10), child: AreaBar()),
        if (nearby.value?.location.status.isRefused ?? false)
          Padding(padding: const EdgeInsets.fromLTRB(Gaps.page, 0, Gaps.page, 10), child: Text(l.locationDenied)),
        if (around)
          cards(nearby.value!.factories)
        else
          browse.when(
            data: (page) => page.items.isEmpty
                ? Padding(
                    padding: const EdgeInsets.symmetric(horizontal: Gaps.page),
                    child: Text(l.areaNoCompanies),
                  )
                : cards(page.items),
            loading: () => const Padding(
              padding: EdgeInsets.symmetric(horizontal: Gaps.page),
              child: SkeletonBox(height: 110),
            ),
            error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(factoryBrowseProvider)),
          ),
        if (!located && !nearby.isLoading)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: Gaps.page),
            child: LocateButton(onPressed: () => ref.read(nearbyProvider.notifier).locate()),
          ),
      ],
    );
  }
}

class _RecentOrders extends ConsumerWidget {
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final closed = ref.watch(ordersProvider(OrderListState.closed));
    final open = ref.watch(ordersProvider(OrderListState.open));
    final items = closed.value?.items.take(3).toList() ?? const <OrderSummary>[];
    if (closed.isLoading || open.isLoading) return const SizedBox.shrink();
    if (items.isEmpty && (open.value?.items.isEmpty ?? false)) {
      return Padding(
        padding: const EdgeInsets.fromLTRB(Gaps.page, 14, Gaps.page, 0),
        child: Card(
          child: MessageView(
            icon: Icons.receipt_long_outlined,
            title: context.l10n.noOrdersYet,
            message: context.l10n.noOrdersHint,
          ),
        ),
      );
    }
    if (items.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle(
          context.l10n.recentOrders,
          linkLabel: context.l10n.seeAll,
          onLink: () => context.go(Routes.orders),
        ),
        for (final order in items)
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.page, 0, Gaps.page, 10),
            child: OrderCard(order: order, onTap: () => context.go(Routes.order(order.id))),
          ),
      ],
    );
  }
}

/// The bell with the server's unread count; notifications open on top of
/// the tabs so back returns here.
class _NotificationBell extends ConsumerWidget {
  const _NotificationBell();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final unread = ref.watch(unreadCountProvider).value ?? 0;

    return Tooltip(
      message: context.l10n.navNotifications,
      child: CountBadge(
        count: unread,
        child: IconButton(
          style: IconButton.styleFrom(
            fixedSize: const Size.square(44),
            minimumSize: const Size.square(44),
            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
            padding: EdgeInsets.zero,
            backgroundColor: context.colors.surface,
            foregroundColor: context.colors.primary,
            side: BorderSide(color: context.colors.outlineVariant),
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.field)),
          ),
          onPressed: () => context.push(Routes.notifications),
          icon: const LineIcon(Icons.notifications_outlined, size: 22),
        ),
      ),
    );
  }
}

/// Company search: the text is handed to the directory (`/factories?q=…`),
/// which runs the existing `GET factories?search=` query.
class _HomeSearch extends StatefulWidget {
  const _HomeSearch();

  @override
  State<_HomeSearch> createState() => _HomeSearchState();
}

class _HomeSearchState extends State<_HomeSearch> {
  final _controller = TextEditingController();

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _submit(String text) {
    final query = text.trim();
    if (query.isEmpty) return;
    _controller.clear();
    context.go(Routes.factoriesSearch(query), extra: DirectorySearchRequest(query));
  }

  @override
  Widget build(BuildContext context) => TextField(
    controller: _controller,
    textInputAction: TextInputAction.search,
    onSubmitted: _submit,
    decoration: InputDecoration(
      hintText: context.l10n.searchFactories,
      prefixIcon: const LineIcon(Icons.search_rounded, size: 20),
      prefixIconConstraints: const BoxConstraints(minWidth: 43, minHeight: 48),
    ),
  );
}
