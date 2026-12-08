import 'dart:async';

import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/config/app_config.dart';
import '../../../core/network/api_exception.dart';
import '../../../data/models/event.dart';
import '../../../data/models/household.dart';
import '../../../data/models/insights.dart';
import '../../../data/repositories/household_repository.dart';

part 'household_event.dart';
part 'household_state.dart';

/// One open household: its overview data, pull-to-refresh, and live updates.
///
/// While live, it polls `POST /live` every [AppConfig.livePollInterval]. The server refreshes
/// from Nami when needed and returns a version; the overview reloads only when that changes.
class HouseholdBloc extends Bloc<HouseholdBlocEvent, HouseholdState> {
  HouseholdBloc({required HouseholdRepository repository, required this.householdId, Duration? pollInterval})
    : _repository = repository,
      _pollInterval = pollInterval ?? AppConfig.livePollInterval,
      super(const HouseholdState()) {
    on<HouseholdLoaded>(_onLoaded);
    on<HouseholdRefreshed>(_onRefreshed);
    on<HouseholdLiveStarted>(_onLiveStarted);
    on<HouseholdLivePaused>(_onLivePaused);
    on<HouseholdLiveTicked>(_onLiveTicked);
  }

  final HouseholdRepository _repository;
  final Duration _pollInterval;
  final int householdId;
  Timer? _timer;
  bool _isPolling = false;

  Future<void> _onLoaded(HouseholdLoaded event, Emitter<HouseholdState> emit) async {
    emit(state.copyWith(status: state.detail == null ? HouseholdStatus.loading : state.status, clearError: true));
    await _fetch(emit);
  }

  Future<void> _onRefreshed(HouseholdRefreshed event, Emitter<HouseholdState> emit) async {
    emit(state.copyWith(isRefreshing: true));
    try {
      await _repository.sync(householdId);
    } on ApiException {
      // A failed Nami sync still shows the saved data below.
    }
    await _fetch(emit);
    emit(state.copyWith(isRefreshing: false));
  }

  void _onLiveStarted(HouseholdLiveStarted event, Emitter<HouseholdState> emit) {
    _timer?.cancel();
    _timer = Timer.periodic(_pollInterval, (_) => add(const HouseholdLiveTicked()));
    emit(state.copyWith(isLive: true));
    add(const HouseholdLiveTicked());
  }

  void _onLivePaused(HouseholdLivePaused event, Emitter<HouseholdState> emit) {
    _timer?.cancel();
    _timer = null;
    emit(state.copyWith(isLive: false));
  }

  Future<void> _onLiveTicked(HouseholdLiveTicked event, Emitter<HouseholdState> emit) async {
    if (_isPolling || state.detail == null) {
      return;
    }
    _isPolling = true;
    try {
      final live = await _repository.live(householdId);
      final changed = state.version != null && state.version != live.version;
      emit(state.copyWith(version: live.version, lastSyncAt: live.lastSyncAt, isOffline: false));
      if (changed) {
        await _fetch(emit);
      }
    } on ApiException catch (error) {
      if (error.isNetworkError) {
        emit(state.copyWith(isOffline: true));
      }
    } finally {
      _isPolling = false;
    }
  }

  Future<void> _fetch(Emitter<HouseholdState> emit) async {
    try {
      final results = await Future.wait<Object?>([
        _repository.detail(householdId),
        _repository.overview(householdId).then<InsightsOverview?>((o) => o, onError: (Object _) => null),
        _repository
            .events(householdId, perPage: AppConfig.previewCount)
            .then<PageResult<HouseholdEvent>?>((p) => p, onError: (Object _) => null),
      ]);
      final detail = results[0]! as HouseholdDetail;
      final events = results[2] as PageResult<HouseholdEvent>?;
      emit(
        state.copyWith(
          status: HouseholdStatus.ready,
          detail: detail,
          overview: results[1] as InsightsOverview?,
          recentEvents: events?.items,
          eventCount: events?.total,
          lastSyncAt: detail.household.lastSyncAt,
          dataVersion: state.dataVersion + 1,
          isOffline: false,
          clearError: true,
        ),
      );
    } on ApiException catch (error) {
      emit(
        state.copyWith(
          status: state.detail == null ? HouseholdStatus.failure : HouseholdStatus.ready,
          error: error.message,
          isOffline: error.isNetworkError,
        ),
      );
    }
  }

  @override
  Future<void> close() {
    _timer?.cancel();

    return super.close();
  }
}
