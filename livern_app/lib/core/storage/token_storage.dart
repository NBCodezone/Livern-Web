import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Keeps the Sanctum bearer token in the platform keychain / keystore (never in plain prefs).
class TokenStorage {
  TokenStorage([FlutterSecureStorage? storage]) : _storage = storage ?? const FlutterSecureStorage();

  static const _tokenKey = 'livern_api_token';

  final FlutterSecureStorage _storage;
  String? _cachedToken;

  Future<String?> read() async => _cachedToken ??= await _storage.read(key: _tokenKey);

  Future<void> write(String token) async {
    _cachedToken = token;
    await _storage.write(key: _tokenKey, value: token);
  }

  Future<void> clear() async {
    _cachedToken = null;
    await _storage.delete(key: _tokenKey);
  }
}
