import 'dart:async';

import 'package:carpet_mobile_core/push/push_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/localization/locale_controller.dart';
import '../../../core/routing/app_router.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../notifications/application/notification_providers.dart';
import '../../orders/application/order_providers.dart';

/// Five tabs (CUSTOMER_MOBILE_APP.md §5, decision C3), each with its own stack.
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
      ..add(messaging.foregroundMessages.listen((_) => _refresh()))
      ..add(messaging.openedMessages.listen((push) => unawaited(_open(push))));
    final initial = await messaging.initialMessage();
    if (initial != null && mounted) unawaited(_open(initial));
  }

  void _refresh() {
    ref.invalidate(unreadCountProvider);
    ref.invalidate(notificationsProvider);
    refreshOrders(ref.invalidate);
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
    if (mounted) _refresh();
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
    final unread = ref.watch(unreadCountProvider).value ?? 0;

    return Scaffold(
      body: widget.shell,
      bottomNavigationBar: NavigationBar(
        selectedIndex: widget.shell.currentIndex,
        onDestinationSelected: (index) {
          if (index == 3) ref.invalidate(notificationsProvider); // fresh feed on every visit
          widget.shell.goBranch(index, initialLocation: index == widget.shell.currentIndex);
        },
        destinations: [
          NavigationDestination(
            icon: const Icon(Icons.home_outlined),
            selectedIcon: const Icon(Icons.home_rounded),
            label: l.navHome,
          ),
          NavigationDestination(
            icon: const Icon(Icons.storefront_outlined),
            selectedIcon: const Icon(Icons.storefront_rounded),
            label: l.navFactories,
          ),
          NavigationDestination(
            icon: const Icon(Icons.receipt_long_outlined),
            selectedIcon: const Icon(Icons.receipt_long_rounded),
            label: l.navOrders,
          ),
          NavigationDestination(
            icon: Badge(
              isLabelVisible: unread > 0,
              label: Text('$unread'),
              child: const Icon(Icons.notifications_outlined),
            ),
            selectedIcon: const Icon(Icons.notifications_rounded),
            label: l.navNotificationsTab,
          ),
          NavigationDestination(
            icon: const Icon(Icons.person_outline_rounded),
            selectedIcon: const Icon(Icons.person_rounded),
            label: l.navProfile,
          ),
        ],
      ),
    );
  }
}
