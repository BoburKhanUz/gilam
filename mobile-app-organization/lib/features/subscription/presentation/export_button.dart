import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/errors/error_messages.dart';
import '../../../shared/widgets/context_ext.dart';
import '../application/subscription_providers.dart';
import '../data/subscription_models.dart';
import '../data/subscription_repository.dart';

/// "Share Excel file" in an app bar: downloads the server's export of what the
/// screen shows (same filters) and opens the share sheet. Shown only when
/// the plan includes exports; the server checks permission and plan again.
class ExportButton extends ConsumerStatefulWidget {
  const ExportButton({super.key, required this.kind, required this.query});

  final ExportKind kind;
  final Map<String, dynamic> Function() query;

  @override
  ConsumerState<ExportButton> createState() => _ExportButtonState();
}

class _ExportButtonState extends ConsumerState<ExportButton> {
  var _busy = false;

  Future<void> _export() async {
    setState(() => _busy = true);
    final l = context.l10n;
    final messenger = ScaffoldMessenger.of(context);
    try {
      final file = await ref.read(subscriptionRepositoryProvider).export(widget.kind, widget.query());
      await ref.read(fileSharerProvider)(file);
    } on Object catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(ErrorMessage.of(l, e).text)));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!ref.watch(subscriptionSummaryProvider).allows(PlanFeature.exports)) return const SizedBox.shrink();

    return IconButton(
      key: Key('export-${widget.kind.path}'),
      tooltip: context.l10n.shareExcel,
      onPressed: _busy ? null : _export,
      icon: _busy
          ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2))
          : const Icon(Icons.ios_share_rounded),
    );
  }
}
