import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:livern_app/core/network/api_client.dart';
import 'package:livern_app/core/network/api_exception.dart';
import 'package:livern_app/core/storage/token_storage.dart';
import 'package:mocktail/mocktail.dart';

class _MockSecureStorage extends Mock implements FlutterSecureStorage {}

ApiClient _client(http.Client httpClient, {String? token}) {
  final storage = _MockSecureStorage();
  when(() => storage.read(key: any(named: 'key'))).thenAnswer((_) async => token);

  return ApiClient(tokenStorage: TokenStorage(storage), httpClient: httpClient, baseUrl: 'https://livern.test/api/v1');
}

void main() {
  test('sends the bearer token and JSON accept header', () async {
    late http.Request sent;
    final api = _client(
      MockClient((request) async {
        sent = request;

        return http.Response('{"data":[]}', 200);
      }),
      token: 'abc',
    );

    await api.get('/households', query: {'page': 2, 'skip': null});

    expect(sent.url.toString(), 'https://livern.test/api/v1/households?page=2');
    expect(sent.headers['Authorization'], 'Bearer abc');
    expect(sent.headers['Accept'], 'application/json');
  });

  test('turns a 422 into field errors with the first message', () async {
    final api = _client(
      MockClient(
        (_) async => http.Response(
          jsonEncode({
            'message': 'The given data was invalid.',
            'errors': {
              'place_id': ['Choose a Nami Place registered for your account.'],
            },
          }),
          422,
        ),
      ),
    );

    await expectLater(
      api.post('/households/1/nami', body: {'place_id': '9'}),
      throwsA(
        isA<ApiException>()
            .having((e) => e.message, 'message', 'Choose a Nami Place registered for your account.')
            .having(
              (e) => e.errorFor('place_id'),
              'place_id error',
              'Choose a Nami Place registered for your account.',
            ),
      ),
    );
  });

  test('reports an expired session on the unauthorized stream', () async {
    final api = _client(MockClient((_) async => http.Response('{"message":"Unauthenticated."}', 401)), token: 'old');
    final expired = expectLater(api.unauthorized, emits(null));

    await expectLater(
      api.get('/auth/me'),
      throwsA(isA<ApiException>().having((e) => e.isUnauthenticated, '401', isTrue)),
    );
    await expired;
  });

  test('keeps the unverified-email message for 403', () async {
    final api = _client(
      MockClient((_) async => http.Response('{"message":"Your email address is not verified."}', 403)),
    );

    await expectLater(
      api.get('/households'),
      throwsA(isA<ApiException>().having((e) => e.message, 'message', 'Your email address is not verified.')),
    );
  });

  test('a network failure becomes a friendly message with no status', () async {
    final api = _client(MockClient((_) async => throw http.ClientException('down')));

    await expectLater(
      api.get('/households'),
      throwsA(isA<ApiException>().having((e) => e.isNetworkError, 'network error', isTrue)),
    );
  });
}
