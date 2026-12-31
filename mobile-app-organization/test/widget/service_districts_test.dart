import 'package:carpet_organization/core/routing/app_router.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../support/fake_backend.dart';
import '../support/test_app.dart';

/// The districts a company serves (SERVICE_AREAS.md): chosen by region,
/// closed ones too, and saved as one list.
void main() {
  final l = l10n('uz');
  final regions = (fixtureData('regions')['regions'] as List<dynamic>).cast<Map<String, dynamic>>();
  Map<String, dynamic> district(String code) =>
      [for (final r in regions) ...(r['districts'] as List<dynamic>).cast<Map<String, dynamic>>()]
          .firstWhere((d) => d['code'] == code);
  final asaka = district('asaka')['id'] as int;
  final andijan = (regions.first['districts'] as List<dynamic>).map((d) => (d as Map)['id'] as int).toSet();

  FakeBackend backendWith(List<int> chosen) => FakeBackend.withFixtures()
    ..on('GET organization/settings/districts', (_) => FakeResponse.ok({'district_ids': chosen}))
    ..on(
      'PUT organization/settings/districts',
      (r) => FakeResponse.ok({'district_ids': (r.data as Map)['district_ids']}),
    );

  testWidgets('without districts the settings warn; one chosen district is saved', (tester) async {
    final backend = backendWith([]);
    await pumpApp(tester, language: 'uz', backend: backend);
    await goTo(tester, Routes.settings);
    expect(find.text(l.serviceDistrictsNone), findsOneWidget);

    await tester.tap(find.text(l.serviceDistricts));
    await tester.pumpAndSettle();
    expect(find.text('Andijon viloyati'), findsOneWidget);
    expect(find.text('Asaka tumani'), findsNothing);

    await tester.tap(find.text('Andijon viloyati'));
    await tester.pumpAndSettle();
    await scrollTo(tester, find.text('Asaka tumani'));
    await tester.tap(find.text('Asaka tumani'));
    await tester.pumpAndSettle();
    await tester.tap(find.text(l.save));
    await tester.pumpAndSettle();

    expect(backend.sent('PUT organization/settings/districts').single.data, {
      'district_ids': [asaka],
    });
    expect(find.text(l.saved), findsOneWidget);
  });

  testWidgets('a whole region at once, keeping the districts chosen elsewhere', (tester) async {
    final elsewhere = (regions[1]['districts'] as List<dynamic>).cast<Map<String, dynamic>>().first['id'] as int;
    final backend = backendWith([asaka, elsewhere]);
    await pumpApp(tester, language: 'uz', backend: backend);
    await goTo(tester, Routes.districts);
    expect(find.text(l.serviceDistrictsCount(2)), findsOneWidget);

    await tester.tap(find.text(l.selectAllDistricts).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text(l.save));
    await tester.pumpAndSettle();

    final sent = (backend.sent('PUT organization/settings/districts').single.data as Map)['district_ids'] as List;
    expect(sent.toSet(), {...andijan, elsewhere});
  });

  testWidgets('without settings.manage the choice is only shown', (tester) async {
    final context = deepCopy(fixtureData('context'));
    final permissions = (context['permissions'] as List<dynamic>)..remove('settings.manage');
    expect(permissions, contains('settings.view'));
    final backend = FakeBackend.withFixtures(context: context)
      ..on(
        'GET organization/settings/districts',
        (_) => FakeResponse.ok({
          'district_ids': [asaka],
        }),
      );
    await pumpApp(tester, language: 'uz', backend: backend);
    await goTo(tester, Routes.districts);
    expect(find.text(l.readOnlyHint), findsOneWidget);
    expect(find.text(l.save), findsNothing);
    expect(find.text(l.selectAllDistricts), findsNothing);
  });

  testWidgets('a refused save keeps the choice on the screen', (tester) async {
    final backend = backendWith([])
      ..on('PUT organization/settings/districts', (_) => FakeResponse(403, fixture('error_read_only')));
    await pumpApp(tester, language: 'uz', backend: backend);
    await goTo(tester, Routes.districts);
    await tester.tap(find.text('Andijon viloyati'));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(Checkbox).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text(l.save));
    await tester.pumpAndSettle();
    expect(find.text(l.errorReadOnly), findsOneWidget);
    expect(find.text(l.serviceDistrictsCount(1)), findsWidgets);
  });
}
