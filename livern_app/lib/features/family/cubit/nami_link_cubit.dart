import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/network/api_exception.dart';
import '../../../data/models/household.dart';
import '../../../data/repositories/household_repository.dart';

final class NamiLinkState extends Equatable {
  const NamiLinkState({this.places, this.isLoading = true, this.isLinking = false, this.error, this.linked = false});

  final NamiPlaces? places;
  final bool isLoading;
  final bool isLinking;
  final String? error;

  /// True once a Place was linked from this screen.
  final bool linked;

  @override
  List<Object?> get props => [places, isLoading, isLinking, error, linked];
}

/// Household admins create a new Nami Place (the home's sensors), or pick one LIVERN registered for them.
class NamiLinkCubit extends Cubit<NamiLinkState> {
  NamiLinkCubit({required HouseholdRepository repository, required this.householdId})
    : _repository = repository,
      super(const NamiLinkState());

  final HouseholdRepository _repository;
  final int householdId;

  Future<void> load() async {
    emit(const NamiLinkState());
    try {
      emit(NamiLinkState(places: await _repository.namiPlaces(householdId), isLoading: false));
    } on ApiException catch (error) {
      emit(NamiLinkState(isLoading: false, error: error.message));
    }
  }

  Future<void> link(String placeId) async {
    emit(NamiLinkState(places: state.places, isLoading: false, isLinking: true));
    try {
      await _repository.linkNamiPlace(householdId, placeId);
      emit(NamiLinkState(places: state.places, isLoading: false, linked: true));
    } on ApiException catch (error) {
      emit(NamiLinkState(places: state.places, isLoading: false, error: error.message));
    }
  }

  /// Creates a new Nami Place for this household; the server links and syncs it.
  Future<void> create({required String placeName, String? zoneName, String? roomName}) async {
    emit(NamiLinkState(places: state.places, isLoading: false, isLinking: true));
    try {
      await _repository.createNamiPlace(householdId, placeName: placeName, zoneName: zoneName, roomName: roomName);
      emit(NamiLinkState(places: state.places, isLoading: false, linked: true));
    } on ApiException catch (error) {
      emit(NamiLinkState(places: state.places, isLoading: false, error: error.message));
    }
  }
}
