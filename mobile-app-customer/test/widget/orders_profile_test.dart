import 'package:carpet_customer/core/errors/api_exception.dart';
import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/core/theme/app_theme.dart';
import 'package:carpet_customer/features/orders/data/order_models.dart';
import 'package:carpet_customer/features/orders/presentation/final_price_card.dart';
import 'package:carpet_customer/features/orders/presentation/order_card.dart';
import 'package:carpet_customer/features/profile/presentation/avatar_sheet.dart';
import 'package:carpet_customer/shared/widgets/badges.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// Phase 3: the Orders and Profile redesign keeps the server-driven
/// meaning visible (awaiting accent, estimated vs final price), follows the
/// dark theme, and groups Profile without adding or losing rows.
void main() {
  Future<void> go(WidgetTester tester, String location) async {
    ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider).go(location);
    await tester.pumpAndSettle();
  }

  OrderSummary summary(String number) => OrderSummary.fromJson(
    ((fixture('orders_open')['data'] as Map<String, dynamic>)['items'] as List<dynamic>)
        .cast<Map<String, dynamic>>()
        .firstWhere((o) => o['order_number'] == number),
  );

  testWidgets('order card: the amber edge appears only while the final price awaits confirmation', (tester) async {
    await pumpLocalized(tester, OrderCard(order: summary('GW-2026-000006'), onTap: () {}));
    expect(find.byKey(const Key('order-card-awaiting')), findsOneWidget);
    expect(find.text('Narxni tasdiqlang'), findsOneWidget);

    await pumpLocalized(tester, OrderCard(order: summary('GW-2026-000008'), onTap: () {}));
    expect(find.byKey(const Key('order-card-awaiting')), findsNothing);
  });

  testWidgets('order detail header names the price the server gives: estimated before, final after', (tester) async {
    await pumpApp(tester);

    await go(tester, Routes.order(2)); // pending: no final totals yet
    expect(tester.widget<Text>(find.byKey(const Key('order-price-label'))).data, 'Taxminiy narx');

    await go(tester, Routes.order(8)); // measured and priced
    expect(tester.widget<Text>(find.byKey(const Key('order-price-label'))).data, 'Yakuniy narx');
  });

  testWidgets('dark theme: orders, the final-price panel and Profile render with the dark status colours', (
    tester,
  ) async {
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.dark;
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);
    await pumpApp(tester, size: const Size(880, 1760));

    for (final location in [Routes.orders, Routes.order(6), Routes.profile]) {
      await go(tester, location);
      expect(tester.takeException(), isNull, reason: location);
      if (location == Routes.order(6)) {
        final pill = tester.widget<Pill>(find.descendant(of: find.byType(FinalPriceCard), matching: find.byType(Pill)));
        expect(pill.background, StatusColors.dark.attentionContainer);
      }
    }
  });

  testWidgets('Profile: Hisob and Ilova groups in order, logout last and still confirmed', (tester) async {
    final backend = FakeBackend.withFixtures();
    await pumpApp(tester, backend: backend);
    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();

    final order = [
      'Hisob',
      'Profilni tahrirlash',
      'Manzillar',
      'Parolni oʻzgartirish',
      'Ilova',
      'Bildirishnomalar',
      'Til',
      'Maxfiylik',
      'Chiqish',
    ];
    var previousY = -1.0;
    for (final text in order) {
      final y = tester.getTopLeft(find.text(text)).dy;
      expect(y, greaterThan(previousY), reason: '$text comes after the previous row');
      previousY = y;
    }

    await tester.scrollUntilVisible(find.text('Chiqish'), 200);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Chiqish'));
    await tester.pumpAndSettle();
    expect(find.byType(AlertDialog), findsOneWidget, reason: 'logout asks first');
    await tester.tap(find.widgetWithText(TextButton, 'Bekor qilish'));
    await tester.pumpAndSettle();
    expect(backend.sent('POST auth/logout'), isEmpty);
  });

  testWidgets('avatar errors: the server message for the photo, else safe app wording, never raw exceptions', (
    tester,
  ) async {
    late BuildContext context;
    await pumpLocalized(
      tester,
      Builder(
        builder: (c) {
          context = c;
          return const SizedBox.shrink();
        },
      ),
    );
    final l = l10n('uz');

    expect(
      avatarErrorText(
        context,
        const ApiException(
          ApiErrorKind.validation,
          fieldErrors: {
            'avatar': ['Rasm hajmi 2 MB dan oshmasin.'],
          },
        ),
      ),
      'Rasm hajmi 2 MB dan oshmasin.',
    );
    expect(
      avatarErrorText(context, const ApiException(ApiErrorKind.unavailable, code: ApiException.storageUnavailable)),
      l.errorStorageUnavailable,
    );
    expect(avatarErrorText(context, const ApiException(ApiErrorKind.network)), l.errorNetwork);
    final internal = avatarErrorText(context, StateError('NullPointer at AvatarUploader._send:42'));
    expect(internal, l.errorUnknown);
    expect(internal, isNot(contains('NullPointer')));
  });
}
