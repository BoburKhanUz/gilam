import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/theme/app_theme.dart';
import '../../../shared/models/enums.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../factory/presentation/report_screen.dart';
import '../application/subscription_providers.dart';
import '../data/subscription_models.dart';

/// Obuna (`subscription.view`): plan, state with its dates, what the plan
/// includes, employees used / allowed and this factory's subscription
/// payments. Renewal is arranged with the platform — no in-app payment
/// (SUBSCRIPTION_SAAS.md §13, D3).
class SubscriptionScreen extends ConsumerWidget {
  const SubscriptionScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final overview = ref.watch(subscriptionOverviewProvider);

    return Scaffold(
      appBar: AppBar(title: Text(l.subscription)),
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(subscriptionOverviewProvider);
          await ref.read(subscriptionOverviewProvider.future);
        },
        child: AsyncBody(
          value: overview,
          onRetry: () => ref.invalidate(subscriptionOverviewProvider),
          data: (o) => _Overview(o),
        ),
      ),
    );
  }
}

class _Overview extends StatelessWidget {
  const _Overview(this.o);

  final SubscriptionOverview o;

  static String stateLabel(BuildContext context, String state) {
    final l = context.l10n;

    return switch (state) {
      'trialing' => l.subStateTrialing,
      'active' => l.subStateActive,
      'past_due' => l.subStatePastDue,
      'expired' => l.subStateExpired,
      'cancelled' => l.subStateCancelled,
      _ => l.subStateNone,
    };
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final s = o.summary;
    final stateColor = s.readOnly
        ? context.colors.error
        : s.pastDue
        ? context.colors.tertiary
        : context.colors.primary;
    final dates = <String>[
      if (s.trialing && s.trialEndsAt != null) l.trialUntil(context.date(s.trialEndsAt!)),
      if (!s.trialing && !s.readOnly && s.periodEndsAt != null && !s.pastDue)
        s.cancelAtPeriodEnd ? l.endsOn(context.date(s.periodEndsAt!)) : l.paidUntil(context.date(s.periodEndsAt!)),
      if (s.pastDue && s.graceEndsAt != null) l.renewBefore(context.date(s.graceEndsAt!)),
    ];
    final price = o.price == null
        ? null
        : o.billingInterval == 'year'
        ? l.pricePerYear(context.money(o.price!))
        : l.pricePerMonth(context.money(o.price!));

    return ListView(
      padding: const EdgeInsets.only(bottom: Gaps.xxl),
      children: [
        ReportCard(
          rows: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    s.planName ?? l.subStateNone,
                    key: const Key('subscription-plan'),
                    style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700),
                  ),
                ),
                InfoPill(
                  key: const Key('subscription-state'),
                  icon: s.readOnly ? Icons.lock_outline_rounded : Icons.verified_outlined,
                  label: stateLabel(context, s.state),
                  color: stateColor,
                ),
              ],
            ),
            if (price != null) ...[
              const SizedBox(height: Gaps.xs),
              Text(price, style: context.theme.textTheme.bodyLarge),
            ],
            for (final d in dates) ...[
              const SizedBox(height: Gaps.xs),
              Text(d, style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant)),
            ],
            if (s.readOnly) ...[
              const SizedBox(height: Gaps.s),
              Text(l.readOnlyBanner, style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.error)),
            ],
          ],
        ),
        SectionTitle(l.planIncludes),
        ReportCard(
          rows: [
            for (final (feature, label) in [
              (PlanFeature.analytics, l.featureAnalytics),
              (PlanFeature.exports, l.featureExports),
              (PlanFeature.advancedReports, l.featureAdvancedReports),
            ])
              _FeatureRow(key: Key('feature-$feature'), label: label, included: s.features[feature] ?? false),
            _FeatureRow(
              key: const Key('feature-employees'),
              label: o.employeesAllowed == null
                  ? l.employeesUnlimited(o.employeesUsed)
                  : l.employeesUsage(o.employeesUsed, o.employeesAllowed!),
              included: true,
              limitReached: o.employeesAllowed != null && o.employeesUsed >= o.employeesAllowed!,
            ),
          ],
        ),
        SectionTitle(l.subscriptionPayments),
        if (o.payments.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
            child: Text(l.noSubscriptionPayments, style: TextStyle(color: context.colors.onSurfaceVariant)),
          )
        else
          ReportCard(
            rows: [
              for (final p in o.payments)
                AmountRow(
                  key: Key('subscription-payment-${p.id}'),
                  label: '${context.date(p.paidAt)} · ${context.methodLabel(PaymentMethod.of(p.method))}',
                  caption: '${context.date(p.periodStartsAt)} — ${context.date(p.periodEndsAt)}',
                  amount: context.money(p.amount),
                ),
            ],
          ),
        Padding(
          padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.xl, Gaps.l, 0),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(Icons.info_outline_rounded, size: 20, color: context.colors.onSurfaceVariant),
              const SizedBox(width: Gaps.s),
              Expanded(
                child: Text(l.renewalNote, style: TextStyle(color: context.colors.onSurfaceVariant)),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _FeatureRow extends StatelessWidget {
  const _FeatureRow({super.key, required this.label, required this.included, this.limitReached = false});

  final String label;
  final bool included;

  /// A limit the factory already uses up (adding more is refused).
  final bool limitReached;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 5),
    child: Row(
      children: [
        Icon(
          limitReached
              ? Icons.error_outline_rounded
              : included
              ? Icons.check_circle_rounded
              : Icons.remove_circle_outline_rounded,
          size: 20,
          color: limitReached
              ? context.colors.error
              : included
              ? context.colors.primary
              : context.colors.onSurfaceVariant,
        ),
        const SizedBox(width: Gaps.m),
        Expanded(
          child: Text(
            label,
            style: context.theme.textTheme.bodyLarge?.copyWith(
              color: included ? null : context.colors.onSurfaceVariant,
            ),
          ),
        ),
      ],
    ),
  );
}
