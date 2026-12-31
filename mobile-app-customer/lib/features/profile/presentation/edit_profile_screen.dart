import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/uz_phone.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/labeled_field.dart';
import '../../../shared/widgets/page_bar.dart';
import '../../../shared/widgets/state_views.dart';
import '../../../shared/widgets/surfaces.dart';
import '../application/profile_providers.dart';
import '../data/profile_models.dart';

/// Name and e-mail. The phone is shown read-only until SMS verification
/// exists (CUSTOMER_MANAGEMENT D4 / CUSTOMER_MOBILE_APP C5).
class EditProfileScreen extends ConsumerWidget {
  const EditProfileScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) => Scaffold(
    appBar: PageBar(title: context.l10n.editProfile),
    body: AsyncBody(
      value: ref.watch(profileProvider),
      onRetry: () => ref.invalidate(profileProvider),
      data: (loaded) => loaded.isStale
          ? MessageView(icon: Icons.cloud_off_rounded, title: context.l10n.offlineAction)
          : _Form(profile: loaded.value),
    ),
  );
}

class _Form extends ConsumerStatefulWidget {
  const _Form({required this.profile});

  final CustomerProfile profile;

  @override
  ConsumerState<_Form> createState() => _FormState();
}

class _FormState extends ConsumerState<_Form> {
  final _form = GlobalKey<FormState>();
  late final _name = TextEditingController(text: widget.profile.name);
  late final _first = TextEditingController(text: widget.profile.firstName ?? '');
  late final _last = TextEditingController(text: widget.profile.lastName ?? '');
  late final _email = TextEditingController(text: widget.profile.email ?? '');
  final _password = TextEditingController();
  var _busy = false;
  ApiException? _error;

  bool get _emailChanged => _email.text.trim().toLowerCase() != (widget.profile.email ?? '');

  /// An account made with Telegram has none to confirm with.
  bool get _needsPassword => _emailChanged && widget.profile.hasPassword;

  @override
  void dispose() {
    for (final c in [_name, _first, _last, _email, _password]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    String? blank(String v) => v.trim().isEmpty ? null : v.trim();
    final changes = <String, Object?>{
      if (_name.text.trim() != widget.profile.name) 'name': _name.text.trim(),
      if (blank(_first.text) != widget.profile.firstName) 'first_name': blank(_first.text),
      if (blank(_last.text) != widget.profile.lastName) 'last_name': blank(_last.text),
      if (_emailChanged) 'email': blank(_email.text),
      if (_needsPassword) 'current_password': _password.text,
    };
    if (changes.isEmpty) {
      context.pop();

      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref.read(profileRepositoryProvider).update(changes);
      ref.invalidate(profileProvider);
      if (mounted) {
        context.showMessage(context.l10n.profileSaved);
        context.pop();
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

    Widget input(
      String label,
      TextEditingController controller,
      String name, {
      int? max,
      FormFieldValidator<String>? check,
    }) => LabeledField(
      label: label,
      child: TextFormField(
        controller: controller,
        maxLength: max,
        textCapitalization: TextCapitalization.words,
        decoration: InputDecoration(errorText: field(name), errorMaxLines: 2, counterText: ''),
        validator: check,
      ),
    );

    return Form(
      key: _form,
      child: Column(
        children: [
          Expanded(
            child: ListView(
              padding: const EdgeInsets.fromLTRB(Gaps.page, 6, Gaps.page, Gaps.page),
              children: [
                input(
                  l.displayName,
                  _name,
                  'name',
                  max: 120,
                  check: (v) => (v ?? '').trim().length < 2 ? l.nameRequired : null,
                ),
                const SizedBox(height: 18),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(child: input(l.firstName, _first, 'first_name', max: 60)),
                    const SizedBox(width: Gaps.m),
                    Expanded(child: input(l.lastName, _last, 'last_name', max: 60)),
                  ],
                ),
                const SizedBox(height: 18),
                LabeledField(
                  label: l.emailOptional,
                  child: TextFormField(
                    controller: _email,
                    keyboardType: TextInputType.emailAddress,
                    decoration: InputDecoration(errorText: field('email'), errorMaxLines: 2),
                    onChanged: (_) => setState(() {}),
                  ),
                ),
                if (_needsPassword) ...[
                  const SizedBox(height: Gaps.s),
                  Text(l.emailChangeNeedsPassword, style: context.theme.textTheme.bodySmall),
                  const SizedBox(height: 18),
                  PasswordField(
                    controller: _password,
                    label: l.currentPassword,
                    errorText: field('current_password'),
                    validator: (v) => (v ?? '').isEmpty ? l.requiredField : null,
                  ),
                ],
                const SizedBox(height: 18),
                LabeledField(
                  label: l.phone,
                  child: TextFormField(
                    initialValue: UzPhone.format(widget.profile.phone),
                    enabled: false,
                    style: context.theme.textTheme.bodyLarge?.copyWith(color: context.colors.onSurfaceVariant),
                    decoration: InputDecoration(
                      fillColor: context.colors.surfaceContainerHigh,
                      helperText: l.phoneChangeNotice,
                      helperMaxLines: 3,
                    ),
                  ),
                ),
              ],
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
    );
  }
}
