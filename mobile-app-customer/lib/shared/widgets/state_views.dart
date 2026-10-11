import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/errors/api_exception.dart';
import '../../core/errors/error_messages.dart';
import '../../core/theme/app_theme.dart';
import 'context_ext.dart';

/// Loading → skeleton, error → message + retry, data → [data]. No blank screens.
class AsyncBody<T> extends StatelessWidget {
  const AsyncBody({
    super.key,
    required this.value,
    required this.data,
    required this.onRetry,
    this.loading,
    this.errorContext = ErrorContext.general,
  });

  final AsyncValue<T> value;
  final Widget Function(T data) data;
  final VoidCallback onRetry;
  final Widget? loading;
  final ErrorContext errorContext;

  @override
  Widget build(BuildContext context) => value.when(
    skipLoadingOnRefresh: true,
    data: data,
    loading: () => loading ?? const SkeletonList(),
    error: (error, _) => ErrorView(error: error, onRetry: onRetry, errorContext: errorContext),
  );
}

class ErrorView extends StatelessWidget {
  const ErrorView({super.key, required this.error, required this.onRetry, this.errorContext = ErrorContext.general});

  final Object error;
  final VoidCallback onRetry;
  final ErrorContext errorContext;

  @override
  Widget build(BuildContext context) {
    final message = ErrorMessage.of(context.l10n, error, context: errorContext);
    final e = error;
    final offline = e is ApiException && e.isOffline;

    return MessageView(
      icon: offline ? Icons.wifi_off_rounded : Icons.error_outline_rounded,
      title: message.title,
      message: message.detail,
      action: FilledButton.tonalIcon(
        onPressed: onRetry,
        icon: const Icon(Icons.refresh_rounded),
        label: Text(context.l10n.retry),
      ),
    );
  }
}

class MessageView extends StatelessWidget {
  const MessageView({super.key, required this.icon, required this.title, this.message, this.action});

  final IconData icon;
  final String title;
  final String? message;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Center(
    child: SingleChildScrollView(
      padding: const EdgeInsets.all(Gaps.xl),
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 360),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            // A quiet tile instead of a large coloured icon.
            Container(
              width: 64,
              height: 64,
              decoration: BoxDecoration(
                color: context.colors.surfaceContainerHigh,
                borderRadius: BorderRadius.circular(Radii.container),
              ),
              child: Icon(icon, size: 28, color: context.colors.onSurfaceVariant),
            ),
            const SizedBox(height: Gaps.l),
            Text(title, textAlign: TextAlign.center, style: context.theme.textTheme.titleMedium),
            if (message != null) ...[
              const SizedBox(height: Gaps.s),
              Text(
                message!,
                textAlign: TextAlign.center,
                style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
              ),
            ],
            if (action != null) ...[const SizedBox(height: Gaps.xl), action!],
          ],
        ),
      ),
    ),
  );
}

/// Grey placeholder blocks that gently pulse (static with reduced motion).
class SkeletonList extends StatelessWidget {
  const SkeletonList({super.key, this.count = 4, this.itemHeight = 88});

  final int count;
  final double itemHeight;

  @override
  Widget build(BuildContext context) => ListView.separated(
    padding: const EdgeInsets.all(Gaps.l),
    physics: const NeverScrollableScrollPhysics(),
    itemCount: count,
    separatorBuilder: (_, _) => const SizedBox(height: Gaps.m),
    itemBuilder: (_, _) => SkeletonBox(height: itemHeight),
  );
}

class SkeletonBox extends StatefulWidget {
  const SkeletonBox({super.key, required this.height, this.width});

  final double height;
  final double? width;

  @override
  State<SkeletonBox> createState() => _SkeletonBoxState();
}

class _SkeletonBoxState extends State<SkeletonBox> with SingleTickerProviderStateMixin {
  late final _controller = AnimationController(vsync: this, duration: const Duration(milliseconds: 900));

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (MediaQuery.disableAnimationsOf(context)) {
      _controller.stop();
    } else if (!_controller.isAnimating) {
      _controller.repeat(reverse: true);
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Semantics(
    label: context.l10n.estimateUpdating,
    child: FadeTransition(
      opacity: Tween(begin: 0.45, end: 1.0).animate(_controller),
      child: Container(
        height: widget.height,
        width: widget.width,
        decoration: BoxDecoration(
          color: context.colors.surfaceContainerHigh,
          borderRadius: BorderRadius.circular(Radii.container),
        ),
      ),
    ),
  );
}

/// Shown above data that came from the offline cache.
class StaleBanner extends StatelessWidget {
  const StaleBanner({super.key});

  @override
  Widget build(BuildContext context) => Material(
    color: context.colors.tertiaryContainer,
    child: Padding(
      padding: const EdgeInsets.symmetric(horizontal: Gaps.l, vertical: Gaps.m),
      child: Row(
        children: [
          Icon(Icons.cloud_off_rounded, size: 18, color: context.colors.onTertiaryContainer),
          const SizedBox(width: Gaps.m),
          Expanded(
            child: Text(
              context.l10n.offlineBanner,
              style: context.theme.textTheme.bodyMedium?.copyWith(
                color: context.colors.onTertiaryContainer,
                fontWeight: FontWeight.w500,
              ),
            ),
          ),
        ],
      ),
    ),
  );
}

/// "Load more" footer for paged lists.
class LoadMoreFooter extends StatelessWidget {
  const LoadMoreFooter({super.key, required this.loading, required this.error, required this.onLoadMore});

  final bool loading;
  final Object? error;
  final VoidCallback onLoadMore;

  @override
  Widget build(BuildContext context) {
    if (loading) {
      return const Padding(
        padding: EdgeInsets.all(Gaps.l),
        child: Center(child: SizedBox.square(dimension: 24, child: CircularProgressIndicator(strokeWidth: 2.5))),
      );
    }

    return Padding(
      padding: const EdgeInsets.all(Gaps.s),
      child: TextButton(
        onPressed: onLoadMore,
        child: Text(error == null ? context.l10n.seeAll : ErrorMessage.of(context.l10n, error!).title),
      ),
    );
  }
}
