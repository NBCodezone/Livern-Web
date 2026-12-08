import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../data/models/household.dart';
import '../../../data/repositories/household_repository.dart';
import '../../alerts/cubit/alert_rules_cubit.dart';
import '../../alerts/view/alerts_tab.dart';
import '../../households/bloc/households_bloc.dart';
import '../../households/cubit/shell_tab_cubit.dart';
import '../../households/view/household_dialogs.dart';
import '../../insights/cubit/insights_cubit.dart';
import '../../insights/view/activity_tab.dart';
import '../../more/view/more_tab.dart';
import '../bloc/household_bloc.dart';
import 'home_tab.dart';
import 'household_drawer.dart';

/// One household: Home, Activity, Alerts and More tabs. Keeps the data live while the app
/// is in the foreground and pauses polling in the background.
class HouseholdShell extends StatelessWidget {
  const HouseholdShell({super.key, required this.household});

  final Household household;

  @override
  Widget build(BuildContext context) {
    final repository = context.read<HouseholdRepository>();

    return MultiBlocProvider(
      providers: [
        BlocProvider(
          create: (_) => HouseholdBloc(repository: repository, householdId: household.id)
            ..add(const HouseholdLoaded())
            ..add(const HouseholdLiveStarted()),
        ),
        BlocProvider(
          create: (_) => InsightsCubit(repository: repository, householdId: household.id)..load(),
        ),
        BlocProvider(
          create: (_) => AlertRulesCubit(repository: repository, householdId: household.id)..load(),
        ),
      ],
      child: _ShellView(household: household),
    );
  }
}

class _ShellView extends StatefulWidget {
  const _ShellView({required this.household});

  final Household household;

  @override
  State<_ShellView> createState() => _ShellViewState();
}

class _ShellViewState extends State<_ShellView> with WidgetsBindingObserver {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final bloc = context.read<HouseholdBloc>();
    if (state == AppLifecycleState.resumed) {
      bloc
        ..add(const HouseholdLoaded())
        ..add(const HouseholdLiveStarted());
    } else if (state == AppLifecycleState.paused) {
      bloc.add(const HouseholdLivePaused());
    }
  }

  @override
  Widget build(BuildContext context) {
    final tab = context.watch<ShellTabCubit>().state;
    final householdCount = context.select((HouseholdsBloc bloc) => bloc.state.households.length);

    return BlocListener<HouseholdBloc, HouseholdState>(
      // Other tabs reload when new data arrives (pull-to-refresh or a live change).
      listenWhen: (previous, current) => previous.dataVersion > 0 && previous.dataVersion != current.dataVersion,
      listener: (context, state) => context.read<InsightsCubit>().refresh(),
      child: Scaffold(
        drawer: HouseholdDrawer(household: widget.household, shellContext: context),
        appBar: AppBar(
          titleSpacing: 0,
          title: InkWell(
            borderRadius: BorderRadius.circular(8),
            onTap: () => showHouseholdSwitcher(context),
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: Gap.xs),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Flexible(child: Text(widget.household.name, overflow: TextOverflow.ellipsis)),
                  const SizedBox(width: 2),
                  Icon(
                    householdCount > 1 ? Icons.unfold_more_rounded : Icons.expand_more_rounded,
                    size: 20,
                    color: AppColors.muted,
                  ),
                ],
              ),
            ),
          ),
          actions: const [
            _LiveIndicator(),
            SizedBox(width: Gap.l),
          ],
        ),
        body: IndexedStack(
          index: tab.index,
          children: [
            const HomeTab(),
            const ActivityTab(),
            const AlertsTab(),
            MoreTab(household: widget.household),
          ],
        ),
        bottomNavigationBar: NavigationBar(
          selectedIndex: tab.index,
          onDestinationSelected: (index) => context.read<ShellTabCubit>().show(ShellTab.values[index]),
          destinations: [
            const NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home), label: 'Home'),
            const NavigationDestination(
              icon: Icon(Icons.insights_outlined),
              selectedIcon: Icon(Icons.insights),
              label: 'Activity',
            ),
            NavigationDestination(
              icon: _AlertsBadge(child: const Icon(Icons.notifications_none_rounded)),
              selectedIcon: _AlertsBadge(child: const Icon(Icons.notifications_rounded)),
              label: 'Alerts',
            ),
            const NavigationDestination(icon: Icon(Icons.menu_rounded), label: 'More'),
          ],
        ),
      ),
    );
  }
}

/// A red count of open alerts on the Alerts tab icon.
class _AlertsBadge extends StatelessWidget {
  const _AlertsBadge({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final open = context.select(
      (HouseholdBloc bloc) => bloc.state.detail?.openAlerts.where((a) => !a.isSummary).length ?? 0,
    );

    return Badge(isLabelVisible: open > 0, label: Text('$open'), child: child);
  }
}

/// "● Live" when polling works, "Offline" when the server cannot be reached.
class _LiveIndicator extends StatelessWidget {
  const _LiveIndicator();

  @override
  Widget build(BuildContext context) {
    final (isLive, isOffline) = context.select((HouseholdBloc bloc) => (bloc.state.isLive, bloc.state.isOffline));
    final color = isOffline ? AppColors.danger : (isLive ? AppColors.success : AppColors.muted);

    return Row(
      children: [
        Container(
          width: 8,
          height: 8,
          decoration: BoxDecoration(color: color, shape: BoxShape.circle),
        ),
        const SizedBox(width: 6),
        Text(
          isOffline ? 'Offline' : (isLive ? 'Live' : 'Paused'),
          style: TextStyle(color: color, fontSize: 12.5, fontWeight: FontWeight.w600),
        ),
      ],
    );
  }
}
