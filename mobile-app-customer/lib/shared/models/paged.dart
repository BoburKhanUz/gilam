import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/network/api_page.dart';
import '../../core/storage/read_through.dart';

/// A growing list loaded page by page.
class Paged<T> {
  const Paged({
    required this.items,
    required this.page,
    required this.hasMore,
    this.staleSince,
    this.loadingMore = false,
    this.loadMoreError,
  });

  final List<T> items;
  final int page;
  final bool hasMore;

  /// Set when the first page came from the offline cache.
  final DateTime? staleSince;
  final bool loadingMore;
  final Object? loadMoreError;

  Paged<T> copyWith({List<T>? items, int? page, bool? hasMore, bool? loadingMore, Object? loadMoreError}) => Paged(
    items: items ?? this.items,
    page: page ?? this.page,
    hasMore: hasMore ?? this.hasMore,
    staleSince: staleSince,
    loadingMore: loadingMore ?? this.loadingMore,
    loadMoreError: loadMoreError,
  );

  static Paged<T> first<T>(Loaded<ApiPage<T>> loaded) =>
      Paged(items: loaded.value.items, page: 1, hasMore: loaded.value.hasMore, staleSince: loaded.staleSince);
}

/// Shared "load more" for paged notifiers.
mixin PagedLoading<T> on AsyncNotifier<Paged<T>> {
  Future<ApiPage<T>> fetchPage(int page);

  Future<void> loadMore() async {
    final current = state.value;
    if (current == null || !current.hasMore || current.loadingMore || current.staleSince != null) return;
    state = AsyncData(current.copyWith(loadingMore: true));
    try {
      final next = await fetchPage(current.page + 1);
      if (!ref.mounted) return;
      state = AsyncData(
        current.copyWith(items: [...current.items, ...next.items], page: next.currentPage, hasMore: next.hasMore),
      );
    } on Object catch (e) {
      if (!ref.mounted) return;
      state = AsyncData(current.copyWith(loadMoreError: e));
    }
  }
}
