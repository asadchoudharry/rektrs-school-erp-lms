import 'package:flutter/widgets.dart';

final class MobileAccessibilityProfile {
  const MobileAccessibilityProfile({
    required this.locale,
    required this.textScale,
    required this.reduceMotion,
    required this.highContrast,
  });

  static const supportedLanguageCodes = {'en', 'ur', 'ar'};

  final Locale locale;
  final double textScale;
  final bool reduceMotion;
  final bool highContrast;

  TextDirection get textDirection =>
      const {'ur', 'ar'}.contains(locale.languageCode) ? TextDirection.rtl : TextDirection.ltr;

  double get boundedTextScale => textScale.clamp(1.0, 2.0);

  void validate() {
    if (!supportedLanguageCodes.contains(locale.languageCode)) {
      throw ArgumentError.value(locale.languageCode, 'locale', 'Unsupported mobile locale.');
    }
    if (textScale < 1.0 || textScale > 2.0) {
      throw ArgumentError.value(textScale, 'textScale', 'Dynamic type must remain between 100% and 200%.');
    }
  }
}
