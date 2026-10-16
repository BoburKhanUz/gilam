import 'dart:async';

import 'package:carpet_customer/core/routing/app_router.dart';
import 'package:carpet_customer/features/factories/presentation/factory_detail_screen.dart';
import 'package:carpet_customer/features/home/presentation/home_screen.dart';
import 'package:carpet_customer/features/orders/presentation/new_order_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import '../support/test_app.dart';

/// Phase 4c (Q1): leaving the order wizard never silently drops what was
/// entered; system back walks the steps before it leaves.
void main() {
  GoRouter routerOf(WidgetTester tester) =>
      ProviderScope.containerOf(tester.element(find.byType(Scaffold).first)).read(routerProvider);

  Future<void> settleEstimate(WidgetTester tester) async {
    for (var i = 0; i < 4; i++) {
      await tester.pump(const Duration(milliseconds: 300));
    }
    await tester.pumpAndSettle();
  }

  Future<void> addCarpet(WidgetTester tester) async {
    await tester.tap(find.byKey(const Key('add-service-1')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('length-1')), '3');
    await tester.enterText(find.byKey(const Key('width-1')), '2');
    await settleEstimate(tester);
  }

  Future<void> systemBack(WidgetTester tester) async {
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
  }

  testWidgets('nothing entered yet: close leaves at once, without asking', (tester) async {
    await pumpApp(tester);
    routerOf(tester).go(Routes.newOrder(1));
    await tester.pumpAndSettle();

    await tester.tap(find.byTooltip('Buyurtmani yopish'));
    await tester.pumpAndSettle();
    expect(find.byType(AlertDialog), findsNothing);
    expect(find.byType(FactoryDetailScreen), findsOneWidget, reason: 'opened by link: back to the company');
  });

  testWidgets('close with a carpet entered asks; Qolish keeps everything, Chiqish leaves', (tester) async {
    await pumpApp(tester);
    routerOf(tester).go(Routes.newOrder(1));
    await tester.pumpAndSettle();
    await addCarpet(tester);

    await tester.tap(find.byTooltip('Buyurtmani yopish'));
    await tester.pumpAndSettle();
    expect(find.text('Buyurtmadan chiqasizmi?'), findsOneWidget);

    await tester.tap(find.widgetWithText(TextButton, 'Qolish'));
    await tester.pumpAndSettle();
    expect(find.byType(NewOrderScreen), findsOneWidget);
    expect(
      tester.widget<TextField>(find.byKey(const Key('length-1'))).controller!.text,
      '3',
      reason: 'the entered sizes are still there',
    );

    await tester.tap(find.byTooltip('Buyurtmani yopish'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Chiqish'));
    await tester.pumpAndSettle();
    expect(find.byType(NewOrderScreen), findsNothing);
    expect(find.byType(FactoryDetailScreen), findsOneWidget);
  });

  testWidgets('system back goes one step back, then asks before leaving from the first step', (tester) async {
    await pumpApp(tester);
    expect(find.byType(HomeScreen), findsOneWidget);
    unawaited(routerOf(tester).push(Routes.newOrder(1)));
    await tester.pumpAndSettle();
    await addCarpet(tester);

    await tester.tap(find.byKey(const Key('wizard-next')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('wizard-next')));
    await tester.pumpAndSettle();
    expect(find.text('Taxminiy hisob'), findsOneWidget, reason: 'on the review step');

    await systemBack(tester);
    expect(find.byKey(const Key('delivery-switch')), findsOneWidget, reason: 'back to step 2');
    expect(find.byType(AlertDialog), findsNothing);

    await systemBack(tester);
    expect(find.byKey(const Key('length-1')), findsOneWidget, reason: 'back to step 1');

    await systemBack(tester);
    expect(find.text('Buyurtmadan chiqasizmi?'), findsOneWidget);
    await tester.tap(find.widgetWithText(FilledButton, 'Chiqish'));
    await tester.pumpAndSettle();
    expect(find.byType(NewOrderScreen), findsNothing);
    expect(find.byType(HomeScreen), findsOneWidget, reason: 'pushed from Home: back to Home');
  });

  testWidgets('the step header names the step and keeps its screen-reader summary', (tester) async {
    final semantics = tester.ensureSemantics();
    await pumpApp(tester);
    routerOf(tester).go(Routes.newOrder(1));
    await tester.pumpAndSettle();

    expect(find.text('Xizmatlar'), findsOneWidget);
    expect(find.text('1/3'), findsOneWidget);
    expect(find.bySemanticsLabel('1/3 Xizmatlar'), findsOneWidget);
    semantics.dispose();
  });

  testWidgets('dark theme: every wizard step renders without errors at 320 dp', (tester) async {
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.dark;
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);
    await pumpApp(tester, size: const Size(880, 1760));
    routerOf(tester).go(Routes.newOrder(1));
    await tester.pumpAndSettle();
    await addCarpet(tester);
    expect(tester.takeException(), isNull, reason: 'step 1');

    await tester.tap(find.byKey(const Key('wizard-next')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('delivery-switch')));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull, reason: 'step 2 with the address choice');

    await tester.tap(find.byKey(const Key('wizard-next')));
    await settleEstimate(tester);
    expect(tester.takeException(), isNull, reason: 'step 3');
  });
}
