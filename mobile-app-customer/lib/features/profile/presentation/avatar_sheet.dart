import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/theme/app_theme.dart';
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
        padding: const EdgeInsets.fromLTRB(Gaps.l, 0, Gaps.l, Gaps.l),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (uploading) ...[
              Text(l.avatarUploading('${(_progress! * 100).round()}')),
              const SizedBox(height: Gaps.s),
              LinearProgressIndicator(value: _progress),
            ] else ...[
              if (_error != null) ...[
                Text(
                  l.avatarFailed,
                  style: TextStyle(color: context.colors.error, fontWeight: FontWeight.w600),
                ),
                Text(context.l10n.errorValidation, style: TextStyle(color: context.colors.error)),
                if (_file != null)
                  TextButton.icon(onPressed: _upload, icon: const Icon(Icons.refresh_rounded), label: Text(l.retry)),
              ],
              ListTile(
                leading: const Icon(Icons.photo_camera_outlined),
                title: Text(l.avatarCamera),
                onTap: () => _pick(ImageSource.camera),
              ),
              ListTile(
                leading: const Icon(Icons.photo_library_outlined),
                title: Text(l.avatarGallery),
                onTap: () => _pick(ImageSource.gallery),
              ),
              if (widget.hasAvatar)
                ListTile(
                  leading: Icon(Icons.delete_outline_rounded, color: context.colors.error),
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
