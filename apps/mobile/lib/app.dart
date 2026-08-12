import 'package:flutter/material.dart';

import 'core/theme/mobile_theme.dart';
import 'features/home/mobile_home_shell.dart';
import 'features/journeys/connected_mobile_workspace.dart';

class SchoolMobileApp extends StatelessWidget {
  const SchoolMobileApp({super.key, this.gateway});

  final MobileJourneyGateway? gateway;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'School ERP + LMS',
      debugShowCheckedModeBanner: false,
      theme: MobileTheme.light(),
      darkTheme: MobileTheme.dark(),
      themeMode: ThemeMode.system,
      supportedLocales: const [Locale('en'), Locale('ur'), Locale('ar')],
      home: MobileHomeShell(gateway: gateway),
    );
  }
}
