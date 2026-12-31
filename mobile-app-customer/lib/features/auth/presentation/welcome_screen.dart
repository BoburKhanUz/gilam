import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/brand.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../../shared/widgets/line_icon.dart';
import '../../profile/presentation/language_screen.dart';
import '../application/session_controller.dart';

class WelcomeScreen extends ConsumerWidget {
  const WelcomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final expired = ref.watch(sessionProvider).value?.expired ?? false;

    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        backgroundColor: BrandColors.navy,
        body: SafeArea(
          bottom: false,
          child: LayoutBuilder(
            builder: (context, constraints) => SingleChildScrollView(
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: constraints.maxHeight),
                child: IntrinsicHeight(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      const Padding(
                        padding: EdgeInsets.fromLTRB(Gaps.l + Gaps.xs, Gaps.l, Gaps.l, 0),
                        child: Row(
                          children: [
                            Expanded(
                              child: Align(alignment: Alignment.centerLeft, child: BrandName(onNavy: true)),
                            ),
                            SizedBox(width: Gaps.s),
                            LanguageToggle(),
                          ],
                        ),
                      ),
                      // The carpet takes whatever height the text leaves.
                      Expanded(
                        child: ConstrainedBox(
                          constraints: const BoxConstraints(minHeight: 200),
                          child: const ExcludeSemantics(child: CustomPaint(painter: CarpetPainter())),
                        ),
                      ),
                      _Sheet(expired: expired),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Sheet extends StatelessWidget {
  const _Sheet({required this.expired});

  final bool expired;

  @override
  Widget build(BuildContext context) => Container(
    padding: EdgeInsets.fromLTRB(
      Gaps.l + Gaps.xs,
      Gaps.xl + 2,
      Gaps.l + Gaps.xs,
      Gaps.xl + MediaQuery.paddingOf(context).bottom,
    ),
    decoration: BoxDecoration(
      color: context.colors.surface,
      borderRadius: const BorderRadius.vertical(top: Radius.circular(Radii.sheet)),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // Two lines of about the same length, not one long and one short.
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 320),
            child: Text(context.l10n.welcomeTitle, style: context.theme.textTheme.headlineSmall),
          ),
        ),
        const SizedBox(height: Gaps.s),
        Text(
          context.l10n.welcomeSubtitle,
          style: context.theme.textTheme.bodyMedium?.copyWith(color: context.colors.onSurfaceVariant),
        ),
        if (expired) ...[
          const SizedBox(height: Gaps.l),
          Container(
            padding: const EdgeInsets.all(Gaps.m),
            decoration: BoxDecoration(
              color: context.colors.tertiaryContainer,
              borderRadius: BorderRadius.circular(Radii.control),
            ),
            child: Row(
              children: [
                LineIcon(Icons.lock_clock_outlined, color: context.colors.onTertiaryContainer),
                const SizedBox(width: Gaps.m),
                Expanded(
                  child: Text(
                    context.l10n.sessionExpired,
                    style: TextStyle(color: context.colors.onTertiaryContainer, fontWeight: FontWeight.w500),
                  ),
                ),
              ],
            ),
          ),
        ],
        const SizedBox(height: Gaps.l + Gaps.xs),
        FilledButton(
          style: FilledButton.styleFrom(
            minimumSize: const Size.fromHeight(54),
            textStyle: const TextStyle(fontFamily: Fonts.body, fontSize: 17, fontWeight: FontWeight.w600),
          ),
          onPressed: () => context.push(Routes.login),
          child: Text(context.l10n.signIn),
        ),
      ],
    ),
  );
}
