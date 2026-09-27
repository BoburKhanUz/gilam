import 'dart:async';

import 'package:carpet_mobile_core/utils/uz_phone.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/select_button.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/customer_providers.dart';
import '../data/customer_models.dart';
import '../data/customer_repository.dart';

/// The factory's customers: server-side search (name, phone digits, e-mail),
/// type / status / balance filters, pages.
class CustomersScreen extends ConsumerStatefulWidget {
  const CustomersScreen({super.key});

  @override
  ConsumerState<CustomersScreen> createState() => _CustomersScreenState();
}

class _CustomersScreenState extends ConsumerState<CustomersScreen> {
  final _search = TextEditingController();
  Timer? _timer;
  var _filter = const CustomerFilter();

  @override
  void dispose() {
    _timer?.cancel();
    _search.dispose();
    super.dispose();
  }

  void _set(CustomerFilter filter) => setState(() => _filter = filter);

  void _onSearch(String text) {
    _timer?.cancel();
    _timer = Timer(const Duration(milliseconds: 400), () {
      if (!mounted || _filter.search == text.trim()) return;
      _set(
        CustomerFilter(
          search: text.trim(),
          type: _filter.type,
          status: _filter.status,
          outstandingOnly: _filter.outstandingOnly,
        ),
      );
    });
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final customers = ref.watch(customersProvider(_filter));
    final canCreate = ref.watch(orgContextProvider).can(Perm.customersCreate);
    final f = _filter;

    return Scaffold(
      appBar: AppBar(title: Text(l.navCustomers)),
      floatingActionButton: canCreate
          ? FloatingActionButton.extended(
              onPressed: () => context.push(Routes.newCustomer),
              icon: const Icon(Icons.person_add_alt_rounded),
              label: Text(l.newCustomer),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.s, Gaps.l, Gaps.s),
            child: TextField(
              controller: _search,
              onChanged: _onSearch,
              textInputAction: TextInputAction.search,
              decoration: InputDecoration(
                hintText: l.searchCustomersHint,
                prefixIcon: const Icon(Icons.search_rounded),
              ),
            ),
          ),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: Gaps.l),
            child: Row(
              children: [
                SelectButton(
                  label: l.filterAll,
                  selected: f.type == null && f.status == null && !f.outstandingOnly,
                  onPressed: () => _set(CustomerFilter(search: f.search)),
                ),
                const SizedBox(width: Gaps.s),
                SelectButton(
                  label: l.withBalance,
                  selected: f.outstandingOnly,
                  onPressed: () => _set(CustomerFilter(search: f.search, outstandingOnly: !f.outstandingOnly)),
                ),
                const SizedBox(width: Gaps.s),
                SelectButton(
                  label: l.customerRegistered,
                  selected: f.type == 'registered',
                  onPressed: () =>
                      _set(CustomerFilter(search: f.search, type: f.type == 'registered' ? null : 'registered')),
                ),
                const SizedBox(width: Gaps.s),
                SelectButton(
                  label: l.customerWalkIn,
                  selected: f.type == 'walk_in',
                  onPressed: () => _set(CustomerFilter(search: f.search, type: f.type == 'walk_in' ? null : 'walk_in')),
                ),
                const SizedBox(width: Gaps.s),
                SelectButton(
                  label: l.customerBlocked,
                  selected: f.status == 'blocked',
                  onPressed: () =>
                      _set(CustomerFilter(search: f.search, status: f.status == 'blocked' ? null : 'blocked')),
                ),
              ],
            ),
          ),
          if (customers.value?.staleSince != null) const StaleBanner(),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () async {
                ref.invalidate(customersProvider(_filter));
                await ref.read(customersProvider(_filter).future);
              },
              child: AsyncBody(
                value: customers,
                onRetry: () => ref.invalidate(customersProvider(_filter)),
                data: (page) {
                  if (page.items.isEmpty) {
                    return ListView(
                      children: [
                        const SizedBox(height: Gaps.xxl),
                        MessageView(
                          icon: Icons.people_outline_rounded,
                          title: f.isDefault ? l.customersEmpty : l.customersNoMatch,
                        ),
                      ],
                    );
                  }

                  return ListView.separated(
                    padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.l, 96),
                    itemCount: page.items.length + (page.hasMore ? 1 : 0),
                    separatorBuilder: (_, _) => const SizedBox(height: Gaps.s),
                    itemBuilder: (context, i) => i == page.items.length
                        ? LoadMoreFooter(
                            loading: page.loadingMore,
                            error: page.loadMoreError,
                            onLoadMore: () => ref.read(customersProvider(_filter).notifier).loadMore(),
                          )
                        : _CustomerTile(customer: page.items[i]),
                  );
                },
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _CustomerTile extends StatelessWidget {
  const _CustomerTile({required this.customer});

  final Customer customer;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final c = customer;

    return Card(
      child: ListTile(
        onTap: () => context.push(Routes.customer(c.id)),
        title: Text(c.name, maxLines: 2, overflow: TextOverflow.ellipsis),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('${UzPhone.format(c.phone)} · ${l.ordersCount(c.ordersCount)}'),
            if (c.outstanding > 0 || c.isBlocked)
              Padding(
                padding: const EdgeInsets.only(top: Gaps.xs),
                child: Wrap(
                  spacing: Gaps.s,
                  runSpacing: Gaps.xs,
                  children: [
                    if (c.outstanding > 0)
                      InfoPill(
                        icon: Icons.account_balance_wallet_outlined,
                        label: l.debt(context.money(c.outstanding)),
                        color: AppColors.attention,
                      ),
                    if (c.isBlocked)
                      InfoPill(icon: Icons.block_rounded, label: l.customerBlocked, color: context.colors.error),
                  ],
                ),
              ),
          ],
        ),
        trailing: const Icon(Icons.chevron_right_rounded),
      ),
    );
  }
}
