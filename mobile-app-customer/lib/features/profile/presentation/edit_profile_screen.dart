import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/uz_phone.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/state_views.dart';
import '../application/profile_providers.dart';
import '../data/profile_models.dart';

/// Name and e-mail. The phone is shown read-only until SMS verification
/// exists (CUSTOMER_MANAGEMENT D4 / CUSTOMER_MOBILE_APP C5).
class EditProfileScreen extends ConsumerWidget {
  const EditProfileScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) => Scaffold(
    appBar: AppBar(title: Text(context.l10n.editProfile)),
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

    return Form(
      key: _form,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.l, Gaps.l, Gaps.xl),
        children: [
          TextFormField(
            controller: _name,
            maxLength: 120,
            decoration: InputDecoration(labelText: l.displayName, errorText: field('name')),
            validator: (v) => (v ?? '').trim().length < 2 ? l.nameRequired : null,
          ),
          const SizedBox(height: Gaps.s),
          TextFormField(
            controller: _first,
            maxLength: 60,
            decoration: InputDecoration(labelText: l.firstName, errorText: field('first_name')),
          ),
          const SizedBox(height: Gaps.s),
          TextFormField(
            controller: _last,
            maxLength: 60,
            decoration: InputDecoration(labelText: l.lastName, errorText: field('last_name')),
          ),
          const SizedBox(height: Gaps.s),
          TextFormField(
            controller: _email,
            keyboardType: TextInputType.emailAddress,
            decoration: InputDecoration(labelText: l.emailOptional, errorText: field('email')),
            onChanged: (_) => setState(() {}),
          ),
          if (_needsPassword) ...[
            const SizedBox(height: Gaps.s),
            Text(l.emailChangeNeedsPassword, style: context.theme.textTheme.bodySmall),
            const SizedBox(height: Gaps.s),
            PasswordField(
              controller: _password,
              label: l.currentPassword,
              errorText: field('current_password'),
              validator: (v) => (v ?? '').isEmpty ? l.requiredField : null,
            ),
          ],
          const SizedBox(height: Gaps.l),
          TextFormField(
            initialValue: UzPhone.format(widget.profile.phone),
            enabled: false,
            decoration: InputDecoration(labelText: l.phone, helperText: l.phoneChangeNotice, helperMaxLines: 3),
          ),
          if (_error != null && _error!.fieldErrors.isEmpty)
            Padding(
              padding: const EdgeInsets.only(top: Gaps.m),
              child: Text(ErrorMessage.of(l, _error!).text, style: TextStyle(color: context.colors.error)),
            ),
          const SizedBox(height: Gaps.xl),
          BusyButton(label: l.save, busy: _busy, onPressed: _save),
        ],
      ),
    );
  }
}
