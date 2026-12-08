import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/network/api_exception.dart';
import '../../../data/models/household.dart';
import '../../../data/repositories/household_repository.dart';

part 'households_event.dart';
part 'households_state.dart';

/// The households the user belongs to and which one is open.
class HouseholdsBloc extends Bloc<HouseholdsEvent, HouseholdsState> {
  HouseholdsBloc({required HouseholdRepository repository}) : _repository = repository, super(const HouseholdsState()) {
    on<HouseholdsRequested>(_onRequested);
    on<HouseholdSelected>(_onSelected);
    on<HouseholdCreated>(_onCreated);
    on<InvitationAccepted>(_onInvitationAccepted);
  }

  final HouseholdRepository _repository;

  Future<void> _onRequested(HouseholdsRequested event, Emitter<HouseholdsState> emit) async {
    emit(state.copyWith(status: HouseholdsStatus.loading, clearError: true));
    try {
      final households = await _repository.households();
      emit(
        state.copyWith(
          status: HouseholdsStatus.ready,
          households: households,
          selectedId: _keepSelection(households, event.selectId ?? state.selectedId),
        ),
      );
    } on ApiException catch (error) {
      emit(state.copyWith(status: HouseholdsStatus.failure, error: error.message));
    }
  }

  void _onSelected(HouseholdSelected event, Emitter<HouseholdsState> emit) {
    if (state.households.any((h) => h.id == event.householdId)) {
      emit(state.copyWith(selectedId: event.householdId));
    }
  }

  Future<void> _onCreated(HouseholdCreated event, Emitter<HouseholdsState> emit) async {
    emit(state.copyWith(isSubmitting: true, clearError: true, clearNotice: true));
    try {
      final household = await _repository.createHousehold(event.name);
      emit(state.copyWith(isSubmitting: false, notice: '${household.name} was created.'));
      add(HouseholdsRequested(selectId: household.id));
    } on ApiException catch (error) {
      emit(state.copyWith(isSubmitting: false, actionError: error.message));
    }
  }

  Future<void> _onInvitationAccepted(InvitationAccepted event, Emitter<HouseholdsState> emit) async {
    emit(state.copyWith(isSubmitting: true, clearError: true, clearNotice: true));
    try {
      final householdId = await _repository.acceptInvitation(event.code);
      emit(state.copyWith(isSubmitting: false, notice: 'You joined the household.'));
      add(HouseholdsRequested(selectId: householdId));
    } on ApiException catch (error) {
      emit(state.copyWith(isSubmitting: false, actionError: error.message));
    }
  }

  int? _keepSelection(List<Household> households, int? wanted) {
    if (wanted != null && households.any((h) => h.id == wanted)) {
      return wanted;
    }

    return households.firstOrNull?.id;
  }
}
