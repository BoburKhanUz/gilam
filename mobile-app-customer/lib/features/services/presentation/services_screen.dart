import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';

/// The service catalogue tab. The API has no catalogue across companies yet
/// (services exist only per company, `GET factories/{id}`), so this says so
/// and leads to the companies instead of showing invented services.
class ServicesScreen extends StatelessWidget {
  const ServicesScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Scaffold(
      appBar: AppBar(title: Text(l.navServices)),
      body: MessageView(
        icon: Icons.cleaning_services_outlined,
        title: l.servicesComingSoonTitle,
        message: l.servicesComingSoonBody,
        action: FilledButton.icon(
          onPressed: () => context.go(Routes.factories),
          icon: const Icon(Icons.storefront_outlined),
          label: Text(l.servicesBrowseCompanies),
        ),
      ),
    );
  }
}
