import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:sentry_flutter/sentry_flutter.dart';

import '../config/app_config.dart';

/// Crash and error reports to the self-hosted GlitchTip (Phase 16c,
/// decision Q7; docs/architecture/PHASE_16C_COMPLETION.md §1.4) through
/// the official Sentry SDK: Dart errors, Flutter framework errors and
/// native Android crashes. Off without `--dart-define=ERROR_DSN`.
///
/// Errors only — no tracing, sessions, screenshots, view hierarchy (off by
/// default) or breadcrumbs — and nothing personal from Dart: no user, no
/// request, no device name, no widget descriptions, scrubbed messages
/// ([scrub]). Native crashes are reported
/// by the Android SDK itself with its technical device data and its own
/// random installation id (docs/mobile/RELEASE_CHECKLIST.md, Data safety).
abstract final class ErrorReporting {
  static const _maxMessageLength = 1000;

  /// Runs [app] with error reporting when the build has a DSN; otherwise just runs it.
  static Future<void> run(AppConfig config, FutureOr<void> Function() app) async {
    final dsn = config.errorDsn;
    if (dsn == null) {
      await app();

      return;
    }
    await SentryFlutter.init(
      (options) => configure(options, dsn: dsn, environment: config.environment.name),
      appRunner: app,
    );
  }

  @visibleForTesting
  static void configure(SentryFlutterOptions options, {required String dsn, required String environment}) {
    options
      ..dsn = dsn
      ..environment = environment
      ..sendDefaultPii = false
      ..attachScreenshot = false
      ..tracesSampleRate = null
      ..enableAutoPerformanceTracing = false
      ..enableUserInteractionTracing = false
      ..enableFramesTracking = false
      ..enableAutoSessionTracking = false
      ..enableMetrics = false
      ..enableLogs = false
      ..sendClientReports = false
      ..maxBreadcrumbs = 0
      ..enableAutoNativeBreadcrumbs = false
      ..enableUserInteractionBreadcrumbs = false
      ..enablePrintBreadcrumbs = false
      ..beforeBreadcrumb = _noBreadcrumb
      ..beforeSend = scrub;
    options.replay
      ..sessionSampleRate = 0
      ..onErrorSampleRate = 0;
  }

  static Breadcrumb? _noBreadcrumb(Breadcrumb? breadcrumb, Hint hint) => null;

  /// Sentry `beforeSend` for Dart events: keeps the error, its stack trace
  /// and the technical context; drops whatever names a person.
  @visibleForTesting
  static SentryEvent scrub(SentryEvent event, Hint hint) {
    for (final exception in event.exceptions ?? const <SentryException>[]) {
      final value = exception.value;
      if (value == null) continue;
      // A FlutterError's details describe widgets, with their texts: its
      // summary line is kept.
      exception.value = scrubMessage(exception.type == 'FlutterError' ? value.split('\n').first : value);
    }
    final message = event.message;
    if (message != null) {
      event.message = SentryMessage(scrubMessage(message.formatted));
    }
    event
      ..user = null
      ..request = null
      ..breadcrumbs = null
      // Native scope extras are merged into Dart events.
      // ignore: deprecated_member_use
      ..extra = null;
    event.contexts
      ..remove('flutter_error_details')
      ..device?.name = null;

    return event;
  }

  // The same rules as the API's ErrorReportScrubber (backend).
  static final _rules = <(RegExp, String Function(Match))>[
    (RegExp(r'''\bBearer\s+[^\s,;"']+''', caseSensitive: false), (_) => 'Bearer [token]'),
    (RegExp(r'''(https?://[^\s?#"'<>]+)[?#][^\s"'<>]*''', caseSensitive: false), (m) => '${m[1]}?[query]'),
    (RegExp(r'(api\.telegram\.org/bot)[^/\s]+', caseSensitive: false), (m) => '${m[1]}[token]'),
    (RegExp(r'[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}', caseSensitive: false), (_) => '[email]'),
    // Tokens, keys and hashes: long runs with a digit or both cases.
    (RegExp(r'(?<![\w-])(?=[\w-]*\d)[\w-]{32,}(?![\w-])'), (_) => '[token]'),
    (RegExp(r'(?<![\w-])(?=[\w-]*[A-Z])(?=[\w-]*[a-z])[\w-]{32,}(?![\w-])'), (_) => '[token]'),
    // Phone numbers and any other run of seven or more digits.
    (RegExp(r'\+?\d(?:[\s().-]*\d){6,}'), (_) => '[number]'),
  ];

  /// A message without personal data or secrets.
  static String scrubMessage(String message) {
    final scrubbed = _rules.fold(message, (text, rule) => text.replaceAllMapped(rule.$1, rule.$2));

    return scrubbed.length > _maxMessageLength ? scrubbed.substring(0, _maxMessageLength) : scrubbed;
  }
}
