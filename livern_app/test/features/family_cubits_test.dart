import 'package:bloc_test/bloc_test.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:livern_app/core/network/api_exception.dart';
import 'package:livern_app/data/models/household.dart';
import 'package:livern_app/data/repositories/household_repository.dart';
import 'package:livern_app/features/family/cubit/nami_link_cubit.dart';
import 'package:livern_app/features/family/cubit/pairing_cubit.dart';
import 'package:mocktail/mocktail.dart';

class _MockRepository extends Mock implements HouseholdRepository {}

final _link = PairingLink(
  code: 'ABC123',
  url: 'https://setup.nami.surf/s/ABC123',
  expiresAt: DateTime.utc(2026, 12, 8, 9, 5),
);

void main() {
  late _MockRepository repository;

  setUp(() => repository = _MockRepository());

  blocTest<PairingCubit, PairingState>(
    'creating a pairing link shows the code and link',
    setUp: () => when(() => repository.pairingLink(1)).thenAnswer((_) async => _link),
    build: () => PairingCubit(repository: repository, householdId: 1),
    act: (cubit) => cubit.createLink(),
    expect: () => [const PairingState(isLoading: true), PairingState(link: _link)],
  );

  blocTest<PairingCubit, PairingState>(
    'a server error is shown instead of a link',
    setUp: () =>
        when(() => repository.pairingLink(1)).thenThrow(const ApiException('Create or link a Nami Place first.')),
    build: () => PairingCubit(repository: repository, householdId: 1),
    act: (cubit) => cubit.createLink(),
    expect: () => [
      const PairingState(isLoading: true),
      const PairingState(error: 'Create or link a Nami Place first.'),
    ],
  );

  blocTest<NamiLinkCubit, NamiLinkState>(
    'creating a place reports it as linked',
    setUp: () => when(
      () => repository.createNamiPlace(1, placeName: 'Home', zoneName: 'Ground', roomName: 'Hall'),
    ).thenAnswer((_) async {}),
    build: () => NamiLinkCubit(repository: repository, householdId: 1),
    seed: () => const NamiLinkState(isLoading: false),
    act: (cubit) => cubit.create(placeName: 'Home', zoneName: 'Ground', roomName: 'Hall'),
    expect: () => [
      const NamiLinkState(isLoading: false, isLinking: true),
      const NamiLinkState(isLoading: false, linked: true),
    ],
  );
}
