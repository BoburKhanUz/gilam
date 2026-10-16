import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/routing/app_router.dart';
import '../../../core/theme/app_theme.dart';
import '../../../shared/widgets/context_ext.dart';
import '../../profile/presentation/language_screen.dart';
import '../application/session_controller.dart';
import 'splash_screen.dart';

class WelcomeScreen extends ConsumerWidget {
  const WelcomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final expired = ref.watch(sessionProvider).value?.expired ?? false;

    return Scaffold(
      body: SafeArea(
        child: LayoutBuilder(
          builder: (context, constraints) => SingleChildScrollView(
            padding: const EdgeInsets.all(Gaps.xl),
            child: ConstrainedBox(
              constraints: BoxConstraints(minHeight: constraints.maxHeight - Gaps.xl * 2),
              child: IntrinsicHeight(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const Align(alignment: Alignment.topRight, child: LanguageToggle()),
                    const SizedBox(height: Gaps.xxl),
                    const Align(alignment: Alignment.centerLeft, child: BrandMark(size: 64)),
                    const SizedBox(height: Gaps.xl),
                    Text(
                      context.l10n.welcomeTitle,
                      style: context.theme.textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w700),
                    ),
                    const SizedBox(height: Gaps.m),
                    Text(
                      context.l10n.welcomeSubtitle,
                      style: context.theme.textTheme.bodyLarge?.copyWith(color: context.colors.onSurfaceVariant),
                    ),
                    if (expired) ...[
                      const SizedBox(height: Gaps.xl),
                      Container(
                        padding: const EdgeInsets.all(Gaps.l),
                        decoration: BoxDecoration(
                          color: context.colors.tertiaryContainer,
                          borderRadius: BorderRadius.circular(Radii.control),
                        ),
                        child: Row(
                          children: [
                            Icon(Icons.lock_clock_outlined, color: context.colors.onTertiaryContainer),
                            const SizedBox(width: Gaps.m),
                            Expanded(
                              child: Text(
                                context.l10n.sessionExpired,
                                style: TextStyle(
                                  color: context.colors.onTertiaryContainer,
                                  fontWeight: FontWeight.w500,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                    const Spacer(),
                    const SizedBox(height: Gaps.xxl),
                    FilledButton(onPressed: () => context.push(Routes.register), child: Text(context.l10n.signUp)),
                    const SizedBox(height: Gaps.m),
                    OutlinedButton(onPressed: () => context.push(Routes.login), child: Text(context.l10n.signIn)),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
