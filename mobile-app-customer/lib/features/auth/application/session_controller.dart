import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/analytics/analytics.dart';
import '../../../core/errors/api_exception.dart';
import '../../../core/providers.dart';
import '../../../core/storage/token_storage.dart';
import '../../notifications/application/notification_providers.dart';
import '../data/auth_models.dart';
import '../data/auth_repository.dart';

final authRepositoryProvider = Provider((ref) => AuthRepository(ref.watch(apiClientProvider)));

/// Who is signed in. [user] can be null when signed in offline with no cached user yet.
class Session {
  const Session.signedOut({this.expired = false}) : user = null, isSignedIn = false;

  const Session.signedIn(this.user) : isSignedIn = true, expired = false;

  final AppUser? user;
  final bool isSignedIn;

  /// The previous session ended with a 401 (token expired or revoked).
  final bool expired;
}

/// The session lifecycle (CUSTOMER_MOBILE_APP.md §8). OTP-ready: a
/// verification step would sit between credentials and [Session.signedIn].
class SessionController extends AsyncNotifier<Session> {
  static const _userCacheKey = 'user';

  @override
  Future<Session> build() async {
    final storage = ref.read(tokenStorageProvider);
    final stored = await storage.read();
    if (stored == null) return const Session.signedOut();
    if (stored.isExpired(DateTime.now())) {
      await _forget();

      return const Session.signedOut(expired: true);
    }
    ref.read(tokenHolderProvider).token = stored.token;

    try {
      final user = await ref.read(authRepositoryProvider).me();
      if (!user.isCustomer) {
        await _forget();

        return const Session.signedOut();
      }
      await ref.read(localStoreProvider).writeCache(_userCacheKey, user.toJson());

      return Session.signedIn(user);
    } on ApiException catch (e) {
      if (e.kind == ApiErrorKind.unauthorized || e.kind == ApiErrorKind.forbidden) {
        await _forget();

        return Session.signedOut(expired: e.kind == ApiErrorKind.unauthorized);
      }
      // Offline start: keep the (unexpired) session and the cached user.
      final cached = ref.read(localStoreProvider).readCache(_userCacheKey);

      return Session.signedIn(cached == null ? null : AppUser.fromJson(cached.value! as Map<String, dynamic>));
    }
  }

  /// Errors (401 wrong credentials, 403 suspended, 422, 429, network) are
  /// thrown to the form; the session state only changes on success.
  Future<void> signIn({required String login, required String password}) async {
    final result = await ref.read(authRepositoryProvider).login(login: login, password: password);
    await _adopt(result);
    ref.read(analyticsProvider).track(AnalyticsEvent.loginCompleted);
  }

  /// The code from the Telegram bot; also makes the account of a new number.
  Future<void> signInWithTelegram({required String request, required String code}) async {
    final result = await ref.read(authRepositoryProvider).verifyTelegramLogin(request: request, code: code);
    await _adopt(result);
    ref.read(analyticsProvider).track(AnalyticsEvent.loginCompleted);
  }

  Future<void> register({
    required String name,
    required String phone,
    String? email,
    required String password,
    required String passwordConfirmation,
  }) async {
    final result = await ref
        .read(authRepositoryProvider)
        .register(
          name: name,
          phone: phone,
          email: email,
          password: password,
          passwordConfirmation: passwordConfirmation,
        );
    await _adopt(result);
    ref.read(analyticsProvider).track(AnalyticsEvent.signUpCompleted);
  }

  Future<void> signOut() async {
    // Unregister this device while the session is still valid (D17).
    await ref.read(pushRegistrarProvider).stop();
    try {
      await ref.read(authRepositoryProvider).logout();
    } on ApiException {
      // Offline or already revoked: the local session ends anyway.
    }
    await _forget();
    state = const AsyncData(Session.signedOut());
  }

  /// Any 401 on an authenticated request.
  Future<void> onUnauthorized() async {
    if (state.value?.isSignedIn != true) return;
    await ref.read(pushRegistrarProvider).forget();
    await _forget();
    state = const AsyncData(Session.signedOut(expired: true));
  }

  Future<void> _adopt(AuthResult result) async {
    if (!result.user.isCustomer) {
      // Staff accounts belong to the organization app (Phase 9), a Super
      // Admin's to the admin panel: the token just issued is revoked and the
      // form says where the account belongs (Phase 16c).
      await _revoke(result.token);
      throw ApiException(
        ApiErrorKind.forbidden,
        code: result.user.isSuperAdmin ? ApiException.adminAccount : ApiException.staffAccount,
      );
    }
    await ref.read(tokenStorageProvider).write(StoredToken(result.token, result.expiresAt));
    ref.read(tokenHolderProvider).token = result.token;
    await ref.read(localStoreProvider).writeCache(_userCacheKey, result.user.toJson());
    state = AsyncData(Session.signedIn(result.user));
  }

  /// Ends a session this device never kept; best effort (offline, it expires on its own).
  Future<void> _revoke(String token) async {
    final holder = ref.read(tokenHolderProvider)..token = token;
    try {
      await ref.read(authRepositoryProvider).logout();
    } on ApiException {
      // The sign-in is refused either way.
    } finally {
      holder.token = null;
    }
  }

  Future<void> _forget() async {
    ref.read(tokenHolderProvider).token = null;
    await ref.read(tokenStorageProvider).clear();
    await ref.read(localStoreProvider).clearPersonalData();
  }
}

final sessionProvider = AsyncNotifierProvider<SessionController, Session>(SessionController.new);
