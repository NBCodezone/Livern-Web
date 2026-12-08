import 'package:bloc_test/bloc_test.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:livern_app/data/models/event.dart';
import 'package:livern_app/data/models/household.dart';
import 'package:livern_app/data/models/insights.dart';
import 'package:livern_app/data/repositories/household_repository.dart';
import 'package:livern_app/features/household/bloc/household_bloc.dart';
import 'package:mocktail/mocktail.dart';

class _MockRepository extends Mock implements HouseholdRepository {}

HouseholdDetail _detail(String name) => HouseholdDetail.fromJson({
  'household': {'id': 1, 'name': name, 'role': 'admin', 'nami_connected': true},
  'today': <String, dynamic>{},
});

void main() {
  late _MockRepository repository;

  setUp(() {
    repository = _MockRepository();
    when(() => repository.detail(1)).thenAnswer((_) async => _detail('Home'));
    when(() => repository.overview(1)).thenAnswer((_) async => InsightsOverview.fromJson(const {}));
    when(
      () => repository.events(1, perPage: any(named: 'perPage')),
    ).thenAnswer((_) async => const PageResult<HouseholdEvent>(items: [], currentPage: 1, lastPage: 1, total: 0));
  });

  blocTest<HouseholdBloc, HouseholdState>(
    'reloads the household only when the live version changes',
    build: () => HouseholdBloc(repository: repository, householdId: 1, pollInterval: const Duration(hours: 1)),
    act: (bloc) async {
      bloc.add(const HouseholdLoaded());
      await Future<void>.delayed(Duration.zero);
      var version = 'v1';
      when(
        () => repository.live(1),
      ).thenAnswer((_) async => LiveStatus(version: version, linked: true, historyComplete: true));
      bloc.add(const HouseholdLiveTicked());
      await Future<void>.delayed(Duration.zero);
      bloc.add(const HouseholdLiveTicked());
      await Future<void>.delayed(Duration.zero);
      version = 'v2';
      bloc.add(const HouseholdLiveTicked());
    },
    wait: const Duration(milliseconds: 50),
    verify: (bloc) {
      // First load + one reload for the v1 → v2 change; unchanged v1 does not reload.
      verify(() => repository.detail(1)).called(2);
      expect(bloc.state.version, 'v2');
      expect(bloc.state.dataVersion, 2);
    },
  );

  blocTest<HouseholdBloc, HouseholdState>(
    'pull-to-refresh asks the server to sync before reloading',
    build: () {
      when(() => repository.sync(1)).thenAnswer((_) async {});

      return HouseholdBloc(repository: repository, householdId: 1, pollInterval: const Duration(hours: 1));
    },
    act: (bloc) => bloc.add(const HouseholdRefreshed()),
    wait: const Duration(milliseconds: 50),
    verify: (bloc) {
      verifyInOrder([() => repository.sync(1), () => repository.detail(1)]);
      expect(bloc.state.isRefreshing, isFalse);
      expect(bloc.state.detail?.household.name, 'Home');
    },
  );
}
