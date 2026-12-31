import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/localization/locale_controller.dart';
import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/uz_phone.dart';
import '../../../shared/widgets/badges.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../../shared/widgets/page_bar.dart';
import '../../../shared/widgets/surfaces.dart';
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
      appBar: PageBar(title: l.navProfile),
      body: AsyncBody(
        value: value,
        onRetry: () => ref.invalidate(profileProvider),
        data: (loaded) => RefreshIndicator(
          onRefresh: () async => ref.invalidate(profileProvider),
          // A short fixed list: built whole, so every row is always there.
          child: SingleChildScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.only(bottom: Gaps.page),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (loaded.isStale) const StaleBanner(),
                _Header(profile: loaded.value, editable: !loaded.isStale),
                SectionTitle(l.account),
                const SizedBox(height: Gaps.xs),
                _Group(
                  children: [
                    _Row(
                      icon: Icons.edit_outlined,
                      title: l.editProfile,
                      onTap: () => context.push('${Routes.profile}/edit'),
                    ),
                    _Row(
                      icon: Icons.location_on_outlined,
                      title: l.addresses,
                      onTap: () => context.push(Routes.addresses),
                    ),
                    if (loaded.value.hasPassword)
                      _Row(
                        icon: Icons.password_rounded,
                        title: l.changePassword,
                        onTap: () => context.push('${Routes.profile}/password'),
                      ),
                  ],
                ),
                SectionTitle(l.appSection),
                const SizedBox(height: Gaps.xs),
                _Group(
                  children: [
                    _Row(
                      icon: Icons.notifications_outlined,
                      title: l.navNotifications,
                      onTap: () => context.push(Routes.notifications),
                    ),
                    _Row(
                      icon: Icons.language_rounded,
                      title: l.language,
                      subtitle: ref.watch(localeProvider).languageCode == 'ru' ? l.languageRu : l.languageUz,
                      onTap: () => context.push('${Routes.profile}/language'),
                    ),
                    _Row(
                      icon: Icons.lock_outline_rounded,
                      title: l.privacy,
                      onTap: () => context.push('${Routes.profile}/privacy'),
                    ),
                  ],
                ),
                const SizedBox(height: 14),
                _Group(
                  children: [
                    _Row(
                      icon: Icons.logout_rounded,
                      title: l.logout,
                      negative: true,
                      onTap: () async {
                        final ok = await showDialog<bool>(
                          context: context,
                          builder: (context) => AlertDialog(
                            title: Text(l.logoutConfirm),
                            actions: [
                              TextButton(onPressed: () => Navigator.pop(context, false), child: Text(l.cancel)),
                              FilledButton(
                                style: FilledButton.styleFrom(minimumSize: const Size(48, 48)),
                                onPressed: () => Navigator.pop(context, true),
                                child: Text(l.logout),
                              ),
                            ],
                          ),
                        );
                        if (ok == true) await ref.read(sessionProvider.notifier).signOut();
                      },
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _Group extends StatelessWidget {
  const _Group({required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(horizontal: Gaps.page),
    child: GroupCard(dividerIndent: 66, children: children),
  );
}

class _Row extends StatelessWidget {
  const _Row({required this.icon, required this.title, required this.onTap, this.subtitle, this.negative = false});

  final IconData icon;
  final String title;
  final String? subtitle;
  final VoidCallback onTap;
  final bool negative;

  @override
  Widget build(BuildContext context) {
    final text = context.theme.textTheme;

    return ListTile(
      minTileHeight: 58,
      minVerticalPadding: 6,
      contentPadding: const EdgeInsets.symmetric(horizontal: 14),
      horizontalTitleGap: Gaps.m,
      minLeadingWidth: 40,
      leading: IconTile(
        icon,
        size: 40,
        color: negative ? context.colors.error : null,
        background: negative ? context.colors.errorContainer : null,
      ),
      title: Text(
        title,
        style: text.bodyLarge?.copyWith(fontWeight: FontWeight.w500, color: negative ? context.colors.error : null),
      ),
      subtitle: subtitle == null
          ? null
          : Text(subtitle!, style: text.bodySmall?.copyWith(color: context.colors.onSurfaceVariant)),
      trailing: LineIcon(Icons.chevron_right_rounded, size: 20, color: context.colors.onSurfaceVariant),
      onTap: onTap,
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
    final text = context.theme.textTheme;
    final muted = context.colors.onSurfaceVariant;
    final verified = profile.phoneVerified ? StatusColors.of(context).onSuccessContainer : muted;

    return Padding(
      padding: const EdgeInsets.fromLTRB(Gaps.page, Gaps.xs, Gaps.page, 0),
      child: Row(
        children: [
          Semantics(
            button: editable,
            label: l.avatarChange,
            child: GestureDetector(
              behavior: HitTestBehavior.opaque,
              onTap: editable ? () => showAvatarSheet(context, hasAvatar: profile.avatarUrl != null) : null,
              child: Stack(
                clipBehavior: Clip.none,
                children: [
                  ProfileAvatar(profile: profile),
                  if (editable)
                    Positioned(
                      right: -3,
                      bottom: -3,
                      child: Container(
                        width: 30,
                        height: 30,
                        decoration: BoxDecoration(
                          color: BrandColors.red,
                          borderRadius: BorderRadius.circular(11),
                          border: Border.all(color: context.theme.scaffoldBackgroundColor, width: 2),
                        ),
                        child: const LineIcon(Icons.photo_camera_outlined, size: 16, color: Colors.white),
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
                Text(profile.name, style: text.titleLarge?.copyWith(fontSize: 22, height: 1.35)),
                const SizedBox(height: Gaps.xs),
                Text(
                  UzPhone.format(profile.phone),
                  style: text.bodyMedium?.copyWith(color: muted, fontFeatures: const [FontFeature.tabularFigures()]),
                ),
                const SizedBox(height: 3),
                Row(
                  children: [
                    LineIcon(
                      profile.phoneVerified ? Icons.check_rounded : Icons.help_outline_rounded,
                      size: 14,
                      stroke: 2.6,
                      color: verified,
                    ),
                    const SizedBox(width: Gaps.xs),
                    Flexible(
                      child: Text(
                        profile.phoneVerified ? l.phoneVerified : l.phoneNotVerified,
                        style: text.bodySmall?.copyWith(color: verified, fontWeight: FontWeight.w600),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class ProfileAvatar extends StatelessWidget {
  const ProfileAvatar({super.key, required this.profile, this.size = 76});

  final CustomerProfile profile;
  final double size;

  @override
  Widget build(BuildContext context) {
    final shape = BorderRadius.circular(size * 26 / 76);
    final initials = Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: BrandColors.navy, borderRadius: shape),
      child: Text(
        profile.initials,
        style: Fonts.heading(TextStyle(fontSize: size * 0.4, fontWeight: FontWeight.w800, color: Colors.white)),
      ),
    );
    final url = profile.avatarUrl;
    if (url == null) return initials;

    // Signed URL (30 min): on expiry the image fails and initials show until the profile reloads.
    return ClipRRect(
      borderRadius: shape,
      child: Image.network(url, width: size, height: size, fit: BoxFit.cover, errorBuilder: (_, _, _) => initials),
    );
  }
}
