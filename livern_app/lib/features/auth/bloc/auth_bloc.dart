import 'dart:async';

import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/api_exception.dart';
import '../../../data/models/user.dart';
import '../../../data/repositories/auth_repository.dart';
import '../../../services/push_notification_service.dart';

part 'auth_event.dart';
part 'auth_state.dart';

/// The app's session: who is signed in, and whether their email is verified.
/// Registers the phone for push alerts once a verified user is signed in.
class AuthBloc extends Bloc<AuthEvent, AuthState> {
  AuthBloc({required AuthRepository authRepository, required PushNotificationService push, required ApiClient api})
    : _auth = authRepository,
      _push = push,
      super(const AuthState.unknown()) {
    on<AuthStarted>(_onStarted);
    on<AuthSignedIn>(_onSignedIn);
    on<AuthVerificationChecked>(_onVerificationChecked);
    on<AuthSignOutRequested>(_onSignOutRequested);
    on<AuthSessionExpired>(_onSessionExpired);
    _unauthorized = api.unauthorized.listen((_) => add(const AuthSessionExpired()));
  }

  final AuthRepository _auth;
  final PushNotificationService _push;
  late final StreamSubscription<void> _unauthorized;

  Future<void> _onStarted(AuthStarted event, Emitter<AuthState> emit) async {
    if (!await _auth.hasSession()) {
      emit(const AuthState.unauthenticated());

      return;
    }
    try {
      await _enter(await _auth.currentUser(), emit);
    } on ApiException catch (error) {
      if (error.isUnauthenticated) {
        await _auth.clearLocalSession();
        emit(const AuthState.unauthenticated());
      } else {
        // Offline at launch: keep the session; screens show their own retry.
        emit(const AuthState.authenticated(null));
      }
    }
  }

  Future<void> _onSignedIn(AuthSignedIn event, Emitter<AuthState> emit) => _enter(event.user, emit);

  Future<void> _onVerificationChecked(AuthVerificationChecked event, Emitter<AuthState> emit) async {
    try {
      final user = await _auth.currentUser();
      if (!user.emailVerified) {
        emit(
          AuthState.unverified(user, message: 'Your email is not verified yet. Open the link in the email we sent.'),
        );

        return;
      }
      await _enter(user, emit);
    } on ApiException catch (error) {
      emit(AuthState.unverified(state.user, message: error.message));
    }
  }

  Future<void> _onSignOutRequested(AuthSignOutRequested event, Emitter<AuthState> emit) async {
    try {
      await _auth.logout(pushToken: _push.currentToken);
    } on ApiException {
      // Signed out locally even if the server could not be reached.
    }
    await _push.forgetDevice();
    emit(const AuthState.unauthenticated());
  }

  Future<void> _onSessionExpired(AuthSessionExpired event, Emitter<AuthState> emit) async {
    if (state.status == AuthStatus.unauthenticated) {
      return;
    }
    await _auth.clearLocalSession();
    await _push.forgetDevice();
    emit(const AuthState.unauthenticated(message: 'Your session has ended. Please sign in again.'));
  }

  Future<void> _enter(AppUser user, Emitter<AuthState> emit) async {
    if (!user.emailVerified) {
      emit(AuthState.unverified(user));

      return;
    }
    emit(AuthState.authenticated(user));
    unawaited(_push.registerDevice());
  }

  @override
  Future<void> close() async {
    await _unauthorized.cancel();

    return super.close();
  }
}
