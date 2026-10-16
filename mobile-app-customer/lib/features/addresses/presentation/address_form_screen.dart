import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:latlong2/latlong.dart';

import '../../../core/analytics/analytics.dart';
import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/providers.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/map_view.dart';
import '../../factories/application/factory_providers.dart';
import '../application/address_providers.dart';
import '../data/address_models.dart';

/// Add / edit an address. Coordinates are required by the API: the map pin
/// sits in the centre and the customer moves the map under it.
class AddressFormScreen extends ConsumerStatefulWidget {
  const AddressFormScreen({super.key, this.addressId});

  final int? addressId;

  @override
  ConsumerState<AddressFormScreen> createState() => _AddressFormScreenState();
}

class _AddressFormScreenState extends ConsumerState<AddressFormScreen> {
  final _form = GlobalKey<FormState>();
  final _title = TextEditingController();
  final _line = TextEditingController();
  final _apartment = TextEditingController();
  final _entrance = TextEditingController();
  final _floor = TextEditingController();
  final _notes = TextEditingController();
  final _map = MapController();
  LatLng _point = AppMap.tashkent;
  var _busy = false;
  ApiException? _error;
  var _loaded = false;

  /// A new address whose pin still sits on the default centre: warned
  /// about, never blocked (Q2) — the server only needs coordinates.
  bool get _pinUnmoved =>
      widget.addressId == null &&
      (_point.latitude - AppMap.tashkent.latitude).abs() < 1e-6 &&
      (_point.longitude - AppMap.tashkent.longitude).abs() < 1e-6;

  void _moved(LatLng center) {
    final wasUnmoved = _pinUnmoved;
    _point = center;
    if (wasUnmoved != _pinUnmoved) setState(() {});
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loaded) return;
    _loaded = true;
    final existing = GoRouterState.of(context).extra;
    if (existing is CustomerAddress) {
      _fill(existing);
    } else if (widget.addressId != null) {
      // Opened by link: take it from the address book.
      ref.read(addressesProvider.future).then((loaded) {
        final found = loaded.value.where((a) => a.id == widget.addressId).firstOrNull;
        if (found != null && mounted) setState(() => _fill(found));
      }, onError: (Object _) {});
    } else {
      _title.text = context.l10n.titleHome;
    }
  }

  void _fill(CustomerAddress existing) {
    {
      _title.text = existing.title;
      _line.text = existing.addressLine;
      _apartment.text = existing.apartment ?? '';
      _entrance.text = existing.entrance ?? '';
      _floor.text = existing.floor ?? '';
      _notes.text = existing.deliveryNotes ?? '';
      _point = LatLng(existing.latitude, existing.longitude);
    }
  }

  @override
  void dispose() {
    for (final c in [_title, _line, _apartment, _entrance, _floor, _notes]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _locate() async {
    final result = await ref.read(locationServiceProvider).current(ask: true);
    if (!mounted) return;
    if (!result.hasPosition) {
      context.showMessage(context.l10n.locationUnavailable);

      return;
    }
    setState(() => _point = LatLng(result.latitude!, result.longitude!));
    _map.move(_point, 16);
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    final input = AddressInput(
      title: _title.text.trim(),
      addressLine: _line.text.trim(),
      apartment: _apartment.text,
      entrance: _entrance.text,
      floor: _floor.text,
      latitude: _point.latitude,
      longitude: _point.longitude,
      deliveryNotes: _notes.text,
    );
    try {
      final repo = ref.read(addressRepositoryProvider);
      final saved = widget.addressId == null ? await repo.create(input) : await repo.update(widget.addressId!, input);
      if (widget.addressId == null) ref.read(analyticsProvider).track(AnalyticsEvent.addressCreated);
      ref.invalidate(addressesProvider);
      if (mounted) {
        context.showMessage(context.l10n.addressSaved);
        context.pop(saved);
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    String? field(String name) => _error?.firstFieldError(name);
    String? required(String? v) => (v ?? '').trim().isEmpty ? l.requiredField : null;

    return Scaffold(
      appBar: AppBar(title: Text(widget.addressId == null ? l.addressNew : l.addressEdit)),
      body: Form(
        key: _form,
        // A short form: built whole (not lazily), so every field is always there.
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, Gaps.xl),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(l.pickOnMap, style: context.theme.textTheme.titleMedium),
              const SizedBox(height: Gaps.m),
              ClipRRect(
                borderRadius: BorderRadius.circular(Radii.container),
                child: SizedBox(
                  height: 240,
                  child: Stack(
                    alignment: Alignment.center,
                    children: [
                      AppMap(controller: _map, center: _point, zoom: 15, onPositionChanged: _moved),
                      IgnorePointer(
                        child: Padding(
                          padding: const EdgeInsets.only(bottom: 36),
                          child: Icon(Icons.location_on_rounded, size: 44, color: context.colors.primary),
                        ),
                      ),
                      Positioned(
                        right: Gaps.s,
                        bottom: Gaps.s,
                        child: FloatingActionButton.small(
                          heroTag: 'locate',
                          tooltip: l.useMyLocation,
                          onPressed: _locate,
                          child: const Icon(Icons.my_location_rounded),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              Padding(
                padding: const EdgeInsets.only(top: Gaps.s),
                child: Text(
                  l.mapHint,
                  style: context.theme.textTheme.bodySmall?.copyWith(color: context.colors.onSurfaceVariant),
                ),
              ),
              if (_pinUnmoved)
                Container(
                  key: const Key('pin-unmoved-warning'),
                  margin: const EdgeInsets.only(top: Gaps.s),
                  padding: const EdgeInsets.all(Gaps.m),
                  decoration: BoxDecoration(
                    color: StatusColors.of(context).attentionContainer,
                    borderRadius: BorderRadius.circular(Radii.control),
                  ),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Icon(Icons.info_outline_rounded, size: 20, color: StatusColors.of(context).onAttentionContainer),
                      const SizedBox(width: Gaps.s),
                      Expanded(
                        child: Text(
                          l.pinNotMoved,
                          style: context.theme.textTheme.bodySmall?.copyWith(
                            color: StatusColors.of(context).onAttentionContainer,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              if (field('latitude') != null)
                Padding(
                  padding: const EdgeInsets.only(top: Gaps.s),
                  child: Text(field('latitude')!, style: TextStyle(color: context.colors.error)),
                ),
              const SizedBox(height: Gaps.xl),
              Wrap(
                spacing: Gaps.s,
                runSpacing: Gaps.s,
                children: [
                  for (final t in [l.titleHome, l.titleWork, l.titleOther])
                    ChoiceChip(
                      label: Text(t),
                      selected: _title.text == t,
                      onSelected: (_) => setState(() => _title.text = t),
                    ),
                ],
              ),
              const SizedBox(height: Gaps.l),
              TextFormField(
                controller: _title,
                maxLength: 60,
                decoration: InputDecoration(labelText: l.addressTitle, errorText: field('title')),
                validator: required,
                onChanged: (_) => setState(() {}),
              ),
              const SizedBox(height: Gaps.s),
              TextFormField(
                controller: _line,
                maxLength: 255,
                minLines: 1,
                maxLines: 3,
                decoration: InputDecoration(
                  labelText: l.addressLine,
                  hintText: l.addressLineHint,
                  errorText: field('address_line'),
                ),
                validator: (v) => (v ?? '').trim().length < 3 ? l.requiredField : null,
              ),
              const SizedBox(height: Gaps.s),
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: TextFormField(
                      controller: _apartment,
                      maxLength: 20,
                      decoration: InputDecoration(labelText: l.apartment),
                    ),
                  ),
                  const SizedBox(width: Gaps.s),
                  Expanded(
                    child: TextFormField(
                      controller: _entrance,
                      maxLength: 20,
                      decoration: InputDecoration(labelText: l.entrance),
                    ),
                  ),
                  const SizedBox(width: Gaps.s),
                  Expanded(
                    child: TextFormField(
                      controller: _floor,
                      maxLength: 10,
                      decoration: InputDecoration(labelText: l.floor),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: Gaps.s),
              TextFormField(
                controller: _notes,
                maxLength: 500,
                maxLines: 3,
                minLines: 1,
                decoration: InputDecoration(labelText: l.deliveryNotes),
              ),
              if (_error != null && _error!.fieldErrors.isEmpty)
                Container(
                  margin: const EdgeInsets.only(top: Gaps.s),
                  padding: const EdgeInsets.all(Gaps.m),
                  decoration: BoxDecoration(
                    color: context.colors.errorContainer,
                    borderRadius: BorderRadius.circular(Radii.control),
                  ),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Icon(Icons.error_outline_rounded, size: 20, color: context.colors.onErrorContainer),
                      const SizedBox(width: Gaps.s),
                      Expanded(
                        child: Text(
                          ErrorMessage.of(l, _error!).text,
                          style: TextStyle(color: context.colors.onErrorContainer),
                        ),
                      ),
                    ],
                  ),
                ),
              const SizedBox(height: Gaps.l),
              BusyButton(label: l.save, busy: _busy, onPressed: _save),
            ],
          ),
        ),
      ),
    );
  }
}
