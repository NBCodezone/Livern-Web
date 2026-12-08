import 'package:bloc_test/bloc_test.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:livern_app/core/network/api_client.dart';
import 'package:livern_app/core/network/api_exception.dart';
import 'package:livern_app/data/models/user.dart';
import 'package:livern_app/data/repositories/auth_repository.dart';
import 'package:livern_app/features/auth/bloc/auth_bloc.dart';
import 'package:livern_app/services/push_notification_service.dart';
import 'package:mocktail/mocktail.dart';

class _MockAuth extends Mock implements AuthRepository {}

class _MockPush extends Mock implements PushNotificationService {}

class _MockApi extends Mock implements ApiClient {}

const _verified = AppUser(id: 1, name: 'Kari Nordmann', email: 'kari@example.test', emailVerified: true);
const _unverified = AppUser(id: 1, name: 'Kari Nordmann', email: 'kari@example.test', emailVerified: false);

void main() {
  late _MockAuth auth;
  late _MockPush push;
  late _MockApi api;

  setUp(() {
    auth = _MockAuth();
    push = _MockPush();
    api = _MockApi();
    when(() => api.unauthorized).thenAnswer((_) => const Stream.empty());
    when(() => push.registerDevice()).thenAnswer((_) async {});
    when(() => push.forgetDevice()).thenAnswer((_) async {});
    when(() => push.currentToken).thenReturn('fcm-1');
  });

  AuthBloc build() => AuthBloc(authRepository: auth, push: push, api: api);

  blocTest<AuthBloc, AuthState>(
    'without a saved session the user must sign in',
    setUp: () => when(() => auth.hasSession()).thenAnswer((_) async => false),
    build: build,
    act: (bloc) => bloc.add(const AuthStarted()),
    expect: () => [const AuthState.unauthenticated()],
  );

  blocTest<AuthBloc, AuthState>(
    'a verified user is signed in and the phone is registered for push',
    setUp: () {
      when(() => auth.hasSession()).thenAnswer((_) async => true);
      when(() => auth.currentUser()).thenAnswer((_) async => _verified);
    },
    build: build,
    act: (bloc) => bloc.add(const AuthStarted()),
    expect: () => [const AuthState.authenticated(_verified)],
    verify: (_) => verify(() => push.registerDevice()).called(1),
  );

  blocTest<AuthBloc, AuthState>(
    'an unverified user waits on the verification screen without push',
    build: build,
    act: (bloc) => bloc.add(const AuthSignedIn(_unverified)),
    expect: () => [const AuthState.unverified(_unverified)],
    verify: (_) => verifyNever(() => push.registerDevice()),
  );

  blocTest<AuthBloc, AuthState>(
    'an expired token at launch clears the session',
    setUp: () {
      when(() => auth.hasSession()).thenAnswer((_) async => true);
      when(() => auth.currentUser()).thenThrow(const ApiException('Session ended', statusCode: 401));
      when(() => auth.clearLocalSession()).thenAnswer((_) async {});
    },
    build: build,
    act: (bloc) => bloc.add(const AuthStarted()),
    expect: () => [const AuthState.unauthenticated()],
    verify: (_) => verify(() => auth.clearLocalSession()).called(1),
  );

  blocTest<AuthBloc, AuthState>(
    'signing out removes this phone\'s push token on the server',
    setUp: () => when(() => auth.logout(pushToken: any(named: 'pushToken'))).thenAnswer((_) async {}),
    build: build,
    seed: () => const AuthState.authenticated(_verified),
    act: (bloc) => bloc.add(const AuthSignOutRequested()),
    expect: () => [const AuthState.unauthenticated()],
    verify: (_) => verify(() => auth.logout(pushToken: 'fcm-1')).called(1),
  );
}
