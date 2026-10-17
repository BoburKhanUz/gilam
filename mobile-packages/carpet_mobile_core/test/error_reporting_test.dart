import 'package:carpet_mobile_core/config/app_config.dart';
import 'package:carpet_mobile_core/errors/error_reporting.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sentry_flutter/sentry_flutter.dart';

/// Phase 16c: crash and error reports to GlitchTip — errors only, nothing
/// personal from the Dart side, off without a DSN.
void main() {
  test('without a DSN the app simply runs and nothing is set up', () async {
    var ran = false;
    final config = AppConfig(environment: AppEnvironment.production, apiBaseUrl: _api, mapTileUrl: '');

    await ErrorReporting.run(config, () => ran = true);

    expect(ran, isTrue);
    expect(Sentry.isEnabled, isFalse);
  });

  test('errors only: no tracing, sessions, screenshots, replays or breadcrumbs', () {
    final options = SentryFlutterOptions();

    ErrorReporting.configure(options, dsn: 'https://abc@errors.example.uz/7', environment: 'staging');

    expect(options.dsn, 'https://abc@errors.example.uz/7');
    expect(options.environment, 'staging');
    expect(options.sendDefaultPii, isFalse);
    expect(options.attachScreenshot, isFalse);
    expect(options.tracesSampleRate, isNull);
    expect(options.enableAutoPerformanceTracing, isFalse);
    expect(options.enableUserInteractionTracing, isFalse);
    expect(options.enableAutoSessionTracking, isFalse);
    expect(options.sendClientReports, isFalse);
    expect(options.maxBreadcrumbs, 0);
    expect(options.enableAutoNativeBreadcrumbs, isFalse);
    expect(options.enableUserInteractionBreadcrumbs, isFalse);
    expect(options.enablePrintBreadcrumbs, isFalse);
    expect(options.replay.sessionSampleRate, 0);
    expect(options.replay.onErrorSampleRate, 0);
    expect(options.beforeBreadcrumb!(Breadcrumb(message: 'GET /customer/orders'), Hint()), isNull);
    expect(options.beforeSend, isNotNull);
    expect(options.enableNativeCrashHandling, isTrue, reason: 'native Android crashes are reported');
  });

  test('a report keeps the error and drops whatever names a person', () {
    final event = SentryEvent(
      exceptions: [
        SentryException(
          type: 'StateError',
          value: 'No order for aziz@example.uz (+998 90 111 22 33)',
          stackTrace: SentryStackTrace(frames: [SentryStackFrame(fileName: 'order_screen.dart', lineNo: 12)]),
        ),
      ],
      message: SentryMessage('Push token 9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08 refused'),
      user: SentryUser(id: 'install-1', email: 'aziz@example.uz'),
      request: SentryRequest(url: 'https://api.example.uz/api/v1/customer/orders?phone=998901112233'),
      breadcrumbs: [Breadcrumb(message: 'opened order 7')],
      // ignore: deprecated_member_use
      extra: {'phone': '+998901112233'},
      contexts: Contexts(
        device: SentryDevice(name: "Aziz's phone", model: 'Pixel 9'),
      )..['flutter_error_details'] = {'information': 'The relevant error-causing widget was: Text("Aziz Karimov")'},
    );

    final scrubbed = ErrorReporting.scrub(event, Hint());

    expect(scrubbed.exceptions!.single.type, 'StateError');
    expect(scrubbed.exceptions!.single.value, 'No order for [email] ([number])');
    expect(scrubbed.exceptions!.single.stackTrace!.frames.single.lineNo, 12);
    expect(scrubbed.message!.formatted, 'Push token [token] refused');
    expect(scrubbed.user, isNull);
    expect(scrubbed.request, isNull);
    expect(scrubbed.breadcrumbs, isNull);
    // ignore: deprecated_member_use
    expect(scrubbed.extra, isNull);
    expect(scrubbed.contexts.device!.name, isNull);
    expect(scrubbed.contexts.containsKey('flutter_error_details'), isFalse);
    expect(scrubbed.contexts.device!.model, 'Pixel 9', reason: 'technical context stays');
  });

  test("a FlutterError keeps its summary line, not the widgets' descriptions", () {
    final event = SentryEvent(
      exceptions: [
        SentryException(
          type: 'FlutterError',
          value: 'A RenderFlex overflowed by 42 pixels on the right.\nThe relevant error-causing widget was:\n  Text("Aziz Karimov")',
        ),
      ],
    );

    expect(
      ErrorReporting.scrub(event, Hint()).exceptions!.single.value,
      'A RenderFlex overflowed by 42 pixels on the right.',
    );
  });

  test('messages lose e-mails, numbers, tokens and URL queries, like the API reports', () {
    const cases = {
      'No account for aziz.karimov@mail.example.uz.': 'No account for [email].',
      'Push to +998 (90) 111-22-33 failed': 'Push to [number] failed',
      'Order 123456 failed with 500': 'Order 123456 failed with 500',
      'Header was Bearer 12|AbCdEfGhIjKlMnOpQrStUvWxYz0123456789abcd, refused': 'Header was Bearer [token], refused',
      'Key AbCdEfGhIjKlMnOpQrStUvWxYzAbCdEfGh rejected': 'Key [token] rejected',
      'Column two_factor_recovery_codes_generated_at missing': 'Column two_factor_recovery_codes_generated_at missing',
      'GET https://api.example.uz/api/v1/customer/orders?phone=%2B998901112233 failed':
          'GET https://api.example.uz/api/v1/customer/orders?[query] failed',
      'POST https://api.telegram.org/bot123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw/sendMessage':
          'POST https://api.telegram.org/bot[token]/sendMessage',
    };
    cases.forEach((message, expected) => expect(ErrorReporting.scrubMessage(message), expected, reason: message));
    expect(ErrorReporting.scrubMessage('ab ' * 1000), hasLength(1000));
  });
}

final _api = Uri.parse('https://api.example.uz/api/v1');
