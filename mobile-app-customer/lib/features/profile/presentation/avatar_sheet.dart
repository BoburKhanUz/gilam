import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/errors/api_exception.dart';
import '../../../core/errors/error_messages.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/surfaces.dart';
import '../../../shared/widgets/context_ext.dart';
import '../application/profile_providers.dart';

/// Camera / gallery / remove, with upload progress and retry. The picker
/// scales the photo down (≤ 1024 px, JPEG 85 %) to respect the 2 MB API
/// limit on slow networks; the circle crop is applied when displayed.
Future<void> showAvatarSheet(BuildContext context, {required bool hasAvatar}) => showModalBottomSheet<void>(
  context: context,
  showDragHandle: true,
  builder: (_) => _AvatarSheet(hasAvatar: hasAvatar),
);

class _AvatarSheet extends ConsumerStatefulWidget {
  const _AvatarSheet({required this.hasAvatar});

  final bool hasAvatar;

  @override
  ConsumerState<_AvatarSheet> createState() => _AvatarSheetState();
}

/// What to tell the customer about a failed upload or removal: the server's
/// own message for the photo (e.g. too large, not an image) when it gave
/// one, otherwise the app's wording for the kind of error. Never raw
/// exception text.
String avatarErrorText(BuildContext context, Object error) {
  final fieldMessage = error is ApiException ? error.firstFieldError('avatar') : null;

  return fieldMessage ?? ErrorMessage.of(context.l10n, error).text;
}

class _AvatarSheetState extends ConsumerState<_AvatarSheet> {
  double? _progress;
  Object? _error;
  XFile? _file;

  Future<void> _pick(ImageSource source) async {
    final file = await ImagePicker().pickImage(source: source, maxWidth: 1024, maxHeight: 1024, imageQuality: 85);
    if (file == null) return;
    _file = file;
    await _upload();
  }

  Future<void> _upload() async {
    final file = _file;
    if (file == null) return;
    setState(() {
      _progress = 0;
      _error = null;
    });
    try {
      final bytes = await file.readAsBytes();
      await ref
          .read(profileRepositoryProvider)
          .uploadAvatar(
            bytes,
            file.name,
            onProgress: (p) {
              if (mounted) setState(() => _progress = p);
            },
          );
      ref.invalidate(profileProvider);
      if (mounted) {
        context.showMessage(context.l10n.avatarUpdated);
        Navigator.of(context).pop();
      }
    } on Object catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _progress = null);
    }
  }

  Future<void> _remove() async {
    try {
      await ref.read(profileRepositoryProvider).removeAvatar();
      ref.invalidate(profileProvider);
      if (mounted) {
        context.showMessage(context.l10n.avatarRemoved);
        Navigator.of(context).pop();
      }
    } on Object catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final uploading = _progress != null;

    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.xl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (uploading) ...[
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: Gaps.s, vertical: Gaps.m),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(l.avatarUploading('${(_progress! * 100).round()}'), style: context.theme.textTheme.bodyLarge),
                    const SizedBox(height: Gaps.m),
                    LinearProgressIndicator(value: _progress, borderRadius: BorderRadius.circular(Radii.tag)),
                  ],
                ),
              ),
            ] else ...[
              if (_error != null)
                Container(
                  margin: const EdgeInsets.only(bottom: Gaps.s),
                  padding: const EdgeInsets.fromLTRB(Gaps.l, Gaps.m, Gaps.s, Gaps.xs),
                  decoration: BoxDecoration(
                    color: context.colors.errorContainer,
                    borderRadius: BorderRadius.circular(Radii.control),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        l.avatarFailed,
                        style: TextStyle(color: context.colors.onErrorContainer, fontWeight: FontWeight.w600),
                      ),
                      const SizedBox(height: Gaps.xs),
                      Text(
                        avatarErrorText(context, _error!),
                        key: const Key('avatar-error'),
                        style: TextStyle(color: context.colors.onErrorContainer),
                      ),
                      if (_file != null)
                        TextButton.icon(
                          onPressed: _upload,
                          icon: const LineIcon(Icons.refresh_rounded),
                          label: Text(l.retry),
                        ),
                      if (_file == null) const SizedBox(height: Gaps.s),
                    ],
                  ),
                ),
              ListTile(
                leading: const IconTile(Icons.photo_camera_outlined, size: 40),
                title: Text(l.avatarCamera),
                onTap: () => _pick(ImageSource.camera),
              ),
              ListTile(
                leading: const IconTile(Icons.photo_library_outlined, size: 40),
                title: Text(l.avatarGallery),
                onTap: () => _pick(ImageSource.gallery),
              ),
              if (widget.hasAvatar)
                ListTile(
                  leading: IconTile(
                    Icons.delete_outline_rounded,
                    size: 40,
                    color: context.colors.onErrorContainer,
                    background: context.colors.errorContainer,
                  ),
                  title: Text(l.avatarRemove, style: TextStyle(color: context.colors.error)),
                  onTap: _remove,
                ),
            ],
          ],
        ),
      ),
    );
  }
}
