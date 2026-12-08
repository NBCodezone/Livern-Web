part of 'household_bloc.dart';

sealed class HouseholdBlocEvent extends Equatable {
  const HouseholdBlocEvent();

  @override
  List<Object?> get props => [];
}

final class HouseholdLoaded extends HouseholdBlocEvent {
  const HouseholdLoaded();
}

/// Pull-to-refresh: sync from Nami, then reload.
final class HouseholdRefreshed extends HouseholdBlocEvent {
  const HouseholdRefreshed();
}

/// Screen visible and app in the foreground: start polling for changes.
final class HouseholdLiveStarted extends HouseholdBlocEvent {
  const HouseholdLiveStarted();
}

/// App in the background: stop polling.
final class HouseholdLivePaused extends HouseholdBlocEvent {
  const HouseholdLivePaused();
}

final class HouseholdLiveTicked extends HouseholdBlocEvent {
  const HouseholdLiveTicked();
}
