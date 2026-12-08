part of 'auth_bloc.dart';

sealed class AuthEvent extends Equatable {
  const AuthEvent();

  @override
  List<Object?> get props => [];
}

/// App launch: restore the saved session, if any.
final class AuthStarted extends AuthEvent {
  const AuthStarted();
}

/// Sign-in or registration succeeded.
final class AuthSignedIn extends AuthEvent {
  const AuthSignedIn(this.user);

  final AppUser user;

  @override
  List<Object?> get props => [user];
}

/// "I've verified my email": ask the server again.
final class AuthVerificationChecked extends AuthEvent {
  const AuthVerificationChecked();
}

final class AuthSignOutRequested extends AuthEvent {
  const AuthSignOutRequested();
}

/// The server rejected the token (expired or revoked).
final class AuthSessionExpired extends AuthEvent {
  const AuthSessionExpired();
}
