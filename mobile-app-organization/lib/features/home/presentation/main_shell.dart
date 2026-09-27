import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../auth/application/session_controller.dart';
import '../../orders/application/order_providers.dart';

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

  @override
  void initState() {
    super.initState();
    // No push (Phase 13): refresh permissions and counts when the app comes back.
    _lifecycle = AppLifecycleListener(
      onResume: () {
        ref.read(sessionProvider.notifier).refreshContext();
        refreshOrderLists(ref.invalidate);
      },
    );
  }

  @override
  void dispose() {
    _lifecycle.dispose();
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

    return Scaffold(
      body: widget.shell,
      bottomNavigationBar: NavigationBar(
        selectedIndex: selected < 0 ? 0 : selected,
        onDestinationSelected: (index) {
          final branch = tabs[index].$1;
          widget.shell.goBranch(branch, initialLocation: branch == widget.shell.currentIndex);
        },
        destinations: [for (final t in tabs) t.$2],
      ),
    );
  }
}
