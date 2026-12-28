import 'package:material_ui/material_ui.dart';

enum TenantThemeKey { globalDefault, nigeriaPilotNds }

class BorderWatchTenantTheme {
  const BorderWatchTenantTheme({
    required this.key,
    required this.tenantCode,
    required this.institutionName,
    required this.primaryColor,
    required this.pilotNotice,
    required this.timeZone,
  });

  final TenantThemeKey key;
  final String tenantCode;
  final String institutionName;
  final Color primaryColor;
  final String? pilotNotice;
  final String timeZone;

  static const BorderWatchTenantTheme globalDefault = BorderWatchTenantTheme(
    key: TenantThemeKey.globalDefault,
    tenantCode: 'global-default',
    institutionName: 'BORDERWATCH',
    primaryColor: Color(0xFF1B365D),
    pilotNotice: null,
    timeZone: 'UTC',
  );

  static const BorderWatchTenantTheme nigeriaPilotNds = BorderWatchTenantTheme(
    key: TenantThemeKey.nigeriaPilotNds,
    tenantCode: 'ng-pilot',
    institutionName: 'BORDERWATCH — Nigeria Pilot',
    primaryColor: Color(0xFF007345),
    pilotNotice:
        'Pilot configuration (NDS #007345). Not an official government app unless formally deployed and authorised.',
    timeZone: 'Africa/Lagos',
  );

  ThemeData toThemeData() {
    final colorScheme = ColorScheme.fromSeed(
      seedColor: primaryColor,
      primary: primaryColor,
      surface: Colors.white,
    );

    return ThemeData(
      useMaterial3: true,
      colorScheme: colorScheme,
      scaffoldBackgroundColor: const Color(0xFFF4F6F8),
      appBarTheme: AppBarTheme(
        backgroundColor: Colors.white,
        foregroundColor: const Color(0xFF111827),
        elevation: 0,
        shape: Border(
          bottom: BorderSide(color: primaryColor, width: 2),
        ),
      ),
    );
  }
}
