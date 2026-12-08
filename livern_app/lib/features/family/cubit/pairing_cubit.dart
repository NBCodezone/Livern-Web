import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/network/api_exception.dart';
import '../../../data/models/household.dart';
import '../../../data/repositories/household_repository.dart';

final class PairingState extends Equatable {
  const PairingState({this.link, this.isLoading = false, this.error});

  final PairingLink? link;
  final bool isLoading;
  final String? error;

  @override
  List<Object?> get props => [link, isLoading, error];
}

/// Household admins get a short-lived Nami Setup App link and code to pair new devices.
class PairingCubit extends Cubit<PairingState> {
  PairingCubit({required HouseholdRepository repository, required this.householdId})
    : _repository = repository,
      super(const PairingState());

  final HouseholdRepository _repository;
  final int householdId;

  Future<void> createLink() async {
    emit(PairingState(link: state.link, isLoading: true));
    try {
      emit(PairingState(link: await _repository.pairingLink(householdId)));
    } on ApiException catch (error) {
      emit(PairingState(error: error.message));
    }
  }
}
