part of 'household_bloc.dart';

enum HouseholdStatus { initial, loading, ready, failure }

final class HouseholdState extends Equatable {
  const HouseholdState({
    this.status = HouseholdStatus.initial,
    this.detail,
    this.overview,
    this.recentEvents = const [],
    this.eventCount = 0,
    this.error,
    this.version,
    this.lastSyncAt,
    this.dataVersion = 0,
    this.isRefreshing = false,
    this.isLive = false,
    this.isOffline = false,
  });

  final HouseholdStatus status;
  final HouseholdDetail? detail;
  final InsightsOverview? overview;

  /// The latest few activity records, for the Home tab preview.
  final List<HouseholdEvent> recentEvents;
  final int eventCount;
  final String? error;

  /// Server data version from the live poll.
  final String? version;
  final String? lastSyncAt;

  /// Goes up each time fresh data is loaded, so other tabs know to reload too.
  final int dataVersion;
  final bool isRefreshing;
  final bool isLive;
  final bool isOffline;

  HouseholdState copyWith({
    HouseholdStatus? status,
    HouseholdDetail? detail,
    InsightsOverview? overview,
    List<HouseholdEvent>? recentEvents,
    int? eventCount,
    String? error,
    String? version,
    String? lastSyncAt,
    int? dataVersion,
    bool? isRefreshing,
    bool? isLive,
    bool? isOffline,
    bool clearError = false,
  }) => HouseholdState(
    status: status ?? this.status,
    detail: detail ?? this.detail,
    overview: overview ?? this.overview,
    recentEvents: recentEvents ?? this.recentEvents,
    eventCount: eventCount ?? this.eventCount,
    error: clearError ? null : error ?? this.error,
    version: version ?? this.version,
    lastSyncAt: lastSyncAt ?? this.lastSyncAt,
    dataVersion: dataVersion ?? this.dataVersion,
    isRefreshing: isRefreshing ?? this.isRefreshing,
    isLive: isLive ?? this.isLive,
    isOffline: isOffline ?? this.isOffline,
  );

  @override
  List<Object?> get props => [
    status,
    detail,
    overview,
    recentEvents,
    eventCount,
    error,
    version,
    lastSyncAt,
    dataVersion,
    isRefreshing,
    isLive,
    isOffline,
  ];
}
