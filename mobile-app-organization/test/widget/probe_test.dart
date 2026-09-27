import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/test_app.dart';

void main() {
  testWidgets('probe', (tester) async {
    await pumpApp(tester, language: 'uz', size: const Size(880, 1760));
    await goTo(tester, Routes.report);
  });
}
