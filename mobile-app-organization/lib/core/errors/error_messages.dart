import 'package:carpet_mobile_core/errors/api_exception.dart';

import '../../l10n/app_localizations.dart';

/// Where an error happened, to pick the most helpful wording.
enum ErrorContext { general, signIn }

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
    if (error.code == 'no_credit') return ErrorMessage(l.errorNoCredit);
    if (error.code == 'refund_exceeds_credit') return ErrorMessage(l.errorRefundExceedsCredit, error.message);

    return switch (error.kind) {
      ApiErrorKind.network => ErrorMessage(l.errorNetwork),
      ApiErrorKind.timeout => ErrorMessage(l.errorTimeout),
      ApiErrorKind.unauthorized => ErrorMessage(
        context == ErrorContext.signIn ? l.invalidCredentials : l.sessionExpired,
      ),
      ApiErrorKind.forbidden => ErrorMessage(context == ErrorContext.signIn ? l.accountNoAccess : l.errorForbidden),
      ApiErrorKind.notFound => ErrorMessage(l.errorNotFound),
      ApiErrorKind.validation => ErrorMessage(l.errorValidation, error.fieldErrors.values.expand((e) => e).firstOrNull),
      ApiErrorKind.rule || ApiErrorKind.conflict => ErrorMessage(l.errorRule, error.message),
      ApiErrorKind.rateLimited => ErrorMessage(l.errorRateLimited),
      ApiErrorKind.server => ErrorMessage(l.errorServer),
      ApiErrorKind.unknown => ErrorMessage(l.errorUnknown),
    };
  }

  String get text => detail == null ? title : '$title\n$detail';
}
