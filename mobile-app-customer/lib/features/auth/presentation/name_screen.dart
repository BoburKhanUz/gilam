import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/form_fields.dart';
import '../../../shared/widgets/labeled_field.dart';
import '../../profile/application/profile_providers.dart';
import '../application/session_controller.dart';
import 'login_screen.dart';

/// The one question to a new customer: a code by SMS proves the number, not a name.
class NameScreen extends ConsumerStatefulWidget {
  const NameScreen({super.key});

  @override
  ConsumerState<NameScreen> createState() => _NameScreenState();
}

class _NameScreenState extends ConsumerState<NameScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  var _busy = false;
  String? _error;

  @override
  void dispose() {
    _name.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (_busy || !_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    final name = _name.text.trim();
    try {
      await ref.read(profileRepositoryProvider).update({'name': name});
      await ref.read(sessionProvider.notifier).nameSaved(name);
    } on ApiException catch (e) {
      if (mounted) {
        setState(() => _error = e.firstFieldError('name') ?? ErrorMessage.of(context.l10n, e).title);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Scaffold(
      backgroundColor: context.colors.surface,
      body: SafeArea(
        child: Form(
          key: _form,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(Gaps.page, 60, Gaps.page, Gaps.xl),
            children: [
              AuthHeading(title: l.nameTitle, subtitle: l.nameSubtitle),
              const SizedBox(height: Gaps.xl),
              LabeledField(
                label: l.name,
                child: TextFormField(
                  controller: _name,
                  maxLength: 120,
                  textCapitalization: TextCapitalization.words,
                  autofillHints: const [AutofillHints.name],
                  textInputAction: TextInputAction.done,
                  onFieldSubmitted: (_) => _save(),
                  decoration: InputDecoration(hintText: l.nameHint, counterText: ''),
                  validator: (v) => (v ?? '').trim().length < 2 ? l.nameRequired : null,
                ),
              ),
              if (_error != null) ...[
                const SizedBox(height: Gaps.l),
                FormErrorBox(_error!, textKey: const Key('name-error')),
              ],
              const SizedBox(height: Gaps.xl),
              BusyButton(label: l.nameStart, busy: _busy, onPressed: _save),
            ],
          ),
        ),
      ),
    );
  }
}
