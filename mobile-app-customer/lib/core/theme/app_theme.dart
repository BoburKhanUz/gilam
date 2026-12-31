import 'package:flutter/material.dart';

import '../../shared/widgets/line_icon.dart';

/// The brand's own colours (GilamGo): the same in light and dark. For blocks
/// that are the brand itself (welcome, the Home banner, the order button);
/// everything else uses the theme's [ColorScheme] and [StatusColors].
abstract final class BrandColors {
  static const navy = Color(0xFF1E2A78); // 12:1 on white
  static const navyDeep = Color(0xFF141B52);
  static const red = Color(0xFFC4372B); // 5.3:1 on white
  static const cream = Color(0xFFF6E7CF);

  /// Secondary text on [navy] (8:1).
  static const onNavyMuted = Color(0xFFD3D8F2);
}

/// The app's typefaces, bundled (assets/fonts).
abstract final class Fonts {
  static const body = 'Onest';

  /// Headings and amounts. Manrope has no Uzbek ʻ ʼ and no ғ қ ҳ: those
  /// letters come from [body].
  static const display = 'Manrope';

  /// The name "GilamGo" only: slanted and heavy like the letters of the sign.
  static const _logotype = 'Poppins';

  static TextStyle logotype({required double size, required Color color}) => TextStyle(
    fontFamily: _logotype,
    fontWeight: FontWeight.w800,
    fontStyle: FontStyle.italic,
    fontSize: size,
    height: 1.2,
    color: color,
  );

  static TextStyle heading(TextStyle? base) =>
      (base ?? const TextStyle()).copyWith(fontFamily: display, fontFamilyFallback: const [body]);
}

abstract final class Gaps {
  static const xs = 4.0;
  static const s = 8.0;
  static const m = 12.0;
  static const l = 16.0;

  /// The edge of a screen.
  static const page = 20.0;
  static const xl = 24.0;
  static const xxl = 32.0;
}

/// Corner radii.
abstract final class Radii {
  /// Progress bars and other small corners.
  static const tag = 8.0;

  /// The chosen part of a segmented control, small fields.
  static const segment = 12.0;

  /// Icon tiles and the buttons inside a card.
  static const tile = 13.0;

  /// Text fields.
  static const field = 14.0;

  /// Buttons, segmented controls.
  static const control = 16.0;

  /// Small cards: a notice, a contact, a list of prices.
  static const panel = 18.0;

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
    required this.onSuccessContainer,
    required this.attention,
    required this.attentionContainer,
    required this.onAttentionContainer,
  });

  static const light = StatusColors(
    success: Color(0xFF17794A),
    successContainer: Color(0xFFE3F4EB),
    onSuccessContainer: Color(0xFF0F5C37),
    attention: Color(0xFF8A5A00),
    attentionContainer: Color(0xFFFFF1D0),
    onAttentionContainer: Color(0xFF6B4400),
  );

  static const dark = StatusColors(
    success: Color(0xFF5CC98A),
    successContainer: Color(0xFF12301F),
    onSuccessContainer: Color(0xFF8FE0B1),
    attention: Color(0xFFF2C063),
    attentionContainer: Color(0xFF362A10),
    onAttentionContainer: Color(0xFFF2C063),
  );

  /// The theme's status colours (light ones when the theme has none).
  static StatusColors of(BuildContext context) => Theme.of(context).extension<StatusColors>() ?? light;

  final Color success;
  final Color successContainer;
  final Color onSuccessContainer;

  /// "Action needed" (final price awaiting confirmation, overpayment).
  final Color attention;
  final Color attentionContainer;
  final Color onAttentionContainer;

  @override
  StatusColors copyWith({
    Color? success,
    Color? successContainer,
    Color? onSuccessContainer,
    Color? attention,
    Color? attentionContainer,
    Color? onAttentionContainer,
  }) => StatusColors(
    success: success ?? this.success,
    successContainer: successContainer ?? this.successContainer,
    onSuccessContainer: onSuccessContainer ?? this.onSuccessContainer,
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
      onSuccessContainer: Color.lerp(onSuccessContainer, other.onSuccessContainer, t)!,
      attention: Color.lerp(attention, other.attention, t)!,
      attentionContainer: Color.lerp(attentionContainer, other.attentionContainer, t)!,
      onAttentionContainer: Color.lerp(onAttentionContainer, other.onAttentionContainer, t)!,
    );
  }
}

abstract final class AppTheme {
  static ThemeData light() => _build(_lightScheme, background: const Color(0xFFF4F5FA), status: StatusColors.light);

  static ThemeData dark() => _build(_darkScheme, background: const Color(0xFF0D1022), status: StatusColors.dark);

  /// The track of a segmented control.
  static Color track(ColorScheme scheme) =>
      scheme.brightness == Brightness.light ? const Color(0xFFE1E4F1) : scheme.surfaceContainerHighest;

  /// Text on a tinted surface that is quieter than the main text.
  static Color quiet(ColorScheme scheme) =>
      scheme.brightness == Brightness.light ? const Color(0xFF454B66) : scheme.onSurfaceVariant;

  /// Hairlines inside a card.
  static Color hairline(ColorScheme scheme) => scheme.surfaceContainerHigh;

  /// The edge of a field that is not in use.
  static Color fieldEdge(ColorScheme scheme) =>
      scheme.brightness == Brightness.light ? const Color(0xFFB9BED6) : scheme.outline;

  /// Explicit roles instead of seed-generated pastel tints.
  static final _lightScheme = ColorScheme.fromSeed(seedColor: BrandColors.navy).copyWith(
    primary: BrandColors.navy,
    onPrimary: Colors.white,
    primaryContainer: const Color(0xFFE8EAF8),
    onPrimaryContainer: BrandColors.navy,
    secondary: const Color(0xFF5A6079),
    onSecondary: Colors.white,
    secondaryContainer: const Color(0xFFE8EAF8),
    onSecondaryContainer: BrandColors.navy,
    tertiary: BrandColors.red,
    onTertiary: Colors.white,
    tertiaryContainer: const Color(0xFFFFF1D0),
    onTertiaryContainer: const Color(0xFF6B4400),
    error: const Color(0xFFA32A20),
    onError: Colors.white,
    errorContainer: const Color(0xFFFBEAE7),
    onErrorContainer: const Color(0xFF8E2018),
    surface: Colors.white,
    onSurface: const Color(0xFF14172B),
    onSurfaceVariant: const Color(0xFF5A6079),
    surfaceContainerLowest: Colors.white,
    surfaceContainerLow: const Color(0xFFF9FAFD),
    surfaceContainer: const Color(0xFFF4F5FA),
    surfaceContainerHigh: const Color(0xFFECEEF6),
    surfaceContainerHighest: const Color(0xFFDDE0EE),
    outline: const Color(0xFF8087A3),
    outlineVariant: const Color(0xFFDDE0EE),
    inverseSurface: BrandColors.navyDeep,
    onInverseSurface: Colors.white,
    inversePrimary: const Color(0xFFB4BDFF),
    surfaceTint: Colors.transparent,
  );

  static final _darkScheme = ColorScheme.fromSeed(seedColor: BrandColors.navy, brightness: Brightness.dark).copyWith(
    primary: const Color(0xFFB4BDFF),
    onPrimary: const Color(0xFF111742),
    primaryContainer: const Color(0xFF252D5C),
    onPrimaryContainer: const Color(0xFFDDE1FF),
    secondary: const Color(0xFFA7ADC8),
    onSecondary: const Color(0xFF0D1022),
    secondaryContainer: const Color(0xFF252D5C),
    onSecondaryContainer: const Color(0xFFDDE1FF),
    tertiary: const Color(0xFFFF8A7A),
    onTertiary: const Color(0xFF3B100B),
    tertiaryContainer: const Color(0xFF362A10),
    onTertiaryContainer: const Color(0xFFF2C063),
    error: const Color(0xFFFF9486),
    onError: const Color(0xFF3B100B),
    errorContainer: const Color(0xFF41181A),
    onErrorContainer: const Color(0xFFFFB4A9),
    surface: const Color(0xFF171B33),
    onSurface: const Color(0xFFECEEF8),
    onSurfaceVariant: const Color(0xFFA7ADC8),
    surfaceContainerLowest: const Color(0xFF0D1022),
    surfaceContainerLow: const Color(0xFF13172C),
    surfaceContainer: const Color(0xFF13172C),
    surfaceContainerHigh: const Color(0xFF212640),
    surfaceContainerHighest: const Color(0xFF2D3354),
    outline: const Color(0xFF747B9C),
    outlineVariant: const Color(0xFF2A3052),
    inverseSurface: const Color(0xFFECEEF8),
    onInverseSurface: const Color(0xFF14172B),
    inversePrimary: BrandColors.navy,
    surfaceTint: Colors.transparent,
  );

  static ThemeData _build(ColorScheme scheme, {required Color background, required StatusColors status}) {
    final control = RoundedRectangleBorder(borderRadius: BorderRadius.circular(Radii.control));
    final base = ThemeData(colorScheme: scheme, useMaterial3: true, fontFamily: Fonts.body);
    final text = _textTheme(base.textTheme).apply(bodyColor: scheme.onSurface, displayColor: scheme.onSurface);
    // Component text styles replace the theme's, so each names the typeface.
    TextStyle body(double size, FontWeight weight, {Color? color, double? height}) =>
        TextStyle(fontFamily: Fonts.body, fontSize: size, fontWeight: weight, color: color, height: height);
    OutlineInputBorder inputBorder(Color color, [double width = 1]) => OutlineInputBorder(
      borderRadius: BorderRadius.circular(Radii.field),
      borderSide: BorderSide(color: color, width: width),
    );
    final fieldEdge = AppTheme.fieldEdge(scheme);

    return base.copyWith(
      extensions: [status],
      textTheme: text,
      scaffoldBackgroundColor: background,
      dividerTheme: DividerThemeData(color: scheme.outlineVariant, thickness: 1, space: 1),
      appBarTheme: AppBarTheme(
        centerTitle: false,
        toolbarHeight: 68,
        titleSpacing: Gaps.page,
        elevation: 0,
        scrolledUnderElevation: 0,
        backgroundColor: background,
        foregroundColor: scheme.onSurface,
        surfaceTintColor: Colors.transparent,
        titleTextStyle: text.titleLarge?.copyWith(fontWeight: FontWeight.w800),
      ),
      actionIconTheme: ActionIconThemeData(
        backButtonIconBuilder: (_) => const LineIcon(Icons.arrow_back_rounded, size: 22),
        closeButtonIconBuilder: (_) => const LineIcon(Icons.close_rounded, size: 22),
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
          minimumSize: const Size.fromHeight(52),
          shape: control,
          elevation: 0,
          textStyle: body(16, FontWeight.w600),
          disabledBackgroundColor: scheme.brightness == Brightness.light ? const Color(0xFFD3D7E8) : null,
          disabledForegroundColor: scheme.brightness == Brightness.light ? const Color(0xFF454B66) : null,
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size.fromHeight(52),
          shape: control,
          foregroundColor: scheme.primary,
          side: BorderSide(color: scheme.primary),
          textStyle: body(16, FontWeight.w600),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          minimumSize: const Size(48, 48),
          shape: control,
          textStyle: body(15, FontWeight.w600),
        ),
      ),
      iconButtonTheme: IconButtonThemeData(
        style: IconButton.styleFrom(minimumSize: const Size(48, 48), shape: control),
      ),
      floatingActionButtonTheme: FloatingActionButtonThemeData(
        elevation: 1,
        highlightElevation: 2,
        backgroundColor: scheme.primary,
        foregroundColor: scheme.onPrimary,
        shape: control,
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: scheme.surface,
        border: inputBorder(fieldEdge),
        enabledBorder: inputBorder(fieldEdge),
        disabledBorder: inputBorder(scheme.outlineVariant),
        focusedBorder: inputBorder(scheme.primary, 2),
        errorBorder: inputBorder(scheme.error, 1.5),
        focusedErrorBorder: inputBorder(scheme.error, 2),
        // The outline adds four points of its own at each side.
        contentPadding: const EdgeInsets.symmetric(horizontal: 11, vertical: 14),
        labelStyle: body(15, FontWeight.w400, color: scheme.onSurfaceVariant),
        floatingLabelStyle: WidgetStateTextStyle.resolveWith(
          (states) => TextStyle(
            fontFamily: Fonts.body,
            color: states.contains(WidgetState.error)
                ? scheme.error
                : states.contains(WidgetState.focused)
                ? scheme.primary
                : scheme.onSurfaceVariant,
            fontWeight: FontWeight.w500,
          ),
        ),
        hintStyle: body(16, FontWeight.w400, color: scheme.onSurfaceVariant),
        helperStyle: body(13, FontWeight.w400, color: scheme.onSurfaceVariant, height: 18 / 13),
        errorStyle: body(13, FontWeight.w500, color: scheme.error, height: 18 / 13),
        prefixIconColor: scheme.onSurfaceVariant,
        suffixIconColor: scheme.onSurfaceVariant,
      ),
      // Pills: the chosen one is filled with the primary colour.
      chipTheme: ChipThemeData(
        shape: const StadiumBorder(),
        side: BorderSide(color: fieldEdge),
        color: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected) ? scheme.primary : scheme.surface,
        ),
        labelStyle: body(14, FontWeight.w500).copyWith(
          color: WidgetStateColor.resolveWith(
            (states) => states.contains(WidgetState.selected) ? scheme.onPrimary : scheme.onSurface,
          ),
        ),
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 9),
        showCheckmark: false,
      ),
      segmentedButtonTheme: SegmentedButtonThemeData(
        style: SegmentedButton.styleFrom(
          shape: control,
          side: BorderSide(color: fieldEdge),
          backgroundColor: scheme.surface,
          foregroundColor: scheme.onSurfaceVariant,
          selectedBackgroundColor: scheme.primaryContainer,
          selectedForegroundColor: scheme.onPrimaryContainer,
          textStyle: body(14, FontWeight.w600),
        ),
      ),
      // A segmented control: the chosen tab is a raised pill in a tinted track.
      tabBarTheme: TabBarThemeData(
        labelColor: scheme.brightness == Brightness.light ? scheme.primary : scheme.onSurface,
        unselectedLabelColor: AppTheme.quiet(scheme),
        indicator: BoxDecoration(
          color: scheme.brightness == Brightness.light ? scheme.surface : scheme.primaryContainer,
          borderRadius: BorderRadius.circular(Radii.segment),
        ),
        indicatorSize: TabBarIndicatorSize.tab,
        dividerColor: Colors.transparent,
        splashBorderRadius: BorderRadius.circular(Radii.segment),
        labelStyle: body(15, FontWeight.w600),
        unselectedLabelStyle: body(15, FontWeight.w500),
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
        titleTextStyle: text.titleLarge,
        contentTextStyle: text.bodyLarge?.copyWith(color: scheme.onSurfaceVariant),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: scheme.inverseSurface,
        contentTextStyle: body(15, FontWeight.w400, color: scheme.onInverseSurface),
        shape: control,
        elevation: 2,
      ),
      progressIndicatorTheme: ProgressIndicatorThemeData(
        color: scheme.primary,
        linearTrackColor: scheme.surfaceContainerHighest,
      ),
      badgeTheme: BadgeThemeData(
        backgroundColor: BrandColors.red,
        textColor: Colors.white,
        textStyle: body(11, FontWeight.w600),
      ),
    );
  }

  /// Clear hierarchy, nothing below 13 sp.
  static TextTheme _textTheme(TextTheme t) {
    TextStyle? size(TextStyle? s, double fontSize, double height, FontWeight weight, [double spacing = 0]) =>
        s?.copyWith(fontSize: fontSize, height: height / fontSize, fontWeight: weight, letterSpacing: spacing);
    TextStyle heading(TextStyle? s, double fontSize, double height, FontWeight weight, [double spacing = 0]) =>
        Fonts.heading(size(s, fontSize, height, weight, spacing));

    return t.copyWith(
      headlineMedium: heading(t.headlineMedium, 27, 33, FontWeight.w800, -0.3),
      headlineSmall: heading(t.headlineSmall, 25, 31, FontWeight.w800, -0.2),
      titleLarge: heading(t.titleLarge, 20, 24, FontWeight.w800, -0.1),
      titleMedium: heading(t.titleMedium, 17, 23, FontWeight.w700),
      titleSmall: size(t.titleSmall, 15, 20.25, FontWeight.w600),
      bodyLarge: size(t.bodyLarge, 16, 21.6, FontWeight.w400),
      bodyMedium: size(t.bodyMedium, 15, 20.25, FontWeight.w400),
      bodySmall: size(t.bodySmall, 13, 17.55, FontWeight.w400),
      labelLarge: size(t.labelLarge, 14, 18.9, FontWeight.w600),
      labelMedium: size(t.labelMedium, 13, 17.55, FontWeight.w500),
    );
  }
}
