import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../auth/application/session_controller.dart';
import '../application/subscription_providers.dart';

/// App-wide notice above the tab bar: renewal due (grace period) or read-only
/// (reading works, changes are refused by the server). Opens the
/// subscription screen for members who may see it.
class SubscriptionBanner extends ConsumerWidget {
  const SubscriptionBanner({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = ref.watch(subscriptionSummaryProvider);
    final l = context.l10n;
    if (!s.readOnly && !s.pastDue) return const SizedBox.shrink();

    final canOpen = ref.watch(orgContextProvider).can(Perm.subscriptionView);
    final text = s.readOnly
        ? (s.state == 'none' ? l.noSubscriptionBanner : l.readOnlyBanner)
        : l.pastDueBanner(s.graceEndsAt == null ? '' : context.date(s.graceEndsAt!));
    final background = s.readOnly ? context.colors.errorContainer : context.colors.tertiaryContainer;
    final foreground = s.readOnly ? context.colors.onErrorContainer : context.colors.onTertiaryContainer;

    return Material(
      key: const Key('subscription-banner'),
      color: background,
      child: InkWell(
        onTap: canOpen ? () => context.push(Routes.subscription) : null,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: Gaps.l, vertical: Gaps.s),
          child: Row(
            children: [
              Icon(s.readOnly ? Icons.lock_outline_rounded : Icons.schedule_rounded, color: foreground, size: 20),
              const SizedBox(width: Gaps.s),
              Expanded(
                child: Text(text, style: context.theme.textTheme.bodySmall?.copyWith(color: foreground)),
              ),
              if (canOpen) Icon(Icons.chevron_right_rounded, color: foreground),
            ],
          ),
        ),
      ),
    );
  }
}
