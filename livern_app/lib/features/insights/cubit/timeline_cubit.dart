import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/network/api_exception.dart';
import '../../../data/models/timeline.dart';
import '../../../data/repositories/household_repository.dart';

final class TimelineState extends Equatable {
  const TimelineState({this.range = '24h', this.timeline, this.isLoading = true, this.error});

  final String range;
  final Timeline? timeline;
  final bool isLoading;
  final String? error;

  @override
  List<Object?> get props => [range, timeline, isLoading, error];
}

/// Motion, door and offline marks per zone over 6 h, 24 h or 7 days.
class TimelineCubit extends Cubit<TimelineState> {
  TimelineCubit({required HouseholdRepository repository, required this.householdId})
    : _repository = repository,
      super(const TimelineState());

  final HouseholdRepository _repository;
  final int householdId;

  Future<void> load([String? range]) async {
    final wanted = range ?? state.range;
    emit(TimelineState(range: wanted, timeline: state.timeline));
    try {
      emit(
        TimelineState(
          range: wanted,
          timeline: await _repository.timeline(householdId, range: wanted),
          isLoading: false,
        ),
      );
    } on ApiException catch (error) {
      emit(TimelineState(range: wanted, timeline: state.timeline, isLoading: false, error: error.message));
    }
  }
}
