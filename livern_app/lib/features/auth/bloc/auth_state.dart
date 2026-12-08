part of 'auth_bloc.dart';

enum AuthStatus { unknown, unauthenticated, unverified, authenticated }

final class AuthState extends Equatable {
  const AuthState._(this.status, {this.user, this.message});

  const AuthState.unknown() : this._(AuthStatus.unknown);

  const AuthState.unauthenticated({String? message}) : this._(AuthStatus.unauthenticated, message: message);

  const AuthState.unverified(AppUser? user, {String? message})
    : this._(AuthStatus.unverified, user: user, message: message);

  /// [user] is null only when the app started offline with a saved session.
  const AuthState.authenticated(AppUser? user) : this._(AuthStatus.authenticated, user: user);

  final AuthStatus status;
  final AppUser? user;

  /// A one-off note for the screen (e.g. "session ended").
  final String? message;

  @override
  List<Object?> get props => [status, user, message];
}
