import 'package:flutter/material.dart';

/// LIVERN colours, taken from the web app so both feel like one product.
class AppColors {
  const AppColors._();

  static const brand = Color(0xFF176B4A);
  static const brandDark = Color(0xFF163D2E);
  static const accent = Color(0xFF53A77D);
  static const ink = Color(0xFF14251E);
  static const muted = Color(0xFF718078);
  static const background = Color(0xFFF4F7F5);
  static const surface = Colors.white;
  static const line = Color(0xFFE3E9E5);
  static const danger = Color(0xFF9E3327);
  static const dangerSoft = Color(0xFFFFF3F1);
  static const warning = Color(0xFFB7791F);
  static const warningSoft = Color(0xFFFFF5E1);
  static const success = Color(0xFF2F8F5B);
  static const successSoft = Color(0xFFE8F5EE);
  static const motion = Color(0xFF53A77D);
  static const still = Color(0xFFE6ECE8);
  static const doorOpen = Color(0xFFD99A2B);
  static const rest = Color(0xFF5B6FB5);
}

/// Spacing steps used everywhere, so screens stay compact and consistent.
class Gap {
  const Gap._();

  static const double xs = 4;
  static const double s = 8;
  static const double m = 12;
  static const double l = 16;
  static const double xl = 24;
}

class AppTheme {
  const AppTheme._();

  static ThemeData light() {
    final scheme = ColorScheme.fromSeed(
      seedColor: AppColors.brand,
      primary: AppColors.brand,
      surface: AppColors.surface,
      error: AppColors.danger,
    );

    return ThemeData(
      useMaterial3: true,
      colorScheme: scheme,
      scaffoldBackgroundColor: AppColors.background,
      visualDensity: VisualDensity.compact,
      appBarTheme: const AppBarTheme(
        backgroundColor: AppColors.background,
        foregroundColor: AppColors.ink,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        titleTextStyle: TextStyle(color: AppColors.ink, fontSize: 18, fontWeight: FontWeight.w700),
      ),
      cardTheme: CardThemeData(
        color: AppColors.surface,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: const BorderSide(color: AppColors.line),
        ),
      ),
      listTileTheme: const ListTileThemeData(
        dense: true,
        contentPadding: EdgeInsets.symmetric(horizontal: Gap.l),
        minVerticalPadding: Gap.s,
      ),
      dividerTheme: const DividerThemeData(color: AppColors.line, space: 1, thickness: 1),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: AppColors.surface,
        isDense: true,
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(10),
          borderSide: const BorderSide(color: AppColors.line),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size.fromHeight(46),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
        ),
      ),
      navigationBarTheme: NavigationBarThemeData(
        height: 64,
        backgroundColor: AppColors.surface,
        indicatorColor: AppColors.successSoft,
        labelTextStyle: WidgetStateProperty.all(const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
      ),
      snackBarTheme: const SnackBarThemeData(behavior: SnackBarBehavior.floating),
    );
  }
}
