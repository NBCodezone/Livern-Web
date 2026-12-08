import '../../core/network/api_client.dart';

/// Registers this phone's Firebase token so the server can send push alerts to it.
class PushTokenRepository {
  PushTokenRepository({required ApiClient api}) : _api = api;

  final ApiClient _api;

  Future<void> register({required String token, required String platform}) =>
      _api.post('/push-tokens', body: {'token': token, 'platform': platform});

  Future<void> unregister(String token) => _api.delete('/push-tokens', body: {'token': token});
}
