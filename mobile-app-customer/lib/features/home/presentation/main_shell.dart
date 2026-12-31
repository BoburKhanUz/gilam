import 'dart:async';

import 'package:carpet_mobile_core/push/push_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/localization/locale_controller.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../notifications/application/notification_providers.dart';
import '../../orders/application/order_providers.dart';
import '../../orders/data/order_repository.dart';
import '../../orders/presentation/start_order.dart';

/// Four tabs — Bosh sahifa · Korxonalar · Buyurtmalar · Profil — each with its
/// own stack, and the order button in the middle. Notifications open from the
/// Home bell and Profile.
class MainShell extends ConsumerStatefulWidget {
  const MainShell({super.key, required this.shell});

  final StatefulNavigationShell shell;

  @override
  ConsumerState<MainShell> createState() => _MainShellState();
}

class _MainShellState extends ConsumerState<MainShell> {
  late final AppLifecycleListener _lifecycle;
  final _subscriptions = <StreamSubscription<PushData>>[];

  @override
  void initState() {
    super.initState();
    // Push can be off or missed: refresh what changes server-side when the app comes back.
    _lifecycle = AppLifecycleListener(onResume: _refresh);
    // The shell exists only while signed in: register for push now (asks
    // for permission after sign-in, D17), follow the language.
    ref.listenManual(localeProvider, (_, _) => ref.read(pushRegistrarProvider).localeChanged());
    unawaited(_startPush());
  }

  Future<void> _startPush() async {
    await ref.read(pushRegistrarProvider).start();
    if (!mounted) return;
    final messaging = ref.read(pushMessagingProvider);
    _subscriptions
      ..add(messaging.foregroundMessages.listen((push) => _refresh(push.orderId)))
      ..add(messaging.openedMessages.listen((push) => unawaited(_open(push))));
    final initial = await messaging.initialMessage();
    if (initial != null && mounted) unawaited(_open(initial));
  }

  /// With [orderId] (a push about that order) its screen reloads too, if it
  /// is open (FINAL_SYSTEM_CHECK C5).
  void _refresh([int? orderId]) {
    ref.invalidate(unreadCountProvider);
    ref.invalidate(notificationsProvider);
    refreshOrders(ref.invalidate, orderId);
  }

  /// A tapped push opens its order (the existing deep link) and counts as read.
  Future<void> _open(PushData push) async {
    final orderId = push.orderId;
    if (orderId != null) context.go(Routes.order(orderId));
    final id = push.notificationId;
    if (id != null) {
      try {
        await ref.read(notificationApiProvider).markRead(id);
      } on ApiException {
        // Stays unread; the list shows it.
      }
    }
    if (mounted) _refresh(push.orderId);
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    for (final s in _subscriptions) {
      s.cancel();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    // Kept alive here so push and resume refresh the Home bell's badge
    // whichever tab is open.
    ref.watch(unreadCountProvider);

    // The same list Home shows: orders whose final price waits for the customer.
    final awaiting =
        ref.watch(ordersProvider(OrderListState.open)).value?.items.where((o) => o.awaitingFinalConfirmation).length ??
        0;

    return Scaffold(
      body: widget.shell,
      bottomNavigationBar: _TabBar(
        selectedIndex: widget.shell.currentIndex,
        onSelected: (index) => widget.shell.goBranch(index, initialLocation: index == widget.shell.currentIndex),
        onOrder: () => startOrder(context),
        tabs: [
          _Tab(Icons.home_outlined, Icons.home_rounded, l.navHome),
          _Tab(Icons.storefront_outlined, Icons.storefront_rounded, l.navFactories),
          _Tab(Icons.receipt_long_outlined, Icons.receipt_long_rounded, l.navOrders, badge: awaiting),
          _Tab(Icons.person_outline_rounded, Icons.person_rounded, l.navProfile),
        ],
      ),
    );
  }
}

class _Tab {
  const _Tab(this.icon, this.selectedIcon, this.label, {this.badge = 0});

  final IconData icon;
  final IconData selectedIcon;
  final String label;

  /// Orders waiting for the customer's answer; 0 shows nothing.
  final int badge;
}

/// Two tabs, the order button, two tabs: equal widths, and labels that always
/// stay on one line — one that does not fit (narrow 320 dp phones, Russian,
/// large text) shrinks instead of wrapping. Each tab is a selectable button
/// for screen readers.
class _TabBar extends StatelessWidget {
  const _TabBar({required this.selectedIndex, required this.onSelected, required this.onOrder, required this.tabs});

  final int selectedIndex;
  final ValueChanged<int> onSelected;
  final VoidCallback onOrder;
  final List<_Tab> tabs;

  static const _corners = BorderRadius.vertical(top: Radius.circular(24));

  @override
  Widget build(BuildContext context) {
    Widget tab(int i) => Expanded(
      child: _TabButton(tab: tabs[i], selected: i == selectedIndex, onTap: () => onSelected(i)),
    );

    return DecoratedBox(
      decoration: BoxDecoration(
        color: context.colors.surface,
        borderRadius: _corners,
        boxShadow: const [BoxShadow(color: Color(0x1A14172B), blurRadius: 24, offset: Offset(0, -6))],
      ),
      child: Material(
        type: MaterialType.transparency,
        child: SafeArea(
          top: false,
          child: Padding(
            padding: EdgeInsets.fromLTRB(
              Gaps.xs,
              Gaps.m,
              Gaps.xs,
              // The phone's own bar already leaves some room below.
              MediaQuery.paddingOf(context).bottom > 0 ? Gaps.xs : Gaps.l,
            ),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                tab(0),
                tab(1),
                Expanded(child: _OrderButton(onTap: onOrder)),
                tab(2),
                tab(3),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _TabLabel extends StatelessWidget {
  const _TabLabel(this.text, {required this.color, required this.strong});

  final String text;
  final Color color;
  final bool strong;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(horizontal: 2),
    child: FittedBox(
      fit: BoxFit.scaleDown,
      child: Text(
        text,
        maxLines: 1,
        softWrap: false,
        style: TextStyle(
          fontSize: 12,
          height: 1.2,
          fontWeight: strong ? FontWeight.w600 : FontWeight.w500,
          color: color,
        ),
      ),
    ),
  );
}

class _TabButton extends StatelessWidget {
  const _TabButton({required this.tab, required this.selected, required this.onTap});

  final _Tab tab;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final muted = context.colors.onSurfaceVariant;
    final animate = !MediaQuery.disableAnimationsOf(context);

    return Semantics(
      container: true,
      button: true,
      selected: selected,
      inMutuallyExclusiveGroup: true,
      label: tab.label,
      value: tab.badge > 0 ? context.l10n.ordersAwaiting(tab.badge) : null,
      // The child's own tap action is excluded with its semantics, so the
      // tab announces and performs it itself (screen-reader double-tap).
      onTap: onTap,
      excludeSemantics: true,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Radii.control),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 56),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              AnimatedContainer(
                duration: animate ? const Duration(milliseconds: 150) : Duration.zero,
                width: 56,
                height: 32,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: selected ? context.colors.primary : Colors.transparent,
                  borderRadius: BorderRadius.circular(Radii.control),
                ),
                child: CountBadge(
                  count: tab.badge,
                  size: 18,
                  top: -9,
                  right: -11,
                  edge: context.colors.surface,
                  child: LineIcon(
                    selected ? tab.selectedIcon : tab.icon,
                    size: 23,
                    stroke: selected ? 2 : 1.8,
                    color: selected ? context.colors.onPrimary : muted,
                  ),
                ),
              ),
              const SizedBox(height: 5),
              _TabLabel(tab.label, color: selected ? context.colors.primary : muted, strong: selected),
            ],
          ),
        ),
      ),
    );
  }
}

/// The app's main action. It rises above the bar, so it is never mistaken
/// for a tab.
class _OrderButton extends StatelessWidget {
  const _OrderButton({required this.onTap});

  final VoidCallback onTap;

  static const _size = 60.0;
  static const _rise = 28.0;

  @override
  Widget build(BuildContext context) => Semantics(
    container: true,
    button: true,
    label: context.l10n.orderAction,
    onTap: onTap,
    excludeSemantics: true,
    // The label belongs to the button too: a tap anywhere here starts an order.
    child: GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          SizedBox(
            height: _size - _rise,
            child: OverflowBox(
              minHeight: _size,
              maxHeight: _size,
              alignment: Alignment.bottomCenter,
              child: Container(
                width: _size,
                height: _size,
                decoration: BoxDecoration(
                  color: BrandColors.red,
                  borderRadius: BorderRadius.circular(22),
                  border: Border.all(color: context.colors.surface, width: 4),
                  boxShadow: const [BoxShadow(color: Color(0x52C4372B), blurRadius: 18, offset: Offset(0, 8))],
                ),
                child: const LineIcon(Icons.add_rounded, size: 26, stroke: 2.4, color: Colors.white),
              ),
            ),
          ),
          const SizedBox(height: 5),
          _TabLabel(context.l10n.orderAction, color: context.colors.onSurface, strong: true),
        ],
      ),
    ),
  );
}
