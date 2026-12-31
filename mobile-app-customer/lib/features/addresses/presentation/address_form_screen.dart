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
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/surfaces.dart';
import '../../../shared/widgets/brand.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/labeled_field.dart';
import '../../../shared/widgets/map_view.dart';
import '../../../shared/widgets/page_bar.dart';
import '../../areas/application/area_providers.dart';
import '../../areas/presentation/area_picker.dart';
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
  int? _districtId;
  var _busy = false;
  ApiException? _error;
  var _loaded = false;

  /// The name is the customer's own, not one of the suggested ones.
  var _ownTitle = false;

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
      _districtId = ref.read(chosenDistrictProvider);
    }
  }

  void _fill(CustomerAddress existing) {
    _title.text = existing.title;
    _ownTitle = ![context.l10n.titleHome, context.l10n.titleWork].contains(existing.title);
    _districtId = existing.districtId;
    _line.text = existing.addressLine;
    _apartment.text = existing.apartment ?? '';
    _entrance.text = existing.entrance ?? '';
    _floor.text = existing.floor ?? '';
    _notes.text = existing.deliveryNotes ?? '';
    _point = LatLng(existing.latitude, existing.longitude);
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
      districtId: _districtId,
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

    Widget input(
      String label,
      TextEditingController controller, {
      required int max,
      String? hint,
      String? error,
      int lines = 1,
      FormFieldValidator<String>? check,
    }) => LabeledField(
      label: label,
      child: TextFormField(
        controller: controller,
        maxLength: max,
        minLines: 1,
        maxLines: lines,
        decoration: InputDecoration(hintText: hint, errorText: error, errorMaxLines: 2, counterText: ''),
        validator: check,
      ),
    );
    final attention = StatusColors.of(context);

    return Scaffold(
      appBar: PageBar(title: widget.addressId == null ? l.addressNew : l.addressEdit),
      body: Form(
        key: _form,
        child: Column(
          children: [
            Expanded(
              // A short form: built whole (not lazily), so every field is always there.
              child: SingleChildScrollView(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    SizedBox(
                      height: 236,
                      child: Stack(
                        alignment: Alignment.center,
                        children: [
                          AppMap(controller: _map, center: _point, zoom: 15, onPositionChanged: _moved),
                          const IgnorePointer(
                            child: Padding(padding: EdgeInsets.only(bottom: 50), child: MapPin()),
                          ),
                          Positioned(
                            left: 14,
                            bottom: 22,
                            right: 76,
                            child: IgnorePointer(
                              child: Align(
                                alignment: Alignment.centerLeft,
                                child: Container(
                                  padding: const EdgeInsets.symmetric(horizontal: Gaps.m, vertical: 7),
                                  decoration: BoxDecoration(
                                    color: BrandColors.navy,
                                    borderRadius: BorderRadius.circular(17),
                                  ),
                                  child: Text(
                                    l.mapHint,
                                    style: context.theme.textTheme.labelMedium?.copyWith(color: Colors.white),
                                  ),
                                ),
                              ),
                            ),
                          ),
                          Positioned(
                            right: 14,
                            bottom: 14,
                            child: IconButton(
                              tooltip: l.useMyLocation,
                              style: IconButton.styleFrom(
                                fixedSize: const Size.square(48),
                                backgroundColor: context.colors.surface,
                                foregroundColor: context.colors.primary,
                                elevation: 2,
                                shadowColor: BrandColors.navyDeep,
                                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.control)),
                              ),
                              onPressed: _locate,
                              icon: const LineIcon(Icons.my_location_rounded, size: 24),
                            ),
                          ),
                        ],
                      ),
                    ),
                    Padding(
                      padding: const EdgeInsets.fromLTRB(Gaps.page, Gaps.l, Gaps.page, Gaps.page),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          if (_pinUnmoved)
                            Container(
                              key: const Key('pin-unmoved-warning'),
                              margin: const EdgeInsets.only(bottom: 14),
                              padding: const EdgeInsets.all(Gaps.m),
                              decoration: BoxDecoration(
                                color: attention.attentionContainer,
                                borderRadius: BorderRadius.circular(Radii.field),
                              ),
                              child: Row(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  LineIcon(Icons.info_outline_rounded, size: 18, color: attention.onAttentionContainer),
                                  const SizedBox(width: Gaps.s),
                                  Expanded(
                                    child: Text(
                                      l.pinNotMoved,
                                      style: context.theme.textTheme.bodySmall?.copyWith(
                                        color: attention.onAttentionContainer,
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          if (field('latitude') != null)
                            Padding(
                              padding: const EdgeInsets.only(bottom: 14),
                              child: Text(field('latitude')!, style: TextStyle(color: context.colors.error)),
                            ),
                          Wrap(
                            spacing: Gaps.s,
                            runSpacing: Gaps.s,
                            children: [
                              for (final t in [l.titleHome, l.titleWork, l.titleOther])
                                _TitleChip(
                                  label: t,
                                  selected: t == l.titleOther ? _ownTitle : !_ownTitle && _title.text == t,
                                  onSelected: () => setState(() {
                                    _ownTitle = t == l.titleOther;
                                    _title.text = t;
                                  }),
                                ),
                            ],
                          ),
                          const SizedBox(height: 14),
                          if (_ownTitle || field('title') != null) ...[
                            input(l.addressTitle, _title, max: 60, error: field('title'), check: required),
                            const SizedBox(height: 14),
                          ],
                          _DistrictField(
                            districtId: _districtId,
                            error: field('district_id'),
                            onChanged: (id) => setState(() => _districtId = id),
                          ),
                          const SizedBox(height: 14),
                          input(
                            l.addressLine,
                            _line,
                            max: 255,
                            lines: 3,
                            hint: l.addressLineHint,
                            error: field('address_line'),
                            check: (v) => (v ?? '').trim().length < 3 ? l.requiredField : null,
                          ),
                          const SizedBox(height: 14),
                          Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Expanded(child: input(l.apartment, _apartment, max: 20)),
                              const SizedBox(width: 10),
                              Expanded(child: input(l.entrance, _entrance, max: 20)),
                              const SizedBox(width: 10),
                              Expanded(child: input(l.floor, _floor, max: 10)),
                            ],
                          ),
                          const SizedBox(height: 14),
                          input(l.deliveryNotes, _notes, max: 500, lines: 3),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
            ActionBar(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (_error != null && _error!.fieldErrors.isEmpty) ...[
                    FormErrorBox(ErrorMessage.of(l, _error!).text),
                    const SizedBox(height: Gaps.m),
                  ],
                  BusyButton(label: l.save, busy: _busy, onPressed: _save),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _TitleChip extends StatelessWidget {
  const _TitleChip({required this.label, required this.selected, required this.onSelected});

  final String label;
  final bool selected;
  final VoidCallback onSelected;

  @override
  Widget build(BuildContext context) => ChoiceChip(
    label: Text(label),
    labelStyle: context.theme.textTheme.bodyMedium?.copyWith(
      fontWeight: selected ? FontWeight.w600 : FontWeight.w500,
      color: selected ? context.colors.onPrimary : context.colors.onSurface,
    ),
    padding: const EdgeInsets.symmetric(horizontal: Gaps.m, vertical: 11),
    materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
    side: BorderSide(color: selected ? context.colors.primary : AppTheme.fieldEdge(context.colors)),
    selected: selected,
    onSelected: (_) => onSelected(),
  );
}

/// Which district the address is in: it decides which companies come.
class _DistrictField extends ConsumerWidget {
  const _DistrictField({required this.districtId, required this.error, required this.onChanged});

  final int? districtId;
  final String? error;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final area = findArea(ref.watch(regionsProvider).value ?? const [], districtId);
    final name = area == null
        ? null
        : '${area.district.name(context.languageCode)}, ${area.region.name(context.languageCode)}';

    return LabeledField(
      label: l.areaDistrict,
      child: FormField<int>(
        validator: (_) => districtId == null ? l.areaDistrictRequired : null,
        builder: (state) => InkWell(
          key: const Key('address-district'),
          borderRadius: BorderRadius.circular(Radii.field),
          onTap: () async {
            final id = await pickDistrict(context, selected: districtId);
            if (id != null) onChanged(id);
          },
          child: InputDecorator(
            isEmpty: name == null,
            decoration: InputDecoration(
              hintText: l.areaChoose,
              errorText: districtId == null ? state.errorText ?? error : error,
              errorMaxLines: 2,
              suffixIcon: const LineIcon(Icons.chevron_right_rounded, size: 20),
            ),
            child: name == null ? null : Text(name),
          ),
        ),
      ),
    );
  }
}
