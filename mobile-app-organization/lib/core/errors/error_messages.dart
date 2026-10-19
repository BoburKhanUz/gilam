import 'package:carpet_mobile_core/errors/api_exception.dart';

import '../../l10n/app_localizations.dart';

/// Where an error happened, to pick the most helpful wording.
enum ErrorContext {
  general,
  signIn,

  /// A write the server deduplicates (manual order, payment; Phase 15):
  /// a timeout says retrying is safe.
  idempotentWrite,
}

/// A user-facing message for any error (ORGANIZATION_MOBILE_APP.md §6). A
/// 403 always reads "no permission" and nothing changes locally; the
/// server's own text is added as secondary detail for rule refusals so a
/// meaningful backend message (e.g. "The payment exceeds the remaining
/// amount") is never hidden.
class ErrorMessage {
  const ErrorMessage(this.title, [this.detail]);

  final String title;
  final String? detail;

  static ErrorMessage of(AppLocalizations l, Object error, {ErrorContext context = ErrorContext.general}) {
    if (error is! ApiException) return ErrorMessage(l.errorUnknown);

    if (error.code == ApiException.customerBlocked) return ErrorMessage(l.errorCustomerBlocked);
    if (error.code == ApiException.idempotencyInProgress) return ErrorMessage(l.errorStillProcessing);
    if (error.code == ApiException.twoFactorChallenge) return ErrorMessage(l.accountForAdminPanel);
    if (error.code == ApiException.factorySuspended) return ErrorMessage(l.factorySuspended);
    if (error.code == 'no_credit') return ErrorMessage(l.errorNoCredit);
    if (error.code == 'refund_exceeds_credit') return ErrorMessage(l.errorRefundExceedsCredit, error.message);
    // Phase 11: subscription refusals (SUBSCRIPTION_SAAS.md §9).
    if (error.code == ApiException.subscriptionReadOnly) return ErrorMessage(l.errorReadOnly);
    if (error.code == ApiException.featureNotInPlan) {
      return ErrorMessage(l.featureUnavailable, featureUnavailableText(l, error.details['feature']));
    }
    if (error.code == ApiException.planLimitReached && error.details['allowed'] is int) {
      return ErrorMessage(l.errorPlanLimit(error.details['allowed']! as int));
    }

    return switch (error.kind) {
      ApiErrorKind.network => ErrorMessage(l.errorNetwork),
      ApiErrorKind.timeout => ErrorMessage(
        context == ErrorContext.idempotentWrite ? l.errorTimeoutSafeRetry : l.errorTimeout,
      ),
      ApiErrorKind.unauthorized => ErrorMessage(
        context == ErrorContext.signIn ? l.invalidCredentials : l.sessionExpired,
      ),
      ApiErrorKind.forbidden => ErrorMessage(context == ErrorContext.signIn ? l.accountNoAccess : l.errorForbidden),
      ApiErrorKind.notFound => ErrorMessage(l.errorNotFound),
      ApiErrorKind.validation => ErrorMessage(l.errorValidation, error.fieldErrors.values.expand((e) => e).firstOrNull),
      ApiErrorKind.rule || ApiErrorKind.conflict => ErrorMessage(l.errorRule, error.message),
      ApiErrorKind.rateLimited => ErrorMessage(l.errorRateLimited),
      ApiErrorKind.unavailable => ErrorMessage(
        error.code == ApiException.storageUnavailable ? l.errorStorageUnavailable : l.errorServiceUnavailable,
      ),
      ApiErrorKind.server => ErrorMessage(l.errorServer),
      ApiErrorKind.unknown => ErrorMessage(l.errorUnknown),
    };
  }

  String get text => detail == null ? title : '$title\n$detail';

  /// Why a plan feature is missing, in the user's words.
  static String? featureUnavailableText(AppLocalizations l, Object? feature) => switch (feature) {
    'analytics' => l.featureUnavailableAnalytics,
    'advanced_reports' => l.featureUnavailableAdvanced,
    'exports' => l.featureUnavailableExports,
    _ => null,
  };

  /// A refusal no retry can fix: the plan or the subscription decides.
  static bool isSubscriptionRefusal(Object error) =>
      error is ApiException &&
      (error.code == ApiException.featureNotInPlan || error.code == ApiException.subscriptionReadOnly);
}
