import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:share_plus/share_plus.dart';

import '../../../core/providers.dart';
import '../../auth/application/session_controller.dart';
import '../data/subscription_models.dart';
import '../data/subscription_repository.dart';

final subscriptionRepositoryProvider = Provider<SubscriptionRepository>(
  (ref) => SubscriptionRepository(ref.watch(apiClientProvider)),
);

/// The factory's subscription screen data (never cached: it is short and
/// must be current).
final subscriptionOverviewProvider = FutureProvider.autoDispose<SubscriptionOverview>(
  (ref) => ref.watch(subscriptionRepositoryProvider).overview(),
);

/// From the context the app loaded after login (refreshed on resume).
final subscriptionSummaryProvider = Provider<SubscriptionSummary>((ref) => ref.watch(orgContextProvider).subscription);

/// Hands a downloaded file to the platform share sheet (a fake in tests).
typedef FileSharer = Future<void> Function(ApiDownload file);

final fileSharerProvider = Provider<FileSharer>(
  (ref) => (file) async {
    await SharePlus.instance.share(
      ShareParams(
        files: [XFile.fromData(file.bytes, mimeType: file.contentType, name: file.filename)],
        fileNameOverrides: [file.filename],
        subject: file.filename,
      ),
    );
  },
);
