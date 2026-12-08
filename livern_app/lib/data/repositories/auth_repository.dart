import 'dart:io';

import '../../core/network/api_client.dart';
import '../../core/storage/token_storage.dart';
import '../models/json.dart';
import '../models/user.dart';

/// Sign-in, registration and the session token.
class AuthRepository {
  AuthRepository({required ApiClient api, required TokenStorage tokens}) : _api = api, _tokens = tokens;

  final ApiClient _api;
  final TokenStorage _tokens;

  static String get _deviceName => 'LIVERN app (${Platform.operatingSystem})';

  Future<bool> hasSession() async => (await _tokens.read()) != null;

  Future<AppUser> login({required String email, required String password}) async {
    final json = await _api.post(
      '/auth/login',
      body: {'email': email.trim(), 'password': password, 'device_name': _deviceName},
    );

    return _storeSession(json);
  }

  Future<AppUser> register({
    required String name,
    required String email,
    required String householdName,
    required String password,
  }) async {
    final json = await _api.post(
      '/auth/register',
      body: {
        'name': name.trim(),
        'email': email.trim(),
        'household_name': householdName.trim(),
        'password': password,
        'password_confirmation': password,
        'device_name': _deviceName,
      },
    );

    return _storeSession(json);
  }

  Future<AppUser> currentUser() async => AppUser.fromJson(obj((await _api.get('/auth/me'))['user']));

  Future<void> resendVerification() => _api.post('/auth/email/resend');

  Future<void> forgotPassword(String email) => _api.post('/auth/forgot-password', body: {'email': email.trim()});

  /// Revokes the token on the server (and its push token), then forgets it locally.
  Future<void> logout({String? pushToken}) async {
    try {
      await _api.post('/auth/logout', body: {'push_token': ?pushToken});
    } finally {
      await _tokens.clear();
    }
  }

  Future<void> clearLocalSession() => _tokens.clear();

  Future<AppUser> _storeSession(Json json) async {
    await _tokens.write(str(json['token']));

    return AppUser.fromJson(obj(json['user']));
  }
}
