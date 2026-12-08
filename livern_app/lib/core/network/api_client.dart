import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import '../config/app_config.dart';
import '../storage/token_storage.dart';
import 'api_exception.dart';

/// Thin JSON client for the LIVERN mobile API (`/api/v1`). Adds the bearer token, decodes
/// JSON and turns every failure into an [ApiException]. A 401 is also reported on
/// [unauthorized] so the app can return to the sign-in screen from anywhere.
class ApiClient {
  ApiClient({required TokenStorage tokenStorage, http.Client? httpClient, String? baseUrl})
    : _tokens = tokenStorage,
      _http = httpClient ?? http.Client(),
      _baseUrl = baseUrl ?? AppConfig.apiBaseUrl;

  final TokenStorage _tokens;
  final http.Client _http;
  final String _baseUrl;
  final _unauthorized = StreamController<void>.broadcast();

  /// Fires when the server rejects the stored token (expired or revoked).
  Stream<void> get unauthorized => _unauthorized.stream;

  Future<Map<String, dynamic>> get(String path, {Map<String, Object?>? query}) => _send('GET', path, query: query);

  Future<Map<String, dynamic>> post(String path, {Map<String, Object?>? body, Map<String, Object?>? query}) =>
      _send('POST', path, body: body, query: query);

  Future<Map<String, dynamic>> put(String path, {Map<String, Object?>? body}) => _send('PUT', path, body: body);

  Future<Map<String, dynamic>> delete(String path, {Map<String, Object?>? body}) => _send('DELETE', path, body: body);

  Future<Map<String, dynamic>> _send(
    String method,
    String path, {
    Map<String, Object?>? body,
    Map<String, Object?>? query,
  }) async {
    final uri = Uri.parse('$_baseUrl$path').replace(
      queryParameters: query == null
          ? null
          : {
              for (final entry in query.entries)
                if (entry.value != null) entry.key: '${entry.value}',
            },
    );
    final request = http.Request(method, uri)
      ..headers.addAll({
        HttpHeaders.acceptHeader: 'application/json',
        HttpHeaders.contentTypeHeader: 'application/json',
      });
    final token = await _tokens.read();
    if (token != null) {
      request.headers[HttpHeaders.authorizationHeader] = 'Bearer $token';
    }
    if (body != null) {
      request.body = jsonEncode(body);
    }

    final http.Response response;
    try {
      response = await http.Response.fromStream(await _http.send(request).timeout(AppConfig.requestTimeout));
    } on TimeoutException {
      throw const ApiException('The server took too long to answer. Please try again.');
    } on SocketException {
      throw const ApiException('No connection. Check your internet and try again.');
    } on http.ClientException {
      throw const ApiException('Could not reach LIVERN. Please try again.');
    }

    final decoded = _decode(response.body);
    if (response.statusCode >= 200 && response.statusCode < 300) {
      return decoded;
    }
    if (response.statusCode == 401 && token != null) {
      _unauthorized.add(null);
    }
    throw _errorFrom(response.statusCode, decoded);
  }

  Map<String, dynamic> _decode(String body) {
    if (body.isEmpty) {
      return const {};
    }
    try {
      final value = jsonDecode(body);
      return value is Map<String, dynamic> ? value : {'data': value};
    } on FormatException {
      return const {};
    }
  }

  ApiException _errorFrom(int status, Map<String, dynamic> body) {
    final fieldErrors = <String, List<String>>{};
    final errors = body['errors'];
    if (errors is Map) {
      errors.forEach((key, value) {
        fieldErrors['$key'] = value is List ? value.map((e) => '$e').toList() : ['$value'];
      });
    }
    final serverMessage = body['message'] is String ? body['message'] as String : null;
    final message = switch (status) {
      401 => 'Your session has ended. Please sign in again.',
      403 =>
        serverMessage == 'Your email address is not verified.'
            ? serverMessage!
            : 'You do not have permission to do that.',
      404 => 'Not found, or you are no longer a member of this household.',
      422 => fieldErrors.values.firstOrNull?.firstOrNull ?? serverMessage ?? 'Please check the form.',
      429 => 'Too many attempts. Please wait a minute and try again.',
      >= 500 => 'Something went wrong on the server. Please try again later.',
      _ => serverMessage ?? 'Request failed ($status).',
    };

    return ApiException(message, statusCode: status, fieldErrors: fieldErrors);
  }

  void dispose() {
    _unauthorized.close();
    _http.close();
  }
}
