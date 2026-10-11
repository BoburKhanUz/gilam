import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/localization/locale_controller.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/uz_phone.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/state_views.dart';
import '../../auth/application/session_controller.dart';
import '../application/profile_providers.dart';
import '../data/profile_models.dart';
import 'avatar_sheet.dart';

class ProfileScreen extends ConsumerWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final value = ref.watch(profileProvider);

    return Scaffold(
      appBar: AppBar(title: Text(l.navProfile)),
      body: AsyncBody(
        value: value,
        onRetry: () => ref.invalidate(profileProvider),
        data: (loaded) => RefreshIndicator(
          onRefresh: () async => ref.invalidate(profileProvider),
          child: ListView(
            children: [
              if (loaded.isStale) const StaleBanner(),
              _Header(profile: loaded.value, editable: !loaded.isStale),
              const Divider(),
              ListTile(
                leading: const Icon(Icons.edit_outlined),
                title: Text(l.editProfile),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () => context.push('${Routes.profile}/edit'),
              ),
              ListTile(
                leading: const Icon(Icons.location_on_outlined),
                title: Text(l.addresses),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () => context.push(Routes.addresses),
              ),
              ListTile(
                leading: const Icon(Icons.notifications_outlined),
                title: Text(l.navNotifications),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () => context.push(Routes.notifications),
              ),
              ListTile(
                leading: const Icon(Icons.language_rounded),
                title: Text(l.language),
                subtitle: Text(ref.watch(localeProvider).languageCode == 'ru' ? l.languageRu : l.languageUz),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () => context.push('${Routes.profile}/language'),
              ),
              ListTile(
                leading: const Icon(Icons.privacy_tip_outlined),
                title: Text(l.privacy),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () => context.push('${Routes.profile}/privacy'),
              ),
              SectionTitle(l.account),
              ListTile(
                leading: const Icon(Icons.password_rounded),
                title: Text(l.changePassword),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () => context.push('${Routes.profile}/password'),
              ),
              ListTile(
                leading: Icon(Icons.logout_rounded, color: context.colors.error),
                title: Text(l.logout, style: TextStyle(color: context.colors.error)),
                onTap: () async {
                  final ok = await showDialog<bool>(
                    context: context,
                    builder: (context) => AlertDialog(
                      title: Text(l.logoutConfirm),
                      actions: [
                        TextButton(onPressed: () => Navigator.pop(context, false), child: Text(l.cancel)),
                        FilledButton(onPressed: () => Navigator.pop(context, true), child: Text(l.logout)),
                      ],
                    ),
                  );
                  if (ok == true) await ref.read(sessionProvider.notifier).signOut();
                },
              ),
              const SizedBox(height: Gaps.xl),
            ],
          ),
        ),
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.profile, required this.editable});

  final CustomerProfile profile;
  final bool editable;

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;

    return Padding(
      padding: const EdgeInsets.all(Gaps.l),
      child: Row(
        children: [
          Semantics(
            button: editable,
            label: l.editProfile,
            child: GestureDetector(
              onTap: editable ? () => showAvatarSheet(context, hasAvatar: profile.avatarUrl != null) : null,
              child: Stack(
                children: [
                  ProfileAvatar(profile: profile, radius: 40),
                  if (editable)
                    Positioned(
                      right: 0,
                      bottom: 0,
                      child: CircleAvatar(
                        radius: 14,
                        backgroundColor: context.colors.primary,
                        child: Icon(Icons.photo_camera_outlined, size: 16, color: context.colors.onPrimary),
                      ),
                    ),
                ],
              ),
            ),
          ),
          const SizedBox(width: Gaps.l),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(profile.name, style: context.theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
                const SizedBox(height: 2),
                Row(
                  children: [
                    Flexible(child: Text(UzPhone.format(profile.phone))),
                    const SizedBox(width: Gaps.s),
                    Icon(
                      profile.phoneVerified ? Icons.verified_rounded : Icons.help_outline_rounded,
                      size: 16,
                      color: profile.phoneVerified ? AppColors.success : context.colors.onSurfaceVariant,
                    ),
                    const SizedBox(width: 2),
                    Flexible(
                      child: Text(
                        profile.phoneVerified ? l.phoneVerified : l.phoneNotVerified,
                        style: context.theme.textTheme.bodySmall,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  ],
                ),
                if (profile.email != null)
                  Text(profile.email!, style: TextStyle(color: context.colors.onSurfaceVariant)),
                if (profile.memberSince != null)
                  Text(l.memberSince(context.date(profile.memberSince!)), style: context.theme.textTheme.bodySmall),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class ProfileAvatar extends StatelessWidget {
  const ProfileAvatar({super.key, required this.profile, this.radius = 24});

  final CustomerProfile profile;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final initials = CircleAvatar(
      radius: radius,
      backgroundColor: context.colors.primaryContainer,
      child: Text(
        profile.initials,
        style: TextStyle(fontSize: radius * 0.7, fontWeight: FontWeight.w700, color: context.colors.onPrimaryContainer),
      ),
    );
    final url = profile.avatarUrl;
    if (url == null) return initials;

    // Signed URL (30 min): on expiry the image fails and initials show until the profile reloads.
    return ClipOval(
      child: Image.network(
        url,
        width: radius * 2,
        height: radius * 2,
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => initials,
      ),
    );
  }
}
