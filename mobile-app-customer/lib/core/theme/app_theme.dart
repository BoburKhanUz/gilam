import 'package:flutter/material.dart';

/// Design tokens — "Premium Minimal": one deep petrol primary, a warm
/// off-white canvas with white surfaces, amber only for "action needed",
/// hairline borders instead of shadows, 56 dp primary buttons
/// (CUSTOMER_MOBILE_APP.md §4, docs/mobile/UX_FLOW.md "Design system").
abstract final class AppColors {
  static const brand = Color(0xFF0B5C7A); // petrol — 7.4:1 on white
  static const attention = Color(0xFFB45309); // amber 700 — AA on white
  static const success = Color(0xFF15803D); // green 700
  static const danger = Color(0xFFB42318); // red — 6.6:1 on white
}

abstract final class Gaps {
  static const xs = 4.0;
  static const s = 8.0;
  static const m = 12.0;
  static const l = 16.0;
  static const xl = 24.0;
  static const xxl = 32.0;
}

/// Corner radii: four values only.
abstract final class Radii {
  /// Small labels and tags.
  static const tag = 8.0;

  /// Buttons, inputs, segmented controls.
  static const control = 14.0;

  /// Cards, grouped sections, maps, skeletons.
  static const container = 20.0;

  /// Top corners of bottom sheets.
  static const sheet = 28.0;
}

/// Semantic status colours that follow the light / dark theme.
@immutable
class StatusColors extends ThemeExtension<StatusColors> {
  const StatusColors({
    required this.success,
    required this.successContainer,
    required this.attention,
    required this.attentionContainer,
    required this.onAttentionContainer,
  });

  static const light = StatusColors(
    success: AppColors.success,
    successContainer: Color(0xFFEAF5EE),
    attention: AppColors.attention,
    attentionContainer: Color(0xFFFBF1E6),
    onAttentionContainer: Color(0xFF9A4708),
  );

  static const dark = StatusColors(
    success: Color(0xFF5CC98A),
    successContainer: Color(0xFF12291C),
    attention: Color(0xFFF0A35E),
    attentionContainer: Color(0xFF33240F),
    onAttentionContainer: Color(0xFFF0A35E),
  );

  /// The theme's status colours (light ones when the theme has none).
  static StatusColors of(BuildContext context) => Theme.of(context).extension<StatusColors>() ?? light;

  final Color success;
  final Color successContainer;

  /// "Action needed" (final price awaiting confirmation, overpayment).
  final Color attention;
  final Color attentionContainer;
  final Color onAttentionContainer;

  @override
  StatusColors copyWith({
    Color? success,
    Color? successContainer,
    Color? attention,
    Color? attentionContainer,
    Color? onAttentionContainer,
  }) => StatusColors(
    success: success ?? this.success,
    successContainer: successContainer ?? this.successContainer,
    attention: attention ?? this.attention,
    attentionContainer: attentionContainer ?? this.attentionContainer,
    onAttentionContainer: onAttentionContainer ?? this.onAttentionContainer,
  );

  @override
  StatusColors lerp(StatusColors? other, double t) {
    if (other == null) return this;

    return StatusColors(
      success: Color.lerp(success, other.success, t)!,
      successContainer: Color.lerp(successContainer, other.successContainer, t)!,
      attention: Color.lerp(attention, other.attention, t)!,
      attentionContainer: Color.lerp(attentionContainer, other.attentionContainer, t)!,
      onAttentionContainer: Color.lerp(onAttentionContainer, other.onAttentionContainer, t)!,
    );
  }
}

abstract final class AppTheme {
  static ThemeData light() => _build(_lightScheme, background: const Color(0xFFF7F7F5), status: StatusColors.light);

  static ThemeData dark() => _build(_darkScheme, background: const Color(0xFF0E1113), status: StatusColors.dark);

  /// Explicit roles instead of seed-generated pastel tints.
  static final _lightScheme = ColorScheme.fromSeed(seedColor: AppColors.brand).copyWith(
    primary: AppColors.brand,
    onPrimary: Colors.white,
    primaryContainer: const Color(0xFFE5EFF3),
    onPrimaryContainer: AppColors.brand,
    secondary: const Color(0xFF5B6369),
    onSecondary: Colors.white,
    secondaryContainer: const Color(0xFFF0F1EF),
    onSecondaryContainer: const Color(0xFF14181B),
    tertiaryContainer: const Color(0xFFFDF6E3),
    onTertiaryContainer: const Color(0xFF7A4A03),
    error: AppColors.danger,
    onError: Colors.white,
    errorContainer: const Color(0xFFFDECEA),
    onErrorContainer: const Color(0xFF8C1D13),
    surface: Colors.white,
    onSurface: const Color(0xFF14181B),
    onSurfaceVariant: const Color(0xFF5B6369),
    surfaceContainerLowest: Colors.white,
    surfaceContainerLow: const Color(0xFFFAFAF9),
    surfaceContainer: const Color(0xFFF4F5F3),
    surfaceContainerHigh: const Color(0xFFF0F1EF),
    surfaceContainerHighest: const Color(0xFFEAEBE8),
    outline: const Color(0xFF848C91),
    outlineVariant: const Color(0xFFE3E5E2),
    inverseSurface: const Color(0xFF14181B),
    onInverseSurface: const Color(0xFFF7F7F5),
    inversePrimary: const Color(0xFF6CC0DD),
    surfaceTint: Colors.transparent,
  );

  static final _darkScheme = ColorScheme.fromSeed(seedColor: AppColors.brand, brightness: Brightness.dark).copyWith(
    primary: const Color(0xFF6CC0DD),
    onPrimary: const Color(0xFF062A38),
    primaryContainer: const Color(0xFF12303C),
    onPrimaryContainer: const Color(0xFFBFE3F0),
    secondary: const Color(0xFFA4ADB3),
    onSecondary: const Color(0xFF0E1113),
    secondaryContainer: const Color(0xFF1E2327),
    onSecondaryContainer: const Color(0xFFECEFF1),
    tertiaryContainer: const Color(0xFF2E2610),
    onTertiaryContainer: const Color(0xFFE3B341),
    error: const Color(0xFFF2867A),
    onError: const Color(0xFF3A1A17),
    errorContainer: const Color(0xFF3A1A17),
    onErrorContainer: const Color(0xFFF2867A),
    surface: const Color(0xFF161A1D),
    onSurface: const Color(0xFFECEFF1),
    onSurfaceVariant: const Color(0xFFA4ADB3),
    surfaceContainerLowest: const Color(0xFF0E1113),
    surfaceContainerLow: const Color(0xFF13171A),
    surfaceContainer: const Color(0xFF161A1D),
    surfaceContainerHigh: const Color(0xFF1E2327),
    surfaceContainerHighest: const Color(0xFF252B2F),
    outline: const Color(0xFF6B747A),
    outlineVariant: const Color(0xFF2A3035),
    inverseSurface: const Color(0xFFECEFF1),
    onInverseSurface: const Color(0xFF14181B),
    inversePrimary: AppColors.brand,
    surfaceTint: Colors.transparent,
  );

  static ThemeData _build(ColorScheme scheme, {required Color background, required StatusColors status}) {
    final control = RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.control));
    final base = ThemeData(colorScheme: scheme, useMaterial3: true);
    final text = _textTheme(base.textTheme).apply(bodyColor: scheme.onSurface, displayColor: scheme.onSurface);
    OutlineInputBorder inputBorder([BorderSide side = BorderSide.none]) =>
        OutlineInputBorder(borderRadius: BorderRadius.circular(Radii.control), borderSide: side);

    return base.copyWith(
      extensions: [status],
      textTheme: text,
      scaffoldBackgroundColor: background,
      dividerTheme: DividerThemeData(color: scheme.outlineVariant, thickness: 1, space: 1),
      appBarTheme: AppBarTheme(
        centerTitle: false,
        elevation: 0,
        scrolledUnderElevation: 0,
        backgroundColor: background,
        foregroundColor: scheme.onSurface,
        surfaceTintColor: Colors.transparent,
        titleTextStyle: text.titleLarge?.copyWith(fontSize: 20, fontWeight: FontWeight.w700, letterSpacing: -0.2),
      ),
      cardTheme: CardThemeData(
        elevation: 0,
        margin: EdgeInsets.zero,
        color: scheme.surface,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(Radii.container),
          side: BorderSide(color: scheme.outlineVariant),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size.fromHeight(56),
          shape: control,
          elevation: 0,
          textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600, letterSpacing: 0.1),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size.fromHeight(56),
          shape: control,
          foregroundColor: scheme.onSurface,
          side: BorderSide(color: scheme.outline),
          textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600, letterSpacing: 0.1),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          minimumSize: const Size(48, 48),
          shape: control,
          textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600),
        ),
      ),
      iconButtonTheme: IconButtonThemeData(style: IconButton.styleFrom(minimumSize: const Size(48, 48))),
      floatingActionButtonTheme: FloatingActionButtonThemeData(
        elevation: 1,
        highlightElevation: 2,
        backgroundColor: scheme.primary,
        foregroundColor: scheme.onPrimary,
        shape: control,
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: scheme.surfaceContainerHigh,
        border: inputBorder(),
        enabledBorder: inputBorder(),
        disabledBorder: inputBorder(),
        focusedBorder: inputBorder(BorderSide(color: scheme.primary, width: 1.5)),
        errorBorder: inputBorder(BorderSide(color: scheme.error, width: 1.5)),
        focusedErrorBorder: inputBorder(BorderSide(color: scheme.error, width: 1.5)),
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
        labelStyle: TextStyle(color: scheme.onSurfaceVariant, fontSize: 15),
        floatingLabelStyle: WidgetStateTextStyle.resolveWith(
          (states) => TextStyle(
            color: states.contains(WidgetState.error)
                ? scheme.error
                : states.contains(WidgetState.focused)
                ? scheme.primary
                : scheme.onSurfaceVariant,
            fontWeight: FontWeight.w500,
          ),
        ),
        hintStyle: TextStyle(color: scheme.onSurfaceVariant.withValues(alpha: 0.8), fontSize: 15),
        helperStyle: TextStyle(color: scheme.onSurfaceVariant, fontSize: 13, height: 18 / 13),
        errorStyle: TextStyle(color: scheme.error, fontSize: 13, height: 18 / 13, fontWeight: FontWeight.w500),
        prefixIconColor: scheme.onSurfaceVariant,
        suffixIconColor: scheme.onSurfaceVariant,
      ),
      chipTheme: ChipThemeData(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.tag)),
        side: BorderSide(color: scheme.outlineVariant),
        backgroundColor: scheme.surface,
        selectedColor: scheme.primaryContainer,
        labelStyle: TextStyle(fontSize: 14, fontWeight: FontWeight.w500, color: scheme.onSurface),
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
        showCheckmark: false,
      ),
      segmentedButtonTheme: SegmentedButtonThemeData(
        style: SegmentedButton.styleFrom(
          shape: control,
          side: BorderSide(color: scheme.outlineVariant),
          selectedBackgroundColor: scheme.primaryContainer,
          selectedForegroundColor: scheme.onPrimaryContainer,
          textStyle: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
        ),
      ),
      navigationBarTheme: NavigationBarThemeData(
        height: 68,
        elevation: 0,
        backgroundColor: scheme.surface,
        surfaceTintColor: Colors.transparent,
        shadowColor: Colors.transparent,
        indicatorColor: scheme.primaryContainer,
        indicatorShape: control,
        iconTheme: WidgetStateProperty.resolveWith(
          (states) => IconThemeData(
            size: 24,
            color: states.contains(WidgetState.selected) ? scheme.primary : scheme.onSurfaceVariant,
          ),
        ),
        labelTextStyle: WidgetStateProperty.resolveWith(
          (states) => TextStyle(
            fontSize: 12,
            fontWeight: states.contains(WidgetState.selected) ? FontWeight.w600 : FontWeight.w500,
            color: states.contains(WidgetState.selected) ? scheme.primary : scheme.onSurfaceVariant,
          ),
        ),
      ),
      tabBarTheme: TabBarThemeData(
        labelColor: scheme.primary,
        unselectedLabelColor: scheme.onSurfaceVariant,
        indicatorColor: scheme.primary,
        dividerColor: scheme.outlineVariant,
        labelStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600),
        unselectedLabelStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w500),
      ),
      listTileTheme: ListTileThemeData(
        minVerticalPadding: 12,
        iconColor: scheme.onSurfaceVariant,
        titleTextStyle: text.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
        subtitleTextStyle: text.bodyMedium?.copyWith(color: scheme.onSurfaceVariant),
      ),
      switchTheme: SwitchThemeData(
        trackOutlineColor: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected) ? Colors.transparent : scheme.outline,
        ),
      ),
      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: scheme.surface,
        surfaceTintColor: Colors.transparent,
        dragHandleColor: scheme.outline,
        dragHandleSize: const Size(36, 4),
        shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(Radii.sheet))),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: scheme.surface,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.container)),
        titleTextStyle: text.titleLarge?.copyWith(fontWeight: FontWeight.w700),
        contentTextStyle: text.bodyLarge?.copyWith(color: scheme.onSurfaceVariant),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: scheme.inverseSurface,
        contentTextStyle: TextStyle(color: scheme.onInverseSurface, fontSize: 15),
        shape: control,
        elevation: 2,
      ),
      progressIndicatorTheme: ProgressIndicatorThemeData(
        color: scheme.primary,
        linearTrackColor: scheme.surfaceContainerHigh,
      ),
      badgeTheme: BadgeThemeData(backgroundColor: scheme.error, textColor: scheme.onError),
    );
  }

  /// Clear hierarchy, nothing below 13 sp.
  static TextTheme _textTheme(TextTheme t) {
    TextStyle? size(TextStyle? s, double fontSize, double height, FontWeight weight, [double spacing = 0]) =>
        s?.copyWith(fontSize: fontSize, height: height / fontSize, fontWeight: weight, letterSpacing: spacing);

    return t.copyWith(
      headlineMedium: size(t.headlineMedium, 28, 34, FontWeight.w700, -0.3),
      headlineSmall: size(t.headlineSmall, 26, 32, FontWeight.w700, -0.3),
      titleLarge: size(t.titleLarge, 20, 26, FontWeight.w600, -0.2),
      titleMedium: size(t.titleMedium, 17, 22, FontWeight.w600, -0.1),
      titleSmall: size(t.titleSmall, 15, 20, FontWeight.w600),
      bodyLarge: size(t.bodyLarge, 16, 24, FontWeight.w400),
      bodyMedium: size(t.bodyMedium, 15, 22, FontWeight.w400),
      bodySmall: size(t.bodySmall, 13, 18, FontWeight.w400),
      labelLarge: size(t.labelLarge, 14, 20, FontWeight.w600),
      labelMedium: size(t.labelMedium, 13, 18, FontWeight.w500),
    );
  }
}
