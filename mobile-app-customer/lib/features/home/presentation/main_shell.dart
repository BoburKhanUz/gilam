import 'dart:async';

import 'package:carpet_mobile_core/push/push_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/localization/locale_controller.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../notifications/application/notification_providers.dart';
import '../../orders/application/order_providers.dart';

/// Five tabs — Bosh sahifa · Xizmatlar · Korxonalar · Buyurtmalar · Profil —
/// each with its own stack. Notifications open from the Home bell and Profile.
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

    return Scaffold(
      body: widget.shell,
      bottomNavigationBar: _TabBar(
        selectedIndex: widget.shell.currentIndex,
        onSelected: (index) => widget.shell.goBranch(index, initialLocation: index == widget.shell.currentIndex),
        tabs: [
          _Tab(Icons.home_outlined, Icons.home_rounded, l.navHome),
          _Tab(Icons.cleaning_services_outlined, Icons.cleaning_services_rounded, l.navServices),
          _Tab(Icons.storefront_outlined, Icons.storefront_rounded, l.navFactories),
          _Tab(Icons.receipt_long_outlined, Icons.receipt_long_rounded, l.navOrders),
          _Tab(Icons.person_outline_rounded, Icons.person_rounded, l.navProfile),
        ],
      ),
    );
  }
}

class _Tab {
  const _Tab(this.icon, this.selectedIcon, this.label);

  final IconData icon;
  final IconData selectedIcon;
  final String label;
}

/// Five equal tabs whose labels always stay on one line: a label that does
/// not fit (narrow 320 dp phones, Russian, large text) shrinks instead of
/// wrapping. Each tab is a selectable button for screen readers.
class _TabBar extends StatelessWidget {
  const _TabBar({required this.selectedIndex, required this.onSelected, required this.tabs});

  final int selectedIndex;
  final ValueChanged<int> onSelected;
  final List<_Tab> tabs;

  @override
  Widget build(BuildContext context) => Material(
    color: context.colors.surface,
    child: DecoratedBox(
      decoration: BoxDecoration(
        border: Border(top: BorderSide(color: context.colors.outlineVariant)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: Gaps.xs, vertical: Gaps.s),
          child: Row(
            children: [
              for (var i = 0; i < tabs.length; i++)
                Expanded(
                  child: _TabButton(tab: tabs[i], selected: i == selectedIndex, onTap: () => onSelected(i)),
                ),
            ],
          ),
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
    final color = selected ? context.colors.primary : context.colors.onSurfaceVariant;
    final animate = !MediaQuery.disableAnimationsOf(context);

    return Semantics(
      container: true,
      button: true,
      selected: selected,
      inMutuallyExclusiveGroup: true,
      label: tab.label,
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
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              AnimatedContainer(
                duration: animate ? const Duration(milliseconds: 150) : Duration.zero,
                width: 52,
                height: 30,
                decoration: BoxDecoration(
                  color: selected ? context.colors.primaryContainer : Colors.transparent,
                  borderRadius: BorderRadius.circular(Radii.control),
                ),
                child: Icon(selected ? tab.selectedIcon : tab.icon, size: 24, color: color),
              ),
              const SizedBox(height: Gaps.xs),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 2),
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    tab.label,
                    maxLines: 1,
                    softWrap: false,
                    style: TextStyle(
                      fontSize: 12,
                      height: 16 / 12,
                      fontWeight: selected ? FontWeight.w600 : FontWeight.w500,
                      color: color,
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
