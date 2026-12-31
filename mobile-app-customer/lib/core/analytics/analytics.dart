import 'dart:developer' as developer;

/// Product analytics events (CUSTOMER_MOBILE_APP.md §22). Parameters are
/// ids, counts and enums only — never names, phones, addresses, amounts or
/// free text. No provider is connected in Phase 8.
enum AnalyticsEvent {
  appOpened('app_opened'),
  signUpCompleted('sign_up_completed'),
  loginCompleted('login_completed'),
  factoryViewed('factory_viewed'),
  estimateRequested('estimate_requested'),
  orderStarted('order_started'),
  orderCreated('order_created'),
  orderCancelled('order_cancelled'),
  finalPriceViewed('final_price_viewed'),
  finalPriceConfirmed('final_price_confirmed'),
  finalPriceDeclined('final_price_declined'),
  orderReviewed('order_reviewed'),
  addressCreated('address_created'),
  languageChanged('language_changed');

  const AnalyticsEvent(this.wireName);

  final String wireName;
}

abstract class AnalyticsSink {
  void track(AnalyticsEvent event, [Map<String, Object> parameters = const {}]);
}

class NoopAnalytics implements AnalyticsSink {
  const NoopAnalytics();

  @override
  void track(AnalyticsEvent event, [Map<String, Object> parameters = const {}]) {}
}

/// Development only: event names to the debug log.
class DebugAnalytics implements AnalyticsSink {
  const DebugAnalytics();

  @override
  void track(AnalyticsEvent event, [Map<String, Object> parameters = const {}]) =>
      developer.log('${event.wireName} $parameters', name: 'analytics');
}

/// Records events in memory (tests).
class RecordingAnalytics implements AnalyticsSink {
  final events = <(AnalyticsEvent, Map<String, Object>)>[];

  @override
  void track(AnalyticsEvent event, [Map<String, Object> parameters = const {}]) => events.add((event, parameters));
}
