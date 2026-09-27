/// A page of `data.items` + `meta.pagination` (docs/api/README.md).
class ApiPage<T> {
  const ApiPage({
    required this.items,
    required this.currentPage,
    required this.lastPage,
    required this.total,
    this.extra = const {},
  });

  final List<T> items;
  final int currentPage;
  final int lastPage;
  final int total;

  /// Other keys of `data` next to `items` (e.g. the payments journal's `totals`).
  final Map<String, dynamic> extra;

  bool get hasMore => currentPage < lastPage;

  static ApiPage<T> parse<T>(Map<String, dynamic> body, T Function(Map<String, dynamic>) item) {
    final data = body['data'] as Map<String, dynamic>;
    final pagination = (body['meta'] as Map<String, dynamic>)['pagination'] as Map<String, dynamic>;

    return ApiPage(
      items: (data['items'] as List<dynamic>).map((e) => item(e as Map<String, dynamic>)).toList(),
      currentPage: pagination['current_page'] as int,
      lastPage: pagination['last_page'] as int,
      total: pagination['total'] as int,
      extra: Map.of(data)..remove('items'),
    );
  }
}
