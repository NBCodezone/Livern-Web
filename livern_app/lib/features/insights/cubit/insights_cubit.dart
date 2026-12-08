import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/network/api_exception.dart';
import '../../../data/models/insights.dart';
import '../../../data/repositories/household_repository.dart';

enum InsightsView { day, weekActivity, weekRest }

enum InsightsStatus { loading, ready, failure }

final class InsightsState extends Equatable {
  const InsightsState({
    this.view = InsightsView.day,
    this.status = InsightsStatus.loading,
    this.date,
    this.day,
    this.weekActivity,
    this.weekRest,
    this.error,
  });

  final InsightsView view;
  final InsightsStatus status;

  /// The day (or last day of the week) shown; null = today.
  final String? date;
  final DayInsights? day;
  final WeekActivity? weekActivity;
  final WeekRest? weekRest;
  final String? error;

  String? get previous => switch (view) {
    InsightsView.day => day?.previous,
    InsightsView.weekActivity => weekActivity?.previous,
    InsightsView.weekRest => weekRest?.previous,
  };

  String? get next => switch (view) {
    InsightsView.day => day?.next,
    InsightsView.weekActivity => weekActivity?.next,
    InsightsView.weekRest => weekRest?.next,
  };

  InsightsState copyWith({
    InsightsView? view,
    InsightsStatus? status,
    String? date,
    DayInsights? day,
    WeekActivity? weekActivity,
    WeekRest? weekRest,
    String? error,
    bool clearDate = false,
  }) => InsightsState(
    view: view ?? this.view,
    status: status ?? this.status,
    date: clearDate ? null : date ?? this.date,
    day: day ?? this.day,
    weekActivity: weekActivity ?? this.weekActivity,
    weekRest: weekRest ?? this.weekRest,
    error: error,
  );

  @override
  List<Object?> get props => [view, status, date, day, weekActivity, weekRest, error];
}

/// Activity and rest graphs: one day, a week of activity, or a week of rest.
class InsightsCubit extends Cubit<InsightsState> {
  InsightsCubit({required HouseholdRepository repository, required this.householdId})
    : _repository = repository,
      super(const InsightsState());

  final HouseholdRepository _repository;
  final int householdId;

  Future<void> load() => _load(state);

  Future<void> showView(InsightsView view) =>
      _load(state.copyWith(view: view, status: InsightsStatus.loading, clearDate: true));

  Future<void> showDate(String date) => _load(state.copyWith(date: date, status: InsightsStatus.loading));

  Future<void> showDay(String date) =>
      _load(state.copyWith(view: InsightsView.day, date: date, status: InsightsStatus.loading));

  /// Reload quietly after the household's data changed (keeps the current graph on screen).
  Future<void> refresh() => _load(state, quiet: true);

  Future<void> _load(InsightsState next, {bool quiet = false}) async {
    if (!quiet) {
      emit(next);
    }
    try {
      emit(switch (next.view) {
        InsightsView.day => next.copyWith(
          status: InsightsStatus.ready,
          day: await _repository.dayInsights(householdId, date: next.date),
        ),
        InsightsView.weekActivity => next.copyWith(
          status: InsightsStatus.ready,
          weekActivity: await _repository.weekActivity(householdId, date: next.date),
        ),
        InsightsView.weekRest => next.copyWith(
          status: InsightsStatus.ready,
          weekRest: await _repository.weekRest(householdId, date: next.date),
        ),
      });
    } on ApiException catch (error) {
      if (!quiet) {
        emit(next.copyWith(status: InsightsStatus.failure, error: error.message));
      }
    }
  }
}
