import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/preview_section.dart';
import '../../../core/widgets/states.dart';
import '../../../data/models/alert.dart';
import '../../../data/models/event.dart';
import '../../../data/repositories/household_repository.dart';
import '../../common/cubit/paged_list_cubit.dart';
import '../../common/pages/paged_list_page.dart';
import '../../common/widgets/tiles.dart';
import '../../household/bloc/household_bloc.dart';
import '../cubit/alert_rules_cubit.dart';
import 'alert_settings_page.dart';

/// Open alerts, alert history and how alerts are delivered.
class AlertsTab extends StatelessWidget {
  const AlertsTab({super.key});

  @override
  Widget build(BuildContext context) {
    final householdId = context.read<HouseholdBloc>().householdId;
    final repository = context.read<HouseholdRepository>();

    return BlocProvider(
      create: (_) =>
          PagedListCubit<HouseholdAlert>((page) => repository.alerts(householdId, page: page, perPage: 10))..loadMore(),
      child: BlocListener<HouseholdBloc, HouseholdState>(
        listenWhen: (previous, current) => previous.dataVersion != current.dataVersion,
        listener: (context, _) => context.read<PagedListCubit<HouseholdAlert>>().refresh(),
        child: const _AlertsView(),
      ),
    );
  }
}

class _AlertsView extends StatelessWidget {
  const _AlertsView();

  @override
  Widget build(BuildContext context) {
    final householdState = context.watch<HouseholdBloc>().state;
    final history = context.watch<PagedListCubit<HouseholdAlert>>().state;
    final detail = householdState.detail;
    final open = detail?.openAlerts.where((a) => !a.isSummary).toList() ?? const <HouseholdAlert>[];
    final householdId = context.read<HouseholdBloc>().householdId;
    final repository = context.read<HouseholdRepository>();

    return RefreshIndicator(
      onRefresh: () async {
        context.read<HouseholdBloc>().add(const HouseholdLoaded());
        await Future.wait([
          context.read<PagedListCubit<HouseholdAlert>>().refresh(),
          context.read<AlertRulesCubit>().load(),
        ]);
      },
      child: ListView(
        padding: const EdgeInsets.fromLTRB(Gap.l, Gap.xs, Gap.l, Gap.xl),
        children: [
          _DeliveryCard(isAdmin: detail?.household.isAdmin ?? false),
          const SizedBox(height: Gap.m),
          PreviewSection<HouseholdAlert>(
            title: 'Open alerts',
            icon: Icons.notifications_active_outlined,
            items: open,
            emptyText: 'All good. No open alerts.',
            itemBuilder: (context, alert) => AlertTile(alert: alert),
            onViewAll: () =>
                _openList(context, 'Open alerts', (page) => repository.alerts(householdId, page: page, openOnly: true)),
          ),
          const SizedBox(height: Gap.m),
          if (history.isFirstLoad)
            const Padding(padding: EdgeInsets.all(Gap.xl), child: LoadingView())
          else
            PreviewSection<HouseholdAlert>(
              title: 'Recent alerts and summaries',
              icon: Icons.history_rounded,
              items: history.items,
              totalCount: history.total,
              emptyText: history.error ?? 'No alerts yet.',
              itemBuilder: (context, alert) => AlertTile(alert: alert),
              onViewAll: () => _openList(context, 'All alerts', (page) => repository.alerts(householdId, page: page)),
            ),
        ],
      ),
    );
  }

  void _openList(BuildContext context, String title, Future<PageResult<HouseholdAlert>> Function(int page) fetch) =>
      Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => PagedListPage<HouseholdAlert>(
            title: title,
            fetchPage: fetch,
            itemBuilder: (context, alert) => AlertTile(alert: alert),
            emptyText: 'No alerts.',
          ),
        ),
      );
}

/// How alerts reach the family, with a one-tap switch to push notifications.
class _DeliveryCard extends StatelessWidget {
  const _DeliveryCard({required this.isAdmin});

  final bool isAdmin;

  @override
  Widget build(BuildContext context) => BlocConsumer<AlertRulesCubit, AlertRulesState>(
    listenWhen: (previous, current) => current.notice != null && previous.notice != current.notice,
    listener: (context, state) => ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(state.notice!))),
    builder: (context, state) {
      final rules = state.saved;
      final channels = [if (rules?.pushEnabled ?? false) 'Push', if (rules?.emailEnabled ?? false) 'Email'];

      return Card(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (rules != null && !rules.pushEnabled)
              Padding(
                padding: const EdgeInsets.fromLTRB(Gap.m, Gap.m, Gap.m, 0),
                child: InfoBanner(
                  icon: Icons.notifications_off_outlined,
                  color: AppColors.warning,
                  background: AppColors.warningSoft,
                  text: isAdmin
                      ? 'Push notifications are off. Turn them on to get alerts on this phone instantly.'
                      : 'Push notifications are off for this household. Ask an admin to turn them on.',
                  action: isAdmin
                      ? FilledButton(
                          style: FilledButton.styleFrom(minimumSize: const Size(0, 36)),
                          onPressed: state.isSaving ? null : context.read<AlertRulesCubit>().enablePush,
                          child: const Text('Turn on'),
                        )
                      : null,
                ),
              ),
            ListTile(
              leading: const RowIcon(Icons.tune_rounded),
              title: const Text('Alert settings', style: TextStyle(fontWeight: FontWeight.w600)),
              subtitle: Text(
                state.isLoading && rules == null
                    ? 'Loading…'
                    : channels.isEmpty
                    ? 'Alerts are only shown in the app'
                    : 'Delivered by ${channels.join(' and ')}',
              ),
              trailing: const Icon(Icons.chevron_right_rounded),
              onTap: () => Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) => BlocProvider.value(
                    value: context.read<AlertRulesCubit>(),
                    child: AlertSettingsPage(canEdit: isAdmin),
                  ),
                ),
              ),
            ),
          ],
        ),
      );
    },
  );
}
