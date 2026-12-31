import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/auth_models.dart';
import 'session_controller.dart';

/// A code on its way to [phone].
class SmsSignIn {
  const SmsSignIn({required this.phone, required this.request, required this.resendAt});

  final String phone;

  /// This app's secret for the sign-in — never shown or logged.
  final String request;

  /// The server sends nothing to the same phone before this moment.
  final DateTime resendAt;

  Duration resendIn(DateTime now) => resendAt.isAfter(now) ? resendAt.difference(now) : Duration.zero;
}

/// The SMS sign-in in progress; the phone and the code screens share it
/// (docs/architecture/SMS_LOGIN.md).
class SmsSignInController extends Notifier<SmsSignIn?> {
  @override
  SmsSignIn? build() => null;

  /// Sends a code to [phone] (E.164). Going back and asking for the same
  /// phone again keeps the code that is already on its way.
  Future<void> start(String phone, {required String locale}) async {
    final current = state;
    if (current != null && current.phone == phone && current.resendIn(DateTime.now()) > Duration.zero) return;
    final SmsLogin login = await ref.read(authRepositoryProvider).startSmsLogin(phone: phone, locale: locale);
    // Counted on this phone's clock from the answer, whatever that clock says.
    state = SmsSignIn(
      phone: phone,
      request: login.request,
      resendAt: DateTime.now().add(Duration(seconds: login.resendIn)),
    );
  }

  Future<void> verify(String code) async {
    final current = state;
    if (current == null) return;
    await ref.read(sessionProvider.notifier).signInWithSms(request: current.request, code: code);
    state = null;
  }
}

final smsSignInProvider = NotifierProvider<SmsSignInController, SmsSignIn?>(SmsSignInController.new);
