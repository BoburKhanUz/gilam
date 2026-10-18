import 'dart:async';

import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/push/push_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/localization/locale_controller.dart';
import '../../../core/permissions.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../auth/application/session_controller.dart';
import '../../notifications/data/notifications.dart';
import '../../notifications/presentation/notifications_screen.dart';
import '../../orders/application/order_providers.dart';
import '../../subscription/presentation/subscription_banner.dart';

/// Bottom navigation: Bosh sahifa and Ko‘proq always, the other tabs only
/// with their permission (ORGANIZATION_MOBILE_APP.md §4). Each tab keeps
/// its own stack.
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
    // Push can be off or missed: refresh permissions and counts when the app comes back.
    _lifecycle = AppLifecycleListener(
      onResume: () {
        ref.read(sessionProvider.notifier).refreshContext();
        _refresh();
      },
    );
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
    refreshOrderLists(ref.invalidate);
    if (orderId != null) ref.invalidate(orderDetailProvider(orderId));
  }

  /// A tapped push opens its order or the subscription (the router's
  /// permission guard applies) and counts as read.
  Future<void> _open(PushData push) async {
    final route = routeOf(push.type, push.orderId);
    if (route != null) context.go(route);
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
    final org = ref.watch(orgContextProvider);
    // (branch index, destination) for the tabs this member may open.
    final tabs = <(int, NavigationDestination)>[
      (
        0,
        NavigationDestination(
          icon: const Icon(Icons.dashboard_outlined),
          selectedIcon: const Icon(Icons.dashboard_rounded),
          label: l.navHome,
        ),
      ),
      if (org.can(Perm.ordersView))
        (
          1,
          NavigationDestination(
            icon: const Icon(Icons.receipt_long_outlined),
            selectedIcon: const Icon(Icons.receipt_long_rounded),
            label: l.navOrders,
          ),
        ),
      if (org.can(Perm.customersView))
        (
          2,
          NavigationDestination(
            icon: const Icon(Icons.people_outline_rounded),
            selectedIcon: const Icon(Icons.people_rounded),
            label: l.navCustomers,
          ),
        ),
      if (org.can(Perm.paymentsView))
        (
          3,
          NavigationDestination(
            icon: const Icon(Icons.payments_outlined),
            selectedIcon: const Icon(Icons.payments_rounded),
            label: l.navPayments,
          ),
        ),
      (
        4,
        NavigationDestination(
          icon: const Icon(Icons.menu_rounded),
          selectedIcon: const Icon(Icons.menu_open_rounded),
          label: l.navMore,
        ),
      ),
    ];
    final selected = tabs.indexWhere((t) => t.$1 == widget.shell.currentIndex);

    // Five tabs on a narrow phone leave ~64 dp each: a slightly smaller label
    // keeps "Buyurtmalar" on one line instead of breaking mid-word.
    final narrow = MediaQuery.sizeOf(context).width < 360;
    final navigation = NavigationBar(
      selectedIndex: selected < 0 ? 0 : selected,
      onDestinationSelected: (index) {
        final branch = tabs[index].$1;
        widget.shell.goBranch(branch, initialLocation: branch == widget.shell.currentIndex);
      },
      destinations: [for (final t in tabs) t.$2],
    );

    final bar = narrow
        ? NavigationBarTheme(
            data: NavigationBarTheme.of(context).copyWith(
              labelTextStyle: WidgetStatePropertyAll(
                TextStyle(fontSize: 10.5, letterSpacing: -0.1, color: context.colors.onSurface),
              ),
            ),
            child: navigation,
          )
        : navigation;

    return Scaffold(
      body: widget.shell,
      // Phase 11: renewal due / read-only notice, on every tab.
      bottomNavigationBar: Column(mainAxisSize: MainAxisSize.min, children: [const SubscriptionBanner(), bar]),
    );
  }
}
