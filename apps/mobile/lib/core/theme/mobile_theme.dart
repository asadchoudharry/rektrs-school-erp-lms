import 'package:flutter/material.dart';

abstract final class MobileTheme {
  static const violet = Color(0xFF6D4AFF);
  static const ink = Color(0xFF182230);
  static const cloud = Color(0xFFF5F6FA);
  static const mint = Color(0xFF1D9D75);
  static const amber = Color(0xFFE98731);

  static ThemeData light() {
    final scheme = ColorScheme.fromSeed(
      seedColor: violet,
      brightness: Brightness.light,
      surface: Colors.white,
    );
    return ThemeData(
      colorScheme: scheme,
      scaffoldBackgroundColor: cloud,
      useMaterial3: true,
      fontFamily: 'Inter',
      cardTheme: const CardThemeData(
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.all(Radius.circular(20)),
          side: BorderSide(color: Color(0xFFE7E9F0)),
        ),
      ),
      navigationBarTheme: NavigationBarThemeData(
        height: 72,
        indicatorColor: violet.withValues(alpha: .12),
        labelTextStyle: const WidgetStatePropertyAll(TextStyle(fontSize: 11, fontWeight: FontWeight.w700)),
      ),
    );
  }

  static ThemeData dark() {
    return light().copyWith(
      brightness: Brightness.dark,
      scaffoldBackgroundColor: const Color(0xFF111620),
      colorScheme: ColorScheme.fromSeed(
        seedColor: violet,
        brightness: Brightness.dark,
        surface: const Color(0xFF1A2130),
      ),
    );
  }
}
