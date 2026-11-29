import 'package:flutter/material.dart';

class UcoColors {
  static const canvas = Color(0xFFF9F9F7);
  static const surfaceLow = Color(0xFFF4F4F2);
  static const card = Color(0xFFFFFFFF);
  static const charcoal = Color(0xFF1A1C19);
  static const charcoalDeep = Color(0xFF121411);
  static const charcoalOlive = Color(0xFF232B19);
  static const charcoalSurface = Color(0xFF2F3130);
  static const lime = Color(0xFFB6F500);
  static const limeDeep = Color(0xFF4B6700);
  static const softLimeBg = Color(0xFFEEF7D0);
  static const ink = Color(0xFF141513);
  static const mutedInk = Color(0xFF7A7D78);
  static const border = Color(0xFFE6E7E3);
  static const amber = Color(0xFFF59E0B);
  static const danger = Color(0xFFBA1A1A);

  static const heroGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [charcoalDeep, charcoal, charcoalOlive],
    stops: [0.0, 0.55, 1.0],
  );

  static List<BoxShadow> get softCardShadow => const [
        BoxShadow(
          color: Color(0x0F141513),
          blurRadius: 24,
          offset: Offset(0, 8),
        ),
      ];

  static List<BoxShadow> get limeButtonShadow => const [
        BoxShadow(
          color: Color(0x55B6F500),
          blurRadius: 24,
          offset: Offset(0, 10),
        ),
      ];
}

class UcoTheme {
  static ThemeData light() {
    return ThemeData(
      useMaterial3: true,
      scaffoldBackgroundColor: UcoColors.canvas,
      colorScheme: const ColorScheme.light(
        primary: UcoColors.charcoal,
        secondary: UcoColors.lime,
        surface: UcoColors.card,
        error: UcoColors.danger,
        onPrimary: Colors.white,
        onSecondary: UcoColors.ink,
        onSurface: UcoColors.ink,
      ),
      appBarTheme: const AppBarTheme(
        backgroundColor: UcoColors.canvas,
        foregroundColor: UcoColors.ink,
        elevation: 0,
        scrolledUnderElevation: 0,
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: UcoColors.canvas,
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(18),
          borderSide: BorderSide.none,
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(18),
          borderSide: BorderSide.none,
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(18),
          borderSide: const BorderSide(color: UcoColors.charcoal, width: 1.5),
        ),
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      ),
    );
  }
}
