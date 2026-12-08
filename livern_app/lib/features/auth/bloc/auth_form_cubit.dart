import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/network/api_exception.dart';
import '../../../data/models/user.dart';
import '../../../data/repositories/auth_repository.dart';

enum FormStatus { idle, submitting, success, failure }

final class AuthFormState extends Equatable {
  const AuthFormState({this.status = FormStatus.idle, this.error, this.fieldErrors = const {}, this.user, this.notice});

  final FormStatus status;
  final String? error;
  final Map<String, List<String>> fieldErrors;

  /// Set after a successful sign-in or registration.
  final AppUser? user;

  /// Set after a request that only shows a message (forgot password).
  final String? notice;

  bool get isSubmitting => status == FormStatus.submitting;

  String? errorFor(String field) => fieldErrors[field]?.firstOrNull;

  @override
  List<Object?> get props => [status, error, fieldErrors, user, notice];
}

/// Submits the sign-in, registration and forgot-password forms.
class AuthFormCubit extends Cubit<AuthFormState> {
  AuthFormCubit(this._auth) : super(const AuthFormState());

  final AuthRepository _auth;

  Future<void> login({required String email, required String password}) => _submit(
    () async => AuthFormState(
      status: FormStatus.success,
      user: await _auth.login(email: email, password: password),
    ),
  );

  Future<void> register({
    required String name,
    required String email,
    required String householdName,
    required String password,
  }) => _submit(
    () async => AuthFormState(
      status: FormStatus.success,
      user: await _auth.register(name: name, email: email, householdName: householdName, password: password),
    ),
  );

  Future<void> forgotPassword(String email) => _submit(() async {
    await _auth.forgotPassword(email);

    return const AuthFormState(
      status: FormStatus.success,
      notice: 'If an account exists for that email, a reset link is on its way. Open it on this phone or a computer.',
    );
  });

  Future<void> _submit(Future<AuthFormState> Function() action) async {
    emit(const AuthFormState(status: FormStatus.submitting));
    try {
      emit(await action());
    } on ApiException catch (error) {
      emit(AuthFormState(status: FormStatus.failure, error: error.message, fieldErrors: error.fieldErrors));
    }
  }
}
