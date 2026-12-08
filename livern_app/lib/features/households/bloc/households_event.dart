part of 'households_bloc.dart';

sealed class HouseholdsEvent extends Equatable {
  const HouseholdsEvent();

  @override
  List<Object?> get props => [];
}

/// Load (or reload) the list; optionally open [selectId] afterwards.
final class HouseholdsRequested extends HouseholdsEvent {
  const HouseholdsRequested({this.selectId});

  final int? selectId;

  @override
  List<Object?> get props => [selectId];
}

final class HouseholdSelected extends HouseholdsEvent {
  const HouseholdSelected(this.householdId);

  final int householdId;

  @override
  List<Object?> get props => [householdId];
}

final class HouseholdCreated extends HouseholdsEvent {
  const HouseholdCreated(this.name);

  final String name;

  @override
  List<Object?> get props => [name];
}

/// Join a household with the code from an invitation email.
final class InvitationAccepted extends HouseholdsEvent {
  const InvitationAccepted(this.code);

  final String code;

  @override
  List<Object?> get props => [code];
}
