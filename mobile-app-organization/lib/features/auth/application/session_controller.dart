import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:carpet_mobile_core/storage/token_storage.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../../notifications/data/notifications.dart';
import '../data/auth_models.dart';
import '../data/auth_repository.dart';

final authRepositoryProvider = Provider((ref) => AuthRepository(ref.watch(apiClientProvider)));

/// Why the last session ended (shown on the sign-in screen).
enum SignOutReason { none, expired, noAccess, factorySuspended }

/// A 403 on the organization context: the factory suspended (only the
/// platform can lift it) or no active membership.
SignOutReason _refusal(ApiException e) =>
    e.code == ApiException.factorySuspended ? SignOutReason.factorySuspended : SignOutReason.noAccess;

/// Who is signed in and for which factory.
class Session {
  const Session.signedOut({this.reason = SignOutReason.none}) : user = null, context = null;

  const Session.signedIn(AppUser this.user, OrgContext this.context) : reason = SignOutReason.none;

  final AppUser? user;
  final OrgContext? context;
  final SignOutReason reason;

  bool get isSignedIn => user != null && context != null;
}

/// The session lifecycle (ORGANIZATION_MOBILE_APP.md §6): secure token,
/// restore on start (offline: the cached user + context, read-only), 401 →
/// sign-out, and a context refresh when the app returns to the foreground so
/// changed permissions apply without signing in again.
class SessionController extends AsyncNotifier<Session> {
  static const _sessionCacheKey = 'session';

  @override
  Future<Session> build() async {
    final stored = await ref.read(tokenStorageProvider).read();
    if (stored == null) return const Session.signedOut();
    if (stored.isExpired(DateTime.now())) {
      await _forget();

      return const Session.signedOut(reason: SignOutReason.expired);
    }
    ref.read(tokenHolderProvider).token = stored.token;

    try {
      return await _load();
    } on ApiException catch (e) {
      if (e.kind == ApiErrorKind.unauthorized || e.kind == ApiErrorKind.forbidden) {
        await _forget();

        return Session.signedOut(reason: e.kind == ApiErrorKind.unauthorized ? SignOutReason.expired : _refusal(e));
      }
      if (!e.isOffline) rethrow;
      // Offline start: keep the (unexpired) session with the cached identity.
      final cached = ref.read(localStoreProvider).readCache(_sessionCacheKey)?.value;
      if (cached is! Map) rethrow;
      final json = Map<String, dynamic>.from(cached);

      return Session.signedIn(
        AppUser.fromJson(Map<String, dynamic>.from(json['user'] as Map)),
        OrgContext.fromJson(Map<String, dynamic>.from(json['context'] as Map)),
      );
    }
  }

  /// Errors (401 wrong credentials, 403 suspended / not staff / no active
  /// membership, 422, 429, network) are thrown to the form; the session only
  /// changes on success.
  Future<void> signIn({required String login, required String password}) async {
    final result = await ref.read(authRepositoryProvider).login(login: login, password: password);
    ref.read(tokenHolderProvider).token = result.token;
    try {
      if (!result.user.isStaff) throw const ApiException(ApiErrorKind.forbidden);
      final context = await ref.read(authRepositoryProvider).context();
      await ref.read(tokenStorageProvider).write(StoredToken(result.token, result.expiresAt));
      await _remember(result.user, context);
      state = AsyncData(Session.signedIn(result.user, context));
    } on Object {
      // Not a staff member with an active membership: drop the new token.
      try {
        await ref.read(authRepositoryProvider).logout();
      } on ApiException {
        // best effort
      }
      ref.read(tokenHolderProvider).token = null;
      rethrow;
    }
  }

  /// Reloads the permissions (foreground, pull-to-refresh on home). Offline
  /// keeps the current session; losing the membership signs out.
  Future<void> refreshContext() async {
    final current = state.value;
    if (current == null || !current.isSignedIn) return;
    try {
      final context = await ref.read(authRepositoryProvider).context();
      await _remember(current.user!, context);
      state = AsyncData(Session.signedIn(current.user!, context));
    } on ApiException catch (e) {
      if (e.kind == ApiErrorKind.forbidden) {
        await _forget();
        state = AsyncData(Session.signedOut(reason: _refusal(e)));
      }
    }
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
    state = const AsyncData(Session.signedOut(reason: SignOutReason.expired));
  }

  Future<Session> _load() async {
    final repository = ref.read(authRepositoryProvider);
    final user = await repository.me();
    if (!user.isStaff) throw const ApiException(ApiErrorKind.forbidden);
    final context = await repository.context();
    await _remember(user, context);

    return Session.signedIn(user, context);
  }

  Future<void> _remember(AppUser user, OrgContext context) =>
      ref.read(localStoreProvider).writeCache(_sessionCacheKey, {'user': user.toJson(), 'context': context.toJson()});

  Future<void> _forget() async {
    ref.read(tokenHolderProvider).token = null;
    await ref.read(tokenStorageProvider).clear();
    await ref.read(localStoreProvider).clearPersonalData();
  }
}

final sessionProvider = AsyncNotifierProvider<SessionController, Session>(SessionController.new);

/// The signed-in member's context; no permissions while signing out.
final orgContextProvider = Provider<OrgContext>((ref) => ref.watch(sessionProvider).value?.context ?? OrgContext.none);
