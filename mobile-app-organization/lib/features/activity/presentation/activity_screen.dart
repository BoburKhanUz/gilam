import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/select_button.dart';
import '../../../shared/widgets/state_views.dart';
import '../data/activity.dart';

/// Faoliyat: the factory's order events, derived from order history (all
/// past events). Stored notifications with push are the bell (Phase 13).
class ActivityScreen extends ConsumerStatefulWidget {
  const ActivityScreen({super.key});

  @override
  ConsumerState<ActivityScreen> createState() => _ActivityScreenState();
}

class _ActivityScreenState extends ConsumerState<ActivityScreen> {
  var _customersOnly = true;

  String _text(ActivityEvent e) {
    final l = context.l10n;

    return switch (e.event) {
      'created' => e.byCustomer ? l.activityNewAppOrder : l.eventCreated,
      'final_priced' => l.activityFinalPriced(context.money(e.finalTotal ?? 0)),
      'final_price_confirmed' => e.byCustomer ? l.activityCustomerConfirmed : l.eventFinalConfirmed,
      'final_price_declined' => l.activityCustomerDeclined,
      _ => e.byCustomer && e.status.name == 'cancelled' ? l.activityCustomerCancelled : context.statusLabel(e.status),
    };
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final feed = ref.watch(activityProvider(_customersOnly));

    return Scaffold(
      appBar: AppBar(title: Text(l.activity)),
      body: Column(
        children: [
          Container(
            alignment: Alignment.centerLeft,
            padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, Gaps.s),
            child: Wrap(
              spacing: Gaps.s,
              runSpacing: Gaps.s,
              children: [
                SelectButton(
                  label: l.fromCustomers,
                  selected: _customersOnly,
                  onPressed: () => setState(() => _customersOnly = true),
                ),
                SelectButton(
                  label: l.allEvents,
                  selected: !_customersOnly,
                  onPressed: () => setState(() => _customersOnly = false),
                ),
              ],
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () async {
                ref.invalidate(activityProvider(_customersOnly));
                await ref.read(activityProvider(_customersOnly).future);
              },
              child: AsyncBody(
                value: feed,
                onRetry: () => ref.invalidate(activityProvider(_customersOnly)),
                data: (page) => page.items.isEmpty
                    ? ListView(
                        children: [
                          const SizedBox(height: Gaps.xxl),
                          MessageView(
                            icon: Icons.notifications_none_rounded,
                            title: l.activityEmpty,
                            message: l.activityHint,
                          ),
                        ],
                      )
                    : ListView.separated(
                        padding: const EdgeInsets.all(Gaps.l),
                        itemCount: page.items.length + (page.hasMore ? 1 : 0),
                        separatorBuilder: (_, _) => const SizedBox(height: Gaps.s),
                        itemBuilder: (context, i) {
                          if (i == page.items.length) {
                            return LoadMoreFooter(
                              loading: page.loadingMore,
                              error: page.loadMoreError,
                              onLoadMore: () => ref.read(activityProvider(_customersOnly).notifier).loadMore(),
                            );
                          }
                          final e = page.items[i];

                          return Card(
                            child: ListTile(
                              leading: Icon(e.byCustomer ? Icons.person_outline_rounded : StatusBadge.iconOf(e.status)),
                              title: Text(_text(e)),
                              subtitle: Text(
                                [
                                  e.orderNumber,
                                  e.customerName,
                                  context.dateTime(e.at),
                                  if (!e.byCustomer) ?e.actorName,
                                  ?e.note,
                                ].join(' · '),
                                maxLines: 3,
                                overflow: TextOverflow.ellipsis,
                              ),
                              onTap: () => context.push(Routes.order(e.orderId)),
                            ),
                          );
                        },
                      ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
