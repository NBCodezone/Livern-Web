/// App-wide settings. Override the API address at build time:
///
///   flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
///
/// Android emulator → 10.0.2.2, iOS simulator → 127.0.0.1, real phone → the PC's LAN IP.
class AppConfig {
  const AppConfig._();

  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://livern.nisalwickramasinghe.site/api/v1',
  );

  /// How often an open household screen asks the server whether anything changed.
  static const Duration livePollInterval = Duration(seconds: 15);

  /// How many rows a section shows before the "Show more" button.
  static const int previewCount = 5;

  static const Duration requestTimeout = Duration(seconds: 30);
}
