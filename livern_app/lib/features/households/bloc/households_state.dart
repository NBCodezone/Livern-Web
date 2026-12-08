part of 'households_bloc.dart';

enum HouseholdsStatus { initial, loading, ready, failure }

final class HouseholdsState extends Equatable {
  const HouseholdsState({
    this.status = HouseholdsStatus.initial,
    this.households = const [],
    this.selectedId,
    this.error,
    this.actionError,
    this.notice,
    this.isSubmitting = false,
  });

  final HouseholdsStatus status;
  final List<Household> households;
  final int? selectedId;

  /// Loading the list failed.
  final String? error;

  /// Creating or joining failed (shown in the dialog / snackbar).
  final String? actionError;
  final String? notice;
  final bool isSubmitting;

  Household? get selected => households.where((h) => h.id == selectedId).firstOrNull;

  HouseholdsState copyWith({
    HouseholdsStatus? status,
    List<Household>? households,
    int? selectedId,
    String? error,
    String? actionError,
    String? notice,
    bool? isSubmitting,
    bool clearError = false,
    bool clearNotice = false,
  }) => HouseholdsState(
    status: status ?? this.status,
    households: households ?? this.households,
    selectedId: selectedId ?? this.selectedId,
    error: clearError ? null : error ?? this.error,
    actionError: clearError ? null : actionError,
    notice: clearNotice ? null : notice ?? this.notice,
    isSubmitting: isSubmitting ?? this.isSubmitting,
  );

  @override
  List<Object?> get props => [status, households, selectedId, error, actionError, notice, isSubmitting];
}
