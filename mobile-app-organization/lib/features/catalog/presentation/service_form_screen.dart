import 'package:carpet_mobile_core/errors/api_exception.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/permissions.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/models/enums.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/select_button.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/catalog_providers.dart';
import '../data/catalog_models.dart';

/// New service (kind and pricing unit are fixed once created) or edit
/// name / description. A starting price needs `pricing.manage`.
class ServiceFormScreen extends ConsumerWidget {
  const ServiceFormScreen({super.key, this.serviceId});

  final int? serviceId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (serviceId == null) return const _ServiceForm();
    final service = ref.watch(serviceProvider(serviceId!));

    return service.hasValue
        ? _ServiceForm(service: service.value)
        : Scaffold(
            appBar: AppBar(),
            body: AsyncBody(
              value: service,
              onRetry: () => ref.invalidate(serviceProvider(serviceId!)),
              data: (_) => const SizedBox(),
            ),
          );
  }
}

class _ServiceForm extends ConsumerStatefulWidget {
  const _ServiceForm({this.service});

  final Service? service;

  @override
  ConsumerState<_ServiceForm> createState() => _ServiceFormState();
}

class _ServiceFormState extends ConsumerState<_ServiceForm> {
  final _form = GlobalKey<FormState>();
  late final _name = TextEditingController(text: widget.service?.name ?? '');
  late final _description = TextEditingController(text: widget.service?.description ?? '');
  final _price = TextEditingController();
  var _kind = ServiceKind.main;
  var _unit = PricingUnit.sqm;
  var _busy = false;
  Map<String, List<String>> _errors = const {};

  @override
  void dispose() {
    _name.dispose();
    _description.dispose();
    _price.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _errors = const {};
    });
    final repository = ref.read(catalogRepositoryProvider);
    try {
      final existing = widget.service;
      final saved = existing == null
          ? await repository.create(
              name: _name.text,
              description: _description.text,
              kind: _kind.name,
              unit: _unit.name,
              price: MoneyField.parse(_price.text),
            )
          : await repository.update(existing.id, name: _name.text, description: _description.text);
      ref.invalidate(servicesProvider);
      ref.invalidate(activeServicesProvider);
      ref.invalidate(serviceProvider(saved.id));
      if (!mounted) return;
      context.showMessage(context.l10n.saved);
      existing == null ? context.pushReplacement(Routes.service(saved.id)) : context.pop();
    } on ApiException catch (e) {
      if (!mounted) return;
      e.kind == ApiErrorKind.validation ? setState(() => _errors = e.fieldErrors) : context.showError(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final isNew = widget.service == null;
    final canPrice = ref.watch(orgContextProvider).can(Perm.pricingManage);
    String? err(String f) => _errors[f]?.firstOrNull;

    return Scaffold(
      appBar: AppBar(title: Text(isNew ? l.newService : l.editService)),
      body: Form(
        key: _form,
        child: ListView(
          padding: const EdgeInsets.all(Gaps.xl),
          children: [
            TextFormField(
              controller: _name,
              maxLength: 120,
              decoration: InputDecoration(labelText: l.serviceName, errorText: err('name')),
              validator: (v) => (v ?? '').trim().length < 2 ? l.nameTooShort : null,
            ),
            const SizedBox(height: Gaps.m),
            TextFormField(
              controller: _description,
              minLines: 2,
              maxLines: 4,
              decoration: InputDecoration(
                labelText: l.description,
                helperText: l.optional,
                errorText: err('description'),
              ),
            ),
            if (isNew) ...[
              const SizedBox(height: Gaps.l),
              Text(l.serviceKind, style: context.theme.textTheme.titleSmall),
              const SizedBox(height: Gaps.s),
              Wrap(
                spacing: Gaps.s,
                runSpacing: Gaps.s,
                children: [
                  for (final k in const [ServiceKind.main, ServiceKind.additional, ServiceKind.delivery])
                    SelectButton(
                      label: context.kindLabel(k),
                      selected: _kind == k,
                      onPressed: () => setState(() => _kind = k),
                    ),
                ],
              ),
              const SizedBox(height: Gaps.l),
              Text(l.pricingUnit, style: context.theme.textTheme.titleSmall),
              const SizedBox(height: Gaps.s),
              Wrap(
                spacing: Gaps.s,
                runSpacing: Gaps.s,
                children: [
                  for (final u in const [PricingUnit.sqm, PricingUnit.piece, PricingUnit.fixed])
                    SelectButton(
                      label: context.unitLabel(u),
                      selected: _unit == u,
                      onPressed: () => setState(() => _unit = u),
                    ),
                ],
              ),
              const SizedBox(height: Gaps.s),
              Text(l.kindUnitFixedHint, style: context.theme.textTheme.bodySmall),
              if (canPrice) ...[
                const SizedBox(height: Gaps.l),
                MoneyField(controller: _price, label: l.startingPrice, helperText: l.optional, errorText: err('price')),
              ],
            ],
            const SizedBox(height: Gaps.xl),
            BusyButton(label: l.save, busy: _busy, onPressed: _save),
          ],
        ),
      ),
    );
  }
}
