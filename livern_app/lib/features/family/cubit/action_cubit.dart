import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/network/api_exception.dart';

enum ActionStatus { idle, running, success, failure }

final class ActionState extends Equatable {
  const ActionState({this.status = ActionStatus.idle, this.message, this.fieldErrors = const {}});

  final ActionStatus status;

  /// Success note or error text.
  final String? message;
  final Map<String, List<String>> fieldErrors;

  bool get isRunning => status == ActionStatus.running;

  String? errorFor(String field) => fieldErrors[field]?.firstOrNull;

  @override
  List<Object?> get props => [status, message, fieldErrors];
}

/// Runs one form action (invite a member, link a Nami Place) and reports how it went.
class ActionCubit extends Cubit<ActionState> {
  ActionCubit() : super(const ActionState());

  /// [action] returns the success message.
  Future<void> run(Future<String> Function() action) async {
    emit(const ActionState(status: ActionStatus.running));
    try {
      emit(ActionState(status: ActionStatus.success, message: await action()));
    } on ApiException catch (error) {
      emit(ActionState(status: ActionStatus.failure, message: error.message, fieldErrors: error.fieldErrors));
    }
  }

  void reset() => emit(const ActionState());
}
