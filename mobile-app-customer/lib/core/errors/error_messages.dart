import '../../l10n/app_localizations.dart';
import 'api_exception.dart';

/// Where an error happened, to pick the most helpful wording.
enum ErrorContext { general, factory, placeOrder, signIn }

/// A user-facing message for any error (CUSTOMER_MOBILE_APP.md §20). The
/// server's own text is added as secondary detail for rule refusals so a
/// meaningful backend message is never hidden.
class ErrorMessage {
  const ErrorMessage(this.title, [this.detail]);

  final String title;
  final String? detail;

  static ErrorMessage of(AppLocalizations l, Object error, {ErrorContext context = ErrorContext.general}) {
    if (error is! ApiException) return ErrorMessage(l.errorUnknown);

    if (error.code == ApiException.customerBlocked) return ErrorMessage(l.errorCustomerBlocked);
    if (error.code == ApiException.factoryNotAcceptingOrders) return ErrorMessage(l.errorFactoryUnavailable);
    if (error.code == ApiException.districtNotOpen) return ErrorMessage(l.errorDistrictNotOpen);
    if (error.code == ApiException.districtNotServed) return ErrorMessage(l.errorDistrictNotServed);
    if (error.code == ApiException.districtRequired) return ErrorMessage(l.errorDistrictRequired);
    if (error.code == ApiException.orderAlreadyReviewed) return ErrorMessage(l.errorAlreadyReviewed);
    if (error.code == ApiException.idempotencyInProgress) return ErrorMessage(l.errorStillProcessing);
    if (error.code == ApiException.adminAccount) return ErrorMessage(l.accountForAdminPanel);
    if (error.code == ApiException.smsLoginExpired) return ErrorMessage(l.smsExpired);
    if (error.code == ApiException.smsLoginUnavailable) return ErrorMessage(l.smsUnavailable);
    if (error.code == ApiException.telegramLoginExpired) return ErrorMessage(l.telegramExpired);
    if (error.code == ApiException.telegramLoginUnavailable) return ErrorMessage(l.telegramUnavailable);
    if (error.code == ApiException.staffAccount) return ErrorMessage(l.accountForOrganizationApp);

    return switch (error.kind) {
      ApiErrorKind.network => ErrorMessage(l.errorNetwork),
      // Order placement is idempotent (Phase 15): retrying cannot create a duplicate.
      ApiErrorKind.timeout => ErrorMessage(
        context == ErrorContext.placeOrder ? l.errorTimeoutSafeRetry : l.errorTimeout,
      ),
      ApiErrorKind.unauthorized => ErrorMessage(l.sessionExpired),
      ApiErrorKind.forbidden => ErrorMessage(context == ErrorContext.signIn ? l.accountSuspended : l.errorForbidden),
      ApiErrorKind.notFound => ErrorMessage(
        context == ErrorContext.factory || context == ErrorContext.placeOrder
            ? l.errorFactoryUnavailable
            : l.errorNotFound,
      ),
      ApiErrorKind.validation => ErrorMessage(l.errorValidation),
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
}
